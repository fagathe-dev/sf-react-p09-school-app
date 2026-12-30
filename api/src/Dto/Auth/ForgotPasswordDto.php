<?php

declare(strict_types=1);

namespace App\Dto\Auth;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ForgotPasswordDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'L\'e-mail est obligatoire.')]
        #[Assert\Email(message: 'Adresse e-mail invalide.')]
        #[Assert\Length(max: 180)]
        public string $email = '',
    ) {
    }
}
