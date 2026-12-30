<?php

declare(strict_types=1);

namespace App\Dto\Auth;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class LoginDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'L\'adresse e-mail est obligatoire.')]
        #[Assert\Length(max: 180, maxMessage: 'Adresse e-mail trop longue.')]
        public string $email = '',
        #[Assert\NotBlank(message: 'Le mot de passe est obligatoire.')]
        #[Assert\Length(max: 4096)]
        public string $password = '',
    ) {
    }
}
