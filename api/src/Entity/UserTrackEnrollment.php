<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserTrackEnrollmentRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Parcours suivi par l'apprenant (un ou plusieurs ; le planning répartit les sessions entre eux par priorité). */
#[ORM\Entity(repositoryClass: UserTrackEnrollmentRepository::class)]
#[ORM\UniqueConstraint(columns: ['user_id', 'track_id'])]
class UserTrackEnrollment
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Track $track;

    #[ORM\Column]
    private int $priority;

    #[ORM\Column]
    private \DateTimeImmutable $enrolledAt;

    public function __construct(User $user, Track $track, int $priority)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->track = $track;
        $this->priority = $priority;
        $this->enrolledAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getTrack(): Track
    {
        return $this->track;
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function setPriority(int $priority): static
    {
        $this->priority = $priority;

        return $this;
    }

    public function getEnrolledAt(): \DateTimeImmutable
    {
        return $this->enrolledAt;
    }
}
