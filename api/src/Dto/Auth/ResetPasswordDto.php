<?php

declare(strict_types=1);

namespace App\Dto\Auth;

use Symfony\Component\Validator\Constraints as Assert;

/** Finalisation de la réinitialisation : jeton (reçu par e-mail) + nouveau mot de passe. */
final readonly class ResetPasswordDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'Le lien de réinitialisation est incomplet.')]
        #[Assert\Length(max: 128)]
        public string $token = '',
        #[Assert\NotBlank(message: 'Le mot de passe est obligatoire.')]
        #[Assert\Length(min: 10, max: 4096, minMessage: 'Le mot de passe doit contenir au moins 10 caractères.')]
        public string $password = '',
    ) {
    }
}
