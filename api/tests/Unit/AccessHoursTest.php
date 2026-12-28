<?php

namespace Tests\Unit;

use App\Support\AccessHours;
use PHPUnit\Framework\TestCase;

final class AccessHoursTest extends TestCase
{
    public function test_cross_midnight_and_week_boundary(): void
    {
        $windows = [['day' => 7, 'start' => '22:00', 'end' => '02:00']];
        $this->assertTrue(AccessHours::allows($windows, new \DateTimeImmutable('2026-12-28 01:59:00 UTC')));
        $this->assertFalse(AccessHours::allows($windows, new \DateTimeImmutable('2026-12-28 02:00:00 UTC')));
        $this->assertTrue(AccessHours::contains($windows, [['day' => 1, 'start' => '00:00', 'end' => '01:00']]));
        $this->assertFalse(AccessHours::contains($windows, null));
        $this->assertFalse(AccessHours::allows([], new \DateTimeImmutable('2026-12-28 01:00:00 UTC')));
    }
}
