<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Lib\AjaxForms\PurchasesHeaderHTML;
use FacturaScripts\Core\Lib\AjaxForms\SalesHeaderHTML;
use FacturaScripts\Core\Lib\MultiRequestProtection;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\FacturaProveedor;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyBranding;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyFormBinding;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanySwitchForm;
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

    public function testCompanyMenuAndOriginatingPageKeepTheirNativeForms(): void
    {
        $user = $this->createAdminUser();
        $this->loginAs($user);
        $form = new MultiRequestProtection();
        $form->clearSeed();
        try {
            $page = $form->newToken();
            $switch = (new CompanySwitchForm())->token();
            self::assertTrue($form->validate($page));
            $form->addSeed($user->nick);
            self::assertTrue($form->validate($switch));
            self::assertTrue($form->validate((new CompanySwitchForm())->token()));
        } finally {
            $form->clearSeed();
        }
    }

    public function testNewDocumentsOnlyOfferWarehousesOfTheActiveCompany(): void
    {
        $first = $this->createCompany('MFA');
        $second = $this->createCompany('MFB');
        $own = $first->getWarehouses()[0];
        $other = $second->getWarehouses()[0];
        $this->loginAs($this->createAdminUser());
        $this->useCompanyContext((int)$first->idempresa, 'tester', true);
        $inactive = new Almacen();
        $inactive->idempresa = $first->idempresa;
        $inactive->nombre = 'Inactive';
        $inactive->activo = false;
        self::assertTrue($inactive->save());
        $this->cleanup[] = $inactive;
        $documents = [
            SalesHeaderHTML::class => new FacturaCliente(),
            PurchasesHeaderHTML::class => new FacturaProveedor(),
        ];
        foreach ($documents as $header => $document) {
            $document->{$document->subjectColumn()} = 'TEST';
            $html = $header::render($document);
            self::assertSame(1, preg_match('/<select [^>]*name="codalmacen"[^>]*>(.*?)<\/select>/s', $html, $match));
            self::assertStringContainsString('value="' . $own->codalmacen . '" selected', $match[1]);
            self::assertStringNotContainsString('value="' . $inactive->codalmacen . '"', $match[1]);
            self::assertStringNotContainsString('value="' . $other->codalmacen . '"', $match[1]);
            self::assertStringNotContainsString($second->nombrecorto, $match[1]);
        }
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
