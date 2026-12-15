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
        $path = FS_FOLDER . '/MyFiles/' . SelectionSecret::FILE_NAME;
        $backup = $path . '.test-backup';
        $hadSecret = is_file($path);
        if ($hadSecret) {
            rename($path, $backup);
        }

        try {
            SelectionSecret::reset();
            $secret = SelectionSecret::get();
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $secret);
            self::assertFileExists($path);
        } finally {
            @unlink($path);
            if ($hadSecret) {
                rename($backup, $path);
            }
            SelectionSecret::reset();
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
