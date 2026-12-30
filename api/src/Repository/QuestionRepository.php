<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Question;
use App\Entity\Quiz;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends AbstractRepository<Question>
 */
class QuestionRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Question::class);
    }

    /** @return list<Question> */
    public function findActiveByQuiz(Quiz $quiz): array
    {
        return $this->findBy(['quiz' => $quiz, 'isActive' => true], ['position' => 'ASC']);
    }

    /**
     * Questions d'une tentative, y compris archivées depuis (la tentative garde ses questions tirées).
     *
     * @param list<string> $ids
     *
     * @return array<string, Question> indexé par identifiant RFC 4122
     */
    public function findByIdsIndexed(array $ids): array
    {
        // Lecture par identifiant (≤ 20 questions, servies par l'identity map) : indépendant du SGBD,
        // contrairement à un IN sur des UUID binaires.
        $indexed = [];
        foreach ($ids as $id) {
            $question = Uuid::isValid($id) ? $this->find(Uuid::fromString($id)) : null;
            if (null !== $question) {
                $indexed[$id] = $question;
            }
        }

        return $indexed;
    }
}
