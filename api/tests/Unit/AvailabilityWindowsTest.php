<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\User;
use App\Entity\UserAvailability;
use App\Enum\AvailabilityPeriodEnum;
use App\Service\Planning\AvailabilityWindows;
use PHPUnit\Framework\TestCase;

final class AvailabilityWindowsTest extends TestCase
{
    public function testMergesOverlappingPeriodsAndNeverStartsInThePast(): void
    {
        $user = new User('fenetres');
        $slots = [
            new UserAvailability($user, 1, AvailabilityPeriodEnum::FullDay),
            new UserAvailability($user, 1, AvailabilityPeriodEnum::Afternoon),
            new UserAvailability($user, 1, AvailabilityPeriodEnum::Morning),
        ];
        // Lundi 7 décembre 2026, 10 h 00
        $from = new \DateTimeImmutable('2026-12-07 10:00:00');
        $windows = AvailabilityWindows::build($slots, $from, $from->modify('+1 day')->setTime(0, 0));

        self::assertCount(2, $windows);
        self::assertSame('2026-12-07 10:00', $windows[0][0]->format('Y-m-d H:i'), 'Matin 08:30-12:00 fusionné avec 09:00-12:00, rogné à maintenant');
        self::assertSame('12:00', $windows[0][1]->format('H:i'));
        self::assertSame('14:00', $windows[1][0]->format('H:i'));
        self::assertSame('17:30', $windows[1][1]->format('H:i'));
    }
}
