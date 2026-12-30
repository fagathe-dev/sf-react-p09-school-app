<?php

declare(strict_types=1);

namespace App\Service\Progress;

use App\Entity\Course;
use App\Entity\CourseProgress;
use App\Enum\CourseAccessEnum;

/** Photographie de la progression d'un apprenant : accès calculé de chaque cours actif. */
final readonly class ProgressionSnapshot
{
    /**
     * @param list<Course>                    $courses         cours actifs, dans l'ordre de verrouillage
     * @param array<string, CourseProgress>   $progress        par identifiant de cours
     * @param array<string, CourseAccessEnum> $access          par identifiant de cours
     * @param array<string, bool>             $moduleValidated par identifiant de module
     * @param array<string, true>             $exemptModules   modules dispensés (parcours acquis ou UE dispensée)
     * @param array<string, array{acquired: bool, completed: bool, prerequisite: ?string, locked: bool}> $trackStates par slug de parcours
     */
    public function __construct(
        public array $courses,
        public array $progress,
        public array $access,
        public array $moduleValidated,
        public array $exemptModules = [],
        public array $trackStates = [],
    ) {
    }

    /** @param array<string, array{acquired: bool, completed: bool, prerequisite: ?string, locked: bool}> $trackStates */
    public function withTrackStates(array $trackStates): self
    {
        return new self($this->courses, $this->progress, $this->access, $this->moduleValidated, $this->exemptModules, $trackStates);
    }

    public function accessOf(Course $course): CourseAccessEnum
    {
        return $this->access[$course->getId()->toRfc4122()] ?? CourseAccessEnum::Locked;
    }

    public function progressOf(Course $course): ?CourseProgress
    {
        return $this->progress[$course->getId()->toRfc4122()] ?? null;
    }

    public function isModuleValidated(string $moduleId): bool
    {
        return $this->moduleValidated[$moduleId] ?? false;
    }

    /** Module dispensé : lisible en révision, compté comme fait, absent du planning. */
    public function isModuleExempt(string $moduleId): bool
    {
        return isset($this->exemptModules[$moduleId]);
    }

    /** @return array{acquired: bool, completed: bool, prerequisite: ?string, locked: bool} */
    public function trackState(string $slug): array
    {
        return $this->trackStates[$slug] ?? ['acquired' => false, 'completed' => false, 'prerequisite' => null, 'locked' => false];
    }

    /** @return list<Course> */
    public function coursesOfModule(string $moduleId): array
    {
        return array_values(array_filter(
            $this->courses,
            static fn (Course $c): bool => $c->getLearningModule()->getId()->toRfc4122() === $moduleId,
        ));
    }
}
