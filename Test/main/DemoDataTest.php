<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\DbQuery;
use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\MultiCompanyDemoRecord;
use FacturaScripts\Dinamic\Model\Role;
use FacturaScripts\Dinamic\Model\RoleAccess;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\MultiCompany\Lib\Catalog;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

final class DemoDataTest extends TestCase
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

    public function testProvisioningNeverModifiesRealRecordsAndIsIdempotent(): void
    {
        $realCompany = $this->createCompany('REAL', '#123456');

        $realUser = $this->createUser();
        $realUser->enabled = false;
        self::assertTrue($realUser->save());

        $realRole = new Role();
        $realRole->codrole = 'R' . random_int(100000, 999999);
        $realRole->descripcion = 'Real role that must not be touched';
        self::assertTrue($realRole->save());
        $this->cleanup[] = $realRole;

        $realAccess = new RoleAccess();
        $realAccess->codrole = $realRole->codrole;
        $realAccess->pagename = 'ListProveedor';
        $realAccess->allowexport = true;
        self::assertTrue($realAccess->save());
        $this->cleanup[] = $realAccess;

        $attachmentName = 'real-atlantico-' . random_int(1000, 9999) . '.png';
        copy(FS_FOLDER . '/Plugins/MultiCompany/Assets/IMG/atlantico.png', FS_FOLDER . '/MyFiles/' . $attachmentName);
        $realAttachment = new AttachedFile();
        $realAttachment->path = $attachmentName;
        $realAttachment->date = date('Y-m-d');
        $realAttachment->hour = date('H:i:s');
        self::assertTrue($realAttachment->save());
        $this->cleanup[] = $realAttachment;

        $companySnapshot = $realCompany->toArray();
        $userSnapshot = [
            'admin' => $realUser->admin,
            'email' => $realUser->email,
            'enabled' => $realUser->enabled,
            'homepage' => $realUser->homepage,
            'nick' => $realUser->nick,
        ];
        $roleDescription = $realRole->descripcion;
        $realRoleCode = $realRole->codrole;
        $accessCount = RoleAccess::count([\FacturaScripts\Core\Where::eq('codrole', $realRole->codrole)]);
        $attachmentSnapshot = ['idfile' => $realAttachment->idfile, 'path' => $realAttachment->path];

        DemoData::install();
        $companiesAfterFirstRun = Empresa::count();
        $assignmentsAfterFirstRun = \FacturaScripts\Dinamic\Model\MultiCompanyUserCompany::count();
        $registryEntries = MultiCompanyDemoRecord::count();

        DemoData::install();

        self::assertSame($companiesAfterFirstRun, Empresa::count(), 'demo provisioning is not idempotent');
        self::assertSame(
            $assignmentsAfterFirstRun,
            \FacturaScripts\Dinamic\Model\MultiCompanyUserCompany::count(),
            'assignments are not idempotent'
        );
        self::assertSame($registryEntries, MultiCompanyDemoRecord::count(), 'registry is not idempotent');

        $catalog = ['customer' => 'codcliente', 'supplier' => 'codproveedor', 'product' => 'idproducto'];
        foreach ($catalog as $type => $key) {
            $shared = MultiCompanyDemoRecord::findRecord($type, 'demo');
            self::assertSame(4, DbQuery::table(Catalog::TABLE)->whereEq($key, $shared->idrecord)->count());
            foreach (['atlantico', 'base', 'norte', 'teide'] as $name) {
                $company = MultiCompanyDemoRecord::findRecord('company', $name);
                $record = MultiCompanyDemoRecord::findRecord($type, $name);
                self::assertNotNull($record);
                $links = DbQuery::table(Catalog::TABLE)->whereEq($key, $record->idrecord)->get();
                self::assertCount(1, $links);
                self::assertSame((int)$company->idrecord, (int)$links[0]['idempresa']);
            }
        }

        $realCompany = new Empresa();
        $realCompany->load((int)$companySnapshot['idempresa']);
        foreach (['nombre', 'cifnif', 'direccion', 'mc_color'] as $field) {
            self::assertSame($companySnapshot[$field], $realCompany->{$field}, 'real company modified: ' . $field);
        }

        $realUser = new User();
        $realUser->load($userSnapshot['nick']);
        self::assertSame($userSnapshot['admin'], $realUser->admin, 'real user admin flag modified');
        self::assertSame($userSnapshot['email'], $realUser->email, 'real user email modified');
        self::assertSame($userSnapshot['enabled'], $realUser->enabled, 'real user enabled flag modified');
        self::assertSame($userSnapshot['homepage'], $realUser->homepage, 'real user homepage modified');

        $realRole = new Role();
        $realRole->load($realRoleCode);
        self::assertSame($roleDescription, $realRole->descripcion, 'real role modified');
        self::assertSame(
            $accessCount,
            RoleAccess::count([\FacturaScripts\Core\Where::eq('codrole', $realRole->codrole)]),
            'real role accesses modified'
        );

        $realAttachment = new AttachedFile();
        $realAttachment->load((int)$attachmentSnapshot['idfile']);
        self::assertSame($attachmentSnapshot['path'], $realAttachment->path, 'real attachment modified');
        self::assertTrue($realAttachment->exists());

        self::assertNotNull(MultiCompanyDemoRecord::findRecord('company', 'atlantico'));
        self::assertNotNull(MultiCompanyDemoRecord::findRecord('user', 'atlantico'));
        self::assertNotNull(MultiCompanyDemoRecord::findRecord('role', 'demo'));
        self::assertNotNull(MultiCompanyDemoRecord::findRecord('attachment', 'atlantico'));
    }
}
