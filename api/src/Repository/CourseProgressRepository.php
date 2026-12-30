<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Course;
use App\Entity\CourseProgress;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<CourseProgress>
 */
class CourseProgressRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CourseProgress::class);
    }

    /** @return array<string, CourseProgress> indexé par identifiant de cours (RFC 4122) */
    public function findByUserIndexedByCourse(User $user): array
    {
        $indexed = [];
        foreach ($this->findBy(['user' => $user]) as $progress) {
            $indexed[$progress->getCourse()->getId()->toRfc4122()] = $progress;
        }

        return $indexed;
    }

    public function findOneByUserAndCourse(User $user, Course $course): ?CourseProgress
    {
        return $this->findOneBy(['user' => $user, 'course' => $course]);
    }

    /** Verrou pessimiste : une seule tentative démarre à la fois pour un cours et un apprenant. */
    public function lock(CourseProgress $progress): void
    {
        $this->getEntityManager()->lock($progress, LockMode::PESSIMISTIC_WRITE);
    }
}
