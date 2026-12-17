<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Asiento;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyWritePolicy;
use PHPUnit\Framework\TestCase;

final class CompanyWriteGuardTest extends TestCase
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

    public function testNativeCompanyProvisioningAndNewFiscalYear(): void
    {
        $active = $this->createCompany('MYA');
        $this->useCompanyContext((int)$active->idempresa, 'tester', true);
        $new = $this->createCompany('MYB');
        self::assertCount(1, $new->getWarehouses());
        self::assertCount(1, \FacturaScripts\Dinamic\Model\FormaPago::allWhereEq('idempresa', $new->idempresa));
        self::assertCount(1, $active->getWarehouses());
        $exercise = $this->createExercise($active);
        self::assertSame($active->idempresa, $exercise->idempresa);
    }

    public function testPartialUpdateCannotReassignWarehouse(): void
    {
        $first = $this->createCompany('MPA');
        $second = $this->createCompany('MPB');
        $warehouse = $this->createWarehouse($first);
        $this->useCompanyContext((int)$first->idempresa, 'tester', true);
        self::assertFalse($warehouse->update(['idempresa' => $second->idempresa]));
        self::assertSame($first->idempresa, Almacen::find($warehouse->codalmacen)->idempresa);
    }

    public function testUpdatingAnotherCompanyRecordIsRejected(): void
    {
        $first = $this->createCompany('MGA');
        $second = $this->createCompany('MGB');
        $warehouse = $this->createWarehouse($first);

        $this->useCompanyContext((int)$second->idempresa, 'tester', true);
        $warehouse->nombre = 'Changed from another company';

        $this->expectException(KernelException::class);
        $warehouse->save();
    }

    public function testDeletingAnotherCompanyRecordIsRejected(): void
    {
        $first = $this->createCompany('MGC');
        $second = $this->createCompany('MGD');
        $warehouse = $this->createWarehouse($first);

        $this->useCompanyContext((int)$second->idempresa, 'tester', true);

        $this->expectException(KernelException::class);
        $warehouse->delete();
    }

    public function testNewRecordIsForcedToActiveCompany(): void
    {
        $company = $this->createCompany('MGE');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        $warehouse = new Almacen();
        $warehouse->codalmacen = $this->freeCode(Almacen::class, 'M', 3);
        $warehouse->nombre = 'Guard test warehouse';
        self::assertTrue($warehouse->save());
        $this->cleanup[] = $warehouse;

        self::assertSame((int)$company->idempresa, (int)$warehouse->idempresa);
    }

    /** A tab opened in company A and submitted after switching to B is rejected by ownership. */
    public function testStaleFormFromAnotherCompanyIsRejected(): void
    {
        $first = $this->createCompany('MGF');
        $second = $this->createCompany('MGJ');
        $warehouse = $this->createWarehouse($first);
        $this->useCompanyContext((int)$second->idempresa, 'tester', true);

        $warehouse->nombre = 'Stale form';
        try {
            $warehouse->save();
            self::fail('A stale form must be rejected');
        } catch (KernelException $exception) {
            self::assertSame(
                \FacturaScripts\Core\Tools::trans('multicompany-cross-company-denied'),
                $exception->getMessage()
            );
        }

        $_POST['idempresa'] = (string)$first->idempresa;
        $new = new \FacturaScripts\Dinamic\Model\Almacen();
        $new->codalmacen = $this->freeCode(Almacen::class, 'S', 3);
        $new->nombre = 'Stale new warehouse';
        $new->idempresa = $first->idempresa;
        try {
            $new->save();
            self::fail('A new record posted for another company must be rejected');
        } catch (KernelException $exception) {
            self::assertFalse($new->exists());
        } finally {
            $_POST = [];
        }
    }

    public function testEntryWithExerciseOfAnotherCompanyIsRejected(): void
    {
        $first = $this->createCompany('MGG');
        $second = $this->createCompany('MGH');
        $exercise = $this->createExercise($first);

        $this->useCompanyContext((int)$second->idempresa, 'tester', true);
        $entry = new Asiento();
        $entry->codejercicio = $exercise->codejercicio;
        $entry->idempresa = (int)$second->idempresa;
        $entry->concepto = 'Cross-company entry';
        $entry->fecha = date('Y-m-d');

        $this->expectException(KernelException::class);
        $entry->save();
    }

    public function testLineOfAnotherCompanyEntryIsRejected(): void
    {
        $first = $this->createCompany('MGK');
        $second = $this->createCompany('MGL');
        $exercise = $this->createExercise($first);

        $entry = new Asiento();
        $entry->codejercicio = $exercise->codejercicio;
        $entry->idempresa = $first->idempresa;
        $entry->concepto = 'Source company entry';
        $entry->fecha = date('Y-m-d');
        $entry->numero = '1';
        self::assertTrue($entry->save());
        $this->cleanup[] = $entry;

        $line = new \FacturaScripts\Dinamic\Model\Partida();
        $line->idasiento = $entry->idasiento;
        $line->concepto = 'Cross-company line';
        $line->debe = 1;
        $line->haber = 0;

        $this->useCompanyContext((int)$second->idempresa, 'tester', true);
        $this->expectException(KernelException::class);
        $line->save();
    }


    public function testOwnershipCannotBeChangedInMemory(): void
    {
        $first = $this->createCompany('MGM');
        $second = $this->createCompany('MGN');
        $warehouse = $this->createWarehouse($first);

        $this->useCompanyContext((int)$first->idempresa, 'tester', true);
        $warehouse->idempresa = (int)$second->idempresa;

        $this->expectException(KernelException::class);
        $warehouse->save();
    }

    public function testParentReferenceCannotBeChanged(): void
    {
        $first = $this->createCompany('MGO');
        $second = $this->createCompany('MGP');
        $exerciseFirst = $this->createExercise($first);
        $exerciseSecond = $this->createExercise($second);

        $entry = new Asiento();
        $entry->codejercicio = $exerciseFirst->codejercicio;
        $entry->idempresa = $first->idempresa;
        $entry->concepto = 'Original entry';
        $entry->fecha = date('Y-m-d');
        $entry->numero = '1';
        self::assertTrue($entry->save());
        $this->cleanup[] = $entry;

        $this->useCompanyContext((int)$first->idempresa, 'tester', true);
        $entry->codejercicio = $exerciseSecond->codejercicio;

        $this->expectException(KernelException::class);
        $entry->save();
    }

    public function testSameCompanyExerciseChangeIsAllowed(): void
    {
        $company = $this->createCompany('MFA');
        $first = $this->createExercise($company);
        $second = $this->createExercise($company, 1);
        $entry = $this->createEntry($company, $first);

        $this->useCompanyContext((int)$company->idempresa, 'tester', true);
        $entry->codejercicio = $second->codejercicio;

        self::assertTrue(CompanyWritePolicy::check($entry));
    }

    public function testOtherCompanyExerciseChangeIsRejected(): void
    {
        $firstCompany = $this->createCompany('MFB');
        $secondCompany = $this->createCompany('MFC');
        $firstExercise = $this->createExercise($firstCompany);
        $secondExercise = $this->createExercise($secondCompany);
        $entry = $this->createEntry($firstCompany, $firstExercise);

        $this->useCompanyContext((int)$firstCompany->idempresa, 'tester', true);
        $entry->codejercicio = $secondExercise->codejercicio;

        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($entry);
    }

    private function createEntry(Empresa $company, Ejercicio $exercise): Asiento
    {
        $entry = new Asiento();
        $entry->codejercicio = $exercise->codejercicio;
        $entry->idempresa = $company->idempresa;
        $entry->concepto = 'Exercise change test';
        $entry->fecha = date('Y-m-d', strtotime($exercise->fechainicio));
        $entry->numero = '1';
        self::assertTrue($entry->save());
        $this->cleanup[] = $entry;

        return $entry;
    }

    private function createExercise(Empresa $company, int $yearOffset = 0): Ejercicio
    {
        $year = (int)date('Y') + $yearOffset;
        $exercise = new Ejercicio();
        do {
            $code = 'T' . random_int(100, 999);
        } while (null !== Ejercicio::find($code));
        $exercise->codejercicio = $code;
        $exercise->nombre = 'Test exercise';
        $exercise->idempresa = $company->idempresa;
        $exercise->fechainicio = $year . '-01-01';
        $exercise->fechafin = $year . '-12-31';
        $exercise->longsubcuenta = 10;
        self::assertTrue($exercise->save());
        $this->cleanup[] = $exercise;

        return $exercise;
    }

    private function createWarehouse(Empresa $company): Almacen
    {
        $warehouse = new Almacen();
        do {
            $warehouse->codalmacen = 'M' . random_int(100, 999);
        } while (null !== Almacen::find($warehouse->codalmacen));
        $warehouse->nombre = 'Guard warehouse ' . $company->idempresa;
        $warehouse->idempresa = $company->idempresa;
        self::assertTrue($warehouse->save());
        $this->cleanup[] = $warehouse;

        return $warehouse;
    }
}
