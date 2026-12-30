<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MementoBoard;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<MementoBoard>
 */
class MementoBoardRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MementoBoard::class);
    }
}
