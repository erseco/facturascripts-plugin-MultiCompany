<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Lib\Calculator;
use FacturaScripts\Core\Mod\CalculatorModSpain;
use FacturaScripts\Core\Model\Base\BusinessDocument;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\FormaPago;
use FacturaScripts\Dinamic\Model\Page;
use FacturaScripts\Dinamic\Model\Proveedor;
use FacturaScripts\Dinamic\Model\Role;
use FacturaScripts\Dinamic\Model\RoleAccess;
use FacturaScripts\Dinamic\Model\RoleUser;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;

/**
 * Business documents built with the native models and Calculator for the
 * HTTP acceptance tests. Every line carries a marker, so the documents the
 * native workflows derive from them (refunds, grouped documents) are purged too.
 */
trait DocumentFixtures
{
    /** @var string[] */
    private $series = [];

    private static $marker = 'MultiCompany acceptance test';

    /** Tables of the business documents: model => [table, lines table, key]. */
    private static $documentTables = [
        'FacturaCliente' => ['facturascli', 'lineasfacturascli', 'idfactura'],
        'AlbaranCliente' => ['albaranescli', 'lineasalbaranescli', 'idalbaran'],
        'PedidoCliente' => ['pedidoscli', 'lineaspedidoscli', 'idpedido'],
        'PresupuestoCliente' => ['presupuestoscli', 'lineaspresupuestoscli', 'idpresupuesto'],
        'FacturaProveedor' => ['facturasprov', 'lineasfacturasprov', 'idfactura'],
        'AlbaranProveedor' => ['albaranesprov', 'lineasalbaranesprov', 'idalbaran'],
        'PedidoProveedor' => ['pedidosprov', 'lineaspedidosprov', 'idpedido'],
        'PresupuestoProveedor' => ['presupuestosprov', 'lineaspresupuestosprov', 'idpresupuesto'],
    ];

    /**
     * @param float[] $prices one line per price
     * @return BusinessDocument
     */
    private function createDocument(
        string $modelName,
        int $companyId,
        array $prices = [100.0],
        string $codserie = '',
        bool $accounting = true,
        string $reference = ''
    ) {
        self::useNativeCalculatorMods();
        $class = '\\FacturaScripts\\Dinamic\\Model\\' . $modelName;
        $document = new $class();
        CompanyContext::withoutContext(function () use ($document, $companyId, $prices, $codserie, $reference) {
            $document->setSubject(str_ends_with($document->modelClassName(), 'Proveedor')
                ? Proveedor::find($this->demoRecordId('supplier', 'demo'))
                : Cliente::find($this->demoRecordId('customer', 'demo')));
            $document->idempresa = $companyId;
            $document->codalmacen = Almacen::findWhere([Where::eq('idempresa', $companyId)])->codalmacen;
            $document->codpago = FormaPago::findWhere([Where::eq('idempresa', $companyId)])->codpago;
            if ('' !== $codserie) {
                $document->codserie = $codserie;
            }
            $document->setDate(date('d-m-Y'), date('H:i:s'));
            self::assertTrue($document->save());
            foreach ($prices as $price) {
                // with data, getNewLine() applies the subject's tax regime as the forms do
                $data = ['cantidad' => 1, 'descripcion' => self::$marker, 'pvpunitario' => $price];
                // the first line may be a stock product
                $line = $document->getNewLine('' === $reference ? $data : $data + ['referencia' => $reference]);
                $reference = '';
                self::assertTrue($line->save());
            }
            $lines = $document->getLines();
            self::assertTrue(Calculator::calculate($document, $lines, true));
        });

        if (false === $accounting && property_exists($document, 'idasiento')) {
            $dataBase = new DataBase();
            [$table, , $key] = self::$documentTables[$modelName];
            $dataBase->exec('UPDATE ' . $table . ' SET idasiento = NULL WHERE ' . $key . ' = ' . (int)$document->id());
            $dataBase->exec('DELETE FROM asientos WHERE idasiento = ' . (int)$document->idasiento);
        }

        return $class::find($document->id());
    }

    /** A user whose role can do everything on the given pages (every page by default). */
    private function createFullAccessUser(array $companyIds, ?array $pages = null): User
    {
        $user = $this->createUser();
        $role = new Role();
        $role->codrole = $this->freeCode(Role::class, 'mcs', 4);
        $role->descripcion = 'MultiCompany acceptance test';
        self::assertTrue($role->save());
        $this->cleanup[] = $role;
        foreach ($pages ?? array_column(Page::all([], [], 0, 0), 'name') as $page) {
            $access = new RoleAccess();
            $access->codrole = $role->codrole;
            $access->pagename = $page;
            $access->allowdelete = true;
            $access->allowexport = true;
            $access->allowimport = true;
            $access->allowupdate = true;
            self::assertTrue($access->save());
        }
        $roleUser = new RoleUser();
        $roleUser->codrole = $role->codrole;
        $roleUser->nick = $user->nick;
        self::assertTrue($roleUser->save());
        $this->cleanup[] = $roleUser;
        foreach ($companyIds as $companyId) {
            $company = new \FacturaScripts\Dinamic\Model\Empresa();
            self::assertTrue($company->load($companyId));
            $this->assign($user, $company);
        }

        return $user;
    }

    /** Removes every marked document, its entries, receipts and payments, and the test series. */
    private function purgeDocuments(): void
    {
        $dataBase = new DataBase();
        $marker = $dataBase->var2str(self::$marker);
        foreach (self::$documentTables as $model => [$table, $linesTable, $key]) {
            $ids = 'SELECT ' . $key . ' FROM ' . $linesTable . ' WHERE descripcion = ' . $marker;
            $rows = $dataBase->select($ids);
            if (empty($rows)) {
                continue;
            }
            $list = implode(',', array_map('intval', array_column($rows, $key)));
            $entries = [];
            if (str_starts_with($model, 'Factura')) {
                $receipts = 'Cliente' === substr($model, -7) ?
                    ['recibospagoscli', 'pagoscli'] : ['recibospagosprov', 'pagosprov'];
                $entries = array_merge(
                    $dataBase->select('SELECT idasiento FROM ' . $table . ' WHERE idfactura IN (' . $list . ')'),
                    $dataBase->select('SELECT idasiento FROM ' . $receipts[1] . ' WHERE idrecibo IN'
                        . ' (SELECT idrecibo FROM ' . $receipts[0] . ' WHERE idfactura IN (' . $list . '))')
                );
                $dataBase->exec('DELETE FROM ' . $receipts[0] . ' WHERE idfactura IN (' . $list . ')');
                // refunds point to their original invoice
                $dataBase->exec('UPDATE ' . $table . ' SET idfacturarect = NULL WHERE idfactura IN (' . $list . ')');
            }
            $dataBase->exec("DELETE FROM doctransformations WHERE (model1 = '" . $model . "' AND iddoc1 IN (" . $list
                . ")) OR (model2 = '" . $model . "' AND iddoc2 IN (" . $list . '))');
            self::assertTrue(
                $dataBase->exec('DELETE FROM ' . $table . ' WHERE ' . $key . ' IN (' . $list . ')'),
                'the test documents of ' . $table . ' must be removed'
            );
            foreach ($entries as $entry) {
                if (!empty($entry['idasiento'])) {
                    $dataBase->exec('DELETE FROM asientos WHERE idasiento = ' . (int)$entry['idasiento']);
                }
            }
        }
        foreach ($this->series as $code) {
            $dataBase->exec('DELETE FROM secuencias_documentos WHERE codserie = ' . $dataBase->var2str($code));
            $dataBase->exec('DELETE FROM series WHERE codserie = ' . $dataBase->var2str($code));
        }
    }

    /**
     * The web kernel registers the Spanish tax mod (it drops the equivalence
     * surcharge for customers outside that regime); documents built here must
     * be calculated the same way as the ones the pages create.
     */
    private static function useNativeCalculatorMods(): void
    {
        $mods = (new \ReflectionProperty(Calculator::class, 'mods'))->getValue();
        foreach ($mods as $mod) {
            if ($mod instanceof CalculatorModSpain) {
                return;
            }
        }
        Calculator::addMod(new CalculatorModSpain());
    }
}
