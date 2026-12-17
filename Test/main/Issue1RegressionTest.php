<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\DbQuery;
use FacturaScripts\Core\Lib\ExtendedController\EditListView;
use FacturaScripts\Core\Session;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\CuentaBanco;
use FacturaScripts\Dinamic\Model\CuentaBancoCliente;
use FacturaScripts\Dinamic\Model\Producto;
use FacturaScripts\Dinamic\Model\Stock;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyScope;
use FacturaScripts\Plugins\MultiCompany\Lib\OwnershipRegistry;
use FacturaScripts\Plugins\MultiCompany\Lib\ReportDateRange;
use PHPUnit\Framework\TestCase;

/**
 * Model and service level regressions for issue #1.
 */
final class Issue1RegressionTest extends TestCase
{
    use MultiCompanyFixtures;

    protected function setUp(): void
    {
        $this->setUpFixtures();
    }

    protected function tearDown(): void
    {
        CompanyContext::withoutContext(function () {
            $this->tearDownFixtures();
        });
    }

    /** Finding 2: bank accounts of customers and suppliers follow their shared owner. */
    public function testCustomerBankAccountsAreShared(): void
    {
        self::assertSame(OwnershipRegistry::SHARED, OwnershipRegistry::forModel('CuentaBancoCliente'));
        self::assertSame(OwnershipRegistry::SHARED, OwnershipRegistry::forModel('CuentaBancoProveedor'));
        self::assertNull(OwnershipRegistry::parentOf('CuentaBancoCliente'));
        self::assertNotContains('CuentaBancoCliente', OwnershipRegistry::guardedModels());

        $companyA = $this->createCompany('MBA');
        $companyB = $this->createCompany('MBB');
        $customer = new Cliente();
        $customer->nombre = 'Bank account customer';
        $customer->cifnif = '';
        self::assertTrue($customer->save());
        $this->cleanup[] = $customer;

        // a company bank account whose code collides with the customer account
        $companyAccount = new CuentaBanco();
        $companyAccount->descripcion = 'Company B account';
        $companyAccount->idempresa = $companyB->idempresa;
        self::assertTrue($companyAccount->save());
        $this->cleanup[] = $companyAccount;

        $this->useCompanyContext((int)$companyA->idempresa, 'admin', true);
        $account = new CuentaBancoCliente();
        $account->codcliente = $customer->codcliente;
        $account->descripcion = 'Customer account';
        $account->iban = 'ES9121000418450200051332';
        self::assertTrue($account->save(), 'the customer bank account must be saved');
        $this->cleanup[] = $account;

        $account->descripcion = 'Edited';
        self::assertTrue($account->save());
        self::assertSame(1, CuentaBancoCliente::count([Where::eq('codcliente', $customer->codcliente)]));
        self::assertSame([], OwnershipRegistry::companyWhere('CuentaBancoCliente', (int)$companyA->idempresa));
    }

    /** Finding 5: an empty company-filtered tab must not keep the unfiltered rows. */
    public function testEmptyFilteredTabDropsPreviousRows(): void
    {
        $companyA = $this->createCompany('MSA');
        $companyB = $this->createCompany('MSB');
        $warehouseB = $this->createWarehouse($companyB);
        $product = new Producto();
        $product->referencia = 'MCS' . random_int(100000, 999999);
        $product->descripcion = 'Stock leak test';
        self::assertTrue($product->save());
        $this->cleanup[] = $product;

        $stock = new Stock();
        $stock->codalmacen = $warehouseB->codalmacen;
        $stock->idproducto = $product->idproducto;
        $stock->referencia = $product->referencia;
        $stock->cantidad = 987;
        self::assertTrue($stock->save());
        $this->cleanup[] = $stock;

        $this->useCompanyContext((int)$companyA->idempresa, 'admin', true);
        $view = new EditListView('EditStock', 'Stock', 'FacturaScripts\\Dinamic\\Model\\Stock', '');
        self::assertNotNull($view->model);
        CompanyScope::prepareView($view);
        // the native controller replaces the view conditions with its own
        $view->loadData('', [Where::eq('idproducto', $product->idproducto)]);
        CompanyScope::applyToView($view);

        self::assertSame(0, $view->count);
        self::assertSame([], $view->cursor, 'stock of another company must not be displayed');
    }

    /** Finding 7: an explicit change of the default company is stored. */
    public function testExplicitDefaultCompanyChangeIsStored(): void
    {
        $defaultCompany = $this->createCompany('MDA');
        $activeCompany = $this->createCompany('MDB');
        $newCompany = $this->createCompany('MDC');
        $newWarehouse = $this->createWarehouse($newCompany);
        $user = $this->createUser();
        foreach ([$defaultCompany, $activeCompany, $newCompany] as $company) {
            $this->assign($user, $company);
        }
        $defaultWarehouse = $this->createWarehouse($defaultCompany);
        $user->idempresa = $defaultCompany->idempresa;
        $user->codalmacen = $defaultWarehouse->codalmacen;
        self::assertTrue($user->save());

        $this->useCompanyContext((int)$activeCompany->idempresa, $user->nick);
        $session = new User();
        self::assertTrue($session->load($user->nick));
        Session::set('user', $session);
        self::assertSame((int)$activeCompany->idempresa, (int)$session->idempresa);

        // the edit form loads its own instance: it shows the stored preference
        $form = new User();
        self::assertTrue($form->load($user->nick));
        self::assertSame((int)$defaultCompany->idempresa, (int)$form->idempresa);

        $form->idempresa = $newCompany->idempresa;
        $form->codalmacen = $newWarehouse->codalmacen;
        self::assertTrue($form->save());
        $row = DbQuery::table('users')->select('idempresa,codalmacen')->whereEq('nick', $user->nick)->first();
        self::assertSame((int)$newCompany->idempresa, (int)$row['idempresa']);
        self::assertSame($newWarehouse->codalmacen, $row['codalmacen']);

        // next request: the authentication loads the user again and saves its activity
        Session::set('user', null);
        $session = new User();
        self::assertTrue($session->load($user->nick));
        $session->email = 'other' . random_int(1000, 9999) . '@example.com';
        self::assertTrue($session->save());
        $row = DbQuery::table('users')->select('idempresa,codalmacen')->whereEq('nick', $user->nick)->first();
        self::assertSame((int)$newCompany->idempresa, (int)$row['idempresa']);
        self::assertSame($newWarehouse->codalmacen, $row['codalmacen']);
        self::assertSame((int)$activeCompany->idempresa, (int)$session->idempresa);
    }

    /** Finding 7: a restricted user cannot store a company that is not assigned to them. */
    public function testRestrictedUserCannotPreferUnassignedCompany(): void
    {
        $assigned = $this->createCompany('MEA');
        $foreign = $this->createCompany('MEB');
        $this->createWarehouse($foreign);
        $user = $this->createUser();
        $this->assign($user, $assigned);

        $this->useCompanyContext((int)$assigned->idempresa, $user->nick);
        Session::set('user', $user);
        $form = new User();
        self::assertTrue($form->load($user->nick));
        $stored = $form->idempresa;
        $form->idempresa = $foreign->idempresa;
        self::assertFalse($form->save());
        $row = DbQuery::table('users')->select('idempresa')->whereEq('nick', $user->nick)->first();
        self::assertEquals($stored, $row['idempresa']);
    }

    /** Finding 9: missing dates mean the whole fiscal year, without a warning. */
    public function testMissingDatesUseTheWholeExercise(): void
    {
        self::assertSame(
            ['from' => '2026-01-01', 'to' => '2026-12-31', 'warning' => ''],
            ReportDateRange::resolve('01-01-2026', '31-12-2026', '', '')
        );
        self::assertSame(
            ['from' => '2026-03-01', 'to' => '2026-12-31', 'warning' => ''],
            ReportDateRange::resolve('01-01-2026', '31-12-2026', '2026-03-01', '')
        );
        self::assertSame(
            ['from' => '2026-01-01', 'to' => '2026-03-31', 'warning' => ''],
            ReportDateRange::resolve('01-01-2026', '31-12-2026', '', '2026-03-31')
        );
        self::assertSame(
            ReportDateRange::WARNING_INVALID,
            ReportDateRange::resolve('01-01-2026', '31-12-2026', '2026-02-30', '')['warning']
        );
    }

    private function createWarehouse($company): Almacen
    {
        $warehouse = new Almacen();
        $warehouse->codalmacen = $this->freeCode(Almacen::class, 'Z', 3);
        $warehouse->nombre = 'Issue 1 warehouse';
        $warehouse->idempresa = $company->idempresa;
        self::assertTrue($warehouse->save());
        $this->cleanup[] = $warehouse;

        return $warehouse;
    }
}
