<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Plugins\MultiCompany\Lib\ReportDateRange;
use PHPUnit\Framework\TestCase;

final class ReportDateRangeTest extends TestCase
{
    public function testNormalizeStrictDates(): void
    {
        self::assertSame('2026-02-01', ReportDateRange::normalize('2026-02-01'));
        self::assertSame('2026-02-01', ReportDateRange::normalize('01-02-2026'));
        self::assertNull(ReportDateRange::normalize('2026-02-30'));
        self::assertNull(ReportDateRange::normalize('2026-13-01'));
        self::assertNull(ReportDateRange::normalize('2026-2-1'));
        self::assertNull(ReportDateRange::normalize('garbage'));
        self::assertNull(ReportDateRange::normalize(''));
    }

    public function testValidPeriod(): void
    {
        $range = ReportDateRange::resolve('2026-01-01', '2026-12-31', '2026-02-01', '2026-02-28');
        self::assertSame(['from' => '2026-02-01', 'to' => '2026-02-28', 'warning' => ''], $range);
    }

    public function testFullExercise(): void
    {
        $range = ReportDateRange::resolve('01-01-2026', '31-12-2026', '2026-01-01', '2026-12-31');
        self::assertSame('2026-01-01', $range['from']);
        self::assertSame('2026-12-31', $range['to']);
        self::assertSame('', $range['warning']);
    }

    public function testInvalidCalendarDate(): void
    {
        $range = ReportDateRange::resolve('2026-01-01', '2026-12-31', '2026-02-30', '2026-03-15');
        self::assertSame('invalid-date-range', $range['warning']);
        self::assertSame('2026-01-01', $range['from']);
        self::assertSame('2026-12-31', $range['to']);
    }

    public function testReversedRange(): void
    {
        $range = ReportDateRange::resolve('2026-01-01', '2026-12-31', '2026-03-01', '2026-02-01');
        self::assertSame('invalid-date-range', $range['warning']);
        self::assertSame('2026-01-01', $range['from']);
    }

    public function testPeriodEntirelyOutsideTheExercise(): void
    {
        $before = ReportDateRange::resolve('2026-01-01', '2026-12-31', '2025-01-01', '2025-12-31');
        self::assertSame('date-out-of-exercise', $before['warning']);
        self::assertSame('2026-01-01', $before['from']);
        self::assertSame('2026-12-31', $before['to']);
        self::assertLessThanOrEqual(strtotime($before['to']), strtotime($before['from']));

        $after = ReportDateRange::resolve('2026-01-01', '2026-12-31', '2027-01-01', '2027-06-30');
        self::assertSame('date-out-of-exercise', $after['warning']);
        self::assertSame('2026-01-01', $after['from']);
        self::assertSame('2026-12-31', $after['to']);
        self::assertLessThanOrEqual(strtotime($after['to']), strtotime($after['from']));
    }

    public function testPartialOverlap(): void
    {
        $left = ReportDateRange::resolve('2026-01-01', '2026-12-31', '2025-12-01', '2026-01-15');
        self::assertSame('date-out-of-exercise', $left['warning']);
        self::assertSame('2026-01-01', $left['from']);
        self::assertSame('2026-01-15', $left['to']);

        $right = ReportDateRange::resolve('2026-01-01', '2026-12-31', '2026-12-15', '2027-01-10');
        self::assertSame('date-out-of-exercise', $right['warning']);
        self::assertSame('2026-12-15', $right['from']);
        self::assertSame('2026-12-31', $right['to']);
    }

    public function testSingleDay(): void
    {
        $range = ReportDateRange::resolve('2026-01-01', '2026-12-31', '2026-06-15', '2026-06-15');
        self::assertSame('2026-06-15', $range['from']);
        self::assertSame('2026-06-15', $range['to']);
        self::assertSame('', $range['warning']);
    }
}
