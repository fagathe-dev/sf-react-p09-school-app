<?php

declare(strict_types=1);

namespace App\Service\Quiz;

use App\Service\Quiz\QuizEngine;

use App\Entity\AttemptAnswer;
use App\Entity\QuizAttempt;
use App\Entity\User;
use App\Enum\AttemptModeEnum;
use App\Exception\ApiException;
use App\Repository\QuizAttemptRepository;
use App\Repository\QuizRepository;
use App\Service\Quiz\Validator\ValidationResultDto;
use Fagathe\CorePhp\Http\ResponseTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

/**
 * Couche HTTP des quiz : ne sérialise que la partie publique des questions (payload nettoyé par le validateur).
 * La solution n'est jamais envoyée avant soumission.
 *
 * Politique d'affichage d'une réponse soumise :
 * - entraînement : ValidationResultDto complet (statuts, feedback, corrigé attendu, explication) ;
 * - validation : aucun retour pendant la tentative (ni statut, ni corrigé, ni explication) ;
 * - fin de tentative : corrigé complet en entraînement ou après une validation réussie.
 */
final readonly class QuizService
{
    use ResponseTrait;

    public function __construct(
        private QuizEngine $engine,
        private QuizRepository $quizRepository,
        private QuizAttemptRepository $attemptRepository,
    ) {
    }

    public function start(User $user, string $quizSlug, string $mode): object
    {
        $quiz = $this->quizRepository->findActiveBySlug($quizSlug)
            ?? throw new ApiException('Quiz introuvable.', Response::HTTP_NOT_FOUND, 'quiz_not_found');
        $attemptMode = AttemptModeEnum::tryFrom($mode)
            ?? throw new ApiException('Mode de quiz inconnu.', Response::HTTP_BAD_REQUEST, 'invalid_mode');

        $attempt = $this->engine->start($user, $quiz, $attemptMode);

        return $this->sendJson($this->summary($attempt), Response::HTTP_CREATED);
    }

    public function show(User $user, string $attemptId): object
    {
        $attempt = $this->find($user, $attemptId);
        if ($attempt->isInProgress() && $attempt->isExpired(new \DateTimeImmutable())) {
            $this->engine->finish($attempt, true);
        }

        return $this->sendJson($attempt->isInProgress() ? $this->summary($attempt) : $this->result($attempt));
    }

    public function current(User $user, string $attemptId): object
    {
        $attempt = $this->find($user, $attemptId);
        $answer = $this->engine->current($attempt);
        if (null === $answer) {
            return $this->sendJson(['done' => true, 'attempt' => $this->summary($attempt)]);
        }

        return $this->sendJson(['done' => false, 'attempt' => $this->summary($attempt), 'question' => $this->playable($answer)]);
    }

    /** Question en cours désignée par son slug (la sert et démarre son chrono si besoin). */
    public function question(User $user, string $attemptId, string $questionSlug): object
    {
        $attempt = $this->find($user, $attemptId);
        $answer = $this->engine->current($attempt);
        if (null === $answer) {
            throw new ApiException('Cette tentative est terminée.', Response::HTTP_CONFLICT, 'attempt_finished');
        }
        if ($answer->getQuestion()->getSlug() !== $questionSlug) {
            throw new ApiException('Cette question n\'est pas la question en cours.', Response::HTTP_CONFLICT, 'question_not_current', ['currentSlug' => $answer->getQuestion()->getSlug()]);
        }

        return $this->sendJson($this->playable($answer));
    }

    /** @param array<string, mixed> $response */
    public function answer(User $user, string $attemptId, string $questionSlug, array $response): object
    {
        $attempt = $this->find($user, $attemptId);
        [$answer, $result] = $this->engine->answer($attempt, $questionSlug, $response);

        return $this->sendJson([
            'accepted' => true,
            'timeout' => $answer->isTimeout(),
            // Calculé sans servir la question suivante : son chrono ne démarre pas pendant la lecture de la correction
            'done' => !$this->engine->hasRemaining($attempt),
            'answeredCount' => $this->answeredCount($attempt),
            'result' => $this->visibleResult($attempt, $answer, $result),
        ]);
    }

    /** @return array<string, mixed>|null */
    private function visibleResult(QuizAttempt $attempt, AttemptAnswer $answer, ?ValidationResultDto $result): ?array
    {
        if (null === $result) {
            return $answer->isTimeout() ? ValidationResultDto::wrong($answer->getDiagnostics())->toArray() : null;
        }
        $question = $answer->getQuestion();
        if (!$attempt->isValidationMode()) {
            $validator = $this->engine->validatorFor($question);

            return $result->revealed(
                $validator->expectedSolution($question, $this->engine->contextFor($attempt, $question)),
                (string) ($question->getFeedback()['explanation'] ?? ''),
            )->toArray();
        }

        // Validation : rien n'est révélé avant la fin de la tentative
        return null;
    }

    public function finish(User $user, string $attemptId): object
    {
        $attempt = $this->find($user, $attemptId);
        $this->engine->finish($attempt);

        return $this->sendJson($this->result($attempt));
    }

    /** Résultats de l'apprenant : ses tentatives terminées (validation et entraînement). */
    public function results(User $user): object
    {
        return $this->sendJson(array_map(function (QuizAttempt $attempt): array {
            $course = $attempt->getQuiz()->getCourse();
            $module = $course->getLearningModule();

            return [
                'id' => $attempt->getId()->toRfc4122(),
                'mode' => $attempt->getMode()->value,
                'status' => $attempt->getStatus()->value,
                'attemptNumber' => $attempt->getAttemptNumber(),
                'cycle' => $attempt->getCycle(),
                'scorePercent' => $attempt->getScorePercent(),
                'passThresholdPercent' => $attempt->getPassThresholdPercent(),
                'passed' => $attempt->isPassed(),
                'completedAt' => $attempt->getCompletedAt()?->format(\DATE_ATOM),
                'course' => ['slug' => $course->getSlug(), 'code' => $course->getCode(), 'title' => $course->getTitle()],
                'module' => ['slug' => $module->getSlug(), 'code' => $module->getCode(), 'title' => $module->getTitle(), 'domain' => $module->getDomain()],
            ];
        }, $this->attemptRepository->findCompletedByUser($user)));
    }

    private function find(User $user, string $attemptId): QuizAttempt
    {
        $attempt = Uuid::isValid($attemptId) ? $this->attemptRepository->find(Uuid::fromString($attemptId)) : null;
        // 404 aussi pour la tentative d'un autre apprenant (pas d'énumération)
        if (null === $attempt || $attempt->getUser()->getId()->toRfc4122() !== $user->getId()->toRfc4122()) {
            throw new ApiException('Tentative introuvable.', Response::HTTP_NOT_FOUND, 'attempt_not_found');
        }

        return $attempt;
    }

    /** @return array<string, mixed> */
    private function summary(QuizAttempt $attempt): array
    {
        $quiz = $attempt->getQuiz();
        $course = $quiz->getCourse();

        return [
            'id' => $attempt->getId()->toRfc4122(),
            'mode' => $attempt->getMode()->value,
            'status' => $attempt->getStatus()->value,
            'isTest' => $attempt->isTest(),
            'quiz' => ['slug' => $quiz->getSlug(), 'title' => $quiz->getTitle()],
            'course' => ['slug' => $course->getSlug(), 'code' => $course->getCode(), 'title' => $course->getTitle()],
            'attemptNumber' => $attempt->getAttemptNumber(),
            'cycle' => $attempt->getCycle(),
            'maxAttempts' => $quiz->getMaxAttempts(),
            'questionCount' => $attempt->getQuestionCount(),
            'answeredCount' => $this->answeredCount($attempt),
            'passThresholdPercent' => $attempt->getPassThresholdPercent(),
            'startedAt' => $attempt->getStartedAt()->format(\DATE_ATOM),
            'expiresAt' => $attempt->getExpiresAt()->format(\DATE_ATOM),
            'completedAt' => $attempt->getCompletedAt()?->format(\DATE_ATOM),
        ];
    }

    /** @return array<string, mixed> question servie : uniquement la partie publique */
    private function playable(AttemptAnswer $answer): array
    {
        $question = $answer->getQuestion();
        $now = new \DateTimeImmutable();

        return [
            'slug' => $question->getSlug(),
            'position' => $answer->getPosition() + 1,
            'total' => $answer->getAttempt()->getQuestionCount(),
            'type' => $question->getType()->value,
            'typeLabel' => $question->getType()->getLabel(),
            'difficulty' => $question->getDifficulty(),
            'points' => $question->getPoints(),
            'prompt' => $question->getPrompt(),
            'payload' => $this->engine->validatorFor($question)->sanitizeForClient($question->getPayload()),
            'timeoutSeconds' => $question->getTimeoutSeconds(),
            'servedAt' => $answer->getServedAt()->format(\DATE_ATOM),
            'deadlineAt' => $answer->getDeadlineAt()->format(\DATE_ATOM),
            'serverNow' => $now->format(\DATE_ATOM),
            // Temps restant selon l'horloge du serveur, tolérance réseau déduite
            'remainingSeconds' => max(0, $answer->getDeadlineAt()->getTimestamp() - $now->getTimestamp() - AttemptAnswer::NETWORK_GRACE_SECONDS),
        ];
    }

    /** @return array<string, mixed> */
    private function result(QuizAttempt $attempt): array
    {
        $progress = $attempt->getCourseProgress();
        // Politique d'affichage : corrigé complet en entraînement ou après une validation réussie ;
        // après un échec, seulement juste / faux, la notion à revoir et les diagnostics génériques.
        // Recette (mode test) : corrigé toujours complet, pour contrôler chaque question.
        $revealed = $attempt->isTest() || !$attempt->isValidationMode() || true === $attempt->isPassed();

        $questions = [];
        foreach ($attempt->getAnswers() as $answer) {
            $question = $answer->getQuestion();
            $item = [
                'position' => $answer->getPosition() + 1,
                'slug' => $question->getSlug(),
                'type' => $question->getType()->value,
                'typeLabel' => $question->getType()->getLabel(),
                'prompt' => $question->getPrompt(),
                'notionTested' => $question->getNotionTested(),
                'isCorrect' => $answer->isCorrect(),
                'isTimeout' => $answer->isTimeout(),
                'diagnostics' => $answer->getDiagnostics(),
                'scoreRatio' => $answer->getScoreRatio(),
                'details' => $answer->getResultDetails(),
                'response' => $answer->getResponse(),
                'payload' => $this->engine->validatorFor($question)->sanitizeForClient($question->getPayload()),
            ];
            if ($revealed) {
                $feedback = $question->getFeedback();
                $item['correction'] = $this->engine->validatorFor($question)->expectedSolution($question, $this->engine->contextFor($attempt, $question));
                $item['explanation'] = (string) ($feedback['explanation'] ?? '');
                $chosen = \is_array($answer->getResponse()) ? (string) ($answer->getResponse()['key'] ?? '') : '';
                $item['distractorExplanation'] = '' !== $chosen ? ($feedback['distractors'][$chosen] ?? null) : null;
            }
            $questions[] = $item;
        }

        return [
            ...$this->summary($attempt),
            'scorePercent' => $attempt->getScorePercent(),
            'scorePoints' => $attempt->getScorePoints(),
            'maxPoints' => $attempt->getMaxPoints(),
            'passed' => $attempt->isPassed(),
            'revealed' => $revealed,
            // Recette : progression neutre (même forme), la vraie progression n'est ni lue ni modifiée
            'progress' => null === $progress ? [
                'status' => 'in_progress',
                'attemptsInCycle' => 0,
                'cycle' => 1,
                'cooldownUntil' => null,
                'validatedAt' => null,
                'bestScorePercent' => null,
            ] : [
                'status' => $progress->getStatus()->value,
                'attemptsInCycle' => $progress->getAttemptsInCycle(),
                'cycle' => $progress->getCycle(),
                'cooldownUntil' => $progress->getCooldownUntil()?->format(\DATE_ATOM),
                'validatedAt' => $progress->getValidatedAt()?->format(\DATE_ATOM),
                'bestScorePercent' => $progress->getBestScorePercent(),
            ],
            'questions' => $questions,
        ];
    }

    private function answeredCount(QuizAttempt $attempt): int
    {
        return \count(array_filter($attempt->getAnswers()->toArray(), static fn (AttemptAnswer $a): bool => $a->isAnswered()));
    }
}
