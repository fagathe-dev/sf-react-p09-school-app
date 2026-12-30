<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StudySession;
use App\Entity\User;
use App\Enum\StudySessionStatusEnum;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends AbstractRepository<StudySession>
 */
class StudySessionRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StudySession::class);
    }

    /** @return list<StudySession> */
    public function findBetween(User $user, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        /** @var list<StudySession> */
        return $this->createQueryBuilder('s')
            ->addSelect('c')
            ->join('s.course', 'c')
            ->where('s.user = :user')
            ->andWhere('s.startsAt < :to')
            ->andWhere('s.endsAt > :from')
            ->setParameter('user', $user->getId(), UuidType::NAME)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('s.startsAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** Sessions planifiées qui n'ont pas encore commencé : données dérivées, remplacées à chaque recalcul. */
    public function deleteFuturePlanned(User $user, \DateTimeImmutable $now): void
    {
        $this->createQueryBuilder('s')
            ->delete()
            ->where('s.user = :user')
            ->andWhere('s.status = :planned')
            ->andWhere('s.startsAt >= :now')
            ->setParameter('user', $user->getId(), UuidType::NAME)
            ->setParameter('planned', StudySessionStatusEnum::Planned)
            ->setParameter('now', $now)
            ->getQuery()
            ->execute();
    }

    /** Sessions passées jamais réalisées : marquées « manquées » (conservées pour l'historique). */
    public function markPastPlannedAsMissed(User $user, \DateTimeImmutable $now): void
    {
        $this->createQueryBuilder('s')
            ->update()
            ->set('s.status', ':missed')
            ->where('s.user = :user')
            ->andWhere('s.status = :planned')
            ->andWhere('s.endsAt < :now')
            ->setParameter('user', $user->getId(), UuidType::NAME)
            ->setParameter('missed', StudySessionStatusEnum::Missed)
            ->setParameter('planned', StudySessionStatusEnum::Planned)
            ->setParameter('now', $now)
            ->getQuery()
            ->execute();
    }

    public function findMaxGeneration(User $user): int
    {
        $max = $this->createQueryBuilder('s')
            ->select('MAX(s.generation)')
            ->where('s.user = :user')
            ->setParameter('user', $user->getId(), UuidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $max;
    }
}
