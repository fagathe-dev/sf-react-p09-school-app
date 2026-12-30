<?php

declare(strict_types=1);

namespace App\Service\Course;

use App\Entity\Course;
use App\Entity\CourseProgress;
use App\Entity\User;
use App\Enum\CourseAccessEnum;
use App\Exception\ApiException;
use App\Repository\CourseProgressRepository;
use App\Repository\CourseRepository;
use App\Repository\QuizAttemptRepository;
use App\Repository\QuizRepository;
use App\Repository\TrackModuleRepository;
use App\Service\Admin\TestMode;
use App\Service\Progress\ProgressionPolicy;
use App\Service\Progress\ProgressionSnapshot;
use Fagathe\CorePhp\Http\ResponseTrait;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lecture d'un chapitre (cours, auto-test, mémo, quiz d'audit, TP hors-appli) et suivi de lecture.
 * Un cours verrouillé n'est jamais servi (403 course_locked) ; un cours validé l'est à vie.
 */
final readonly class CourseService
{
    use ResponseTrait;

    public const string READ_COURSE = 'course';
    public const string READ_SYNTHESIS = 'synthesis';

    public function __construct(
        private CourseRepository $courseRepository,
        private CourseProgressRepository $progressRepository,
        private QuizRepository $quizRepository,
        private QuizAttemptRepository $attemptRepository,
        private TrackModuleRepository $trackModuleRepository,
        private ProgressionPolicy $progressionPolicy,
        private TestMode $testMode,
    ) {
    }

    public function show(User $user, string $slug): object
    {
        $course = $this->findCourse($slug);
        $testing = $this->testMode->isActive();
        $snapshot = $this->progressionPolicy->snapshot($user, $testing);
        $access = $snapshot->accessOf($course);
        if (CourseAccessEnum::Locked === $access) {
            throw new ApiException($this->lockMessage($course, $snapshot), Response::HTTP_FORBIDDEN, 'course_locked');
        }

        // Mode test : progression lue si elle existe, sinon fictive et jamais enregistrée
        $progress = $snapshot->progressOf($course) ?? ($testing ? new CourseProgress($user, $course, new \DateTimeImmutable()) : $this->createProgress($user, $course));
        $quiz = $this->quizRepository->findActiveByCourse($course);
        $module = $course->getLearningModule();

        $attempts = [];
        $inProgressAttemptId = null;
        if (null !== $quiz) {
            $inProgressAttemptId = $this->attemptRepository->findInProgress($user, $quiz, $testing)?->getId()->toRfc4122();
            foreach (\array_slice($this->attemptRepository->findCompletedByUserAndQuiz($user, $quiz), 0, 6) as $attempt) {
                $attempts[] = [
                    'id' => $attempt->getId()->toRfc4122(),
                    'mode' => $attempt->getMode()->value,
                    'attemptNumber' => $attempt->getAttemptNumber(),
                    'scorePercent' => $attempt->getScorePercent(),
                    'passed' => $attempt->isPassed(),
                    'completedAt' => $attempt->getCompletedAt()?->format(\DATE_ATOM),
                ];
            }
        }

        return $this->sendJson([
            'slug' => $course->getSlug(),
            'code' => $course->getCode(),
            'title' => $course->getTitle(),
            'durationMinutes' => $course->getDurationMinutes(),
            'contentUpdatedAt' => $course->getContentUpdatedAt()?->format('Y-m-d'),
            'sourceReference' => $course->getSourceReference(),
            'introduction' => $course->getIntroduction(),
            'sections' => $course->getSections(),
            'synthesis' => $course->getSynthesis(),
            'memo' => $course->getMemo(),
            'practice' => $course->getPractice(),
            'glossary' => array_values(array_map(static fn ($term): array => [
                'slug' => $term->getSlug(),
                'term' => $term->getTerm(),
                'englishTerm' => $term->getEnglishTerm(),
                'tags' => $term->getTags(),
            ], $course->getGlossaryTerms()->filter(static fn ($term): bool => $term->isActive())->toArray())),
            'module' => [
                'slug' => $module->getSlug(),
                'code' => $module->getCode(),
                'title' => $module->getTitle(),
                'domain' => $module->getDomain(),
                'tags' => $module->getTags(),
                'tools' => $module->getTools(),
                'businessCase' => $module->getBusinessCase(),
            ],
            'tracks' => array_map(static fn ($t): array => ['slug' => $t->getSlug(), 'title' => $t->getTitle()], $this->trackModuleRepository->findTracksOfModule($module)),
            'quiz' => null === $quiz ? null : [
                'slug' => $quiz->getSlug(),
                'title' => $quiz->getTitle(),
                'questionCount' => $quiz->getQuestionCount(),
                'passThresholdPercent' => $quiz->getPassThresholdPercent(),
                'maxAttempts' => $quiz->getMaxAttempts(),
                'lockoutHours' => $quiz->getLockoutHours(),
            ],
            'progress' => $this->progressView($progress, $access),
            'attempts' => $attempts,
            'inProgressAttemptId' => $inProgressAttemptId,
            'navigation' => $this->navigation($course, $snapshot),
        ]);
    }

    /** Lecture du cours ou de la fiche : sert à la révision approfondie exigée après 3 échecs. */
    public function markRead(User $user, string $slug, string $kind): object
    {
        $course = $this->findCourse($slug);
        $testing = $this->testMode->isActive();
        $snapshot = $this->progressionPolicy->snapshot($user, $testing);
        if (CourseAccessEnum::Locked === $snapshot->accessOf($course)) {
            throw new ApiException($this->lockMessage($course, $snapshot), Response::HTTP_FORBIDDEN, 'course_locked');
        }
        if (!\in_array($kind, [self::READ_COURSE, self::READ_SYNTHESIS], true)) {
            throw new ApiException('Type de lecture inconnu.', Response::HTTP_BAD_REQUEST, 'invalid_read_kind');
        }
        // Mode test : la lecture n'est jamais enregistrée
        if ($testing) {
            $progress = $snapshot->progressOf($course) ?? new CourseProgress($user, $course, new \DateTimeImmutable());

            return $this->sendJson($this->progressView($progress, $snapshot->accessOf($course)));
        }
        $progress = $snapshot->progressOf($course) ?? $this->createProgress($user, $course);
        $now = new \DateTimeImmutable();
        match ($kind) {
            self::READ_COURSE => $progress->markCourseRead($now),
            self::READ_SYNTHESIS => $progress->markSynthesisReviewed($now),
            default => throw new ApiException('Type de lecture inconnu.', Response::HTTP_BAD_REQUEST, 'invalid_read_kind'),
        };
        $this->progressRepository->save($progress);

        return $this->sendJson($this->progressView($progress, $snapshot->accessOf($course)));
    }

    private function findCourse(string $slug): Course
    {
        return $this->courseRepository->findActiveBySlug($slug)
            ?? throw new ApiException('Cours introuvable.', Response::HTTP_NOT_FOUND, 'course_not_found');
    }

    private function createProgress(User $user, Course $course): CourseProgress
    {
        $progress = new CourseProgress($user, $course, new \DateTimeImmutable());
        $this->progressRepository->save($progress);

        return $progress;
    }

    /** @return array<string, mixed> */
    private function progressView(CourseProgress $progress, CourseAccessEnum $access): array
    {
        return [
            'access' => $access->value,
            'status' => $progress->getStatus()->value,
            'cycle' => $progress->getCycle(),
            'attemptsInCycle' => $progress->getAttemptsInCycle(),
            'cooldownUntil' => $progress->getCooldownUntil()?->format(\DATE_ATOM),
            'validatedAt' => $progress->getValidatedAt()?->format(\DATE_ATOM),
            'bestScorePercent' => $progress->getBestScorePercent(),
            'courseReadAt' => $progress->getCourseReadAt()?->format(\DATE_ATOM),
            'synthesisReviewedAt' => $progress->getSynthesisReviewedAt()?->format(\DATE_ATOM),
            'reviewRequiredSince' => $progress->getReviewRequiredSince()?->format(\DATE_ATOM),
            'deepReviewDone' => $progress->isDeepReviewDone(),
        ];
    }

    /** @return array{previous: ?array<string, string>, next: ?array<string, string>} */
    private function navigation(Course $course, ProgressionSnapshot $snapshot): array
    {
        $courses = $snapshot->coursesOfModule($course->getLearningModule()->getId()->toRfc4122());
        $previous = null;
        $next = null;
        foreach ($courses as $i => $candidate) {
            if ($candidate === $course) {
                $previous = $courses[$i - 1] ?? null;
                $next = $courses[$i + 1] ?? null;
                break;
            }
        }
        $view = static fn (?Course $c): ?array => null === $c ? null : [
            'slug' => $c->getSlug(),
            'code' => $c->getCode(),
            'title' => $c->getTitle(),
            'access' => $snapshot->accessOf($c)->value,
        ];

        return ['previous' => $view($previous), 'next' => $view($next)];
    }

    private function lockMessage(Course $course, ProgressionSnapshot $snapshot): string
    {
        foreach ($snapshot->coursesOfModule($course->getLearningModule()->getId()->toRfc4122()) as $candidate) {
            if (CourseAccessEnum::Validated !== $snapshot->accessOf($candidate)) {
                return \sprintf('Ce chapitre est verrouillé : validez d\'abord « %s — %s » par son quiz.', $candidate->getCode(), $candidate->getTitle());
            }
        }

        return 'Ce chapitre est verrouillé.';
    }
}
