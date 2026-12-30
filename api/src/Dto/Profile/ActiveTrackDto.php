<?php

declare(strict_types=1);

namespace App\Dto\Profile;

use Symfony\Component\Validator\Constraints as Assert;

/** Parcours sélectionné dans le sélecteur du LMS. */
final readonly class ActiveTrackDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'Le parcours est obligatoire.')]
        #[Assert\Length(max: 120)]
        public string $track = '',
    ) {
    }
}
