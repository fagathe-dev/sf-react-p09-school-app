<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AttemptModeEnum;
use App\Enum\AttemptStatusEnum;
use App\Repository\QuizAttemptRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Tentative de quiz. Le barème, le seuil et les questions tirées sont figés au démarrage. */
#[ORM\Entity(repositoryClass: QuizAttemptRepository::class)]
#[ORM\Index(columns: ['user_id', 'quiz_id', 'mode', 'started_at'])]
class QuizAttempt
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Quiz $quiz;

    /** Progression rattachée ; null pour une tentative de recette (mode test administrateur). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?CourseProgress $courseProgress;

    /**
     * Tentative de recette lancée par un administrateur en mode test : jamais comptée (progression, résultats,
     * planning), supprimée à la fin de la tentative ou au lancement de la recette suivante.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $isTest = false;

    #[ORM\Column(length: 20, enumType: AttemptModeEnum::class)]
    private AttemptModeEnum $mode;

    /** Barèmes fiscaux et sociaux figés au démarrage (questions comptables) ; null si aucun jeu importé. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?BaremeSet $baremeSet = null;

    #[ORM\Column(nullable: true)]
    private ?int $cycle = null;

    #[ORM\Column(nullable: true)]
    private ?int $attemptNumber = null;

    #[ORM\Column(length: 20, enumType: AttemptStatusEnum::class)]
    private AttemptStatusEnum $status = AttemptStatusEnum::InProgress;

    /** @var list<string> identifiants (RFC 4122) des questions tirées, dans l'ordre servi */
    #[ORM\Column(type: Types::JSON)]
    private array $questionIds;

    #[ORM\Column(length: 64)]
    private string $contentFingerprint;

    #[ORM\Column]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column]
    private float $scorePoints = 0;

    #[ORM\Column]
    private float $maxPoints = 0;

    #[ORM\Column]
    private float $scorePercent = 0;

    #[ORM\Column]
    private float $passThresholdPercent;

    #[ORM\Column(nullable: true)]
    private ?bool $passed = null;

    /** @var Collection<int, AttemptAnswer> */
    #[ORM\OneToMany(targetEntity: AttemptAnswer::class, mappedBy: 'attempt', cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $answers;

    /**
     * @param list<Question> $questions
     */
    public function __construct(
        User $user,
        Quiz $quiz,
        ?CourseProgress $courseProgress,
        AttemptModeEnum $mode,
        array $questions,
        \DateTimeImmutable $now,
        int $marginSeconds = 300,
        bool $isTest = false,
        ?BaremeSet $baremeSet = null,
    ) {
        $this->id = Uuid::v7();
        $this->baremeSet = $baremeSet;
        $this->user = $user;
        $this->quiz = $quiz;
        $this->courseProgress = $courseProgress;
        $this->isTest = $isTest;
        $this->mode = $mode;
        $this->questionIds = array_map(static fn (Question $q): string => $q->getId()->toRfc4122(), $questions);
        $this->contentFingerprint = hash('sha256', implode('|', array_map(static fn (Question $q): string => $q->getContentHash(), $questions)));
        $this->startedAt = $now;
        $total = array_sum(array_map(static fn (Question $q): int => $q->getTimeoutSeconds() + 3, $questions));
        $this->expiresAt = $now->modify(\sprintf('+%d seconds', $total + $marginSeconds));
        $this->passThresholdPercent = $quiz->getPassThresholdPercent();
        $this->maxPoints = array_sum(array_map(static fn (Question $q): float => $q->getPoints(), $questions));
        $this->answers = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getBaremeSet(): ?BaremeSet
    {
        return $this->baremeSet;
    }

    public function getQuiz(): Quiz
    {
        return $this->quiz;
    }

    public function getCourseProgress(): ?CourseProgress
    {
        return $this->courseProgress;
    }

    public function isTest(): bool
    {
        return $this->isTest;
    }

    public function getMode(): AttemptModeEnum
    {
        return $this->mode;
    }

    public function isValidationMode(): bool
    {
        return AttemptModeEnum::Validation === $this->mode;
    }

    public function setCycleAndNumber(int $cycle, int $attemptNumber): static
    {
        $this->cycle = $cycle;
        $this->attemptNumber = $attemptNumber;

        return $this;
    }

    public function getCycle(): ?int
    {
        return $this->cycle;
    }

    public function getAttemptNumber(): ?int
    {
        return $this->attemptNumber;
    }

    public function getStatus(): AttemptStatusEnum
    {
        return $this->status;
    }

    public function isInProgress(): bool
    {
        return AttemptStatusEnum::InProgress === $this->status;
    }


    /** @return list<string> */
    public function getQuestionIds(): array
    {
        return $this->questionIds;
    }

    public function getQuestionCount(): int
    {
        return \count($this->questionIds);
    }

    public function getContentFingerprint(): string
    {
        return $this->contentFingerprint;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function isExpired(\DateTimeImmutable $now): bool
    {
        return $now > $this->expiresAt;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getScorePoints(): float
    {
        return $this->scorePoints;
    }

    public function getMaxPoints(): float
    {
        return $this->maxPoints;
    }

    public function getScorePercent(): float
    {
        return $this->scorePercent;
    }

    public function getPassThresholdPercent(): float
    {
        return $this->passThresholdPercent;
    }

    public function isPassed(): ?bool
    {
        return $this->passed;
    }

    /** @return Collection<int, AttemptAnswer> */
    public function getAnswers(): Collection
    {
        return $this->answers;
    }

    public function addAnswer(AttemptAnswer $answer): static
    {
        if (!$this->answers->contains($answer)) {
            $this->answers->add($answer);
        }

        return $this;
    }

    public function findAnswerByPosition(int $position): ?AttemptAnswer
    {
        foreach ($this->answers as $answer) {
            if ($answer->getPosition() === $position) {
                return $answer;
            }
        }

        return null;
    }

    public function complete(float $scorePoints, \DateTimeImmutable $at, bool $expired): static
    {
        $this->scorePoints = $scorePoints;
        $this->scorePercent = $this->maxPoints > 0 ? round($scorePoints / $this->maxPoints * 100, 2) : 0.0;
        $this->passed = $this->scorePercent >= $this->passThresholdPercent;
        $this->completedAt = $at;
        $this->status = $expired ? AttemptStatusEnum::Expired : AttemptStatusEnum::Completed;

        return $this;
    }
}
