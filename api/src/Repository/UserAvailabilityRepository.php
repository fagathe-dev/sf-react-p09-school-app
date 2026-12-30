<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\UserAvailability;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<UserAvailability>
 */
class UserAvailabilityRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserAvailability::class);
    }
}
