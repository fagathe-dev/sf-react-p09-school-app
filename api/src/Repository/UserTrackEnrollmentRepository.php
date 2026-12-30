<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserTrackEnrollment;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends AbstractRepository<UserTrackEnrollment>
 */
class UserTrackEnrollmentRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserTrackEnrollment::class);
    }

    /** @return list<UserTrackEnrollment> parcours actifs suivis, par priorité */
    public function findByUserOrdered(User $user): array
    {
        /** @var list<UserTrackEnrollment> */
        return $this->createQueryBuilder('e')
            ->addSelect('t')
            ->join('e.track', 't')
            ->where('e.user = :user')
            ->andWhere('t.isActive = true')
            ->setParameter('user', $user->getId(), UuidType::NAME)
            ->orderBy('e.priority', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
