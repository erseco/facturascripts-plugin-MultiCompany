<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

/**
 * Validation and contrast helpers for company branding colours.
 *
 * Only six-digit hexadecimal colours are accepted: they are what the native
 * HTML colour picker produces and what Bootstrap CSS variables expect.
 */
final class ColorHelper
{
    public const DEFAULT_COLOR = '#0d6efd';

    /** Accessible dark text used when white does not have enough contrast. */
    private const DARK_TEXT = '#111111';

    /** Accessible light text. */
    private const LIGHT_TEXT = '#ffffff';

    /** Minimum WCAG AA contrast ratio for normal text. */
    private const MIN_CONTRAST = 4.5;

    public static function contrast(?string $color): string
    {
        $color = self::normalize($color);
        $white = self::contrastRatio($color, self::LIGHT_TEXT);
        $dark = self::contrastRatio($color, self::DARK_TEXT);

        if ($white >= self::MIN_CONTRAST && $white >= $dark) {
            return self::LIGHT_TEXT;
        }

        return $dark >= $white ? self::DARK_TEXT : self::LIGHT_TEXT;
    }

    public static function contrastRatio(string $first, string $second): float
    {
        $luminance1 = self::luminance($first);
        $luminance2 = self::luminance($second);
        $lighter = max($luminance1, $luminance2);
        $darker = min($luminance1, $luminance2);

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    public static function isValid(?string $color): bool
    {
        return is_string($color) && 1 === preg_match('/^#[0-9a-fA-F]{6}$/', $color);
    }

    /** Relative luminance according to WCAG 2.1. */
    public static function luminance(string $color): float
    {
        $color = ltrim(substr(self::normalize($color), 1), '#');
        $channels = [];
        foreach ([0, 2, 4] as $offset) {
            $value = hexdec(substr($color, $offset, 2)) / 255;
            $channels[] = $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /** Returns a lowercase valid colour, or the default one. */
    public static function normalize(?string $color): string
    {
        return self::isValid($color) ? strtolower((string)$color) : self::DEFAULT_COLOR;
    }

    /** Returns the "r, g, b" triplet used by Bootstrap RGB variables. */
    public static function rgb(?string $color): string
    {
        $color = ltrim(self::normalize($color), '#');

        return implode(', ', [
            hexdec(substr($color, 0, 2)),
            hexdec(substr($color, 2, 2)),
            hexdec(substr($color, 4, 2)),
        ]);
    }
}
