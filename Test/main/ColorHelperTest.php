<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Plugins\MultiCompany\Lib\ColorHelper;
use PHPUnit\Framework\TestCase;

final class ColorHelperTest extends TestCase
{
    public function testContrastChoosesReadableText(): void
    {
        self::assertSame('#ffffff', ColorHelper::contrast('#2563eb'));
        self::assertSame('#111111', ColorHelper::contrast('#ffff00'));
        self::assertSame('#ffffff', ColorHelper::contrast('#000000'));
    }

    public function testContrastRatio(): void
    {
        self::assertGreaterThan(20, ColorHelper::contrastRatio('#000000', '#ffffff'));
        self::assertEqualsWithDelta(1.0, ColorHelper::contrastRatio('#123456', '#123456'), 0.001);
    }

    public function testInvalidValuesFallBackToDefault(): void
    {
        self::assertFalse(ColorHelper::isValid('red'));
        self::assertFalse(ColorHelper::isValid('#fff'));
        self::assertFalse(ColorHelper::isValid('#12345g'));
        self::assertFalse(ColorHelper::isValid(null));
        self::assertSame(ColorHelper::DEFAULT_COLOR, ColorHelper::normalize('javascript:alert(1)'));
        self::assertSame(ColorHelper::DEFAULT_COLOR, ColorHelper::normalize(null));
    }

    public function testNormalizesCaseAndBuildsRgb(): void
    {
        self::assertTrue(ColorHelper::isValid('#ABCDEF'));
        self::assertSame('#abcdef', ColorHelper::normalize('#ABCDEF'));
        self::assertSame('37, 99, 235', ColorHelper::rgb('#2563eb'));
        self::assertSame('13, 110, 253', ColorHelper::rgb('invalid'));
    }
}
