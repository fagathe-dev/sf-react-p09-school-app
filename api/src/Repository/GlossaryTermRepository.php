<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\GlossaryTerm;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<GlossaryTerm>
 */
class GlossaryTermRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GlossaryTerm::class);
    }
}
