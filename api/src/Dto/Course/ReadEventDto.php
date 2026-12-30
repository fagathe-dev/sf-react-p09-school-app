<?php

declare(strict_types=1);

namespace App\Dto\Course;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ReadEventDto
{
    public function __construct(
        #[Assert\Choice(choices: ['course', 'synthesis'], message: 'Type de lecture inconnu (course ou synthesis).')]
        public string $kind = 'course',
    ) {
    }
}
