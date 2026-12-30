<?php

declare(strict_types=1);

namespace App\Mailer\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** E-mail de bienvenue + lien de confirmation du compte. */
final readonly class WelcomeVerificationEmailDto
{
    public function __construct(
        #[Assert\NotBlank, Assert\Email]
        public string $email,
        #[Assert\NotBlank]
        public string $displayName,
        #[Assert\NotBlank, Assert\Url(requireTld: false)]
        public string $verificationUrl,
        #[Assert\Positive]
        public int $expiresInHours = 48,
    ) {
    }
}
