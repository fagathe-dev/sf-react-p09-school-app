<?php

declare(strict_types=1);

namespace App\Enum;

enum AttemptStatusEnum: string
{
    case InProgress = 'in_progress';
    case Completed = 'completed';
    /** Clôturée d'office (abandon) : les questions non répondues sont comptées fausses. */
    case Expired = 'expired';
}
