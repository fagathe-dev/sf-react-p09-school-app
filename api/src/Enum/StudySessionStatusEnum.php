<?php

declare(strict_types=1);

namespace App\Enum;

enum StudySessionStatusEnum: string
{
    case Planned = 'planned';
    case Done = 'done';
    case Missed = 'missed';
}
