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
        self::assertSame(7, SelectionToken::validate($token, 'admin', 'secret-logkey', $now + 10));
    }

    public function testExpiredTokenIsRejected(): void
    {
        $now = time();
        $token = SelectionToken::create(7, 'admin', 'secret-logkey', $now);
        $expired = $now + SelectionToken::MAX_AGE + 1;
        self::assertNull(SelectionToken::validate($token, 'admin', 'secret-logkey', $expired));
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

    public function testMalformedTokensAreRejected(): void
    {
        self::assertNull(SelectionToken::validate('', 'admin', 'key'));
        self::assertNull(SelectionToken::validate('v1|1', 'admin', 'key'));
        self::assertNull(SelectionToken::validate('v2|1|9999999999|abc', 'admin', 'key'));
        self::assertNull(SelectionToken::validate('v1|0|9999999999|abc', 'admin', 'key'));
    }
}
