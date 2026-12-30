<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BaremeTable;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<BaremeTable>
 */
class BaremeTableRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BaremeTable::class);
    }
}
