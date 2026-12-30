<?php

declare(strict_types=1);

namespace App\Dto\Profile;

use Symfony\Component\Validator\Constraints as Assert;

/** Mise à jour partielle de l'identité du compte (PATCH /profile) : null = inchangé. */
final readonly class AccountDto
{
    public function __construct(
        #[Assert\Length(min: 1, max: 120, minMessage: 'Le nom affiché est obligatoire.')]
        public ?string $displayName = null,
        #[Assert\Email(message: 'Adresse e-mail invalide.')]
        #[Assert\Length(max: 180)]
        public ?string $email = null,
    ) {
    }
}
