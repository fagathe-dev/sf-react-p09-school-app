<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CourseProgressStatusEnum;
use App\Repository\CourseProgressRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Progression d'un apprenant sur un cours (faits uniquement ; le verrouillage est calculé).
 *
 * RG-PROG-01 : seul markValidated() pose validatedAt (appelé par QuizEngine après une réussite).
 * RG-PROG-03 : validatedAt n'est jamais remis à null.
 */
#[ORM\Entity(repositoryClass: CourseProgressRepository::class)]
#[ORM\UniqueConstraint(columns: ['user_id', 'course_id'])]
class CourseProgress
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Course $course;

    #[ORM\Column(length: 30, enumType: CourseProgressStatusEnum::class)]
    private CourseProgressStatusEnum $status = CourseProgressStatusEnum::InProgress;

    #[ORM\Column]
    private int $cycle = 1;

    #[ORM\Column]
    private int $attemptsInCycle = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cooldownUntil = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $validatedAt = null;

    #[ORM\Column(type: UuidType::NAME, nullable: true)]
    private ?Uuid $validatedAttemptId = null;

    #[ORM\Column(nullable: true)]
    private ?float $bestScorePercent = null;

    #[ORM\Column]
    private \DateTimeImmutable $firstOpenedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $courseReadAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $synthesisReviewedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reviewRequiredSince = null;

    public function __construct(User $user, Course $course, \DateTimeImmutable $now)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->course = $course;
        $this->firstOpenedAt = $now;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getCourse(): Course
    {
        return $this->course;
    }

    public function getStatus(): CourseProgressStatusEnum
    {
        return $this->status;
    }

    public function isValidated(): bool
    {
        return null !== $this->validatedAt;
    }

    public function getCycle(): int
    {
        return $this->cycle;
    }

    public function getAttemptsInCycle(): int
    {
        return $this->attemptsInCycle;
    }

    public function getCooldownUntil(): ?\DateTimeImmutable
    {
        return $this->cooldownUntil;
    }

    public function isCooldownActive(\DateTimeImmutable $now): bool
    {
        return null !== $this->cooldownUntil && $this->cooldownUntil > $now;
    }

    public function getValidatedAt(): ?\DateTimeImmutable
    {
        return $this->validatedAt;
    }

    public function getValidatedAttemptId(): ?Uuid
    {
        return $this->validatedAttemptId;
    }

    public function getBestScorePercent(): ?float
    {
        return $this->bestScorePercent;
    }

    public function getFirstOpenedAt(): \DateTimeImmutable
    {
        return $this->firstOpenedAt;
    }

    public function getCourseReadAt(): ?\DateTimeImmutable
    {
        return $this->courseReadAt;
    }

    public function getSynthesisReviewedAt(): ?\DateTimeImmutable
    {
        return $this->synthesisReviewedAt;
    }

    public function getReviewRequiredSince(): ?\DateTimeImmutable
    {
        return $this->reviewRequiredSince;
    }

    public function markCourseRead(\DateTimeImmutable $at): static
    {
        $this->courseReadAt = $at;

        return $this;
    }

    public function markSynthesisReviewed(\DateTimeImmutable $at): static
    {
        $this->synthesisReviewedAt = $at;

        return $this;
    }

    /** Révision approfondie terminée : cours ET fiche relus après le 3e échec. */
    public function isDeepReviewDone(): bool
    {
        $since = $this->reviewRequiredSince;

        return null !== $since
            && null !== $this->courseReadAt && $this->courseReadAt >= $since
            && null !== $this->synthesisReviewedAt && $this->synthesisReviewedAt >= $since;
    }

    /** Une tentative de validation commencée compte, même abandonnée (RG-QUIZ-04). */
    public function registerAttemptStart(): int
    {
        ++$this->attemptsInCycle;
        if (CourseProgressStatusEnum::Validated !== $this->status) {
            $this->status = CourseProgressStatusEnum::InProgress;
        }

        return $this->attemptsInCycle;
    }

    public function recordScore(float $scorePercent): static
    {
        if (null === $this->bestScorePercent || $scorePercent > $this->bestScorePercent) {
            $this->bestScorePercent = $scorePercent;
        }

        return $this;
    }

    public function markValidated(Uuid $attemptId, \DateTimeImmutable $at): static
    {
        if (null === $this->validatedAt) {
            $this->validatedAt = $at;
            $this->validatedAttemptId = $attemptId;
        }
        $this->status = CourseProgressStatusEnum::Validated;
        $this->cooldownUntil = null;

        return $this;
    }

    public function markFailed(int $maxAttempts, \DateTimeImmutable $cooldownUntil, \DateTimeImmutable $now): static
    {
        if ($this->isValidated()) {
            return $this;
        }
        $this->cooldownUntil = $cooldownUntil;
        if ($this->attemptsInCycle >= $maxAttempts) {
            $this->status = CourseProgressStatusEnum::DeepReviewRequired;
            $this->reviewRequiredSince = $now;
        } else {
            $this->status = CourseProgressStatusEnum::Cooldown;
        }

        return $this;
    }

    /** Nouveau cycle de 3 essais, après révision approfondie et fin du verrou. */
    public function startNewCycle(): static
    {
        ++$this->cycle;
        $this->attemptsInCycle = 0;
        $this->status = CourseProgressStatusEnum::InProgress;
        $this->reviewRequiredSince = null;

        return $this;
    }
}
