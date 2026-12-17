<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyBranding;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyFormBinding;
use PHPUnit\Framework\TestCase;

final class CompanyFormBindingTest extends TestCase
{
    use MultiCompanyFixtures;

    protected function setUp(): void
    {
        $this->setUpFixtures();
    }

    protected function tearDown(): void
    {
        $this->tearDownFixtures();
    }

    public function testFormsCarryAndCheckTheirCompany(): void
    {
        $first = $this->createCompany('MFA');
        $second = $this->createCompany('MFB');
        $binding = new CompanyFormBinding();
        $invoice = new FacturaCliente();

        // without an active company there is nothing to bind
        CompanyContext::reset();
        self::assertNull($binding->renderField($invoice, CompanyFormBinding::FIELD));

        $this->useCompanyContext((int)$first->idempresa, 'tester', false);
        self::assertSame([CompanyFormBinding::FIELD], $binding->newFields());
        self::assertSame([], $binding->newBtnFields());
        self::assertSame([], $binding->newModalFields());
        self::assertNull($binding->renderField($invoice, 'codcliente'));
        $html = (string)$binding->renderField($invoice, CompanyFormBinding::FIELD);
        self::assertStringContainsString('value="' . $first->idempresa . '"', $html);
        // the form shows the company it writes to by name, not only by colour
        $name = CompanyBranding::forCompany($first)->name;
        self::assertStringContainsString('>' . htmlspecialchars($name) . '</span>', $html);

        // its own company and forms that do not carry the field go on
        $binding->applyBefore($invoice, [CompanyFormBinding::FIELD => (string)$first->idempresa]);
        $binding->apply($invoice, []);

        // a form rendered in another company is refused
        $this->expectException(KernelException::class);
        $binding->apply($invoice, [CompanyFormBinding::FIELD => (string)$second->idempresa]);
    }
}
