<?php

declare(strict_types=1);

namespace App\Mailer\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Lien de réinitialisation du mot de passe (jeton à usage unique). */
final readonly class ResetPasswordEmailDto
{
    public function __construct(
        #[Assert\NotBlank, Assert\Email]
        public string $email,
        #[Assert\NotBlank]
        public string $displayName,
        #[Assert\NotBlank, Assert\Url(requireTld: false)]
        public string $resetUrl,
        #[Assert\Positive]
        public int $expiresInMinutes = 60,
    ) {
    }
}
