<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\DbUpdater;
use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Core\Template\ModelClass;
use FacturaScripts\Core\Template\ModelTrait;
use FacturaScripts\Plugins\MultiCompany\Lib\ActionPolicy;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyWritePolicy;
use FacturaScripts\Plugins\MultiCompany\Lib\ControllerPolicy;
use FacturaScripts\Plugins\MultiCompany\Lib\OwnershipRegistry;
use FacturaScripts\Plugins\MultiCompany\Lib\PluginDeclarations;
use PHPUnit\Framework\TestCase;

/** multicompany.json declarations of third-party controllers, actions and models. */
final class PluginDeclarationsTest extends TestCase
{
    use MultiCompanyFixtures;

    private const LINE = 'FacturaScripts\\Dinamic\\Model\\McTestLine';
    private const THING = 'FacturaScripts\\Dinamic\\Model\\McTestThing';
    private const TABLES = [
        'mc_test_things' => ['codejercicio', 'character varying(4)'],
        'mc_test_lines' => ['idthing', 'integer'],
    ];

    public static function setUpBeforeClass(): void
    {
        // the tables of a plugin, as its Table/*.xml files would create them
        foreach (self::TABLES as $table => $column) {
            file_put_contents(
                Tools::folder('Dinamic', 'Table', $table . '.xml'),
                '<?xml version="1.0" encoding="UTF-8"?><table>'
                . '<column><name>id</name><type>integer</type><null>NO</null></column>'
                . '<column><name>' . $column[0] . '</name><type>' . $column[1] . '</type></column>'
                . '<constraint><name>' . $table . '_pkey</name><type>PRIMARY KEY (id)</type></constraint>'
                . '</table>'
            );
        }
        // a plugin model owned through its fiscal year and one owned through its parent
        if (false === class_exists(self::THING)) {
            class_alias(get_class(new class extends ModelClass {
                use ModelTrait;

                public $codejercicio;
                public $id;

                public static function primaryColumn(): string
                {
                    return 'id';
                }

                public static function tableName(): string
                {
                    return 'mc_test_things';
                }

                public function modelClassName(): string
                {
                    return 'McTestThing';
                }
            }), self::THING);
            class_alias(get_class(new class extends ModelClass {
                use ModelTrait;

                public $id;
                public $idthing;

                public static function primaryColumn(): string
                {
                    return 'id';
                }

                public static function tableName(): string
                {
                    return 'mc_test_lines';
                }

                public function modelClassName(): string
                {
                    return 'McTestLine';
                }
            }), self::LINE);
        }

        // plugin pages: built on the native list and edit controllers, or on their own
        foreach (['ListMcTestThing' => McTestListPage::class, 'ListMcTestShared' => McTestListPage::class,
            'EditMcTestLine' => McTestEditPage::class, 'ListMcTestLine' => McTestOwnPage::class] as $page => $class) {
            if (false === class_exists('FacturaScripts\\Dinamic\\Controller\\' . $page, false)) {
                class_alias($class, 'FacturaScripts\\Dinamic\\Controller\\' . $page);
            }
        }

        // declaring the classes above built a model; FacturaScripts creates a plugin
        // table the first time its model is used, so start without them
        foreach (array_keys(self::TABLES) as $table) {
            DbUpdater::dropTable($table);
        }
    }

    public static function tearDownAfterClass(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            DbUpdater::dropTable($table);
            unlink(Tools::folder('Dinamic', 'Table', $table . '.xml'));
        }
    }

    protected function setUp(): void
    {
        $this->setUpFixtures();
        PluginDeclarations::setForTesting([
            'controllers' => ['McTestDashboard' => 'company', 'McTestBroken' => 'everyone'],
            'actions' => ['EditMcTestThing' => ['recount'], '*' => ['ping']],
            'models' => [
                'McTestThing' => 'company',
                'McTestLine' => ['parent' => 'McTestThing', 'key' => 'idthing'],
                'McTestShared' => 'shared',
                'McTestUnowned' => 'company',
                'McTestInjected' => ['parent' => 'McTestThing; DROP', 'key' => 'idthing'],
                'FacturaCliente' => 'shared',
                'McTestOfInvoice' => ['parent' => 'FacturaCliente', 'key' => 'idfactura'],
                'McTestNested' => ['parent' => 'McTestLine', 'key' => 'idline'],
                'McTestOfShared' => ['parent' => 'Cliente', 'key' => 'codcliente'],
                'McTestOfMissing' => ['parent' => 'McTestNothing', 'key' => 'idnothing'],
                'McTestLoopA' => ['parent' => 'McTestLoopB', 'key' => 'idb'],
                'McTestLoopB' => ['parent' => 'McTestLoopA', 'key' => 'ida'],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        PluginDeclarations::setForTesting(null);
        $dataBase = new DataBase();
        foreach (array_keys(self::TABLES) as $table) {
            $dataBase->exec('DELETE FROM ' . $table);
        }
        $this->tearDownFixtures();
    }

    public function testModelsAndTheirControllersFollowTheDeclaration(): void
    {
        // before any use of the model its table does not exist yet
        self::assertFalse((new DataBase())->tableExists('mc_test_things'));
        self::assertSame(OwnershipRegistry::INDIRECT, OwnershipRegistry::forModel('McTestThing'));
        self::assertSame(OwnershipRegistry::INDIRECT, OwnershipRegistry::forModel('McTestLine'));
        self::assertSame(OwnershipRegistry::SHARED, OwnershipRegistry::forModel('McTestShared'));
        // no table with a company or a fiscal year, an unsafe parent, nothing declared: unsupported
        self::assertSame(OwnershipRegistry::UNSUPPORTED, OwnershipRegistry::forModel('McTestUnowned'));
        self::assertSame(OwnershipRegistry::UNSUPPORTED, OwnershipRegistry::forModel('McTestInjected'));
        self::assertSame(OwnershipRegistry::UNSUPPORTED, OwnershipRegistry::forModel('McTestUndeclared'));
        // a plugin cannot reclassify a core model
        self::assertSame(OwnershipRegistry::DIRECT, OwnershipRegistry::forModel('FacturaCliente'));

        self::assertContains('McTestThing', OwnershipRegistry::guardedModels());
        self::assertContains('McTestLine', OwnershipRegistry::guardedModels());
        self::assertNotContains('McTestShared', OwnershipRegistry::guardedModels());

        // the Edit and List pages of a declared model need no declaration of their own
        self::assertSame(ControllerPolicy::COMPANY, ControllerPolicy::policyFor('ListMcTestThing'));
        self::assertSame(ControllerPolicy::COMPANY, ControllerPolicy::policyFor('EditMcTestLine'));
        self::assertSame(ControllerPolicy::SHARED, ControllerPolicy::policyFor('ListMcTestShared'));
        self::assertSame(ControllerPolicy::UNSUPPORTED, ControllerPolicy::policyFor('ListMcTestUndeclared'));
        // a page with its own queries is not inferred from its name, nor a page that does not exist
        self::assertSame(ControllerPolicy::UNSUPPORTED, ControllerPolicy::policyFor('ListMcTestLine'));
        self::assertSame(ControllerPolicy::UNSUPPORTED, ControllerPolicy::policyFor('EditMcTestShared'));
        self::assertSame(ControllerPolicy::COMPANY, ControllerPolicy::policyFor('McTestDashboard'));
        self::assertSame(ControllerPolicy::UNSUPPORTED, ControllerPolicy::policyFor('McTestBroken'));

        self::assertTrue(ActionPolicy::isAllowed('EditMcTestThing', 'recount'));
        self::assertTrue(ActionPolicy::isAllowed('EditMcTestLine', 'ping'));
        self::assertFalse(ActionPolicy::isAllowed('EditMcTestLine', 'recount'));
    }

    public function testParentMustOwnItsRecordsDirectly(): void
    {
        // the parent carries the company or the fiscal year itself: one level, nothing else
        self::assertSame(['FacturaCliente', 'idfactura'], OwnershipRegistry::parentOf('McTestOfInvoice'));
        self::assertSame(OwnershipRegistry::INDIRECT, OwnershipRegistry::forModel('McTestOfInvoice'));
        foreach (['McTestNested', 'McTestOfShared', 'McTestOfMissing', 'McTestLoopA', 'McTestLoopB'] as $model) {
            self::assertNull(OwnershipRegistry::parentOf($model), $model);
            self::assertSame(OwnershipRegistry::UNSUPPORTED, OwnershipRegistry::forModel($model), $model);
        }
    }

    public function testDeclarationsOfSeveralPluginsAreMerged(): void
    {
        $merged = PluginDeclarations::merge([], [
            'models' => ['McA' => 'company', 'McB' => 'company'],
            'controllers' => ['McDash' => 'company'],
            'actions' => ['EditMcA' => ['recount']],
        ]);
        $merged = PluginDeclarations::merge($merged, [
            'models' => ['McA' => 'company', 'McB' => 'shared'],
            'controllers' => ['McDash' => 'company'],
            'actions' => ['EditMcA' => ['recount', 'print']],
        ]);

        // the same declaration twice stands; contradicting plugins leave the model unsupported
        self::assertSame('company', $merged['models']['McA']);
        self::assertNull($merged['models']['McB']);
        self::assertSame('company', $merged['controllers']['McDash']);
        self::assertSame(['recount', 'print'], $merged['actions']['EditMcA']);
    }

    public function testDeclaredModelsAreFilteredAndGuardedByCompany(): void
    {
        $own = $this->createCompany('MDA');
        $other = $this->createCompany('MDB');
        [$ownYear, $otherYear] = [$this->exercise((int)$own->idempresa), $this->exercise((int)$other->idempresa)];
        // the plugin uses its models before it has any rows
        $thing = self::THING;
        $line = self::LINE;
        new $thing();
        new $line();
        $dataBase = new DataBase();
        $dataBase->exec("INSERT INTO mc_test_things (id, codejercicio) VALUES (1, '" . $ownYear . "')");
        $dataBase->exec("INSERT INTO mc_test_things (id, codejercicio) VALUES (2, '" . $otherYear . "')");
        $dataBase->exec('INSERT INTO mc_test_lines (id, idthing) VALUES (10, 1)');
        $dataBase->exec('INSERT INTO mc_test_lines (id, idthing) VALUES (20, 2)');

        $ids = static function (string $class, array $where): array {
            return array_map(static fn ($row) => (int)$row->id, $class::all($where));
        };
        $companyId = (int)$own->idempresa;
        self::assertSame([1], $ids(self::THING, OwnershipRegistry::companyWhere('McTestThing', $companyId)));
        self::assertSame([10], $ids(self::LINE, OwnershipRegistry::companyWhere('McTestLine', $companyId)));

        // writes are checked against the active company
        $this->useCompanyContext($companyId, 'tester');
        $line = (self::LINE)::find(10);
        self::assertTrue(CompanyWritePolicy::check($line));
        $line->idthing = 2;
        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($line);
    }

    private function exercise(int $companyId): string
    {
        $exercise = new Ejercicio();
        $exercise->codejercicio = 'T' . random_int(100, 999);
        $exercise->idempresa = $companyId;
        $exercise->nombre = 'MultiCompany test ' . $exercise->codejercicio;
        $exercise->fechainicio = '01-01-2090';
        $exercise->fechafin = '31-12-2090';
        CompanyContext::withoutContext(static function () use ($exercise) {
            self::assertTrue($exercise->save());
        });
        $this->cleanup[] = $exercise;

        return $exercise->codejercicio;
    }
}

abstract class McTestListPage extends \FacturaScripts\Core\Lib\ExtendedController\ListController
{
}

abstract class McTestEditPage extends \FacturaScripts\Core\Lib\ExtendedController\EditController
{
}

abstract class McTestOwnPage extends \FacturaScripts\Core\Template\Controller
{
}
