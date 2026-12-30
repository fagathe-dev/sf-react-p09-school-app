<?php

declare(strict_types=1);

namespace App\Enum;

enum AttemptModeEnum: string
{
    /** Quiz de validation : compte dans les 3 essais, déclenche le verrou de 24 h en cas d'échec. */
    case Validation = 'validation';
    /** Entraînement libre sur un cours validé : sans effet sur la progression. */
    case Practice = 'practice';
}
