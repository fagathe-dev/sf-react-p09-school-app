<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ContentImportRun;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<ContentImportRun>
 */
class ContentImportRunRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ContentImportRun::class);
    }
}
