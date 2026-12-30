<?php

declare(strict_types=1);

namespace App\Service\Planning;

use App\Entity\UserAvailability;

/**
 * Fenêtres de disponibilité concrètes (dates) à partir des plages récurrentes du profil.
 * Les plages qui se chevauchent (ex. « Toute la journée » + « Après-midi ») sont fusionnées.
 */
final class AvailabilityWindows
{
    /**
     * @param list<UserAvailability> $slots
     *
     * @return list<array{0: \DateTimeImmutable, 1: \DateTimeImmutable}> fenêtres triées, sans chevauchement
     */
    public static function build(array $slots, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $byWeekday = [];
        foreach ($slots as $slot) {
            foreach ($slot->getPeriod()->intervals() as $interval) {
                $byWeekday[$slot->getWeekday()][] = $interval;
            }
        }

        $windows = [];
        for ($day = $from->setTime(0, 0); $day < $to; $day = $day->modify('+1 day')) {
            $weekday = (int) $day->format('N');
            $intervals = [];
            foreach ($byWeekday[$weekday] ?? [] as [$start, $end]) {
                [$sh, $sm] = array_map('intval', explode(':', $start));
                [$eh, $em] = array_map('intval', explode(':', $end));
                $intervals[] = [$day->setTime($sh, $sm), $day->setTime($eh, $em)];
            }
            usort($intervals, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
            foreach ($intervals as [$start, $end]) {
                $last = array_key_last($windows);
                if (null !== $last && $start <= $windows[$last][1]) {
                    if ($end > $windows[$last][1]) {
                        $windows[$last][1] = $end;
                    }
                    continue;
                }
                $windows[] = [$start, $end];
            }
        }

        // On ne planifie jamais dans le passé
        $result = [];
        foreach ($windows as [$start, $end]) {
            if ($end <= $from || $start >= $to) {
                continue;
            }
            $result[] = [max($start, $from), min($end, $to)];
        }

        return $result;
    }

    /** @param list<array{0: \DateTimeImmutable, 1: \DateTimeImmutable}> $windows */
    public static function contains(array $windows, \DateTimeImmutable $start, \DateTimeImmutable $end): bool
    {
        foreach ($windows as [$windowStart, $windowEnd]) {
            if ($start >= $windowStart && $end <= $windowEnd) {
                return true;
            }
        }

        return false;
    }
}
