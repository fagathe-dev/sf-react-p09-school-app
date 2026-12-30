<?php

declare(strict_types=1);

namespace App\Dto\Auth;

use Symfony\Component\Validator\Constraints as Assert;

/** Confirmation du compte : jeton reçu dans l'e-mail de bienvenue. */
final readonly class VerifyEmailDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'Le lien de confirmation est incomplet.')]
        #[Assert\Length(max: 128)]
        public string $token = '',
    ) {
    }
}
