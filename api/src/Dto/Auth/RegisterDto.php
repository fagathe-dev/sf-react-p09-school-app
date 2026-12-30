<?php

declare(strict_types=1);

namespace App\Dto\Auth;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RegisterDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'Le nom affiché est obligatoire.')]
        #[Assert\Length(max: 120)]
        public string $displayName = '',
        #[Assert\NotBlank(message: 'L\'e-mail est obligatoire.')]
        #[Assert\Email(message: 'Adresse e-mail invalide.')]
        #[Assert\Length(max: 180)]
        public string $email = '',
        #[Assert\NotBlank(message: 'Le mot de passe est obligatoire.')]
        #[Assert\Length(min: 10, max: 4096, minMessage: 'Le mot de passe doit contenir au moins 10 caractères.')]
        public string $password = '',
    ) {
    }
}
