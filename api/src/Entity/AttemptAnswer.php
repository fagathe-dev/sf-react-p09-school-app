<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AttemptAnswerRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Réponse à une question d'une tentative. servedAt / deadlineAt sont posés par le serveur quand il sert la
 * question : c'est l'horloge du serveur qui fait foi (RG-QUIZ-03).
 */
#[ORM\Entity(repositoryClass: AttemptAnswerRepository::class)]
#[ORM\UniqueConstraint(columns: ['attempt_id', 'question_id'])]
class AttemptAnswer
{
    /** Tolérance réseau ajoutée au chronomètre de la question. */
    public const int NETWORK_GRACE_SECONDS = 3;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'answers')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private QuizAttempt $attempt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Question $question;

    #[ORM\Column]
    private int $position;

    #[ORM\Column]
    private \DateTimeImmutable $servedAt;

    #[ORM\Column]
    private \DateTimeImmutable $deadlineAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $answeredAt = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $response = null;

    #[ORM\Column]
    private bool $isTimeout = false;

    #[ORM\Column]
    private bool $isCorrect = false;

    #[ORM\Column]
    private float $pointsAwarded = 0;

    /** @var list<array<string, mixed>> */
    #[ORM\Column(type: Types::JSON)]
    private array $diagnostics = [];

    /** Part de la réponse juste, entre 0 et 1. */
    #[ORM\Column(nullable: true)]
    private ?float $scoreRatio = null;

    /**
     * Détail non révélateur de la correction : statut de chaque ligne / cellule, équilibre, lignes manquantes.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $resultDetails = null;

    public function __construct(QuizAttempt $attempt, Question $question, int $position, \DateTimeImmutable $servedAt)
    {
        $this->id = Uuid::v7();
        $this->attempt = $attempt;
        $this->question = $question;
        $this->position = $position;
        $this->servedAt = $servedAt;
        $this->deadlineAt = $servedAt->modify(\sprintf('+%d seconds', $question->getTimeoutSeconds() + self::NETWORK_GRACE_SECONDS));
        $attempt->addAnswer($this);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getAttempt(): QuizAttempt
    {
        return $this->attempt;
    }

    public function getQuestion(): Question
    {
        return $this->question;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getServedAt(): \DateTimeImmutable
    {
        return $this->servedAt;
    }

    public function getDeadlineAt(): \DateTimeImmutable
    {
        return $this->deadlineAt;
    }

    public function isPastDeadline(\DateTimeImmutable $now): bool
    {
        return $now > $this->deadlineAt;
    }

    public function isAnswered(): bool
    {
        return null !== $this->answeredAt;
    }

    public function getAnsweredAt(): ?\DateTimeImmutable
    {
        return $this->answeredAt;
    }

    /** @return array<string, mixed>|null */
    public function getResponse(): ?array
    {
        return $this->response;
    }

    public function isTimeout(): bool
    {
        return $this->isTimeout;
    }

    public function isCorrect(): bool
    {
        return $this->isCorrect;
    }

    public function getPointsAwarded(): float
    {
        return $this->pointsAwarded;
    }

    /** @return list<array<string, mixed>> */
    public function getDiagnostics(): array
    {
        return $this->diagnostics;
    }

    public function getScoreRatio(): ?float
    {
        return $this->scoreRatio;
    }

    /** @return array<string, mixed>|null */
    public function getResultDetails(): ?array
    {
        return $this->resultDetails;
    }

    /**
     * Le score du quiz reste binaire par question (seuil de 75 %) ; la part juste est conservée pour le retour pédagogique.
     *
     * @param array<string, mixed>|null      $response
     * @param list<array<string, mixed>>     $diagnostics
     * @param array<string, mixed>|null      $details
     */
    public function record(?array $response, bool $isCorrect, array $diagnostics, \DateTimeImmutable $at, ?float $scoreRatio = null, ?array $details = null): static
    {
        $this->response = $response;
        $this->isCorrect = $isCorrect;
        $this->pointsAwarded = $isCorrect ? $this->question->getPoints() : 0.0;
        $this->diagnostics = $diagnostics;
        $this->answeredAt = $at;
        $this->scoreRatio = $scoreRatio ?? ($isCorrect ? 1.0 : 0.0);
        $this->resultDetails = $details;

        return $this;
    }

    /**
     * @param array<string, mixed>|null $response
     */
    public function recordTimeout(?array $response, \DateTimeImmutable $at): static
    {
        $this->response = $response;
        $this->isTimeout = true;
        $this->isCorrect = false;
        $this->pointsAwarded = 0;
        $this->diagnostics = [['code' => 'TIMEOUT', 'message' => 'Temps écoulé : la question est comptée fausse.']];
        $this->scoreRatio = 0.0;
        $this->answeredAt = $at;

        return $this;
    }
}
