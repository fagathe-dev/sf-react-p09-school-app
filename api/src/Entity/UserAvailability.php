<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AvailabilityPeriodEnum;
use App\Repository\UserAvailabilityRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Plage de disponibilité récurrente (jour ISO 1 = lundi … 7 = dimanche). */
#[ORM\Entity(repositoryClass: UserAvailabilityRepository::class)]
#[ORM\UniqueConstraint(columns: ['user_id', 'weekday', 'period'])]
class UserAvailability
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column]
    private int $weekday;

    #[ORM\Column(length: 20, enumType: AvailabilityPeriodEnum::class)]
    private AvailabilityPeriodEnum $period;

    public function __construct(User $user, int $weekday, AvailabilityPeriodEnum $period)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->weekday = $weekday;
        $this->period = $period;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getWeekday(): int
    {
        return $this->weekday;
    }

    public function getPeriod(): AvailabilityPeriodEnum
    {
        return $this->period;
    }
}
