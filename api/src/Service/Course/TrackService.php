<?php

declare(strict_types=1);

namespace App\Service\Course;

use App\Entity\Course;
use App\Entity\LearningModule;
use App\Entity\Track;
use App\Entity\TrackModule;
use App\Entity\User;
use App\Enum\CourseAccessEnum;
use App\Exception\ApiException;
use App\Repository\LearningModuleRepository;
use App\Repository\TrackModuleRepository;
use App\Repository\TrackRepository;
use App\Repository\UserTrackEnrollmentRepository;
use App\Service\Admin\TestMode;
use App\Service\Progress\ProgressionPolicy;
use App\Service\Progress\ProgressionSnapshot;
use Fagathe\CorePhp\Http\ResponseTrait;
use Symfony\Component\HttpFoundation\Response;

/**
 * Catalogue par parcours : parcours → modules (TrackModule ordonnés) → chapitres, avec l'accès calculé
 * de chaque chapitre et la progression par module. Un module partagé affiche la même progression dans
 * tous les parcours qui le contiennent.
 */
final readonly class TrackService
{
    use ResponseTrait;

    public function __construct(
        private TrackRepository $trackRepository,
        private TrackModuleRepository $trackModuleRepository,
        private LearningModuleRepository $moduleRepository,
        private UserTrackEnrollmentRepository $enrollmentRepository,
        private ProgressionPolicy $progressionPolicy,
        private TestMode $testMode,
    ) {
    }

    /** Liste des parcours (sélecteur) : progression sur les modules obligatoires, inscription, parcours actif. */
    public function list(User $user): object
    {
        $snapshot = $this->progressionPolicy->snapshot($user, $this->testMode->isActive());
        $enrolled = $this->enrolledPriorities($user);
        $linksByTrack = [];
        foreach ($this->trackModuleRepository->findActiveOrdered() as $link) {
            $linksByTrack[$link->getTrack()->getId()->toRfc4122()][] = $link;
        }

        $tracks = [];
        foreach ($this->trackRepository->findActiveOrdered() as $track) {
            $links = $linksByTrack[$track->getId()->toRfc4122()] ?? [];
            $tracks[] = [
                ...$this->trackView($track, $enrolled, $snapshot),
                'moduleCount' => \count($links),
                'stats' => $this->stats($links, $snapshot),
            ];
        }

        return $this->sendJson([
            'activeTrack' => $this->activeTrackSlug($user, $enrolled),
            'tracks' => $tracks,
        ]);
    }

    /** Parcours détaillé : modules ordonnés et leurs chapitres, prochaine étape. */
    public function show(User $user, string $slug): object
    {
        $track = $this->trackRepository->findActiveBySlug($slug)
            ?? throw new ApiException('Parcours introuvable.', Response::HTTP_NOT_FOUND, 'track_not_found');
        $snapshot = $this->progressionPolicy->snapshot($user, $this->testMode->isActive());
        $links = $this->trackModuleRepository->findActiveOrdered($track);

        $modules = [];
        $next = null;
        foreach ($links as $link) {
            $view = $this->moduleView($link->getModule(), $snapshot, $link);
            $modules[] = $view;
            if (null === $next && !$link->isOptional() && null !== $view['next']) {
                $next = [...$view['next'], 'moduleSlug' => $view['slug'], 'moduleTitle' => $view['title']];
            }
        }

        return $this->sendJson([
            ...$this->trackView($track, $this->enrolledPriorities($user), $snapshot),
            'stats' => $this->stats($links, $snapshot),
            'modules' => $modules,
            'next' => $next,
        ]);
    }

    /** Module seul (accessible depuis n'importe quel parcours qui le contient). */
    public function module(User $user, string $slug): object
    {
        $module = $this->moduleRepository->findOneBy(['slug' => $slug, 'isActive' => true])
            ?? throw new ApiException('Module introuvable.', Response::HTTP_NOT_FOUND, 'module_not_found');
        $snapshot = $this->progressionPolicy->snapshot($user, $this->testMode->isActive());

        return $this->sendJson([
            ...$this->moduleView($module, $snapshot),
            'tracks' => array_map(static fn (Track $t): array => ['slug' => $t->getSlug(), 'title' => $t->getTitle()], $this->trackModuleRepository->findTracksOfModule($module)),
        ]);
    }

    /**
     * @param array<string, int> $enrolled
     *
     * @return array<string, mixed>
     */
    private function trackView(Track $track, array $enrolled, ProgressionSnapshot $snapshot): array
    {
        $state = $snapshot->trackState($track->getSlug());

        return [
            'slug' => $track->getSlug(),
            'title' => $track->getTitle(),
            'description' => $track->getDescription(),
            'level' => $track->getLevel(),
            'icon' => $track->getIcon(),
            'tools' => $track->getTools(),
            'category' => $track->getCategory(),
            'isEnrolled' => isset($enrolled[$track->getSlug()]),
            'priority' => $enrolled[$track->getSlug()] ?? null,
            // Diplôme déjà obtenu (lecture libre), terminé, ou fermé tant que le prérequis n'est pas terminé
            'isAcquired' => $state['acquired'],
            'isCompleted' => $state['completed'],
            'isLocked' => $state['locked'],
            'prerequisite' => null !== $state['prerequisite'] ? [
                'slug' => $state['prerequisite'],
                'title' => $this->trackRepository->findActiveBySlug($state['prerequisite'])?->getTitle() ?? $state['prerequisite'],
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function moduleView(LearningModule $module, ProgressionSnapshot $snapshot, ?TrackModule $link = null): array
    {
        $moduleId = $module->getId()->toRfc4122();
        $courses = $snapshot->coursesOfModule($moduleId);
        $validated = 0;
        $next = null;
        $chapters = [];
        foreach ($courses as $course) {
            $access = $snapshot->accessOf($course);
            $progress = $snapshot->progressOf($course);
            if (CourseAccessEnum::Validated === $access) {
                ++$validated;
            } elseif (null === $next && CourseAccessEnum::Locked !== $access) {
                $next = self::courseRef($course, $access);
            }
            $chapters[] = [
                ...self::courseRef($course, $access),
                'durationMinutes' => $course->getDurationMinutes(),
                'hasOffAppTp' => isset($course->getPractice()['off_app_tp']),
                'cooldownUntil' => $progress?->getCooldownUntil()?->format(\DATE_ATOM),
                'bestScorePercent' => $progress?->getBestScorePercent(),
            ];
        }

        return [
            'slug' => $module->getSlug(),
            'code' => $module->getCode(),
            'title' => $module->getTitle(),
            'description' => $module->getDescription(),
            'domain' => $module->getDomain(),
            'level' => $module->getLevel(),
            'estimatedHours' => $module->getEstimatedHours(),
            'tags' => $module->getTags(),
            'tools' => $module->getTools(),
            'position' => $link?->getPosition() ?? $module->getPosition(),
            'isOptional' => $link?->isOptional() ?? false,
            'isAvailable' => [] !== $courses,
            'isValidated' => $snapshot->isModuleValidated($moduleId),
            // Acquis (diplôme obtenu ou UE dispensée) : lisible en révision, compté comme fait, hors planning
            'isExempt' => $snapshot->isModuleExempt($moduleId),
            'unit' => $module->getUnit(),
            'synthesisCase' => null !== $module->getSynthesisCase()
                ? self::synthesisCaseView($module->getSynthesisCase(), $snapshot->isModuleValidated($moduleId) || $snapshot->isModuleExempt($moduleId))
                : null,
            'validatedCount' => $validated,
            'courseCount' => \count($courses),
            'courses' => $chapters,
            'next' => $snapshot->isModuleExempt($moduleId) ? null : $next,
        ];
    }

    /**
     * Cas de synthèse de fin d'UE : énoncé et annexes, le corrigé n'étant servi qu'avec le module validé
     * ou dispensé (jamais avant d'avoir travaillé le cas).
     *
     * @param array<string, mixed> $case
     *
     * @return array<string, mixed>
     */
    private static function synthesisCaseView(array $case, bool $reveal): array
    {
        $hasCorrection = !empty($case['correction']);
        $view = array_diff_key($case, ['correction' => true]);

        return [...$view, 'hasCorrection' => $hasCorrection, 'correction' => $reveal && $hasCorrection ? $case['correction'] : null];
    }

    /** @return array<string, string> */
    private static function courseRef(Course $course, CourseAccessEnum $access): array
    {
        return ['slug' => $course->getSlug(), 'code' => $course->getCode(), 'title' => $course->getTitle(), 'access' => $access->value];
    }

    /**
     * Progression d'un parcours : chapitres validés sur les modules obligatoires non dispensés (les modules
     * optionnels et dispensés sont comptés à part).
     *
     * @param list<TrackModule> $links
     *
     * @return array<string, int>
     */
    private function stats(array $links, ProgressionSnapshot $snapshot): array
    {
        $stats = ['validatedCourses' => 0, 'totalCourses' => 0, 'validatedModules' => 0, 'mandatoryModules' => 0, 'optionalModules' => 0, 'exemptModules' => 0];
        foreach ($links as $link) {
            if ($link->isOptional()) {
                ++$stats['optionalModules'];
                continue;
            }
            $moduleId = $link->getModule()->getId()->toRfc4122();
            // Module acquis : hors progression (le parcours affiche « acquis » / « dispensé »)
            if ($snapshot->isModuleExempt($moduleId)) {
                ++$stats['exemptModules'];
                continue;
            }
            ++$stats['mandatoryModules'];
            $stats['validatedModules'] += $snapshot->isModuleValidated($moduleId) ? 1 : 0;
            foreach ($snapshot->coursesOfModule($moduleId) as $course) {
                ++$stats['totalCourses'];
                $stats['validatedCourses'] += CourseAccessEnum::Validated === $snapshot->accessOf($course) ? 1 : 0;
            }
        }

        return $stats;
    }

    /** @return array<string, int> slug du parcours => priorité */
    private function enrolledPriorities(User $user): array
    {
        $enrolled = [];
        foreach ($this->enrollmentRepository->findByUserOrdered($user) as $enrollment) {
            $enrolled[$enrollment->getTrack()->getSlug()] = $enrollment->getPriority();
        }

        return $enrolled;
    }

    /** @param array<string, int> $enrolled */
    private function activeTrackSlug(User $user, array $enrolled): ?string
    {
        $active = $user->getActiveTrackSlug();
        if (null !== $active && null !== $this->trackRepository->findActiveBySlug($active)) {
            return $active;
        }

        // Aucun parcours suivi : aucun parcours actif imposé (le tableau de bord invite à en choisir un)
        return array_key_first($enrolled);
    }
}
