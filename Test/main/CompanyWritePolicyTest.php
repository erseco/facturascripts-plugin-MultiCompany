<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyWritePolicy;
use FacturaScripts\Plugins\MultiCompany\Lib\OwnershipRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Minimal model double for the write policy. The policy only relies on the
 * public ModelClass contract (columns, persisted values and originals).
 */
final class CompanyWritePolicyTest extends TestCase
{
    use MultiCompanyFixtures;

    /** @var array */
    private $cookies;

    /** @var array */
    private $post;

    /** @var array */
    private $server;

    protected function setUp(): void
    {
        $this->setUpFixtures();
        $this->cookies = $_COOKIE;
        $this->post = $_POST;
        $this->server = $_SERVER;
        $_COOKIE = [];
        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->cookies;
        $_POST = $this->post;
        $_SERVER = $this->server;
        $this->tearDownFixtures();
    }

    public function testPostedCompanyOfANewRecordIsRejected(): void
    {
        $company = $this->createCompany('MNA');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);
        $_POST['idempresa'] = (string)((int)$company->idempresa + 100);

        $model = $this->fakeModel('FacturaCliente', ['idempresa']);

        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($model);
    }

    public function testDefaultCompanyOfANewRecordIsNormalized(): void
    {
        $company = $this->createCompany('MNB');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        $model = $this->fakeModel('FacturaCliente', ['idempresa'], ['idempresa' => 1]);
        self::assertTrue(CompanyWritePolicy::check($model));
        self::assertSame((int)$company->idempresa, (int)$model->idempresa);
    }

    public function testExistingRecordCannotChangeCompany(): void
    {
        $first = $this->createCompany('MNC');
        $second = $this->createCompany('MND');
        $this->useCompanyContext((int)$second->idempresa, 'tester', true);

        $model = $this->fakeModel(
            'FacturaCliente',
            ['idempresa'],
            ['idempresa' => $second->idempresa],
            true,
            ['idempresa' => $first->idempresa]
        );

        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($model);
    }

    public function testExistingRecordOfAnotherCompanyIsRejected(): void
    {
        $first = $this->createCompany('MNE');
        $second = $this->createCompany('MNF');
        $this->useCompanyContext((int)$second->idempresa, 'tester', true);

        $model = $this->fakeModel(
            'FacturaCliente',
            ['idempresa'],
            ['idempresa' => $first->idempresa],
            true,
            ['idempresa' => $first->idempresa]
        );

        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($model);
    }

    public function testExistingRecordWithoutOriginalValueIsAmbiguous(): void
    {
        $company = $this->createCompany('MNG');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        $model = $this->fakeModel(
            'FacturaCliente',
            ['idempresa'],
            ['idempresa' => $company->idempresa],
            true
        );

        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($model);
    }

    public function testExerciseOfAnotherCompanyIsRejected(): void
    {
        $first = $this->createCompany('MNH');
        $second = $this->createCompany('MNI');
        $exercise = $this->createExercise($first);
        $this->useCompanyContext((int)$second->idempresa, 'tester', true);

        $model = $this->fakeModel(
            'Asiento',
            ['idempresa', 'codejercicio'],
            ['idempresa' => $second->idempresa, 'codejercicio' => $exercise->codejercicio]
        );

        self::assertSame((int)$second->idempresa, CompanyContext::companyId());
        $loadedExercise = new Ejercicio();
        self::assertTrue($loadedExercise->load($exercise->codejercicio));
        self::assertSame((int)$first->idempresa, (int)$loadedExercise->idempresa);

        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($model);
    }

    public function testParentOfAnotherCompanyIsRejected(): void
    {
        $first = $this->createCompany('MNJ');
        $second = $this->createCompany('MNK');
        $warehouse = $this->createWarehouse($first);
        $this->useCompanyContext((int)$second->idempresa, 'tester', true);

        $model = $this->fakeModel('Stock', ['codalmacen'], ['codalmacen' => $warehouse->codalmacen]);

        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($model);
    }

    public function testParentOfActiveCompanyIsAllowed(): void
    {
        $company = $this->createCompany('MNL');
        $warehouse = $this->createWarehouse($company);
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        $model = $this->fakeModel('Stock', ['codalmacen'], ['codalmacen' => $warehouse->codalmacen]);
        self::assertTrue(CompanyWritePolicy::check($model));
    }

    public function testMissingParentIsRejected(): void
    {
        $company = $this->createCompany('MNM');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        $model = $this->fakeModel('Stock', ['codalmacen'], ['codalmacen' => '']);

        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($model);
    }

    public function testUnresolvedReferenceIsRejected(): void
    {
        $company = $this->createCompany('MNN');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        $model = $this->fakeModel(
            'ReciboCliente',
            ['idempresa', 'idfactura'],
            ['idempresa' => $company->idempresa, 'idfactura' => 999999]
        );

        self::assertSame(OwnershipRegistry::DIRECT, OwnershipRegistry::forModel('ReciboCliente'));
        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($model);
    }

    public function testSharedAndAdminModelsAreAllowed(): void
    {
        $company = $this->createCompany('MNO');
        $this->useCompanyContext((int)$company->idempresa, 'tester', false);

        self::assertTrue(CompanyWritePolicy::check($this->fakeModel('Cliente', [])));
        self::assertTrue(CompanyWritePolicy::check($this->fakeModel('Empresa', [])));
    }

    public function testUnsupportedModelIsDeniedToNonAdmin(): void
    {
        $company = $this->createCompany('MNP');
        $this->useCompanyContext((int)$company->idempresa, 'tester', false);

        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($this->fakeModel('MadeUpModel', []));
    }

    public function testUnsupportedModelIsAllowedToAdmin(): void
    {
        $company = $this->createCompany('MNQ');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        self::assertTrue(CompanyWritePolicy::check($this->fakeModel('MadeUpModel', [])));
    }

    public function testBrowserPostWithoutFormContextIsRejected(): void
    {
        $company = $this->createCompany('MNR');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);
        $this->fakeBrowserPost();

        $model = $this->fakeModel('FacturaCliente', ['idempresa']);

        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($model);
    }

    public function testBrowserPostWithValidFormContextIsAllowed(): void
    {
        $company = $this->createCompany('MNS');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);
        $this->fakeBrowserPost();
        $_POST['multicompany_context'] = CompanyContext::formContext();

        $model = $this->fakeModel('FacturaCliente', ['idempresa']);
        self::assertTrue(CompanyWritePolicy::check($model));
    }

    public function testAssertModelBelongsToBranches(): void
    {
        CompanyWritePolicy::assertModelBelongsTo($this->fakeModel('Empresa', []), 1);
        CompanyWritePolicy::assertModelBelongsTo($this->fakeModel('Cliente', []), 1);

        $company = $this->createCompany('MTA');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);
        CompanyWritePolicy::assertModelBelongsTo($this->fakeModel('MadeUpModel', []), (int)$company->idempresa);
    }

    public function testAssertModelBelongsToUnsupportedIsDeniedToNonAdmin(): void
    {
        $company = $this->createCompany('MTB');
        $this->useCompanyContext((int)$company->idempresa, 'tester', false);

        $this->expectException(KernelException::class);
        CompanyWritePolicy::assertModelBelongsTo($this->fakeModel('MadeUpModel', []), (int)$company->idempresa);
    }

    public function testSupplierReferenceUsesSupplierCandidate(): void
    {
        $company = $this->createCompany('MTC');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        $model = $this->fakeModel(
            'ReciboProveedor',
            ['idempresa', 'idfactura'],
            ['idempresa' => $company->idempresa, 'idfactura' => 999999]
        );

        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($model);
    }

    public function testExistingRecordCannotChangeExercise(): void
    {
        $first = $this->createCompany('MTD');
        $second = $this->createCompany('MTE');
        $exerciseFirst = $this->createExercise($first);
        $exerciseSecond = $this->createExercise($second);

        $this->useCompanyContext((int)$first->idempresa, 'tester', true);
        $model = $this->fakeModel(
            'Asiento',
            ['idempresa', 'codejercicio'],
            ['idempresa' => $first->idempresa, 'codejercicio' => $exerciseSecond->codejercicio],
            true,
            ['idempresa' => $first->idempresa, 'codejercicio' => $exerciseFirst->codejercicio]
        );

        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($model);
    }

    public function testMissingParentRecordIsRejected(): void
    {
        $company = $this->createCompany('MTF');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        $model = $this->fakeModel('Stock', ['codalmacen'], ['codalmacen' => 'NOPE']);

        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($model);
    }

    private function fakeModel(
        string $model,
        array $columns,
        array $values = [],
        bool $exists = false,
        array $original = []
    ): object {
        return new class ($model, $columns, $values, $exists, $original) {
            public $columns;
            public $exists;
            public $model;
            public $original;
            public $values;

            public function __construct(
                string $model,
                array $columns,
                array $values = [],
                bool $exists = false,
                array $original = []
            ) {
                $this->columns = $columns;
                $this->exists = $exists;
                $this->model = $model;
                $this->original = $original;
                $this->values = $values;
            }

            public function __get(string $key)
            {
                return $this->values[$key] ?? null;
            }

            public function __isset(string $key): bool
            {
                return isset($this->values[$key]);
            }

            public function __set(string $key, $value): void
            {
                $this->values[$key] = $value;
            }

            public function exists(): bool
            {
                return $this->exists;
            }

            public function getOriginal(?string $key = null)
            {
                return null === $key ? $this->original : ($this->original[$key] ?? null);
            }

            public function hasColumn(string $column): bool
            {
                return in_array($column, $this->columns, true);
            }

            public function modelClassName(): string
            {
                return $this->model;
            }
        };
    }

    private function createExercise(Empresa $company): Ejercicio
    {
        $exercise = new Ejercicio();
        do {
            $code = 'W' . random_int(100, 999);
        } while (null !== Ejercicio::find($code));
        $exercise->codejercicio = $code;
        $exercise->nombre = 'Write policy exercise';
        $exercise->idempresa = $company->idempresa;
        $exercise->fechainicio = date('Y') . '-01-01';
        $exercise->fechafin = date('Y') . '-12-31';
        $exercise->longsubcuenta = 10;
        self::assertTrue($exercise->save());
        $this->cleanup[] = $exercise;

        return $exercise;
    }

    private function createWarehouse(Empresa $company): Almacen
    {
        $warehouse = new Almacen();
        $warehouse->codalmacen = 'W' . random_int(100, 999);
        $warehouse->nombre = 'Write policy warehouse ' . $company->idempresa;
        $warehouse->idempresa = $company->idempresa;
        self::assertTrue($warehouse->save());
        $this->cleanup[] = $warehouse;

        return $warehouse;
    }

    private function fakeBrowserPost(): void
    {
        $_COOKIE['fsNick'] = 'tester';
        $_COOKIE['fsLogkey'] = 'test-logkey';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/EditFacturaCliente';
        $_POST['multireqtoken'] = 'test-token';
    }
}
