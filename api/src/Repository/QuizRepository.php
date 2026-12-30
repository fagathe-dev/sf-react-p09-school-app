<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Course;
use App\Entity\Question;
use App\Entity\Quiz;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends AbstractRepository<Quiz>
 */
class QuizRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Quiz::class);
    }

    public function findActiveBySlug(string $slug): ?Quiz
    {
        return $this->findOneBy(['slug' => $slug, 'isActive' => true]);
    }

    public function findActiveByCourse(Course $course): ?Quiz
    {
        return $this->findOneBy(['course' => $course, 'isActive' => true]);
    }

    /**
     * Somme des chronos des questions actives, par cours (estimation de la durée d'un quiz pour le planning).
     *
     * @return list<array{courseId: string, seconds: int}>
     */
    public function findTimeoutTotals(): array
    {
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(z.course) AS courseId', 'SUM(q.timeoutSeconds) AS seconds')
            ->from(Question::class, 'q')
            ->join('q.quiz', 'z')
            ->where('q.isActive = true')
            ->groupBy('z.course')
            ->getQuery()
            ->getArrayResult();

        return array_map(static function (array $row): array {
            $id = (string) $row['courseId'];

            return [
                'courseId' => 16 === \strlen($id) ? Uuid::fromBinary($id)->toRfc4122() : Uuid::fromString($id)->toRfc4122(),
                'seconds' => (int) $row['seconds'],
            ];
        }, $rows);
    }
}
