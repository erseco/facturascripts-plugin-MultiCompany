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
use FacturaScripts\Core\Lib\ExtendedController\ListView;
use FacturaScripts\Plugins\MultiCompany\Init;
use FacturaScripts\Plugins\MultiCompany\Lib\ActionPolicy;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyScope;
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

    private const DUAL = 'FacturaScripts\\Dinamic\\Model\\McTestDual';
    private const LINE = 'FacturaScripts\\Dinamic\\Model\\McTestLine';
    private const NESTED = 'FacturaScripts\\Dinamic\\Model\\McTestNested';
    private const THING = 'FacturaScripts\\Dinamic\\Model\\McTestThing';
    private const TABLES = [
        'mc_test_things' => ['codejercicio' => 'character varying(4)'],
        'mc_test_lines' => ['idthing' => 'integer'],
        'mc_test_nested' => ['idline' => 'integer'],
        'mc_test_duals' => ['idempresa' => 'integer', 'codejercicio' => 'character varying(4)'],
    ];

    public static function setUpBeforeClass(): void
    {
        // the tables of a plugin, as its Table/*.xml files would create them
        foreach (self::TABLES as $table => $columns) {
            $xml = '';
            foreach ($columns as $name => $type) {
                $xml .= '<column><name>' . $name . '</name><type>' . $type . '</type></column>';
            }
            file_put_contents(
                Tools::folder('Dinamic', 'Table', $table . '.xml'),
                '<?xml version="1.0" encoding="UTF-8"?><table>'
                . '<column><name>id</name><type>integer</type><null>NO</null></column>'
                . $xml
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
            class_alias(get_class(new class extends ModelClass {
                use ModelTrait;

                public $id;
                public $idline;

                public static function primaryColumn(): string
                {
                    return 'id';
                }

                public static function tableName(): string
                {
                    return 'mc_test_nested';
                }

                public function modelClassName(): string
                {
                    return 'McTestNested';
                }
            }), self::NESTED);
            class_alias(get_class(new class extends ModelClass {
                use ModelTrait;

                public $codejercicio;
                public $id;
                public $idempresa;

                public static function primaryColumn(): string
                {
                    return 'id';
                }

                public static function tableName(): string
                {
                    return 'mc_test_duals';
                }

                public function modelClassName(): string
                {
                    return 'McTestDual';
                }
            }), self::DUAL);
        }

        // plugin pages: built on the native list and edit controllers, or on their own
        $pages = [
            'ListMcTestThing' => \FacturaScripts\Core\Controller\ListCliente::class,
            'ListMcTestShared' => \FacturaScripts\Core\Controller\ListCliente::class,
            'EditMcTestLine' => \FacturaScripts\Core\Controller\EditCliente::class,
            'ListMcTestLine' => \FacturaScripts\Core\Controller\Dashboard::class,
        ];
        foreach ($pages as $page => $class) {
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
                'McTestDual' => 'company',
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
        // before any use of the models their tables do not exist yet: reading the owner creates them
        foreach (array_keys(self::TABLES) as $table) {
            self::assertFalse((new DataBase())->tableExists($table), $table);
        }
        self::assertSame(['McTestThing', 'idthing'], OwnershipRegistry::parentOf('McTestLine'));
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

    public function testParentsMustLeadToAnOwnerWithoutLoops(): void
    {
        $models = ['McTestOfShared', 'McTestOfMissing', 'McTestLoopA', 'McTestLoopB'];
        // a child model that does not exist is not supported either
        $models[] = 'McTestOfInvoice';
        foreach ($models as $model) {
            self::assertNull(OwnershipRegistry::parentOf($model), $model);
            self::assertSame(OwnershipRegistry::UNSUPPORTED, OwnershipRegistry::forModel($model), $model);
        }

        // Even when all the columns exist, a circular declaration must fail closed.
        PluginDeclarations::setForTesting(['models' => [
            'McTestLine' => ['parent' => 'McTestNested', 'key' => 'idthing'],
            'McTestNested' => ['parent' => 'McTestLine', 'key' => 'idline'],
        ]]);
        self::assertNull(OwnershipRegistry::parentOf('McTestNested'));
        self::assertSame(OwnershipRegistry::UNSUPPORTED, OwnershipRegistry::forModel('McTestLine'));

        PluginDeclarations::setForTesting(['models' => [
            'McTestThing' => 'company',
            'McTestLine' => ['parent' => 'McTestThing', 'key' => 'idthing'],
            'McTestNested' => ['parent' => 'McTestLine', 'key' => 'idline'],
            'McTestDual' => ['parent' => 'McTestNested', 'key' => 'idempresa'],
        ]]);
        self::assertNull(OwnershipRegistry::parentOf('McTestDual'));
        self::assertSame(OwnershipRegistry::UNSUPPORTED, OwnershipRegistry::forModel('McTestDual'));

        // a core document is a valid parent
        PluginDeclarations::setForTesting(['models' => [
            'McTestLine' => ['parent' => 'FacturaCliente', 'key' => 'idthing'],
        ]]);
        self::assertSame(['FacturaCliente', 'idthing'], OwnershipRegistry::parentOf('McTestLine'));
        self::assertSame(OwnershipRegistry::INDIRECT, OwnershipRegistry::forModel('McTestLine'));
    }

    public function testInvalidDeclarationsFailClosed(): void
    {
        $company = $this->createCompany('MDI');
        PluginDeclarations::setForTesting([
            'controllers' => ['ListMcTestThing' => null, 'ListCliente' => 'company', 'EditCliente' => 'admin'],
            'models' => [
                'McTestThing' => 'company',
                // the foreign key is not a column of the child table
                'McTestLine' => ['parent' => 'McTestThing', 'key' => 'idnothing'],
            ],
        ]);

        self::assertNull(OwnershipRegistry::parentOf('McTestLine'));
        self::assertSame(OwnershipRegistry::UNSUPPORTED, OwnershipRegistry::forModel('McTestLine'));
        // a restricted user never reaches a query on it
        $this->useCompanyContext((int)$company->idempresa, 'tester');
        self::assertFalse(CompanyScope::prepareView(new ListView('ListMcTestLine', 'lines', self::LINE, '')));

        // contradicting plugins (null) never fall back to the inference from the page name
        self::assertSame(ControllerPolicy::UNSUPPORTED, ControllerPolicy::policyFor('ListMcTestThing'));
        // core controllers keep their policy
        self::assertSame(ControllerPolicy::SHARED, ControllerPolicy::policyFor('ListCliente'));
        self::assertSame(ControllerPolicy::SHARED, ControllerPolicy::policyFor('EditCliente'));
    }

    public function testRecordsWithCompanyAndYearNeedBoth(): void
    {
        $own = $this->createCompany('MDC');
        $other = $this->createCompany('MDD');
        [$ownYear, $otherYear] = [$this->exercise((int)$own->idempresa), $this->exercise((int)$other->idempresa)];
        new (self::DUAL)();
        $dataBase = new DataBase();
        $dataBase->exec('INSERT INTO mc_test_duals (id, idempresa, codejercicio) VALUES '
            . '(1, ' . (int)$own->idempresa . ", '" . $ownYear . "'), "
            . '(2, ' . (int)$own->idempresa . ", '" . $otherYear . "')");

        self::assertSame(OwnershipRegistry::DIRECT, OwnershipRegistry::forModel('McTestDual'));
        $rows = (self::DUAL)::all(OwnershipRegistry::companyWhere('McTestDual', (int)$own->idempresa));
        self::assertSame([1], array_map(static fn ($row) => (int)$row->id, $rows));

        // and a write cannot mix them either
        $this->useCompanyContext((int)$own->idempresa, 'tester');
        $this->expectException(KernelException::class);
        CompanyWritePolicy::check((self::DUAL)::find(2));
    }

    /** The examples the CI also checks with the JSON Schema. */
    public function testContractExamples(): void
    {
        $folder = FS_FOLDER . '/Plugins/MultiCompany/Test/declarations/';
        foreach (glob($folder . 'valid/*.json') as $file) {
            self::assertSame([], PluginDeclarations::problemsInJson((string)file_get_contents($file)), basename($file));
        }
        foreach (glob($folder . 'invalid/*.json') as $file) {
            self::assertNotEmpty(PluginDeclarations::problemsInJson((string)file_get_contents($file)), basename($file));
        }
        // an empty object is a valid file or section, an empty list is not (they decode alike)
        self::assertSame([], PluginDeclarations::problemsInJson('{}'));
        self::assertSame([], PluginDeclarations::problemsInJson('{"models": {}, "actions": {}}'));
        self::assertNotEmpty(PluginDeclarations::problemsInJson('[]'));
        self::assertNotEmpty(PluginDeclarations::problemsInJson('{"actions": []}'));
        self::assertNotEmpty(PluginDeclarations::problemsInJson('{"models": '));
        // JSON numbers compare by value, as in the schema; anything else is another version
        self::assertSame([], PluginDeclarations::problemsInJson('{"version": 1.0}'));
        foreach (['"1"', 'true', '2', '0.9'] as $version) {
            self::assertNotEmpty(PluginDeclarations::problemsInJson('{"version": ' . $version . '}'), $version);
        }
        self::assertGreaterThanOrEqual(10, count(glob($folder . 'invalid/*.json')));
    }

    /** What cannot be trusted is kept as null, so it also voids another plugin's declaration. */
    public function testUntrustedDeclarationsFailClosed(): void
    {
        $models = ['McTestHeader' => 'shared'];
        $valid = ['version' => 1, 'models' => $models, 'controllers' => ['McTestPage' => 'company']];
        $future = ['version' => 2, 'models' => $models, 'controllers' => ['McTestOther' => 'public']];
        self::assertSame(
            ['models' => ['McTestHeader' => null], 'controllers' => ['McTestOther' => null]],
            PluginDeclarations::trusted($future)
        );
        self::assertNotEmpty(PluginDeclarations::problems($future));

        foreach ([[$valid, $future], [$future, $valid]] as [$first, $second]) {
            $merged = PluginDeclarations::merge(
                PluginDeclarations::merge([], PluginDeclarations::trusted($first)),
                PluginDeclarations::trusted($second)
            );
            self::assertNull($merged['models']['McTestHeader']);
            self::assertSame('company', $merged['controllers']['McTestPage']);
        }

        // an unknown section is reported, and the known sections of the file still count
        $extra = ['version' => 1, 'models' => ['McTestHeader' => 'company'], 'extra' => ['x' => 1]];
        self::assertNotEmpty(PluginDeclarations::problems($extra));
        self::assertSame(['models' => ['McTestHeader' => 'company']], PluginDeclarations::trusted($extra));

        // one invalid entry does not void the valid ones of the same file
        $mixed = PluginDeclarations::trusted([
            'models' => ['McTestHeader' => 'company', 'McTestLine' => ['parent' => 'McTestHeader']],
            'actions' => ['EditMcTest' => ['ok-action'], 'ListMcTest' => 'not-a-list'],
        ]);
        self::assertSame('company', $mixed['models']['McTestHeader']);
        self::assertNull($mixed['models']['McTestLine']);
        self::assertSame(['ok-action'], $mixed['actions']['EditMcTest']);
        self::assertNull($mixed['actions']['ListMcTest']);

        // the administrator learns why
        PluginDeclarations::setForTesting(null);
        self::assertSame([], PluginDeclarations::report()['MultiCompany'] ?? []);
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

        // the same parent declaration written in another property order is the same declaration
        $merged = PluginDeclarations::merge(
            PluginDeclarations::merge([], PluginDeclarations::trusted(
                ['models' => ['McLine' => ['parent' => 'McA', 'key' => 'ida']]]
            )),
            PluginDeclarations::trusted(['models' => ['McLine' => ['key' => 'ida', 'parent' => 'McA']]])
        );
        self::assertSame(['key' => 'ida', 'parent' => 'McA'], $merged['models']['McLine']);
        $merged = PluginDeclarations::merge($merged, PluginDeclarations::trusted(
            ['models' => ['McLine' => ['key' => 'idb', 'parent' => 'McA']]]
        ));
        self::assertNull($merged['models']['McLine'], 'another key is another declaration');

        // a conflict stays denied whatever the loading order, and a third plugin cannot restore it
        $orders = [['company', 'shared', 'company'], ['shared', 'company', 'company'], ['company', 'company', 'admin']];
        foreach ($orders as $order) {
            $merged = [];
            foreach ($order as $ownership) {
                $merged = PluginDeclarations::merge($merged, ['models' => ['McC' => $ownership]]);
            }
            self::assertNull($merged['models']['McC'], implode(',', $order));
        }
    }

    /** The guards that Init registers protect the native persistence of plugin models. */
    public function testNativePersistenceOfDeclaredModelsIsGuarded(): void
    {
        $own = $this->createCompany('MDP');
        $other = $this->createCompany('MDQ');
        $ownYear = $this->exercise((int)$own->idempresa);
        $ownYear2 = $this->exercise((int)$own->idempresa, 2091);
        $otherYear = $this->exercise((int)$other->idempresa);
        $dataBase = new DataBase();
        new (self::THING)();
        new (self::LINE)();
        $dataBase->exec("INSERT INTO mc_test_things (id, codejercicio) VALUES (2, '" . $otherYear . "')");
        $dataBase->exec('INSERT INTO mc_test_lines (id, idthing) VALUES (20, 2)');

        $init = (new \ReflectionClass(Init::class))->newInstanceWithoutConstructor();
        $loaded = new \ReflectionProperty(Init::class, 'guardsLoaded');
        $loaded->setAccessible(true);
        $loaded->setValue(null, false);
        $load = new \ReflectionMethod(Init::class, 'loadModelGuards');
        $load->setAccessible(true);
        $load->invoke($init);

        $this->useCompanyContext((int)$own->idempresa, 'tester');
        $value = static function (string $sql) use ($dataBase) {
            return $dataBase->select($sql)[0]['v'] ?? null;
        };
        $denied = function (callable $write): void {
            try {
                $write();
                self::fail('the write was not refused');
            } catch (KernelException $exception) {
                $this->addToAssertionCount(1);
            }
        };

        // create, update and delete in the active company
        $thing = new (self::THING)();
        $thing->id = 1;
        $thing->codejercicio = $ownYear;
        self::assertTrue($thing->save());
        $thing->codejercicio = $ownYear2;
        self::assertTrue($thing->save());
        self::assertSame($ownYear2, $value('SELECT codejercicio AS v FROM mc_test_things WHERE id = 1'));
        $line = new (self::LINE)();
        $line->id = 10;
        $line->idthing = 1;
        self::assertTrue($line->save());

        // another company's records cannot be changed or deleted
        $foreign = (self::THING)::find(2);
        $foreign->codejercicio = $ownYear;
        $denied(static fn () => $foreign->save());
        self::assertSame($otherYear, $value('SELECT codejercicio AS v FROM mc_test_things WHERE id = 2'));
        $denied(static fn () => (self::THING)::find(2)->delete());
        $denied(static fn () => (self::LINE)::find(20)->delete());
        self::assertSame(1, (int)$value('SELECT COUNT(*) AS v FROM mc_test_things WHERE id = 2'));
        self::assertSame(1, (int)$value('SELECT COUNT(*) AS v FROM mc_test_lines WHERE id = 20'));

        // nor created in it, nor can a line move to a parent of another company
        $intruder = new (self::THING)();
        $intruder->id = 3;
        $intruder->codejercicio = $otherYear;
        $denied(static fn () => $intruder->save());
        self::assertSame(0, (int)$value('SELECT COUNT(*) AS v FROM mc_test_things WHERE id = 3'));
        $line->idthing = 2;
        $denied(static fn () => $line->save());
        self::assertSame(1, (int)$value('SELECT idthing AS v FROM mc_test_lines WHERE id = 10'));

        self::assertTrue((self::LINE)::find(10)->delete());
        self::assertTrue((self::THING)::find(1)->delete());
        self::assertSame(0, (int)$value('SELECT COUNT(*) AS v FROM mc_test_things WHERE id = 1'));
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
        new (self::NESTED)();
        $dataBase = new DataBase();
        $dataBase->exec("INSERT INTO mc_test_things (id, codejercicio) VALUES (1, '" . $ownYear . "')");
        $dataBase->exec("INSERT INTO mc_test_things (id, codejercicio) VALUES (2, '" . $otherYear . "')");
        $dataBase->exec('INSERT INTO mc_test_lines (id, idthing) VALUES (10, 1)');
        $dataBase->exec('INSERT INTO mc_test_lines (id, idthing) VALUES (20, 2)');
        $dataBase->exec('INSERT INTO mc_test_nested (id, idline) VALUES (100, 10), (200, 20)');

        $ids = static function (string $class, array $where): array {
            return array_map(static fn ($row) => (int)$row->id, $class::all($where));
        };
        $companyId = (int)$own->idempresa;
        self::assertSame([1], $ids(self::THING, OwnershipRegistry::companyWhere('McTestThing', $companyId)));
        self::assertSame([10], $ids(self::LINE, OwnershipRegistry::companyWhere('McTestLine', $companyId)));
        self::assertSame([100], $ids(self::NESTED, OwnershipRegistry::companyWhere('McTestNested', $companyId)));
        self::assertSame(
            [200],
            $ids(self::NESTED, OwnershipRegistry::companyWhere('McTestNested', (int)$other->idempresa))
        );

        // writes are checked against the active company
        $this->useCompanyContext($companyId, 'tester');
        self::assertTrue(CompanyWritePolicy::check((self::NESTED)::find(100)));
        try {
            CompanyWritePolicy::check((self::NESTED)::find(200));
            self::fail('A nested record of another company cannot be modified');
        } catch (KernelException $exception) {
            self::assertNotSame('', $exception->getMessage());
        }
        $line = (self::LINE)::find(10);
        self::assertTrue(CompanyWritePolicy::check($line));
        $line->idthing = 2;
        $this->expectException(KernelException::class);
        CompanyWritePolicy::check($line);
    }

    private function exercise(int $companyId, int $year = 2090): string
    {
        $exercise = new Ejercicio();
        do {
            $exercise->codejercicio = 'T' . random_int(100, 999);
        } while (null !== Ejercicio::find($exercise->codejercicio));
        $exercise->idempresa = $companyId;
        $exercise->nombre = 'MultiCompany test ' . $exercise->codejercicio;
        $exercise->fechainicio = '01-01-' . $year;
        $exercise->fechafin = '31-12-' . $year;
        CompanyContext::withoutContext(static function () use ($exercise) {
            self::assertTrue($exercise->save());
        });
        $this->cleanup[] = $exercise;

        return $exercise->codejercicio;
    }
}
