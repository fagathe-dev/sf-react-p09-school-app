<?php

declare(strict_types=1);

namespace App\Dto\Quiz;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class StartAttemptDto
{
    public function __construct(
        #[Assert\Choice(choices: ['validation', 'practice'], message: 'Mode inconnu (validation ou practice).')]
        public string $mode = 'validation',
    ) {
    }
}
