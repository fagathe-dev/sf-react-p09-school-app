<?php

declare(strict_types=1);

namespace App\Dto\Profile;

use Symfony\Component\Validator\Constraints as Assert;

/** Disponibilités récurrentes : liste de { weekday: 1..7, period: morning|afternoon|evening|full_day }. */
final readonly class AvailabilityDto
{
    /** @param list<array{weekday: int, period: string}> $slots */
    public function __construct(
        #[Assert\Count(max: 28, maxMessage: 'Trop de plages de disponibilité.')]
        #[Assert\All([
            new Assert\Collection(fields: [
                'weekday' => [new Assert\NotNull(), new Assert\Type('int'), new Assert\Range(min: 1, max: 7, notInRangeMessage: 'Jour invalide (1 = lundi … 7 = dimanche).')],
                'period' => [new Assert\NotNull(), new Assert\Choice(choices: ['morning', 'afternoon', 'evening', 'full_day'], message: 'Plage inconnue.')],
            ]),
        ])]
        public array $slots = [],
    ) {
    }
}
