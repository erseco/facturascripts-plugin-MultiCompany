<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Plugins\MultiCompany\Lib\SelectionToken;
use PHPUnit\Framework\TestCase;

final class SelectionTokenTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $now = time();
        $token = SelectionToken::create(7, 'admin', 'secret-logkey', $now);
        $selection = SelectionToken::validate($token, 'admin', 'secret-logkey', $now + 10);

        self::assertNotNull($selection);
        self::assertSame(7, $selection['company']);
        self::assertSame(SelectionToken::generation($token), $selection['generation']);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $now = time();
        $token = SelectionToken::create(7, 'admin', 'secret-logkey', $now - SelectionToken::ttl() - 1);
        self::assertNull(SelectionToken::validate($token, 'admin', 'secret-logkey', $now));
    }

    public function testTamperedCompanyIsRejected(): void
    {
        $now = time();
        $token = SelectionToken::create(7, 'admin', 'secret-logkey', $now);
        $parts = explode('|', $token);
        $parts[1] = '8';
        self::assertNull(SelectionToken::validate(implode('|', $parts), 'admin', 'secret-logkey', $now));
    }

    public function testOtherUserOrLogkeyIsRejected(): void
    {
        $now = time();
        $token = SelectionToken::create(7, 'admin', 'secret-logkey', $now);
        self::assertNull(SelectionToken::validate($token, 'other', 'secret-logkey', $now));
        // a new login rotates the logkey, invalidating the old selection
        self::assertNull(SelectionToken::validate($token, 'admin', 'new-logkey', $now));
        self::assertNull(SelectionToken::validate($token, 'admin', '', $now));
    }

    public function testMalformedAndLegacyTokensAreRejected(): void
    {
        self::assertNull(SelectionToken::validate('', 'admin', 'key'));
        self::assertNull(SelectionToken::validate('v2|1', 'admin', 'key'));
        self::assertNull(SelectionToken::validate('v3|1|9999999999|abc|def|ghi|jkl', 'admin', 'key'));
        self::assertNull(SelectionToken::validate('v1|1|9999999999|abc', 'admin', 'key'));
        self::assertNull(SelectionToken::validate('v2|0|9999999999|abc|def|ghi|jkl', 'admin', 'key'));
    }

    public function testTokensAreUniquePerSelection(): void
    {
        $now = time();
        $first = SelectionToken::create(7, 'admin', 'secret-logkey', $now);
        $second = SelectionToken::create(7, 'admin', 'secret-logkey', $now);
        self::assertNotSame($first, $second);
        self::assertNotSame(SelectionToken::generation($first), SelectionToken::generation($second));
    }

    public function testFormContextIsBoundToCompanyAndGeneration(): void
    {
        $context = SelectionToken::formContext(5, 'generation-a');

        self::assertTrue(SelectionToken::validateFormContext($context, 5, 'generation-a'));
        self::assertFalse(SelectionToken::validateFormContext($context, 6, 'generation-a'));
        self::assertFalse(SelectionToken::validateFormContext($context, 5, 'generation-b'));
        self::assertFalse(SelectionToken::validateFormContext('', 5, 'generation-a'));

        $parts = explode('|', $context);
        $parts[1] = '6';
        self::assertFalse(SelectionToken::validateFormContext(implode('|', $parts), 5, 'generation-a'));
    }
}
