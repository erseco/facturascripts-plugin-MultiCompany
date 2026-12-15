<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\MultiCompanyDemoRecord;
use FacturaScripts\Dinamic\Model\Role;
use FacturaScripts\Dinamic\Model\RoleAccess;
use FacturaScripts\Dinamic\Model\User;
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
        $realCompany->nombre = 'Atlántico Demo, S.L.';
        $realCompany->cifnif = 'B38000001';
        $realCompany->direccion = 'Calle Real 99';
        self::assertTrue($realCompany->save());

        $realUser = new User();
        $realUser->nick = 'mc_demo_contable';
        $realUser->email = 'real-accountant@example.com';
        $realUser->admin = false;
        $realUser->enabled = false;
        $realUser->setPassword('RealPassword1!');
        self::assertTrue($realUser->save());
        $this->cleanup[] = $realUser;

        $realRole = new Role();
        $realRole->codrole = 'MCDemo';
        $realRole->descripcion = 'Real role that must not be touched';
        self::assertTrue($realRole->save());
        $this->cleanup[] = $realRole;

        $realAccess = new RoleAccess();
        $realAccess->codrole = $realRole->codrole;
        $realAccess->pagename = 'ListCliente';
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
        ];
        $roleDescription = $realRole->descripcion;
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

        $realCompany = new Empresa();
        $realCompany->load((int)$companySnapshot['idempresa']);
        foreach (['nombre', 'cifnif', 'direccion', 'mc_color'] as $field) {
            self::assertSame($companySnapshot[$field], $realCompany->{$field}, 'real company modified: ' . $field);
        }

        $realUser = new User();
        $realUser->load('mc_demo_contable');
        self::assertSame($userSnapshot['admin'], $realUser->admin, 'real user admin flag modified');
        self::assertSame($userSnapshot['email'], $realUser->email, 'real user email modified');
        self::assertSame($userSnapshot['enabled'], $realUser->enabled, 'real user enabled flag modified');
        self::assertSame($userSnapshot['homepage'], $realUser->homepage, 'real user homepage modified');

        $realRole = new Role();
        $realRole->load('MCDemo');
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
        self::assertNotNull(MultiCompanyDemoRecord::findRecord('user', 'contable'));
        self::assertNotNull(MultiCompanyDemoRecord::findRecord('role', 'demo'));
        self::assertNotNull(MultiCompanyDemoRecord::findRecord('attachment', 'atlantico'));
    }
}
