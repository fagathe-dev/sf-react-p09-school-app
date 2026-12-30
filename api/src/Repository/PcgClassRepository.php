<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PcgClass;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<PcgClass>
 */
class PcgClassRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PcgClass::class);
    }
}
