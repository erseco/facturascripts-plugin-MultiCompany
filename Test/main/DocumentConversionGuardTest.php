<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\DocumentConversionGuard;
use PHPUnit\Framework\TestCase;
use stdClass;

final class DocumentConversionGuardTest extends TestCase
{
    protected function tearDown(): void
    {
        CompanyContext::reset();
    }

    public function testAllowsConversionInsideTheActiveCompany(): void
    {
        CompanyContext::setForTesting(['company' => 2, 'nick' => 'tester', 'admin' => true]);
        $prototype = new stdClass();
        $prototype->idempresa = 2;

        self::assertTrue((new DocumentConversionGuard())->generateBefore()($prototype));
    }

    public function testRejectsConversionFromAnotherCompany(): void
    {
        CompanyContext::setForTesting(['company' => 2, 'nick' => 'tester', 'admin' => true]);
        self::assertSame(2, CompanyContext::companyId());
        $prototype = new stdClass();
        $prototype->idempresa = 1;

        $this->expectException(KernelException::class);
        (new DocumentConversionGuard())->generateBefore()($prototype);
    }

    public function testAllowsConversionWithoutContext(): void
    {
        $prototype = new stdClass();
        $prototype->idempresa = 1;

        self::assertTrue((new DocumentConversionGuard())->generateBefore()($prototype));
    }
}
