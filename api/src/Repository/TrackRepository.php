<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Track;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AbstractRepository<Track>
 */
class TrackRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Track::class);
    }

    /** @return list<Track> */
    public function findActiveOrdered(): array
    {
        return $this->findBy(['isActive' => true], ['position' => 'ASC']);
    }

    public function findActiveBySlug(string $slug): ?Track
    {
        return $this->findOneBy(['slug' => $slug, 'isActive' => true]);
    }
}
