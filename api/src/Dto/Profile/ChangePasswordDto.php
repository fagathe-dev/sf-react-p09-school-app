<?php

declare(strict_types=1);

namespace App\Dto\Profile;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChangePasswordDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'Le mot de passe actuel est obligatoire.')]
        public string $currentPassword = '',
        #[Assert\NotBlank(message: 'Le nouveau mot de passe est obligatoire.')]
        #[Assert\Length(min: 10, max: 4096, minMessage: 'Le mot de passe doit contenir au moins 10 caractères.')]
        public string $newPassword = '',
    ) {
    }
}
