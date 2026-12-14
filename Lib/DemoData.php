<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\MultiCompanyUserCompany;
use FacturaScripts\Dinamic\Model\Role;
use FacturaScripts\Dinamic\Model\RoleAccess;
use FacturaScripts\Dinamic\Model\RoleUser;
use FacturaScripts\Dinamic\Model\User;

/**
 * Idempotent demo dataset used by the Docker environment and the Playground.
 *
 * It only creates fictional companies, users, assignments, exercises,
 * warehouses and branding. No real personal or accounting data is used, and
 * no email is ever sent.
 */
final class DemoData
{
    public const PASSWORD = 'Demo1234!';

    /** @var array<int, array<string, string>> */
    private const COMPANIES = [
        [
            'key' => 'atlantico',
            'name' => 'Atlántico Demo, S.L.',
            'short' => 'Atlántico Demo',
            'label' => 'Atlántico',
            'cif' => 'B38000001',
            'color' => '#2563eb',
            'logo' => 'atlantico.png',
            'city' => 'Santa Cruz de Tenerife',
        ],
        [
            'key' => 'teide',
            'name' => 'Teide Demo, S.L.',
            'short' => 'Teide Demo',
            'label' => 'Teide',
            'cif' => 'B38000002',
            'color' => '#15803d',
            'logo' => 'teide.png',
            'city' => 'La Laguna',
        ],
        [
            'key' => 'norte',
            'name' => 'Norte Demo, S.L.',
            'short' => 'Norte Demo',
            'label' => 'Norte',
            'cif' => 'B38000003',
            'color' => '#b91c1c',
            'logo' => 'norte.png',
            'city' => 'Puerto de la Cruz',
        ],
    ];

    /** @return string[] */
    public static function install(): array
    {
        $messages = [];
        $companies = [];
        foreach (self::COMPANIES as $index => $data) {
            $company = self::ensureCompany($data, 0 === $index);
            if (null === $company) {
                $messages[] = 'Could not create company: ' . $data['short'];
                continue;
            }

            $companies[$data['key']] = $company;
            self::ensureBranding($company, $data);
            self::ensureExercise($company, $data['key']);
            self::ensureWarehouse($company, $data);
            $messages[] = 'Company ready: ' . $data['short'];
        }

        self::ensureUser('contable', false, ['atlantico', 'teide'], $companies);
        self::ensureUser('restringido', false, ['norte'], $companies);
        self::ensureUser('sinempresa', false, [], $companies);
        self::ensureRole();
        $messages[] = 'Users ready: contable (Atlántico + Teide), restringido (Norte), sinempresa (none)';

        return $messages;
    }

    /**
     * Creates a role with access to the pages used in the demo, so the demo
     * users can browse company-scoped lists without being administrators.
     */
    private static function ensureRole(): void
    {
        $role = new Role();
        if (false === $role->load('Demo')) {
            $role = new Role();
            $role->codrole = 'Demo';
            $role->descripcion = 'MultiCompany demo';
            $role->save();
        }

        $pages = ['ListAlmacen', 'ListAsiento', 'ListEjercicio', 'ListFacturaCliente', 'ListFacturaProveedor'];
        foreach ($pages as $page) {
            $access = RoleAccess::findWhere([
                Where::eq('codrole', 'Demo'),
                Where::eq('pagename', $page),
            ]);
            if (null !== $access) {
                continue;
            }

            $access = new RoleAccess();
            $access->codrole = 'Demo';
            $access->pagename = $page;
            $access->allowexport = true;
            $access->allowupdate = false;
            $access->allowdelete = false;
            $access->allowimport = false;
            $access->save();
        }

        foreach (['contable', 'restringido', 'sinempresa'] as $nick) {
            $roleUser = RoleUser::findWhere([
                Where::eq('codrole', 'Demo'),
                Where::eq('nick', $nick),
            ]);
            if (null !== $roleUser) {
                continue;
            }

            $roleUser = new RoleUser();
            $roleUser->codrole = 'Demo';
            $roleUser->nick = $nick;
            $roleUser->save();
        }
    }

    private static function ensureBranding(Empresa $company, array $data): void
    {
        $company->mc_color = $data['color'];
        $company->mc_label = $data['label'];
        $company->mc_display_name = $data['short'];
        $company->mc_idlogo = self::ensureLogo($data['logo']);
        $company->save();
    }

    private static function ensureCompany(array $data, bool $reuseDefault): ?Empresa
    {
        $company = Empresa::findWhere([Where::eq('nombre', $data['name'])]);
        if (null !== $company) {
            return $company;
        }

        $company = new Empresa();
        if ($reuseDefault) {
            // the wizard creates the first company; the demo renames it
            $default = new Empresa();
            if ($default->load((int)Tools::settings('default', 'idempresa', 1))) {
                $company = $default;
            }
        }

        $company->nombre = $data['name'];
        $company->nombrecorto = $data['short'];
        $company->cifnif = $data['cif'];
        $company->tipoidfiscal = 'CIF';
        $company->regimeniva = $company->regimeniva ?: 'General';
        $company->codpais = $company->codpais ?: 'ESP';
        $company->ciudad = $data['city'];
        $company->provincia = $company->provincia ?: $data['city'];
        $company->direccion = $company->direccion ?: 'Calle Demo 1';
        $company->codpostal = $company->codpostal ?: '38001';
        $company->personafisica = false;

        return $company->save() ? $company : null;
    }

    private static function ensureExercise(Empresa $company, string $key): void
    {
        $exercise = Ejercicio::findWhere([Where::eq('idempresa', $company->idempresa)]);
        if (null !== $exercise) {
            return;
        }

        $codes = ['atlantico' => 'AT26', 'teide' => 'TE26', 'norte' => 'NO26'];
        $code = $codes[$key] ?? strtoupper(substr($key, 0, 2)) . '26';
        if (null !== Ejercicio::find($code)) {
            $code = strtoupper(substr($key, 0, 1)) . (string)random_int(10, 99);
        }

        $exercise = new Ejercicio();
        $exercise->codejercicio = $code;
        $exercise->idempresa = $company->idempresa;
        $exercise->nombre = 'Ejercicio ' . date('Y');
        $exercise->fechainicio = date('Y') . '-01-01';
        $exercise->fechafin = date('Y') . '-12-31';
        $exercise->longsubcuenta = 10;
        $exercise->save();
    }

    private static function ensureLogo(string $fileName): int
    {
        $attached = AttachedFile::findWhere([Where::eq('filename', $fileName)]);
        if (null !== $attached) {
            return (int)$attached->idfile;
        }

        $source = FS_FOLDER . '/Plugins/MultiCompany/Assets/IMG/' . $fileName;
        $target = FS_FOLDER . '/MyFiles/' . $fileName;
        if (false === is_file($source) || false === Tools::folderCheckOrCreate(FS_FOLDER . '/MyFiles')) {
            return 0;
        }

        if (false === copy($source, $target)) {
            return 0;
        }

        $attached = new AttachedFile();
        $attached->path = $fileName;
        $attached->date = date('Y-m-d');
        $attached->hour = date('H:i:s');

        return $attached->save() ? (int)$attached->idfile : 0;
    }

    /** @param array<string, Empresa> $companies */
    private static function ensureUser(string $nick, bool $admin, array $companyKeys, array $companies): void
    {
        $user = new User();
        if (false === $user->load($nick)) {
            $user = new User();
            $user->nick = $nick;
            $user->email = $nick . '@example.com';
            $user->setPassword(self::PASSWORD);
        }

        $user->admin = $admin;
        $user->enabled = true;
        if (false === $admin) {
            $user->homepage = 'MultiCompanyHome';
        }
        $user->save();

        foreach ($companyKeys as $key) {
            if (false === isset($companies[$key])) {
                continue;
            }

            $assignment = MultiCompanyUserCompany::findWhere([
                Where::eq('nick', $nick),
                Where::eq('idempresa', $companies[$key]->idempresa),
            ]);
            if (null !== $assignment) {
                continue;
            }

            $assignment = new MultiCompanyUserCompany();
            $assignment->nick = $nick;
            $assignment->idempresa = $companies[$key]->idempresa;
            $assignment->save();
        }
    }

    private static function ensureWarehouse(Empresa $company, array $data): void
    {
        $warehouse = Almacen::findWhere([Where::eq('idempresa', $company->idempresa)]);
        if (null !== $warehouse) {
            return;
        }

        $codes = ['atlantico' => 'ALAT', 'teide' => 'ALTE', 'norte' => 'ALNO'];
        $code = $codes[$data['key']] ?? strtoupper(substr($data['key'], 0, 2)) . 'AL';
        if (null !== Almacen::find($code)) {
            $code = strtoupper(substr($data['key'], 0, 1)) . (string)random_int(10, 99);
        }

        $warehouse = new Almacen();
        $warehouse->codalmacen = $code;
        $warehouse->idempresa = $company->idempresa;
        $warehouse->nombre = 'Almacén ' . $data['label'];
        $warehouse->ciudad = $data['city'];
        $warehouse->save();
    }
}
