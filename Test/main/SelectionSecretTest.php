<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Plugins\MultiCompany\Lib\SelectionSecret;
use PHPUnit\Framework\TestCase;

final class SelectionSecretTest extends TestCase
{
    public function testSecretIsStableAndStrong(): void
    {
        SelectionSecret::reset();
        $first = SelectionSecret::get();
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);

        SelectionSecret::reset();
        self::assertSame($first, SelectionSecret::get());
    }

    public function testSecretFileIsCreatedAtomically(): void
    {
        $dir = sys_get_temp_dir() . '/mc-test-' . bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        try {
            $secret = SelectionSecret::loadPrivateKey($dir);
            self::assertSame($secret, SelectionSecret::loadPrivateKey($dir));
            self::assertSame(0600, fileperms($dir . '/selection.key') & 0777);
            file_put_contents($dir . '/selection.key', 'partial');
            $this->expectException(\RuntimeException::class);
            SelectionSecret::loadPrivateKey($dir);
        } finally {
            unlink($dir . '/selection.key');
            unlink($dir . '/selection.lock');
            rmdir($dir);
        }
    }

    public function testSignAndVerify(): void
    {
        $signature = SelectionSecret::sign('purpose', 'payload');
        self::assertTrue(SelectionSecret::verify('purpose', 'payload', $signature));
        self::assertFalse(SelectionSecret::verify('purpose', 'other', $signature));
        self::assertFalse(SelectionSecret::verify('other', 'payload', $signature));
    }
}
