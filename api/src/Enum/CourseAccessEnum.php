<?php

declare(strict_types=1);

namespace App\Enum;

/** État d'accès d'un cours, calculé par ProgressionPolicy à partir des faits de progression. */
enum CourseAccessEnum: string
{
    case Locked = 'locked';
    case Available = 'available';
    case InProgress = 'in_progress';
    case Cooldown = 'cooldown';
    case DeepReviewRequired = 'deep_review_required';
    case Validated = 'validated';

    public function isAccessible(): bool
    {
        return self::Locked !== $this;
    }
}
