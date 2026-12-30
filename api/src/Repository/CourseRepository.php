<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Course;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<Course>
 */
class CourseRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Course::class);
    }

    /**
     * Tous les cours actifs avec leur module, dans l'ordre de verrouillage : module → cours.
     * Un module est partagé entre parcours : sa progression est unique, quel que soit le parcours affiché.
     *
     * @return list<Course>
     */
    public function findActiveOrderedWithParents(): array
    {
        /** @var list<Course> */
        return $this->createQueryBuilder('c')
            ->addSelect('m')
            ->join('c.learningModule', 'm')
            ->where('c.isActive = true')
            ->andWhere('m.isActive = true')
            ->orderBy('m.position', 'ASC')
            ->addOrderBy('m.slug', 'ASC')
            ->addOrderBy('c.position', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findActiveBySlug(string $slug): ?Course
    {
        /** @var Course|null */
        return $this->createQueryBuilder('c')
            ->addSelect('m')
            ->join('c.learningModule', 'm')
            ->where('c.slug = :slug')
            ->andWhere('c.isActive = true')
            ->setParameter('slug', $slug)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
