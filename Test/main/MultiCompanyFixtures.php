<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Session;
use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\MultiCompanyUserCompany;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;

/**
 * Shared fixtures for MultiCompany integration tests.
 */
trait MultiCompanyFixtures
{
    /** @var object[] */
    protected $cleanup = [];

    /** @var mixed */
    protected $originalSessionUser;

    protected function setUpFixtures(): void
    {
        if (class_exists('\\FacturaScripts\\Plugins\\MultiCompany\\Init')) {
            (new \FacturaScripts\Plugins\MultiCompany\Init())->init();
        }

        $this->originalSessionUser = Session::get('user');
        $this->cleanup = [];
        CompanyContext::reset();
    }

    protected function tearDownFixtures(): void
    {
        Session::set('user', $this->originalSessionUser);
        CompanyContext::reset();
        $_POST = [];

        foreach (array_reverse($this->cleanup) as $model) {
            try {
                $model->delete();
            } catch (\Throwable $exception) {
                // best effort cleanup
            }
        }
        $this->cleanup = [];
    }

    protected function assign(User $user, Empresa $company): MultiCompanyUserCompany
    {
        $assignment = new MultiCompanyUserCompany();
        $assignment->nick = $user->nick;
        $assignment->idempresa = $company->idempresa;
        $this->assertTrue($assignment->save(), 'assignment-cant-save');
        $this->cleanup[] = $assignment;

        return $assignment;
    }

    /**
     * A primary key nobody uses yet: saving a model with a taken key updates
     * that record instead of creating a new one.
     */
    protected function freeCode(string $modelClass, string $prefix, int $digits): string
    {
        do {
            $code = $prefix . random_int(10 ** ($digits - 1), 10 ** $digits - 1);
        } while (null !== $modelClass::find($code));

        return $code;
    }

    protected function createAdminUser(): User
    {
        return $this->createUser(true);
    }

    protected function createCompany(string $prefix = 'MC', string $color = '#2563eb'): Empresa
    {
        $suffix = (string)random_int(100000, 999999);
        $company = new Empresa();
        $company->nombre = $prefix . ' Test Company ' . $suffix;
        $company->nombrecorto = $prefix . $suffix;
        $company->cifnif = 'B' . random_int(10000000, 99999999);
        $company->tipoidfiscal = 'CIF';
        $company->regimeniva = 'General';
        $company->codpais = 'ESP';
        $company->ciudad = 'Santa Cruz de Tenerife';
        $company->provincia = 'Santa Cruz de Tenerife';
        $company->direccion = 'Calle de Prueba 1';
        $company->codpostal = '38001';
        $company->mc_color = $color;
        $this->assertTrue($company->save(), 'company-cant-save');
        $this->cleanup[] = $company;

        return $company;
    }

    protected function createUser(bool $admin = false): User
    {
        $suffix = (string)random_int(100000, 999999);
        $user = new User();
        $user->nick = 'MCT' . $suffix;
        $user->email = 'mc' . $suffix . '@example.com';
        $user->admin = $admin;
        $user->enabled = true;
        $user->setPassword('Demo1234!');
        $user->newLogkey('127.0.0.1', 'phpunit');
        $this->assertTrue($user->save(), 'user-cant-save');
        $this->cleanup[] = $user;

        return $user;
    }

    protected function createTextFile(): AttachedFile
    {
        $name = 'multicompany-test-' . random_int(100000, 999999) . '.txt';
        $target = FS_FOLDER . '/MyFiles/' . $name;
        file_put_contents($target, 'not an image');

        $file = new AttachedFile();
        $file->path = $name;
        $file->date = date('Y-m-d');
        $file->hour = date('H:i:s');
        $this->assertTrue($file->save(), 'attached-file-cant-save');
        $this->cleanup[] = $file;

        return $file;
    }

    protected function createImageFile(): AttachedFile
    {
        $name = 'multicompany-test-' . random_int(100000, 999999) . '.png';
        $target = FS_FOLDER . '/MyFiles/' . $name;
        copy(FS_FOLDER . '/Plugins/MultiCompany/Assets/IMG/atlantico.png', $target);

        $file = new AttachedFile();
        $file->path = $name;
        $file->date = date('Y-m-d');
        $file->hour = date('H:i:s');
        $this->assertTrue($file->save(), 'attached-file-cant-save');
        $this->cleanup[] = $file;

        return $file;
    }

    protected function loginAs(User $user): void
    {
        Session::set('user', $user);
    }

    protected function useCompanyContext(int $companyId, string $nick, bool $admin = false): void
    {
        CompanyContext::setForTesting([
            'company' => $companyId,
            'nick' => $nick,
            'admin' => $admin,
        ]);
    }
}
