<?php

declare(strict_types=1);

namespace App\Service\Quiz;

use App\Entity\AttemptAnswer;
use App\Entity\CourseProgress;
use App\Entity\Question;
use App\Entity\Quiz;
use App\Entity\QuizAttempt;
use App\Entity\User;
use App\Enum\AttemptModeEnum;
use App\Enum\CourseAccessEnum;
use App\Enum\CourseProgressStatusEnum;
use App\Enum\QuestionTypeEnum;
use App\Exception\ApiException;
use App\Repository\BaremeRateRepository;
use App\Repository\BaremeSetRepository;
use App\Repository\CourseProgressRepository;
use App\Repository\PcgAccountRepository;
use App\Repository\PcgDeprecatedAccountRepository;
use App\Repository\QuestionRepository;
use App\Repository\QuizAttemptRepository;
use App\Service\Admin\TestMode;
use App\Service\Planning\PlanningGenerator;
use App\Service\Progress\ProgressionPolicy;
use App\Service\Quiz\Validator\GradingContext;
use App\Service\Quiz\Validator\QuestionValidatorInterface;
use App\Service\Quiz\Validator\QuestionValidatorRegistry;
use App\Service\Quiz\Validator\ValidationResultDto;
use Doctrine\ORM\EntityManagerInterface;
use Fagathe\CorePhp\Enum\LoggerLevelEnum;
use Fagathe\CorePhp\Trait\LoggerTrait;
use Symfony\Component\HttpFoundation\Response;

/**
 * Moteur des quiz de validation et d'entraînement.
 *
 * - RG-QUIZ-01 : seuil ≥ 75 %, 3 essais par cycle, verrou de 24 h après chaque échec ;
 * - RG-QUIZ-02 : après 3 échecs, révision approfondie (cours + fiche relus) avant un nouveau cycle ;
 * - RG-QUIZ-03 : l'horloge du serveur fait foi (servedAt / deadlineAt), une réponse tardive est fausse ;
 * - RG-QUIZ-04 : une tentative de validation commencée compte, même abandonnée ;
 * - RG-QUIZ-05 : l'entraînement libre n'existe que sur un cours validé et ne touche jamais la progression ;
 * - les questions sont servies une par une, dans l'ordre : impossible de voir la suivante avant d'avoir
 *   répondu (ou laissé expirer) la courante.
 */
final class QuizEngine
{
    use LoggerTrait;

    /** @var array<string, GradingContext> par identifiant de barème (et PCG chargé ou non) */
    private array $contexts = [];

    /** @var array{labels: array<string, string>, deprecated: array<string, list<string>>}|null PCG lu une fois par requête */
    private ?array $pcg = null;

    public function __construct(
        private readonly QuestionValidatorRegistry $validators,
        private readonly QuestionRepository $questionRepository,
        private readonly CourseProgressRepository $progressRepository,
        private readonly QuizAttemptRepository $attemptRepository,
        private readonly ProgressionPolicy $progressionPolicy,
        private readonly PlanningGenerator $planningGenerator,
        private readonly EntityManagerInterface $entityManager,
        private readonly TestMode $testMode,
        private readonly BaremeSetRepository $baremeSetRepository,
        private readonly BaremeRateRepository $baremeRateRepository,
        private readonly PcgAccountRepository $pcgAccountRepository,
        private readonly PcgDeprecatedAccountRepository $pcgDeprecatedRepository,
    ) {
    }

    public function start(User $user, Quiz $quiz, AttemptModeEnum $mode): QuizAttempt
    {
        $now = new \DateTimeImmutable();
        $course = $quiz->getCourse();
        $testing = $this->testMode->isActive();
        $access = $this->progressionPolicy->snapshot($user, $testing)->accessOf($course);
        if (CourseAccessEnum::Locked === $access) {
            throw new ApiException('Ce chapitre est verrouillé : validez d\'abord les chapitres précédents du module.', Response::HTTP_FORBIDDEN, 'course_locked');
        }
        if ($testing) {
            return $this->startTest($user, $quiz, $mode, $now);
        }

        $progress = $this->findOrCreateProgress($user, $quiz, $now);

        $existing = $this->attemptRepository->findInProgress($user, $quiz);
        if (null !== $existing) {
            if ($existing->isExpired($now)) {
                $this->finish($existing, true);
            } elseif ($existing->getMode() === $mode) {
                return $existing;
            } else {
                throw new ApiException('Une autre tentative est déjà en cours sur ce quiz.', Response::HTTP_CONFLICT, 'attempt_in_progress', ['attemptId' => $existing->getId()->toRfc4122()]);
            }
        }

        if (AttemptModeEnum::Practice === $mode && !$progress->isValidated()) {
            throw new ApiException('Le quiz d\'entraînement libre est ouvert une fois le cours validé.', Response::HTTP_FORBIDDEN, 'practice_requires_validation');
        }

        return $this->entityManager->wrapInTransaction(function () use ($user, $quiz, $mode, $progress, $now): QuizAttempt {
            if (AttemptModeEnum::Validation === $mode) {
                $this->progressRepository->lock($progress);
                $this->entityManager->refresh($progress);
                $this->assertCanStartValidation($progress, $quiz, $now);
            }

            $questions = $this->draw($quiz);
            if ([] === $questions) {
                throw new ApiException('Ce quiz ne contient aucune question active.', Response::HTTP_CONFLICT, 'quiz_empty');
            }
            // Barème figé : une mise à jour annuelle des taux ne change pas la correction d'une tentative en cours
            $attempt = new QuizAttempt($user, $quiz, $progress, $mode, $questions, $now, baremeSet: $this->baremeSetRepository->findCurrent());
            if (AttemptModeEnum::Validation === $mode) {
                $number = $progress->registerAttemptStart();
                $attempt->setCycleAndNumber($progress->getCycle(), $number);
            }
            $this->entityManager->persist($attempt);
            $this->entityManager->flush();

            return $attempt;
        });
    }

    /**
     * Tentative de recette (mode test administrateur) : aucun verrou, aucun délai de carence, aucun plafond
     * d'essais, aucune progression créée ni modifiée. Les tentatives de recette précédentes de l'administrateur
     * (abandonnées en cours de route) sont supprimées au passage.
     */
    private function startTest(User $user, Quiz $quiz, AttemptModeEnum $mode, \DateTimeImmutable $now): QuizAttempt
    {
        return $this->entityManager->wrapInTransaction(function () use ($user, $quiz, $mode, $now): QuizAttempt {
            $this->attemptRepository->purgeTestAttempts($user);
            $questions = $this->draw($quiz);
            if ([] === $questions) {
                throw new ApiException('Ce quiz ne contient aucune question active.', Response::HTTP_CONFLICT, 'quiz_empty');
            }
            $attempt = new QuizAttempt($user, $quiz, null, $mode, $questions, $now, isTest: true, baremeSet: $this->baremeSetRepository->findCurrent());
            $this->entityManager->persist($attempt);
            $this->entityManager->flush();

            return $attempt;
        });
    }

    /**
     * Question courante : la sert (et démarre son chrono) si elle ne l'a pas encore été.
     * Les questions dont le délai est dépassé sont comptées fausses au passage.
     * Renvoie null quand toutes les questions ont été traitées.
     */
    public function current(QuizAttempt $attempt): ?AttemptAnswer
    {
        $now = new \DateTimeImmutable();
        if (!$attempt->isInProgress()) {
            return null;
        }
        if ($attempt->isExpired($now)) {
            $this->finish($attempt, true);

            return null;
        }

        $questions = $this->questionRepository->findByIdsIndexed($attempt->getQuestionIds());
        foreach ($attempt->getQuestionIds() as $position => $questionId) {
            $answer = $attempt->findAnswerByPosition($position);
            if (null === $answer) {
                $question = $questions[$questionId] ?? null;
                if (null === $question) {
                    continue;
                }
                $answer = new AttemptAnswer($attempt, $question, $position, $now);
                $this->entityManager->persist($answer);
                $this->entityManager->flush();

                return $answer;
            }
            if ($answer->isAnswered()) {
                continue;
            }
            if ($answer->isPastDeadline($now)) {
                $answer->recordTimeout(null, $now);
                continue;
            }
            $this->entityManager->flush();

            return $answer;
        }
        $this->entityManager->flush();

        return null;
    }

    /**
     * Enregistre et corrige la réponse à la question courante (chrono vérifié côté serveur, marge réseau incluse).
     * Ne sert jamais la question suivante : son chrono ne démarre qu'à sa demande explicite.
     *
     * @param array<string, mixed> $response
     *
     * @return array{0: AttemptAnswer, 1: ?ValidationResultDto} résultat null si le délai était dépassé
     */
    public function answer(QuizAttempt $attempt, string $questionSlug, array $response): array
    {
        $now = new \DateTimeImmutable();
        $current = $this->current($attempt);
        if (null === $current) {
            throw new ApiException('Cette tentative est terminée.', Response::HTTP_CONFLICT, 'attempt_finished');
        }
        if ($current->getQuestion()->getSlug() !== $questionSlug) {
            throw new ApiException('Cette question n\'est pas la question en cours (délai dépassé ou déjà répondue).', Response::HTTP_CONFLICT, 'question_not_current');
        }

        $result = null;
        if ($current->isPastDeadline($now)) {
            $current->recordTimeout($response, $now);
        } else {
            $question = $current->getQuestion();
            $result = $this->validatorFor($question)->validate($question, $response, $this->contextFor($attempt, $question));
            $current->record($response, $result->isCorrect, $result->feedback, $now, $result->scoreRatio, $result->details);
        }
        $this->entityManager->flush();

        return [$current, $result];
    }

    /** Reste-t-il des questions à traiter ? (sans servir la suivante ni démarrer son chrono) */
    public function hasRemaining(QuizAttempt $attempt): bool
    {
        if (!$attempt->isInProgress() || $attempt->isExpired(new \DateTimeImmutable())) {
            return false;
        }
        $answered = \count(array_filter($attempt->getAnswers()->toArray(), static fn (AttemptAnswer $a): bool => $a->isAnswered()));

        return $answered < $attempt->getQuestionCount();
    }

    /** Clôture : questions non traitées comptées fausses, score, mise à jour de la progression. */
    public function finish(QuizAttempt $attempt, bool $expired = false): QuizAttempt
    {
        if (!$attempt->isInProgress()) {
            return $attempt;
        }
        $now = new \DateTimeImmutable();
        $questions = $this->questionRepository->findByIdsIndexed($attempt->getQuestionIds());
        foreach ($attempt->getQuestionIds() as $position => $questionId) {
            $answer = $attempt->findAnswerByPosition($position);
            if (null === $answer) {
                $question = $questions[$questionId] ?? null;
                if (null === $question) {
                    continue;
                }
                $answer = new AttemptAnswer($attempt, $question, $position, $now);
                $this->entityManager->persist($answer);
            }
            if (!$answer->isAnswered()) {
                $answer->recordTimeout(null, $now);
            }
        }

        $score = 0.0;
        foreach ($attempt->getAnswers() as $answer) {
            $score += $answer->getPointsAwarded();
        }
        $attempt->complete($score, $now, $expired);

        // Recette : le score est calculé pour l'affichage, puis la tentative disparaît (rien n'est compté)
        if ($attempt->isTest()) {
            $this->entityManager->remove($attempt);
            $this->entityManager->flush();

            return $attempt;
        }

        $progress = $attempt->getCourseProgress() ?? throw new \LogicException('Tentative réelle sans progression.');
        if ($attempt->isValidationMode()) {
            $progress->recordScore($attempt->getScorePercent());
            if ($attempt->isPassed()) {
                $progress->markValidated($attempt->getId(), $now);
            } else {
                $quiz = $attempt->getQuiz();
                $progress->markFailed($quiz->getMaxAttempts(), $now->modify(\sprintf('+%d hours', $quiz->getLockoutHours())), $now);
            }
        }
        $this->entityManager->flush();

        $this->generateLog(LoggerLevelEnum::Info, [
            'message' => 'Tentative de quiz terminée',
            'user_id' => $attempt->getUser()->getId()->toRfc4122(),
            'quiz' => $attempt->getQuiz()->getSlug(),
            'mode' => $attempt->getMode()->value,
            'score' => $attempt->getScorePercent(),
        ], ['action' => \sprintf('quiz.attempt.%s', $attempt->isPassed() ? 'passed' : 'failed')]);

        if ($attempt->isValidationMode()) {
            try {
                $this->planningGenerator->regenerate($attempt->getUser());
            } catch (\Throwable $e) {
                $this->generateLog(LoggerLevelEnum::Error, ['message' => 'Replanification impossible', 'exception' => $e->getMessage()], ['action' => 'planning.regenerate.error']);
            }
        }

        return $attempt;
    }

    public function validatorFor(Question $question): QuestionValidatorInterface
    {
        return $this->validators->for($question);
    }

    /**
     * Contexte de correction : taux du barème figé sur la tentative (barème courant pour les tentatives antérieures),
     * plus le PCG (intitulés, comptes supprimés) pour les bordereaux seulement : les autres questions n'en ont pas
     * besoin et ne paient pas sa lecture.
     */
    public function contextFor(QuizAttempt $attempt, ?Question $question = null): GradingContext
    {
        $set = $attempt->getBaremeSet() ?? $this->baremeSetRepository->findCurrent();
        $withPcg = QuestionTypeEnum::Bordereau === $question?->getType();
        $key = ($set?->getId()->toRfc4122() ?? '') . ($withPcg ? '|pcg' : '');
        if (!isset($this->contexts[$key])) {
            $rates = null !== $set ? $this->baremeRateRepository->findValuesBySet($set) : [];
            $pcg = $withPcg ? $this->pcg() : ['labels' => [], 'deprecated' => []];
            $this->contexts[$key] = new GradingContext(rates: $rates, pcgLabels: $pcg['labels'], deprecatedCodes: $pcg['deprecated']);
        }

        return $this->contexts[$key];
    }

    /** @return array{labels: array<string, string>, deprecated: array<string, list<string>>} */
    private function pcg(): array
    {
        return $this->pcg ??= [
            'labels' => $this->pcgAccountRepository->findLabelsByCode(),
            'deprecated' => $this->pcgDeprecatedRepository->findReplacementsByOldCode(),
        ];
    }

    private function assertCanStartValidation(CourseProgress $progress, Quiz $quiz, \DateTimeImmutable $now): void
    {
        if ($progress->isValidated()) {
            throw new ApiException('Ce cours est déjà validé : lancez plutôt un quiz d\'entraînement libre.', Response::HTTP_CONFLICT, 'already_validated');
        }
        if ($progress->isCooldownActive($now)) {
            throw new ApiException('Délai de carence de 24 h en cours : relisez le cours et la fiche avant de retenter.', Response::HTTP_LOCKED, 'cooldown_active', [
                'cooldownUntil' => $progress->getCooldownUntil()?->format(\DATE_ATOM),
            ]);
        }
        if (CourseProgressStatusEnum::DeepReviewRequired === $progress->getStatus()) {
            if (!$progress->isDeepReviewDone()) {
                throw new ApiException('Révision approfondie requise : relisez intégralement le cours puis la fiche synthèse pour ouvrir un nouveau cycle de 3 essais.', Response::HTTP_LOCKED, 'deep_review_required');
            }
            $progress->startNewCycle();
        }
        if ($progress->getAttemptsInCycle() >= $quiz->getMaxAttempts()) {
            throw new ApiException('Nombre maximal d\'essais atteint pour ce cycle.', Response::HTTP_LOCKED, 'max_attempts_reached');
        }
    }

    private function findOrCreateProgress(User $user, Quiz $quiz, \DateTimeImmutable $now): CourseProgress
    {
        $progress = $this->progressRepository->findOneByUserAndCourse($user, $quiz->getCourse());
        if (null === $progress) {
            $progress = new CourseProgress($user, $quiz->getCourse(), $now);
            $this->progressRepository->save($progress);
        }

        return $progress;
    }

    /**
     * Tirage des questions : toute la banque si elle a la taille du quiz, sinon un tirage aléatoire
     * remis dans l'ordre du contenu (progression découverte → examen).
     *
     * @return list<Question>
     */
    private function draw(Quiz $quiz): array
    {
        $questions = $this->questionRepository->findActiveByQuiz($quiz);
        if (\count($questions) <= $quiz->getQuestionCount()) {
            return $questions;
        }
        $keys = array_rand($questions, $quiz->getQuestionCount());
        $drawn = array_map(static fn (int $k): Question => $questions[$k], (array) $keys);
        usort($drawn, static fn (Question $a, Question $b): int => $a->getPosition() <=> $b->getPosition());

        return $drawn;
    }
}
