<?php

declare(strict_types=1);

namespace App\Enum;

enum StudySessionKindEnum: string
{
    case Study = 'study';
    case Quiz = 'quiz';
    /** Rattrapage post-24 h (prioritaire) après un échec. */
    case Retake = 'retake';

    public function getLabel(): string
    {
        return match ($this) {
            self::Study => 'Étude du cours',
            self::Quiz => 'Quiz de validation',
            self::Retake => 'Rattrapage',
        };
    }
}
