<?php

declare(strict_types=1);

namespace App\Service\Progress;

use App\Entity\Course;
use App\Entity\CourseProgress;
use App\Entity\Track;
use App\Entity\TrackModule;
use App\Entity\User;
use App\Enum\CourseAccessEnum;
use App\Enum\CourseProgressStatusEnum;
use App\Repository\CourseProgressRepository;
use App\Repository\CourseRepository;
use App\Repository\TrackModuleRepository;
use App\Repository\TrackRepository;

/**
 * Règles de verrouillage (calculées, jamais stockées) :
 * - RG-PROG-02 : dans un module à déblocage séquentiel, un chapitre est verrouillé tant qu'un chapitre actif
 *   antérieur n'est pas validé ; les modules d'un parcours sont accessibles en parallèle ;
 * - RG-PROG-03 : un chapitre validé reste accessible à vie ;
 * - RG-PROG-05 : un module partagé entre plusieurs parcours n'a qu'une seule progression : le valider dans
 *   le parcours Data Analyst le valide aussi dans le parcours Data Engineer ;
 * - RG-PROG-06 (acquis) : un module d'un parcours acquis (diplôme déjà obtenu) ou d'une UE dispensée est
 *   « dispensé » : tous ses chapitres sont lisibles en révision, et il compte comme fait pour le prérequis ;
 * - RG-PROG-07 (prérequis) : un parcours dont le prérequis n'est pas terminé (tous ses modules obligatoires
 *   validés ou dispensés) est verrouillé, ainsi que ses modules (DCG après le BTS CG, DSCG après le DCG).
 */
final readonly class ProgressionPolicy
{
    public function __construct(
        private CourseRepository $courseRepository,
        private CourseProgressRepository $progressRepository,
        private TrackModuleRepository $trackModuleRepository,
        private TrackRepository $trackRepository,
    ) {
    }

    /**
     * @param bool $unlockAll mode test administrateur : aucun cours verrouillé (affichage et recette seulement,
     *                        jamais pour le planning ni pour enregistrer une progression)
     */
    public function snapshot(User $user, bool $unlockAll = false): ProgressionSnapshot
    {
        $courses = $this->courseRepository->findActiveOrderedWithParents();
        $progress = $this->progressRepository->findByUserIndexedByCourse($user);

        return self::withTracks(
            $courses,
            $progress,
            $this->trackRepository->findActiveOrdered(),
            $this->trackModuleRepository->findActiveOrdered(),
            $user->getAcquiredTrackSlugs(),
            $user->getExemptedUnitSlugs(),
            $unlockAll,
        );
    }

    /**
     * Calcul complet (dispenses, prérequis de parcours), pur et testable sans base de données.
     *
     * @param list<Course>                  $courses
     * @param array<string, CourseProgress> $progress
     * @param list<Track>                   $tracks
     * @param list<TrackModule>             $links
     * @param list<string>                  $acquiredTracks slugs des parcours acquis
     * @param list<string>                  $exemptedUnits  slugs des UE dispensées
     */
    public static function withTracks(array $courses, array $progress, array $tracks, array $links, array $acquiredTracks, array $exemptedUnits, bool $unlockAll = false): ProgressionSnapshot
    {
        $acquired = array_flip($acquiredTracks);
        $exemptUnits = array_flip($exemptedUnits);
        $linksByTrack = [];
        $tracksOfModule = [];
        $exempt = [];
        foreach ($links as $link) {
            $trackSlug = $link->getTrack()->getSlug();
            $module = $link->getModule();
            $moduleId = $module->getId()->toRfc4122();
            $linksByTrack[$trackSlug][] = $link;
            $tracksOfModule[$moduleId][] = $trackSlug;
            $unitSlug = (string) ($module->getUnit()['slug'] ?? '');
            if (isset($acquired[$trackSlug]) || ('' !== $unitSlug && isset($exemptUnits[$unitSlug]))) {
                $exempt[$moduleId] = true;
            }
        }

        $base = self::compute($courses, $progress, $unlockAll, $exempt);

        // État de chaque parcours : acquis, terminé, verrouillé par son prérequis
        $bySlug = [];
        foreach ($tracks as $track) {
            $bySlug[$track->getSlug()] = $track;
        }
        $completed = static function (string $slug) use ($acquired, $linksByTrack, $base, $exempt): bool {
            if (isset($acquired[$slug])) {
                return true;
            }
            $mandatory = array_filter($linksByTrack[$slug] ?? [], static fn (TrackModule $l): bool => !$l->isOptional());

            return [] !== $mandatory && array_all($mandatory, static function (TrackModule $l) use ($base, $exempt): bool {
                $moduleId = $l->getModule()->getId()->toRfc4122();

                return isset($exempt[$moduleId]) || $base->isModuleValidated($moduleId);
            });
        };
        $states = [];
        foreach ($bySlug as $slug => $track) {
            $prerequisite = $track->getPrerequisite();
            $hasPrerequisite = null !== $prerequisite && isset($bySlug[$prerequisite]);
            $states[$slug] = [
                'acquired' => isset($acquired[$slug]),
                'completed' => $completed($slug),
                'prerequisite' => $hasPrerequisite ? $prerequisite : null,
                'locked' => $hasPrerequisite && !isset($acquired[$slug]) && !$completed($prerequisite),
            ];
        }

        // Module verrouillé : tous les parcours qui le contiennent sont verrouillés
        $locked = [];
        foreach ($tracksOfModule as $moduleId => $slugs) {
            if (array_all($slugs, static fn (string $s): bool => $states[$s]['locked'] ?? false)) {
                $locked[$moduleId] = true;
            }
        }
        if ([] === $locked || $unlockAll) {
            return $base->withTrackStates($states);
        }

        return self::compute($courses, $progress, false, $exempt, $locked)->withTrackStates($states);
    }

    /**
     * Accès des chapitres, sans les parcours. Calcul pur, testable sans base de données.
     *
     * @param list<Course>                  $courses       cours actifs dans l'ordre module → cours
     * @param array<string, CourseProgress> $progress      par identifiant de cours
     * @param array<string, true>           $exemptModules modules dispensés (lecture libre, aucun verrou séquentiel)
     * @param array<string, true>           $lockedModules modules d'un parcours verrouillé par son prérequis
     */
    public static function compute(array $courses, array $progress, bool $unlockAll = false, array $exemptModules = [], array $lockedModules = []): ProgressionSnapshot
    {
        $byModule = [];
        foreach ($courses as $course) {
            $byModule[$course->getLearningModule()->getId()->toRfc4122()][] = $course;
        }

        $moduleValidated = [];
        foreach ($byModule as $moduleId => $moduleCourses) {
            $moduleValidated[$moduleId] = [] !== $moduleCourses && array_all(
                $moduleCourses,
                static fn (Course $c): bool => ($progress[$c->getId()->toRfc4122()] ?? null)?->isValidated() ?? false,
            );
        }

        $access = [];
        foreach ($byModule as $moduleId => $moduleCourses) {
            $blocked = !$unlockAll && isset($lockedModules[$moduleId]);
            foreach ($moduleCourses as $course) {
                $courseId = $course->getId()->toRfc4122();
                $courseProgress = $progress[$courseId] ?? null;

                if ($courseProgress?->isValidated()) {
                    $access[$courseId] = CourseAccessEnum::Validated;
                    continue;
                }
                if (!$unlockAll && $blocked) {
                    $access[$courseId] = CourseAccessEnum::Locked;
                    continue;
                }
                $access[$courseId] = match ($courseProgress?->getStatus()) {
                    CourseProgressStatusEnum::Cooldown => CourseAccessEnum::Cooldown,
                    CourseProgressStatusEnum::DeepReviewRequired => CourseAccessEnum::DeepReviewRequired,
                    CourseProgressStatusEnum::InProgress => CourseAccessEnum::InProgress,
                    default => CourseAccessEnum::Available,
                };
                // Un module avec sequential_lock = false, ou dispensé, reste en accès libre sur tous ses chapitres
                $blocked = !isset($exemptModules[$moduleId]) && $course->getLearningModule()->hasSequentialLock();
            }
        }

        return new ProgressionSnapshot($courses, $progress, $access, $moduleValidated, $exemptModules);
    }
}
