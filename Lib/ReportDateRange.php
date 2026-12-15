<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

/**
 * Strict date normalization and fiscal-year clamping for the reports.
 *
 * Accepted input formats are the HTML date input (Y-m-d) and the legacy
 * Spanish display format (d-m-Y). Missing dates default to the fiscal year
 * bounds; impossible calendar dates are rejected instead of being silently
 * rolled over by strtotime().
 */
final class ReportDateRange
{
    public const WARNING_INVALID = 'invalid-date-range';
    public const WARNING_OUTSIDE = 'date-out-of-exercise';

    public static function normalize(string $date): ?string
    {
        $date = trim($date);
        foreach (['Y-m-d', 'd-m-Y'] as $format) {
            $parsed = \DateTimeImmutable::createFromFormat('!' . $format, $date);
            if (false !== $parsed && $parsed->format($format) === $date) {
                return $parsed->format('Y-m-d');
            }
        }

        return null;
    }

    /**
     * @return array{from: string, to: string, warning: string}
     */
    public static function resolve(string $exerciseStart, string $exerciseEnd, string $from, string $to): array
    {
        $start = self::normalize($exerciseStart);
        $end = self::normalize($exerciseEnd);
        if (null === $start || null === $end || $start > $end) {
            throw new \RuntimeException('invalid exercise dates');
        }

        // a missing date is the start or the end of the fiscal year: not an error
        $requestedFrom = '' === trim($from) ? $start : self::normalize($from);
        $requestedTo = '' === trim($to) ? $end : self::normalize($to);
        if (null === $requestedFrom || null === $requestedTo || $requestedFrom > $requestedTo) {
            return ['from' => $start, 'to' => $end, 'warning' => self::WARNING_INVALID];
        }

        if ($requestedFrom < $start || $requestedTo > $end) {
            $clampedFrom = max($requestedFrom, $start);
            $clampedTo = min($requestedTo, $end);
            if ($clampedFrom > $clampedTo) {
                // the requested period does not intersect the fiscal year
                return ['from' => $start, 'to' => $end, 'warning' => self::WARNING_OUTSIDE];
            }

            return ['from' => $clampedFrom, 'to' => $clampedTo, 'warning' => self::WARNING_OUTSIDE];
        }

        return ['from' => $requestedFrom, 'to' => $requestedTo, 'warning' => ''];
    }
}
