<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\LearningModule;
use App\Entity\Track;
use App\Entity\TrackModule;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends AbstractRepository<TrackModule>
 */
class TrackModuleRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TrackModule::class);
    }

    /**
     * Liaisons actives (parcours et module actifs) dans l'ordre parcours → position.
     *
     * @return list<TrackModule>
     */
    public function findActiveOrdered(?Track $track = null): array
    {
        $qb = $this->createQueryBuilder('tm')
            ->addSelect('t', 'm')
            ->join('tm.track', 't')
            ->join('tm.module', 'm')
            ->where('tm.isActive = true')
            ->andWhere('t.isActive = true')
            ->andWhere('m.isActive = true')
            ->orderBy('t.position', 'ASC')
            ->addOrderBy('tm.position', 'ASC')
            // départage stable de deux modules au même rang (numérotations « Module 3 » et « BA3 » par exemple)
            ->addOrderBy('m.position', 'ASC')
            ->addOrderBy('m.slug', 'ASC');
        if (null !== $track) {
            $qb->andWhere('tm.track = :track')->setParameter('track', $track->getId(), UuidType::NAME);
        }

        /** @var list<TrackModule> */
        return $qb->getQuery()->getResult();
    }

    /** @return list<Track> parcours actifs contenant ce module */
    public function findTracksOfModule(LearningModule $module): array
    {
        $links = $this->createQueryBuilder('tm')
            ->addSelect('t')
            ->join('tm.track', 't')
            ->where('tm.module = :module')
            ->andWhere('tm.isActive = true')
            ->andWhere('t.isActive = true')
            ->setParameter('module', $module->getId(), UuidType::NAME)
            ->orderBy('t.position', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(static fn (TrackModule $link): Track => $link->getTrack(), $links);
    }
}
