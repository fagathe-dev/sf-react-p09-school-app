<?php

declare(strict_types=1);

namespace App\Dto\Profile;

use Symfony\Component\Validator\Constraints as Assert;

/** Parcours suivis en parallèle, par ordre de priorité (slugs de Track). */
final readonly class EnrollmentsDto
{
    /** Charge de travail raisonnable : 2 parcours au plus en parallèle. */
    public const int MAX_TRACKS = 2;

    /** @param list<string> $tracks */
    public function __construct(
        #[Assert\Count(max: self::MAX_TRACKS, maxMessage: 'Vous ne pouvez pas suivre plus de 2 parcours en même temps.')]
        #[Assert\All([new Assert\Type('string'), new Assert\NotBlank()])]
        public array $tracks = [],
    ) {
    }
}
