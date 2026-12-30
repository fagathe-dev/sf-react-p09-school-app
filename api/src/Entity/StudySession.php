<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StudySessionKindEnum;
use App\Enum\StudySessionStatusEnum;
use App\Repository\StudySessionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Session du planning, toujours incluse dans une plage de disponibilité (RG-PLAN-01).
 * Les sessions futures « planned » sont dérivées : chaque recalcul les remplace.
 */
#[ORM\Entity(repositoryClass: StudySessionRepository::class)]
#[ORM\Index(columns: ['user_id', 'starts_at'])]
class StudySession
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

    #[ORM\Column(length: 20, enumType: StudySessionKindEnum::class)]
    private StudySessionKindEnum $kind;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $reason;

    #[ORM\Column(length: 20, enumType: StudySessionStatusEnum::class)]
    private StudySessionStatusEnum $status = StudySessionStatusEnum::Planned;

    #[ORM\Column]
    private \DateTimeImmutable $startsAt;

    #[ORM\Column]
    private \DateTimeImmutable $endsAt;

    #[ORM\Column]
    private int $generation;

    public function __construct(
        User $user,
        Course $course,
        StudySessionKindEnum $kind,
        \DateTimeImmutable $startsAt,
        \DateTimeImmutable $endsAt,
        int $generation,
        ?string $reason = null,
    ) {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->course = $course;
        $this->kind = $kind;
        $this->startsAt = $startsAt;
        $this->endsAt = $endsAt;
        $this->generation = $generation;
        $this->reason = $reason;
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

    public function getKind(): StudySessionKindEnum
    {
        return $this->kind;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getStatus(): StudySessionStatusEnum
    {
        return $this->status;
    }

    public function setStatus(StudySessionStatusEnum $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getStartsAt(): \DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): \DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function getGeneration(): int
    {
        return $this->generation;
    }
}
