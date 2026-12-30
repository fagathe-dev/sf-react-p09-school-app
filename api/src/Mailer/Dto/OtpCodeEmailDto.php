<?php

declare(strict_types=1);

namespace App\Mailer\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Code à usage unique (double authentification, confirmation d'une action sensible). */
final readonly class OtpCodeEmailDto
{
    public function __construct(
        #[Assert\NotBlank, Assert\Email]
        public string $email,
        #[Assert\NotBlank]
        public string $displayName,
        #[Assert\NotBlank, Assert\Regex('/^\d{6}$/')]
        public string $code,
        #[Assert\Positive]
        public int $expiresInMinutes = 10,
        /** Contexte affiché dans l'e-mail (ex. « connexion », « changement d'adresse e-mail »). */
        public string $purpose = 'connexion',
    ) {
    }
}
