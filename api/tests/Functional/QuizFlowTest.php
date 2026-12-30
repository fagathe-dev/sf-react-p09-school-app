<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\AttemptAnswer;
use App\Entity\CourseProgress;
use App\Entity\Question;
use App\Entity\QuizAttempt;
use App\Enum\QuestionTypeEnum;
use App\Service\Quiz\QuizEngine;
use App\Service\Quiz\Validator\CalculValidator;
use Symfony\Component\Uid\Uuid;

/**
 * Parcours complet sur le contenu de tests/Fixtures/content : verrouillage séquentiel par module,
 * quiz servi question par question sans fuite de solution, correction, verrou 24 h, entraînement, planning multi-parcours.
 */
final class QuizFlowTest extends ApiTestCase
{
    private const string FIRST_COURSE = 'mod-sql-fondamental-ch01-select-filtrer-trier';
    private const string FIRST_QUIZ = 'quiz-mod-sql-fondamental-ch01-select-filtrer-trier';
    private const string SECOND_COURSE = 'mod-sql-fondamental-ch02-jointures';
    private const string CALCUL_QUIZ = 'quiz-mod-statistiques-decisionnelles-ch01-kpi-dispersion-ab';

    public function testTracksListModulesInOrderWithSequentialLocks(): void
    {
        $token = $this->loginAs($this->createLearner());
        $list = $this->request('GET', '/api/tracks', token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame(['business-analyst', 'data-analyst', 'data-engineer', 'chef-de-projet'], array_column($list['tracks'], 'slug'));

        $track = $this->request('GET', '/api/tracks/data-analyst', token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame(
            ['mod-sql-fondamental', 'mod-python-pandas', 'mod-statistiques-decisionnelles', 'mod-powerbi-dax', 'mod-excel-vba-automatisation'],
            array_column($track['modules'], 'slug'),
        );
        self::assertTrue($track['modules'][4]['isOptional']);
        self::assertSame(4, $track['stats']['mandatoryModules']);

        // Verrou séquentiel à l'intérieur d'un module ; les modules restent accessibles en parallèle
        $sql = $track['modules'][0];
        self::assertSame([self::FIRST_COURSE, self::SECOND_COURSE], array_column($sql['courses'], 'slug'));
        self::assertSame('available', $sql['courses'][0]['access']);
        self::assertSame('locked', $sql['courses'][1]['access']);
        self::assertTrue($sql['courses'][0]['hasOffAppTp']);
        self::assertSame('available', $track['modules'][1]['courses'][0]['access']);

        $locked = $this->request('GET', '/api/courses/' . self::SECOND_COURSE, token: $token);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('course_locked', $locked['code']);
    }

    public function testQuestionsNeverLeakTheirSolution(): void
    {
        foreach ([self::FIRST_QUIZ, self::CALCUL_QUIZ] as $quiz) {
            $token = $this->loginAs($this->createLearner());
            $attempt = $this->request('POST', '/api/quizzes/' . $quiz . '/attempts', ['mode' => 'validation'], $token);
            self::assertResponseStatusCodeSame(201);
            self::assertStringNotContainsString('"answer"', $this->rawResponse());

            for ($i = 0; $i < $attempt['questionCount']; ++$i) {
                $current = $this->request('GET', \sprintf('/api/attempts/%s/current', $attempt['id']), token: $token);
                $raw = $this->rawResponse();
                foreach (['"solution"', '"answer"', '"expected"', '"formula"', '"variables"', '"tolerance"', '"reference_answer"', '"explanation"', '"explanation_correct"', '"distractor_explanations"', '"distractors"', '"notionTested"'] as $forbidden) {
                    self::assertStringNotContainsString($forbidden, $raw, \sprintf('Fuite de %s dans %s', $forbidden, $current['question']['slug']));
                }
                $this->request('POST', \sprintf('/api/attempts/%s/answers', $attempt['id']), ['questionSlug' => $current['question']['slug'], 'response' => []], $token);
            }
        }
    }

    public function testCodeSnippetsAreServedForReadingOnly(): void
    {
        $token = $this->loginAs($this->createLearner());
        $attempt = $this->request('POST', '/api/quizzes/' . self::FIRST_QUIZ . '/attempts', ['mode' => 'validation'], $token);
        $snippets = 0;
        for ($guard = 0; $guard < 30; ++$guard) {
            $current = $this->request('GET', \sprintf('/api/attempts/%s/current', $attempt['id']), token: $token);
            if ($current['done']) {
                break;
            }
            $slug = $current['question']['slug'];
            $served = $this->request('GET', \sprintf('/api/quiz/attempts/%s/questions/%s', $attempt['id'], $slug), token: $token);
            self::assertResponseIsSuccessful();
            if (isset($served['payload']['code_snippet'])) {
                ++$snippets;
                self::assertSame('sql', $served['payload']['code_snippet']['language']);
                self::assertNotEmpty($served['payload']['code_snippet']['code']);
                self::assertGreaterThanOrEqual(Question::MIN_TIMEOUT_SECONDS + Question::CODE_SNIPPET_EXTRA_SECONDS, $served['timeoutSeconds'], 'Temps de lecture du code');
            }
            $answer = $this->request('POST', \sprintf('/api/quiz/attempts/%s/answer', $attempt['id']), ['questionSlug' => $slug, 'response' => $this->correctResponse($slug)], $token);
            self::assertResponseIsSuccessful();
            self::assertNull($answer['result'], 'Validation : aucun retour pendant la tentative');
            self::assertSame($answer['answeredCount'], $this->em()->getRepository(AttemptAnswer::class)->count(['attempt' => Uuid::fromString($attempt['id'])]));
        }
        self::assertSame(2, $snippets, 'Deux questions d\'audit de code SQL dans ce quiz');
    }

    public function testPassingTheQuizValidatesTheCourseAndUnlocksTheNextOne(): void
    {
        $token = $this->loginAs($this->createLearner());
        $course = $this->request('GET', '/api/courses/' . self::FIRST_COURSE, token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame('sql', $course['practice']['off_app_tp']['solution_code']['language']);
        self::assertSame([], $this->request('GET', '/api/results', token: $token), 'Aucun résultat avant le premier quiz');

        $attempt = $this->request('POST', '/api/quizzes/' . self::FIRST_QUIZ . '/attempts', ['mode' => 'validation'], $token);
        self::assertSame(1, $attempt['attemptNumber']);
        $this->answerAll($attempt['id'], $token, correct: true);

        $result = $this->request('POST', \sprintf('/api/attempts/%s/finish', $attempt['id']), token: $token);
        self::assertResponseIsSuccessful();
        self::assertTrue($result['passed'], json_encode(array_map(static fn (array $q): array => [$q['slug'], $q['isCorrect']], $result['questions']), \JSON_THROW_ON_ERROR));
        self::assertSame(100.0, (float) $result['scorePercent']);
        self::assertTrue($result['revealed'], 'Corrigé complet après une validation réussie');
        self::assertArrayHasKey('correction', $result['questions'][0]);
        self::assertSame('validated', $result['progress']['status']);

        $results = $this->request('GET', '/api/results', token: $token);
        self::assertCount(1, $results);
        self::assertSame(self::FIRST_COURSE, $results[0]['course']['slug']);
        self::assertSame('mod-sql-fondamental', $results[0]['module']['slug']);

        $next = $this->request('GET', '/api/courses/' . self::FIRST_COURSE, token: $token);
        self::assertSame('validated', $next['progress']['access']);
        self::assertCount(1, $next['attempts']);
        self::assertSame(self::SECOND_COURSE, $next['navigation']['next']['slug']);
        self::assertSame('available', $next['navigation']['next']['access']);
        $this->request('GET', '/api/courses/' . self::SECOND_COURSE, token: $token);
        self::assertResponseIsSuccessful();

        // Validation acquise à vie : un nouveau quiz de validation est refusé, l'entraînement libre est ouvert
        $again = $this->request('POST', '/api/quizzes/' . self::FIRST_QUIZ . '/attempts', ['mode' => 'validation'], $token);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('already_validated', $again['code']);

        $practice = $this->request('POST', '/api/quizzes/' . self::FIRST_QUIZ . '/attempts', ['mode' => 'practice'], $token);
        self::assertResponseStatusCodeSame(201);
        $this->answerAll($practice['id'], $token, correct: false);
        $practiceResult = $this->request('POST', \sprintf('/api/attempts/%s/finish', $practice['id']), token: $token);
        self::assertFalse($practiceResult['passed']);
        self::assertTrue($practiceResult['revealed']);
        self::assertSame('validated', $practiceResult['progress']['status'], 'Un entraînement raté ne remet jamais en cause la validation');
    }

    public function testCalculQuestionsAreGradedServerSideWithinTolerance(): void
    {
        $token = $this->loginAs($this->createLearner());
        $attempt = $this->request('POST', '/api/quizzes/' . self::CALCUL_QUIZ . '/attempts', ['mode' => 'validation'], $token);
        self::assertResponseStatusCodeSame(201);
        $this->answerAll($attempt['id'], $token, correct: true);
        $result = $this->request('POST', \sprintf('/api/attempts/%s/finish', $attempt['id']), token: $token);
        self::assertTrue($result['passed'], json_encode($result['questions'], \JSON_THROW_ON_ERROR));
        $calculs = array_filter($result['questions'], static fn (array $q): bool => 'calcul' === $q['type']);
        self::assertCount(3, $calculs);
    }

    public function testFailingTriggersTheCooldownThenDeepReviewAfterThreeAttempts(): void
    {
        $learner = $this->createLearner();
        $token = $this->loginAs($learner);

        $practice = $this->request('POST', '/api/quizzes/' . self::FIRST_QUIZ . '/attempts', ['mode' => 'practice'], $token);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('practice_requires_validation', $practice['code']);

        for ($n = 1; $n <= 3; ++$n) {
            $attempt = $this->request('POST', '/api/quizzes/' . self::FIRST_QUIZ . '/attempts', ['mode' => 'validation'], $token);
            self::assertResponseStatusCodeSame(201, json_encode($attempt, \JSON_THROW_ON_ERROR));
            self::assertSame($n, $attempt['attemptNumber']);
            $this->answerAll($attempt['id'], $token, correct: false);
            $result = $this->request('POST', \sprintf('/api/attempts/%s/finish', $attempt['id']), token: $token);
            self::assertFalse($result['passed']);
            self::assertFalse($result['revealed'], 'Pas de corrigé après un échec en validation');
            self::assertArrayNotHasKey('correction', $result['questions'][0]);
            self::assertNotEmpty($result['questions'][0]['notionTested']);

            if ($n < 3) {
                self::assertSame('cooldown', $result['progress']['status']);
                $blocked = $this->request('POST', '/api/quizzes/' . self::FIRST_QUIZ . '/attempts', ['mode' => 'validation'], $token);
                self::assertResponseStatusCodeSame(423);
                self::assertSame('cooldown_active', $blocked['code']);
                self::assertNotEmpty($blocked['cooldownUntil']);
                $this->expireCooldown($learner->getId());
            }
        }

        self::assertSame('deep_review_required', $result['progress']['status']);
        $this->expireCooldown($learner->getId());
        $blocked = $this->request('POST', '/api/quizzes/' . self::FIRST_QUIZ . '/attempts', ['mode' => 'validation'], $token);
        self::assertResponseStatusCodeSame(423);
        self::assertSame('deep_review_required', $blocked['code']);

        // Relecture du cours puis de la fiche → nouveau cycle de 3 essais
        $this->request('POST', '/api/courses/' . self::FIRST_COURSE . '/read-events', ['kind' => 'course'], $token);
        $review = $this->request('POST', '/api/courses/' . self::FIRST_COURSE . '/read-events', ['kind' => 'synthesis'], $token);
        self::assertTrue($review['deepReviewDone']);
        $attempt = $this->request('POST', '/api/quizzes/' . self::FIRST_QUIZ . '/attempts', ['mode' => 'validation'], $token);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(2, $attempt['cycle']);
        self::assertSame(1, $attempt['attemptNumber']);
    }

    public function testALateAnswerIsCountedWrongEvenIfCorrect(): void
    {
        $token = $this->loginAs($this->createLearner());
        $attempt = $this->request('POST', '/api/quizzes/' . self::FIRST_QUIZ . '/attempts', ['mode' => 'validation'], $token);
        $current = $this->request('GET', \sprintf('/api/attempts/%s/current', $attempt['id']), token: $token);

        // Le délai du serveur est dépassé (simulé en reculant l'heure de service)
        $attemptEntity = $this->em()->getRepository(QuizAttempt::class)->find(Uuid::fromString($attempt['id']));
        $answer = $this->em()->getRepository(AttemptAnswer::class)->findOneBy(['attempt' => $attemptEntity]);
        self::assertNotNull($answer);
        $this->shiftServedAt($answer, -600);

        $late = $this->request('POST', \sprintf('/api/attempts/%s/answers', $attempt['id']), [
            'questionSlug' => $current['question']['slug'],
            'response' => $this->correctResponse($current['question']['slug']),
        ], $token);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('question_not_current', $late['code']);

        $this->em()->clear();
        $reloaded = $this->em()->getRepository(AttemptAnswer::class)->find($answer->getId());
        self::assertTrue($reloaded?->isTimeout());
        self::assertFalse($reloaded?->isCorrect());
    }

    public function testAnotherLearnerCannotReadMyAttempt(): void
    {
        $tokenA = $this->loginAs($this->createLearner());
        $tokenB = $this->loginAs($this->createLearner());
        $attempt = $this->request('POST', '/api/quizzes/' . self::FIRST_QUIZ . '/attempts', ['mode' => 'validation'], $tokenA);
        $this->request('GET', '/api/attempts/' . $attempt['id'], token: $tokenB);
        self::assertResponseStatusCodeSame(404);
    }

    public function testActiveTrackSwitchEnrollsAndIsCappedAtTwoTracks(): void
    {
        $token = $this->loginAs($this->createLearner());
        foreach (['data-analyst', 'data-engineer', 'data-analyst'] as $slug) {
            $data = $this->request('PUT', '/api/profile/active-track', ['track' => $slug], $token);
            self::assertResponseIsSuccessful();
            self::assertSame($slug, $data['activeTrack']);
        }
        self::assertCount(2, array_filter($this->request('GET', '/api/tracks', token: $token)['tracks'], static fn (array $t): bool => $t['isEnrolled']));

        $refused = $this->request('PUT', '/api/profile/active-track', ['track' => 'chef-de-projet'], $token);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('too_many_tracks', $refused['code']);
    }

    public function testThePlanningStaysInsideTheAvailabilityWindowsAcrossTracks(): void
    {
        $token = $this->loginAs($this->createLearner());
        $this->request('PUT', '/api/profile/availability', ['slots' => [
            ['weekday' => 1, 'period' => 'evening'],
            ['weekday' => 3, 'period' => 'evening'],
            ['weekday' => 6, 'period' => 'full_day'],
            ['weekday' => 6, 'period' => 'afternoon'],
        ]], $token);
        self::assertResponseIsSuccessful();
        $this->request('PUT', '/api/profile/enrollments', ['tracks' => ['business-analyst', 'data-engineer']], $token);
        self::assertResponseIsSuccessful();

        $from = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $to = (new \DateTimeImmutable('today +14 days'))->format('Y-m-d');
        $planning = $this->request('GET', \sprintf('/api/planning?from=%s&to=%s', $from, $to), token: $token);
        self::assertResponseIsSuccessful();
        self::assertNotEmpty($planning['sessions'], json_encode($planning, \JSON_THROW_ON_ERROR));

        foreach ($planning['sessions'] as $session) {
            $start = new \DateTimeImmutable($session['startsAt']);
            $end = new \DateTimeImmutable($session['endsAt']);
            $inside = false;
            foreach ($planning['availability'] as $window) {
                if ($start >= new \DateTimeImmutable($window['start']) && $end <= new \DateTimeImmutable($window['end'])) {
                    $inside = true;
                }
            }
            self::assertTrue($inside, \sprintf('Session %s %s hors disponibilité', $session['kind'], $session['startsAt']));
            self::assertContains((int) $start->format('N'), [1, 3, 6]);
        }
        $modules = array_unique(array_map(static fn (array $s): string => $s['course']['moduleSlug'], $planning['sessions']));
        self::assertContains('mod-analyse-besoin-bpmn', $modules, 'Premier module du parcours Business Analyst');
        self::assertContains('mod-sql-fondamental', $modules, 'Premier module du parcours Data Engineer');
    }

    private function answerAll(string $attemptId, string $token, bool $correct): void
    {
        for ($guard = 0; $guard < 30; ++$guard) {
            $current = $this->request('GET', \sprintf('/api/attempts/%s/current', $attemptId), token: $token);
            if ($current['done']) {
                return;
            }
            $slug = $current['question']['slug'];
            $response = $correct ? $this->correctResponse($slug) : ['key' => 'Z', 'value' => '-999999'];
            $this->request('POST', \sprintf('/api/attempts/%s/answers', $attemptId), ['questionSlug' => $slug, 'response' => $response], $token);
            self::assertResponseIsSuccessful();
        }
        self::fail('La tentative ne se termine pas.');
    }

    /**
     * Construit la bonne réponse à partir de la solution en base (accessible au test, jamais au client).
     *
     * @return array<string, mixed>
     */
    private function correctResponse(string $questionSlug): array
    {
        $question = $this->em()->getRepository(Question::class)->findOneBy(['slug' => $questionSlug]);
        self::assertNotNull($question);

        return match ($question->getType()) {
            QuestionTypeEnum::Qcm, QuestionTypeEnum::TrueFalse => ['key' => $question->getSolution()['answer']],
            QuestionTypeEnum::Calcul => ['value' => (string) static::getContainer()->get(CalculValidator::class)->expectedValue(
                $question,
                static::getContainer()->get(QuizEngine::class)->contextFor($this->anyAttemptFor($question)),
            )],
        };
    }

    private function anyAttemptFor(Question $question): QuizAttempt
    {
        $attempt = $this->em()->getRepository(QuizAttempt::class)->findOneBy(['quiz' => $question->getQuiz()], ['startedAt' => 'DESC']);
        self::assertNotNull($attempt);

        return $attempt;
    }

    private function expireCooldown(Uuid $userId): void
    {
        $this->em()->getConnection()->executeStatement(
            'UPDATE course_progress SET cooldown_until = :past WHERE user_id = :user',
            ['past' => (new \DateTimeImmutable('-1 minute'))->format('Y-m-d H:i:s'), 'user' => $userId->toBinary()],
        );
        $this->em()->clear();
        self::assertNotNull($this->em()->getRepository(CourseProgress::class)->findOneBy(['user' => $userId]));
    }

    private function shiftServedAt(AttemptAnswer $answer, int $seconds): void
    {
        $this->em()->getConnection()->executeStatement(
            'UPDATE attempt_answer SET served_at = :served, deadline_at = :deadline WHERE id = :id',
            [
                'served' => $answer->getServedAt()->modify(\sprintf('%+d seconds', $seconds))->format('Y-m-d H:i:s'),
                'deadline' => $answer->getDeadlineAt()->modify(\sprintf('%+d seconds', $seconds))->format('Y-m-d H:i:s'),
                'id' => $answer->getId()->toBinary(),
            ],
        );
        $this->em()->clear();
    }
}
