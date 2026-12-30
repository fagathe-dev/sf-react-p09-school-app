<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\QuizRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Quiz de validation d'un cours (un par cours). */
#[ORM\Entity(repositoryClass: QuizRepository::class)]
class Quiz extends AbstractContentEntity
{
    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'RESTRICT')]
    private Course $course;

    #[ORM\Column(type: Types::TEXT)]
    private string $title = '';

    /** Nombre de questions tirées par tentative (10 à 20). */
    #[ORM\Column]
    private int $questionCount = 10;

    #[ORM\Column]
    private float $passThresholdPercent = 75;

    #[ORM\Column]
    private int $maxAttempts = 3;

    #[ORM\Column]
    private int $lockoutHours = 24;

    public function applyContent(array $fields): void
    {
        $this->course = $fields['@relations']['course'];
        $this->title = self::str($fields, 'title');
        $this->questionCount = (int) ($fields['question_count'] ?? 10);
        $this->passThresholdPercent = max(75.0, (float) ($fields['pass_threshold_percent'] ?? 75));
        $this->maxAttempts = (int) ($fields['max_attempts'] ?? 3);
        $this->lockoutHours = (int) ($fields['lockout_hours'] ?? 24);
    }

    public function getCourse(): Course
    {
        return $this->course;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getQuestionCount(): int
    {
        return $this->questionCount;
    }

    public function getPassThresholdPercent(): float
    {
        return $this->passThresholdPercent;
    }

    public function getMaxAttempts(): int
    {
        return $this->maxAttempts;
    }

    public function getLockoutHours(): int
    {
        return $this->lockoutHours;
    }
}
