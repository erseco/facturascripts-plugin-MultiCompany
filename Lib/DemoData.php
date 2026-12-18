<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\DataSrc\Paises;
use FacturaScripts\Core\Lib\Accounting\AccountingPlanImport;
use FacturaScripts\Core\Lib\Calculator;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Asiento;
use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\Cuenta;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\FormaPago;
use FacturaScripts\Dinamic\Model\MultiCompanyDemoRecord;
use FacturaScripts\Dinamic\Model\MultiCompanyUserCompany;
use FacturaScripts\Dinamic\Model\Partida;
use FacturaScripts\Dinamic\Model\Producto;
use FacturaScripts\Dinamic\Model\Proveedor;
use FacturaScripts\Dinamic\Model\Role;
use FacturaScripts\Dinamic\Model\RoleAccess;
use FacturaScripts\Dinamic\Model\RoleUser;
use FacturaScripts\Dinamic\Model\Serie;
use FacturaScripts\Dinamic\Model\Subcuenta;
use FacturaScripts\Dinamic\Model\User;

/**
 * Idempotent demo dataset used by the Docker environment and the Playground.
 *
 * Every record it creates is registered in multicompany_demo. Records that
 * are not registered there are never reused, renamed or modified, so a real
 * company called "Atlántico Demo" or a real user called "contable" is safe.
 */
final class DemoData
{
    public const PASSWORD = 'Demo1234!';

    private const AMOUNTS = ['atlantico' => 111.11, 'base' => 444.44, 'norte' => 333.33, 'teide' => 222.22];
    private const DEMO_EMAIL_DOMAIN = 'multicompany.demo';
    private const DEMO_PREFIX = 'mc_demo_';
    private const ROLE_PAGES = [
        'EditCliente',
        'EditProducto',
        'EditProveedor',
        'ListAlmacen',
        'ListAsiento',
        'ListCliente',
        'ListEjercicio',
        'ListFacturaCliente',
        'ListFacturaProveedor',
        'ListPais',
        'ListProducto',
        'ListProveedor',
        'TrialBalance',
        'TaxSummary',
    ];

    /** @var array<int, array<string, string>> */
    private const COMPANIES = [
        [
            'key' => 'base',
            'name' => '',
            'short' => 'Base Demo',
            'label' => 'Base',
            'cif' => '',
            'color' => '#6f42c1',
            'logo' => '',
            'city' => '',
            'default' => '1',
        ],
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

    /** Demo users and the companies assigned to them. */
    private const USERS = [
        'atlantico' => ['companies' => ['atlantico']],
        'base' => ['companies' => ['base']],
        'norte' => ['companies' => ['norte']],
        'teide' => ['companies' => ['teide']],
        'multiuser' => ['companies' => ['atlantico', 'norte']],
        'restricted' => ['companies' => []],
    ];

    /**
     * Accounts shown in the demo panel: nick, password, companies and role.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function accounts(): array
    {
        $accounts = [[
            'companies' => [Tools::trans('all')],
            'demo' => false,
            'key' => 'admin',
            'nick' => 'admin',
            'password' => 'admin',
            'role' => 'admin',
        ]];

        foreach (self::USERS as $key => $definition) {
            $registry = MultiCompanyDemoRecord::findRecord('user', $key);
            if (null === $registry) {
                continue;
            }

            $labels = [];
            foreach ($definition['companies'] as $companyKey) {
                $companyRegistry = MultiCompanyDemoRecord::findRecord('company', $companyKey);
                $company = new Empresa();
                if (null !== $companyRegistry && $company->load((int)$companyRegistry->idrecord)) {
                    $labels[] = $company->nombrecorto;
                }
            }

            $accounts[] = [
                'companies' => empty($labels) ? [Tools::trans('no-companies')] : $labels,
                'demo' => true,
                'key' => $key,
                'nick' => $registry->idrecord,
                'password' => self::PASSWORD,
                'role' => empty($definition['companies']) ? 'restricted' : 'company',
            ];
        }

        return $accounts;
    }

    /** True when the nick is a registered demo account (never a real user). */
    public static function isDemoAccount(string $nick): bool
    {
        $registry = MultiCompanyDemoRecord::findWhere([
            Where::eq('entity', 'user'),
            Where::eq('idrecord', $nick),
        ]);
        if (null === $registry) {
            return false;
        }

        $user = new User();

        return $user->load($nick) && self::isDemoUser($user);
    }

    /** @return string[] */
    public static function install(): array
    {
        $messages = [];
        $createdFiles = [];

        // make sure the empresas branding columns are visible in this process:
        // the schema may have been cached before the plugin was enabled
        \FacturaScripts\Core\Cache::delete('model-fields-Empresa');
        \FacturaScripts\Core\Cache::delete('model-Empresa-list');
        \FacturaScripts\Core\DbUpdater::rebuild();

        // the static field cache of an already loaded class survives the cache delete
        $fields = new \ReflectionProperty(Empresa::class, 'fields');
        $fields->setAccessible(true);
        $fields->setValue(null, []);
        new Empresa();

        // create the demo registry table before opening the transaction
        new MultiCompanyDemoRecord();

        $dataBase = new DataBase();
        $dataBase->connect();
        if (false === $dataBase->beginTransaction()) {
            throw new \RuntimeException('multicompany-demo-transaction-failed');
        }

        try {
            $companies = [];
            $exercises = [];
            foreach (self::COMPANIES as $data) {
                $company = self::ensureCompany($data);
                $companies[$data['key']] = $company;
                self::ensureBranding($company, $data, $createdFiles);
                $exercises[$data['key']] = self::ensureExercise($company, $data['key']);
                self::ensureWarehouse($company, $data);
                $messages[] = 'Company ready: ' . $company->nombrecorto;
            }

            $role = self::ensureRole();
            $accountantRole = self::ensureRole('accountant');
            foreach (self::USERS as $key => $definition) {
                self::ensureUser(
                    $key,
                    $definition['companies'],
                    $companies,
                    empty($definition['companies']) ? $role : $accountantRole
                );
            }
            self::removeObsoleteUsers();
            $messages[] = 'Demo users ready: ' . implode(', ', array_keys(self::USERS));

            $messages = array_merge($messages, self::ensureAccountingEntries($companies, $exercises));
            $messages = array_merge($messages, self::ensureCommercialDocuments($companies, $exercises));

            $dataBase->commit();
        } catch (\Throwable $exception) {
            $dataBase->rollback();
            foreach ($createdFiles as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }

            Tools::log()->critical('multicompany-demo-failed');
            throw $exception;
        }

        return $messages;
    }

    /** Deletes only the records registered as demo data. Used by tests and the demo reset. */
    public static function remove(): void
    {
        $records = MultiCompanyDemoRecord::all();
        $priority = [
            'invoice' => 1, 'entry' => 2, 'user' => 3, 'role' => 4,
            'customer' => 5, 'supplier' => 5, 'product' => 6, 'attachment' => 7, 'company' => 8,
        ];
        usort($records, static function ($first, $second) use ($priority) {
            return ($priority[$first->entity] ?? 9) <=> ($priority[$second->entity] ?? 9);
        });

        foreach ($records as $record) {
            // the Base demo is the installation default company: never delete it
            if ('company' === $record->entity && 'base' === $record->reference) {
                continue;
            }

            $deleted = true;
            try {
                switch ($record->entity) {
                    case 'attachment':
                        $file = new AttachedFile();
                        if ($file->load((int)$record->idrecord)) {
                            $deleted = $file->delete();
                        }
                        break;

                    case 'company':
                        $company = new Empresa();
                        if ($company->load((int)$record->idrecord)) {
                            $deleted = $company->delete();
                        }
                        break;

                    case 'supplier':
                    case 'customer':
                        $customer = 'supplier' === $record->entity ? new Proveedor() : new Cliente();
                        if ($customer->load($record->idrecord)) {
                            $deleted = $customer->delete();
                        }
                        break;

                    case 'entry':
                        $entry = new Asiento();
                        if ($entry->load((int)$record->idrecord)) {
                            $deleted = $entry->delete();
                        }
                        break;

                    case 'invoice':
                        $invoice = new FacturaCliente();
                        if ($invoice->load((int)$record->idrecord)) {
                            $deleted = $invoice->delete();
                        }
                        break;

                    case 'product':
                        $product = new Producto();
                        if ($product->load((int)$record->idrecord)) {
                            $deleted = $product->delete();
                        }
                        break;

                    case 'role':
                        $role = new Role();
                        if ($role->load($record->idrecord)) {
                            $deleted = $role->delete();
                        }
                        break;

                    case 'user':
                        $user = new User();
                        if ($user->load($record->idrecord)) {
                            $deleted = $user->delete();
                        }
                        break;
                }
            } catch (\Throwable $exception) {
                $deleted = false;
            }

            if ($deleted) {
                $record->delete();
            }
        }
    }

    private static function ensureBranding(Empresa $company, array $data, array &$createdFiles): void
    {
        $company->mc_color = $data['color'];
        $company->mc_label = $data['label'];
        $company->mc_display_name = $data['short'];
        $logoId = self::ensureLogo($data['key'], $data['logo'], $createdFiles);
        $company->mc_idlogo = $logoId > 0 ? $logoId : null;
        if (false === $company->save()) {
            throw new \RuntimeException(
                'multicompany-demo-branding-save-failed: ' . $company->nombrecorto . ' #' . $company->idempresa
            );
        }
    }

    private static function ensureCompany(array $data): Empresa
    {
        $registry = MultiCompanyDemoRecord::findRecord('company', $data['key']);
        if (null !== $registry) {
            $company = new Empresa();
            if ($company->load((int)$registry->idrecord)) {
                return $company;
            }
        }

        // The Base demo reuses the installation's default company without
        // changing its legal identity.
        if (!empty($data['default'])) {
            $company = new Empresa();
            if (false === $company->load((int)Tools::settings('default', 'idempresa', 1))) {
                throw new \RuntimeException('multicompany-demo-default-company-not-found');
            }
            MultiCompanyDemoRecord::remember('company', $data['key'], (string)$company->idempresa);

            return $company;
        }

        $company = new Empresa();
        $company->nombre = self::uniqueCompanyField('nombre', $data['name'], 100);
        $company->nombrecorto = self::uniqueCompanyField('nombrecorto', $data['short'], 32);
        $company->cifnif = self::uniqueCif($data['cif']);
        $company->tipoidfiscal = 'CIF';
        $company->regimeniva = 'General';
        $company->codpais = 'ESP';
        $company->ciudad = $data['city'];
        $company->provincia = $data['city'];
        $company->direccion = 'Calle Demo 1';
        $company->codpostal = '38001';
        $company->personafisica = false;

        if (false === $company->save()) {
            throw new \RuntimeException('multicompany-demo-company-save-failed');
        }

        MultiCompanyDemoRecord::remember('company', $data['key'], (string)$company->idempresa);

        return $company;
    }

    private static function ensureExercise(Empresa $company, string $key): Ejercicio
    {
        $exercise = Ejercicio::findWhere([Where::eq('idempresa', $company->idempresa)]);
        if (null !== $exercise) {
            return $exercise;
        }

        $exercise = new Ejercicio();
        $exercise->codejercicio = self::uniqueExerciseCode($key);
        $exercise->idempresa = $company->idempresa;
        $exercise->nombre = 'Ejercicio ' . date('Y');
        $exercise->fechainicio = date('Y') . '-01-01';
        $exercise->fechafin = date('Y') . '-12-31';
        $exercise->longsubcuenta = 10;
        if (false === $exercise->save()) {
            throw new \RuntimeException('multicompany-demo-exercise-save-failed');
        }

        return $exercise;
    }

    private static function ensureLogo(string $key, string $fileName, array &$createdFiles): int
    {
        $registry = MultiCompanyDemoRecord::findRecord('attachment', $key);
        if (null !== $registry) {
            $file = new AttachedFile();
            if ($file->load((int)$registry->idrecord) && is_file($file->getFullPath())) {
                return (int)$file->idfile;
            }
        }

        $source = FS_FOLDER . '/Plugins/MultiCompany/Assets/IMG/' . $fileName;
        if (false === is_file($source)) {
            return 0;
        }

        $targetName = 'mc-demo-' . $key . '-' . bin2hex(random_bytes(4)) . '.png';
        $target = FS_FOLDER . '/MyFiles/' . $targetName;
        Tools::folderCheckOrCreate(FS_FOLDER . '/MyFiles');
        if (false === copy($source, $target)) {
            throw new \RuntimeException('multicompany-demo-logo-copy-failed');
        }

        $file = new AttachedFile();
        $file->path = $targetName;
        $file->date = date('Y-m-d');
        $file->hour = date('H:i:s');
        if (false === $file->save()) {
            @unlink($target);
            throw new \RuntimeException('multicompany-demo-logo-save-failed');
        }

        $createdFiles[] = $file->getFullPath();
        MultiCompanyDemoRecord::remember('attachment', $key, (string)$file->idfile);

        return (int)$file->idfile;
    }

    private static function ensureRole(string $key = 'demo'): Role
    {
        $registry = MultiCompanyDemoRecord::findRecord('role', $key);
        $role = new Role();
        if (null !== $registry && $role->load($registry->idrecord)) {
            self::ensureRoleAccess($role, 'accountant' === $key);
            return $role;
        }

        $role = new Role();
        $role->codrole = self::uniqueRoleCode();
        $role->descripcion = 'MultiCompany demo ' . $key;
        if (false === $role->save()) {
            throw new \RuntimeException('multicompany-demo-role-save-failed');
        }

        MultiCompanyDemoRecord::remember('role', $key, $role->codrole);
        self::ensureRoleAccess($role, 'accountant' === $key);

        return $role;
    }

    private static function ensureRoleAccess(Role $role, bool $accountant): void
    {
        $pages = self::ROLE_PAGES;
        if ($accountant) {
            $pages = array_merge($pages, [
                'EditFacturaCliente', 'EditFacturaProveedor', 'EditAsiento', 'ListCuenta', 'EditSubcuenta',
                'ListReciboCliente', 'ListReciboProveedor', 'EditReciboCliente', 'EditReciboProveedor',
            ]);
        }
        foreach ($pages as $page) {
            $access = RoleAccess::findWhere([
                Where::eq('codrole', $role->codrole),
                Where::eq('pagename', $page),
            ]);
            if (null !== $access) {
                continue;
            }

            $access = new RoleAccess();
            $access->codrole = $role->codrole;
            $access->pagename = $page;
            $access->allowexport = true;
            $access->allowupdate = $accountant;
            $access->allowdelete = false;
            $access->allowimport = false;
            if (false === $access->save()) {
                throw new \RuntimeException('multicompany-demo-role-access-save-failed');
            }
        }
    }

    /** @param array<string, Empresa> $companies */
    private static function ensureUser(string $key, array $companyKeys, array $companies, Role $role): User
    {
        $registry = MultiCompanyDemoRecord::findRecord('user', $key);
        $user = new User();
        if (null !== $registry && $user->load($registry->idrecord) && self::isDemoUser($user)) {
            $user->enabled = true;
            $user->admin = false;
            $user->homepage = 'MultiCompanyHome';
            if (false === $user->save()) {
                throw new \RuntimeException('multicompany-demo-user-update-failed');
            }
        } else {
            $user = new User();
            $user->nick = self::uniqueUserNick(self::DEMO_PREFIX . $key);
            $user->email = $user->nick . '@' . self::DEMO_EMAIL_DOMAIN;
            $user->admin = false;
            $user->enabled = true;
            $user->homepage = 'MultiCompanyHome';
            if (false === $user->setPassword(self::PASSWORD) || false === $user->save()) {
                throw new \RuntimeException('multicompany-demo-user-save-failed');
            }

            MultiCompanyDemoRecord::remember('user', $key, $user->nick);
        }

        foreach ($companyKeys as $companyKey) {
            if (false === isset($companies[$companyKey])) {
                continue;
            }

            $assignment = MultiCompanyUserCompany::findWhere([
                Where::eq('nick', $user->nick),
                Where::eq('idempresa', $companies[$companyKey]->idempresa),
            ]);
            if (null !== $assignment) {
                continue;
            }

            $assignment = new MultiCompanyUserCompany();
            $assignment->nick = $user->nick;
            $assignment->idempresa = $companies[$companyKey]->idempresa;
            if (false === $assignment->save()) {
                throw new \RuntimeException('multicompany-demo-assignment-save-failed');
            }
        }

        $roleUser = RoleUser::findWhere([
            Where::eq('codrole', $role->codrole),
            Where::eq('nick', $user->nick),
        ]);
        if (null === $roleUser) {
            $roleUser = new RoleUser();
            $roleUser->codrole = $role->codrole;
            $roleUser->nick = $user->nick;
            if (false === $roleUser->save()) {
                throw new \RuntimeException('multicompany-demo-role-user-save-failed');
            }
        }

        return $user;
    }

    private static function ensureWarehouse(Empresa $company, array $data): void
    {
        $warehouse = Almacen::findWhere([Where::eq('idempresa', $company->idempresa)]);
        if (null !== $warehouse) {
            return;
        }

        $warehouse = new Almacen();
        $warehouse->codalmacen = self::uniqueWarehouseCode($data['key']);
        $warehouse->idempresa = $company->idempresa;
        $warehouse->nombre = 'Almacén ' . $data['label'];
        $warehouse->ciudad = $data['city'];
        if (false === $warehouse->save()) {
            throw new \RuntimeException('multicompany-demo-warehouse-save-failed');
        }
    }

    /** @return string[] */
    private static function ensureAccountingEntries(array $companies, array $exercises): array
    {
        $messages = [];
        foreach ($companies as $key => $company) {
            $exercise = $exercises[$key];
            if (false === self::ensureExercisePlan($exercise)) {
                $messages[] = 'Accounting plan not available for ' . $company->nombrecorto;
                continue;
            }

            $existing = Asiento::findWhere([
                Where::eq('idempresa', $company->idempresa),
                Where::eq('concepto', 'MultiCompany demo entry'),
            ]);
            if (null !== $existing) {
                continue;
            }

            $subaccounts = Subcuenta::all(
                [Where::eq('codejercicio', $exercise->codejercicio)],
                ['codsubcuenta' => 'ASC'],
                0,
                2
            );
            if (count($subaccounts) < 2) {
                $messages[] = 'Not enough subaccounts for ' . $company->nombrecorto;
                continue;
            }

            $entry = new Asiento();
            $entry->codejercicio = $exercise->codejercicio;
            $entry->idempresa = $company->idempresa;
            $entry->fecha = date('Y-m-d');
            $amount = self::AMOUNTS[$key] ?? 100.0;
            $entry->concepto = 'MultiCompany demo entry';
            $entry->importe = $amount;
            $entry->numero = '1';
            if (false === $entry->save()) {
                throw new \RuntimeException('multicompany-demo-entry-save-failed');
            }

            $rows = [
                [$subaccounts[0], $amount, 0.0],
                [$subaccounts[1], 0.0, $amount],
            ];
            foreach ($rows as [$subaccount, $debit, $credit]) {
                $line = new Partida();
                $line->idasiento = $entry->idasiento;
                $line->codsubcuenta = $subaccount->codsubcuenta;
                $line->concepto = 'MultiCompany demo entry';
                $line->debe = $debit;
                $line->haber = $credit;
                if (false === $line->save()) {
                    throw new \RuntimeException('multicompany-demo-entry-line-save-failed');
                }
            }

            MultiCompanyDemoRecord::remember('entry', $key, (string)$entry->idasiento);
            $messages[] = 'Accounting entry ready: ' . $company->nombrecorto;
        }

        return $messages;
    }

    /** @return string[] */
    private static function ensureCommercialDocuments(array $companies, array $exercises): array
    {
        $customer = self::ensurePartner('demo', 'Demo MultiCompany', false);
        $supplier = self::ensurePartner('demo', 'Demo MultiCompany', true);
        $product = self::ensureDemoProduct('demo', 'demo MultiCompany');
        $serie = Serie::all([], ['codserie' => 'ASC'], 0, 1)[0] ?? null;

        $messages = [];
        foreach ($companies as $key => $company) {
            $label = $company->nombrecorto;
            $records = [
                $customer, $supplier, $product, self::ensurePartner($key, $label, false),
                self::ensurePartner($key, $label, true), self::ensureDemoProduct($key, $label),
            ];
            CompanyContext::runFor((int)$company->idempresa, static function () use ($records) {
                foreach ($records as $record) {
                    if (!Catalog::assign($record, true)) {
                        throw new \RuntimeException('multicompany-demo-catalog-failed');
                    }
                }
            });

            if (null === $serie) {
                $messages[] = 'No document series: invoices skipped';
                break;
            }

            $payment = FormaPago::findWhere([Where::eq('idempresa', $company->idempresa)]);
            $warehouse = Almacen::findWhere([Where::eq('idempresa', $company->idempresa)]);
            if (null === $payment || null === $warehouse) {
                $messages[] = 'Missing payment method or warehouse for ' . $company->nombrecorto;
                continue;
            }

            $existing = FacturaCliente::findWhere([
                Where::eq('idempresa', $company->idempresa),
                Where::eq('observaciones', 'MultiCompany demo invoice'),
            ]);
            if (null !== $existing) {
                continue;
            }

            $invoice = new FacturaCliente();
            $invoice->setSubject($customer);
            $invoice->codejercicio = $exercises[$key]->codejercicio;
            $invoice->idempresa = $company->idempresa;
            $invoice->codalmacen = $warehouse->codalmacen;
            $invoice->codserie = $serie->codserie;
            $invoice->codpago = $payment->codpago;
            $invoice->fecha = date('Y-m-d');
            $invoice->hora = date('H:i:s');
            $invoice->numero = self::nextInvoiceNumber($exercises[$key]->codejercicio, $serie->codserie);
            $invoice->observaciones = 'MultiCompany demo invoice';
            if (false === $invoice->save()) {
                $messages[] = 'Invoice could not be created for ' . $company->nombrecorto;
                continue;
            }

            $line = $invoice->getNewLine();
            $line->referencia = $product->referencia;
            $line->descripcion = $product->descripcion;
            $line->cantidad = 1;
            $line->pvpunitario = self::AMOUNTS[$key] ?? 100.0;
            if (false === $line->save()) {
                $invoice->delete();
                $messages[] = 'Invoice line could not be created for ' . $company->nombrecorto;
                continue;
            }

            $lines = $invoice->getLines();
            if (false === Calculator::calculate($invoice, $lines, true)) {
                $messages[] = 'Invoice totals could not be calculated for ' . $company->nombrecorto;
                continue;
            }

            MultiCompanyDemoRecord::remember('invoice', $key, (string)$invoice->idfactura);
            $messages[] = 'Invoice ready: ' . $company->nombrecorto;
        }

        return $messages;
    }

    private static function ensurePartner(string $key, string $label, bool $supplier): Cliente|Proveedor
    {
        $type = $supplier ? 'supplier' : 'customer';
        $record = MultiCompanyDemoRecord::findRecord($type, $key);
        $partner = $supplier ? new Proveedor() : new Cliente();
        if ($record && $partner->load($record->idrecord)) {
            return $partner;
        }

        $name = ($supplier ? 'Proveedor ' : 'Cliente ') . $label;
        $partner->nombre = self::uniqueName($name, static function ($value) use ($partner) {
            return $partner::findWhere([Where::eq('nombre', $value)]);
        });
        $partner->razonsocial = $partner->nombre . ', S.L.';
        $partner->codpais = 'ESP';
        $partner->tipoidfiscal = 'CIF';
        $partner->cifnif = '';
        if ('demo' === $key) {
            $taxId = $supplier ? 'B38009998' : 'B38009999';
            $partner->cifnif = self::uniqueName($taxId, static function ($value) use ($partner) {
                return $partner::findWhere([Where::eq('cifnif', $value)]);
            });
        }
        if (!$supplier) {
            $partner->regimeniva = 'General';
            $partner->email = $key . '-customer@example.com';
        }
        if (!$partner->save()) {
            throw new \RuntimeException('multicompany-demo-' . $type . '-save-failed');
        }
        MultiCompanyDemoRecord::remember($type, $key, $partner->id());
        return $partner;
    }

    private static function ensureDemoProduct(string $key, string $label): Producto
    {
        $registry = MultiCompanyDemoRecord::findRecord('product', $key);
        $product = new Producto();
        if ($registry && $product->load($registry->idrecord)) {
            return $product;
        }

        $reference = 'demo' === $key ? 'MC-DEMO-001' : 'MC-' . strtoupper($key);
        $product->referencia = self::uniqueName($reference, static function ($value) {
            return Producto::findWhere([Where::eq('referencia', $value)]);
        });
        $product->descripcion = 'Producto ' . $label;
        $product->precio = 100;
        $product->nostock = 'demo' === $key;
        if (!$product->save()) {
            throw new \RuntimeException('multicompany-demo-product-save-failed');
        }
        MultiCompanyDemoRecord::remember('product', $key, $product->idproducto);
        return $product;
    }

    private static function ensureExercisePlan(Ejercicio $exercise): bool
    {
        if (Cuenta::count([Where::eq('codejercicio', $exercise->codejercicio)]) > 0) {
            return true;
        }

        $file = FS_FOLDER . '/Core/Data/Codpais/' . Paises::default()->codpais . '/defaultPlan.csv';
        if (false === is_file($file)) {
            return false;
        }

        $import = new AccountingPlanImport();

        return $import->importCSV($file, $exercise->codejercicio);
    }

    private static function nextInvoiceNumber(string $codejercicio, string $codserie): int
    {
        $rows = FacturaCliente::all([
            Where::eq('codejercicio', $codejercicio),
            Where::eq('codserie', $codserie),
        ], ['numero' => 'DESC'], 0, 1);

        return empty($rows) ? 1 : (int)$rows[0]->numero + 1;
    }

    private static function uniqueName(string $preferred, callable $exists): string
    {
        $value = $preferred;
        $suffix = 0;
        while (null !== $exists($value)) {
            $suffix++;
            $value = substr($preferred, 0, 60) . '-' . $suffix;
        }

        return $value;
    }

    private static function removeObsoleteUsers(): void
    {
        $records = MultiCompanyDemoRecord::all([Where::eq('entity', 'user')]);
        foreach ($records as $record) {
            if (isset(self::USERS[$record->reference])) {
                continue;
            }

            $user = new User();
            $deleted = true;
            if ($user->load($record->idrecord) && self::isDemoUser($user)) {
                foreach (MultiCompanyUserCompany::all([Where::eq('nick', $user->nick)]) as $assignment) {
                    $assignment->delete();
                }
                $deleted = $user->delete();
            }

            if ($deleted) {
                $record->delete();
            }
        }
    }

    private static function isDemoUser(User $user): bool
    {
        return str_starts_with((string)$user->nick, self::DEMO_PREFIX)
            && str_ends_with((string)$user->email, '@' . self::DEMO_EMAIL_DOMAIN);
    }

    private static function uniqueCif(string $preferred): string
    {
        $cif = $preferred;
        $suffix = 1;
        while (null !== Empresa::findWhere([Where::eq('cifnif', $cif)])) {
            $suffix++;
            $cif = substr($preferred, 0, -strlen((string)$suffix)) . $suffix;
        }

        return $cif;
    }

    private static function uniqueCompanyField(string $field, string $preferred, int $maxLength): string
    {
        $value = $preferred;
        $suffix = 1;
        while (null !== Empresa::findWhere([Where::eq($field, $value)])) {
            $suffix++;
            $tail = ' (' . $suffix . ')';
            $value = substr($preferred, 0, $maxLength - strlen($tail)) . $tail;
        }

        return $value;
    }

    private static function uniqueExerciseCode(string $key): string
    {
        $base = strtoupper(substr($key, 0, 2)) . substr(date('y'), -2);
        $code = $base;
        $suffix = 0;
        while (null !== Ejercicio::find($code)) {
            $suffix++;
            $code = substr($base, 0, 3 - strlen((string)$suffix)) . $suffix;
        }

        return $code;
    }

    private static function uniqueRoleCode(): string
    {
        $code = 'MCDemo';
        $suffix = 0;
        while (null !== Role::find($code)) {
            $suffix++;
            $code = 'MCDemo' . $suffix;
        }

        return $code;
    }

    private static function uniqueUserNick(string $preferred): string
    {
        $nick = $preferred;
        $suffix = 0;
        while (null !== User::findWhere([Where::eq('nick', $nick)])) {
            $suffix++;
            $nick = $preferred . '_' . $suffix;
        }

        return $nick;
    }

    private static function uniqueWarehouseCode(string $key): string
    {
        $base = strtoupper(substr($key, 0, 2)) . 'D';
        $code = $base;
        $suffix = 0;
        while (null !== Almacen::find($code)) {
            $suffix++;
            $code = substr($base, 0, 3 - strlen((string)$suffix)) . $suffix;
        }

        return $code;
    }
}
