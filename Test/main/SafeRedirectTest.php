<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Plugins\MultiCompany\Lib\SafeRedirect;
use PHPUnit\Framework\TestCase;

final class SafeRedirectTest extends TestCase
{
    public function testAcceptsInternalPaths(): void
    {
        $allowed = static function (string $controller): bool {
            return true;
        };

        self::assertSame(
            '/ListFacturaCliente?offset=20',
            SafeRedirect::sanitize('/ListFacturaCliente?offset=20', $allowed)
        );
        self::assertSame('/MultiCompanyHome', SafeRedirect::sanitize('/MultiCompanyHome', $allowed));
    }

    public function testRejectsExternalAndDangerousTargets(): void
    {
        $allowed = static function (string $controller): bool {
            return true;
        };

        foreach (
            [
            'https://evil.example',
            '//evil.example/path',
            'javascript:alert(1)',
            'data:text/html,<script>alert(1)</script>',
            '/\\evil',
            " /ListFacturaCliente",
            '/ListFacturaCliente%0d%0aLocation:%20https://evil.example',
            ] as $index => $target
        ) {
            if ($index === 5) {
                // leading spaces are trimmed, so this one is a valid internal path
                self::assertSame('/ListFacturaCliente', SafeRedirect::sanitize($target, $allowed));
                continue;
            }
            self::assertSame(
                SafeRedirect::DEFAULT_TARGET,
                SafeRedirect::sanitize($target, $allowed),
                'Accepted dangerous target: ' . $target
            );
        }
    }

    public function testRejectsUnauthorizedControllerAndLoops(): void
    {
        $allowed = static function (string $controller): bool {
            return 'ListFacturaCliente' === $controller;
        };

        self::assertSame(SafeRedirect::DEFAULT_TARGET, SafeRedirect::sanitize('/Dashboard', $allowed));
        self::assertSame(SafeRedirect::DEFAULT_TARGET, SafeRedirect::sanitize('/SelectCompany', $allowed));
        self::assertSame(SafeRedirect::DEFAULT_TARGET, SafeRedirect::sanitize('/login', $allowed));
        self::assertSame('/ListFacturaCliente', SafeRedirect::sanitize('/ListFacturaCliente', $allowed));
    }

    public function testEmptyAndOversizedTargetsFallBackToDefault(): void
    {
        $allowed = static function (string $controller): bool {
            return true;
        };

        self::assertSame(SafeRedirect::DEFAULT_TARGET, SafeRedirect::sanitize('', $allowed));
        self::assertSame(
            SafeRedirect::DEFAULT_TARGET,
            SafeRedirect::sanitize('/ListCliente' . str_repeat('a', 2100), $allowed)
        );
        self::assertSame(SafeRedirect::DEFAULT_TARGET, SafeRedirect::sanitize('http://user@example.com/', $allowed));
    }

    public function testControllerFromPath(): void
    {
        self::assertSame('Root', SafeRedirect::controllerFromPath('/'));
        self::assertSame('ListCliente', SafeRedirect::controllerFromPath('/ListCliente/foo'));
        self::assertSame('EditCliente', SafeRedirect::controllerFromPath('EditCliente'));
    }
}
