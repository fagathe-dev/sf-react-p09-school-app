<?php

declare(strict_types=1);

namespace App\Enum;

/** Plages de disponibilité déclarées dans le profil (horaires fixés par les spécifications). */
enum AvailabilityPeriodEnum: string
{
    case Morning = 'morning';
    case Afternoon = 'afternoon';
    case Evening = 'evening';
    case FullDay = 'full_day';

    /** @return list<array{0: string, 1: string}> intervalles [début, fin] au format HH:MM */
    public function intervals(): array
    {
        return match ($this) {
            self::Morning => [['08:30', '12:00']],
            self::Afternoon => [['14:00', '17:30']],
            self::Evening => [['18:30', '21:00']],
            self::FullDay => [['09:00', '12:00'], ['14:00', '17:30']],
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Morning => 'Matin',
            self::Afternoon => 'Après-midi',
            self::Evening => 'Soir',
            self::FullDay => 'Toute la journée',
        };
    }
}
