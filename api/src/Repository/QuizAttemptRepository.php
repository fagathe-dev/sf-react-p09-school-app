<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Quiz;
use App\Entity\QuizAttempt;
use App\Entity\User;
use App\Enum\AttemptStatusEnum;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends AbstractRepository<QuizAttempt>
 */
class QuizAttemptRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, QuizAttempt::class);
    }

    /** Tentative en cours : réelle, ou de recette (mode test administrateur) si `$test`. */
    public function findInProgress(User $user, Quiz $quiz, bool $test = false): ?QuizAttempt
    {
        return $this->findOneBy(
            ['user' => $user, 'quiz' => $quiz, 'status' => AttemptStatusEnum::InProgress, 'isTest' => $test],
            ['startedAt' => 'DESC'],
        );
    }

    /** Supprime les tentatives de recette d'un administrateur (réponses supprimées en cascade). */
    public function purgeTestAttempts(User $user): int
    {
        return (int) $this->createQueryBuilder('a')
            ->delete()
            ->where('a.user = :user')
            ->andWhere('a.isTest = true')
            ->setParameter('user', $user->getId(), UuidType::NAME)
            ->getQuery()
            ->execute();
    }

    /** @return list<QuizAttempt> */
    public function findCompletedByUserAndQuiz(User $user, Quiz $quiz): array
    {
        /** @var list<QuizAttempt> */
        return $this->createQueryBuilder('a')
            ->where('a.user = :user')
            ->andWhere('a.quiz = :quiz')
            ->andWhere('a.status != :inProgress')
            ->andWhere('a.isTest = false')
            ->setParameter('user', $user->getId(), UuidType::NAME)
            ->setParameter('quiz', $quiz->getId(), UuidType::NAME)
            ->setParameter('inProgress', AttemptStatusEnum::InProgress)
            ->orderBy('a.startedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Tentatives terminées d'un apprenant, les plus récentes d'abord.
     *
     * @return list<QuizAttempt>
     */
    public function findCompletedByUser(User $user, int $limit = 200): array
    {
        /** @var list<QuizAttempt> */
        return $this->createQueryBuilder('a')
            ->addSelect('z', 'c')
            ->join('a.quiz', 'z')
            ->join('z.course', 'c')
            ->where('a.user = :user')
            ->andWhere('a.status != :inProgress')
            ->andWhere('a.isTest = false')
            ->setParameter('user', $user->getId(), UuidType::NAME)
            ->setParameter('inProgress', AttemptStatusEnum::InProgress)
            ->orderBy('a.completedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /** @return list<QuizAttempt> */
    public function findExpiredInProgress(\DateTimeImmutable $now): array
    {
        /** @var list<QuizAttempt> */
        return $this->createQueryBuilder('a')
            ->where('a.status = :inProgress')
            ->andWhere('a.expiresAt < :now')
            ->setParameter('inProgress', AttemptStatusEnum::InProgress)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();
    }
}
