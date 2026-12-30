<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BaremeSet;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<BaremeSet>
 */
class BaremeSetRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BaremeSet::class);
    }

    public function findCurrent(): ?BaremeSet
    {
        return $this->findOneBy(['isCurrent' => true, 'isActive' => true]);
    }
}
