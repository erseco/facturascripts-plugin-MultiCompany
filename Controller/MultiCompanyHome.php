<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Asiento;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\FacturaProveedor;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyBranding;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyCatalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyGate;
use FacturaScripts\Plugins\MultiCompany\Lib\ControllerAccessTrait;
use FacturaScripts\Plugins\MultiCompany\Lib\PluginDeclarations;

/**
 * Company-aware landing page shown after selecting a company or switching.
 */
class MultiCompanyHome extends Controller
{
    use ControllerAccessTrait;

    /** @var array */
    public $branding = [];

    /** @var array */
    public $companies = [];

    /** @var array<string, string[]> plugin => problems of its multicompany.json, for administrators */
    public $declarationProblems = [];

    /** @var string */
    public $deniedAction = '';

    /** @var string */
    public $deniedController = '';

    /** @var array<int, array<string, string>> */
    public $links = [];

    /** @var array<string, int> */
    public $stats = [];

    /** @var array */
    public $exercises = [];

    public function getPageData(): array
    {
        return [
            'name' => 'MultiCompanyHome',
            'title' => 'multicompany-home',
            'icon' => 'fa-solid fa-house-chimney',
            'menu' => 'admin',
            'submenu' => null,
            'showonmenu' => false,
            'ordernum' => 100,
        ];
    }

    public function privateCore(&$response, $user, $permissions)
    {
        $this->prepareCore($response, $user, $permissions);

        $companyId = CompanyContext::companyId();
        $company = new Empresa();
        if (null === $companyId || false === $company->load($companyId)) {
            header('Location: ' . CompanyGate::url('SelectCompany'));
            $this->setTemplate(false);
            return;
        }

        $this->branding = CompanyBranding::forCompany($company)->toArray();
        $this->companies = CompanyCatalog::forUser($user);
        $this->deniedController = preg_match('/^[a-zA-Z0-9_]+$/', (string)$this->request->query('denied', ''))
            ? (string)$this->request->query('denied', '') : '';
        $this->deniedAction = preg_match('/^[a-zA-Z0-9_-]+$/', (string)$this->request->query('deniedAction', ''))
            ? (string)$this->request->query('deniedAction', '') : '';
        $this->exercises = Ejercicio::all([Where::eq('idempresa', $companyId)]);
        if ($user->admin) {
            $this->declarationProblems = PluginDeclarations::report();
        }

        if ($this->user->can('ListFacturaCliente')) {
            $this->stats['customer-invoices'] = FacturaCliente::count([Where::eq('idempresa', $companyId)]);
            $this->links[] = [
                'url' => 'ListFacturaCliente',
                'label' => 'customer-invoices',
                'icon' => 'fa-solid fa-file-invoice',
            ];
        }

        if ($this->user->can('ListFacturaProveedor')) {
            $this->stats['supplier-invoices'] = FacturaProveedor::count([Where::eq('idempresa', $companyId)]);
            $this->links[] = [
                'url' => 'ListFacturaProveedor',
                'label' => 'supplier-invoices',
                'icon' => 'fa-solid fa-file-invoice-dollar',
            ];
        }

        if ($this->user->can('ListAsiento')) {
            $this->stats['accounting-entries'] = Asiento::count([Where::eq('idempresa', $companyId)]);
            $this->links[] = ['url' => 'ListAsiento', 'label' => 'accounting-entries', 'icon' => 'fa-solid fa-book'];
        }

        if ($this->user->can('ListCliente')) {
            $this->links[] = ['url' => 'ListCliente', 'label' => 'shared-customers', 'icon' => 'fa-solid fa-users'];
        }

        if ($this->user->can('ListProducto')) {
            $this->links[] = ['url' => 'ListProducto', 'label' => 'shared-products', 'icon' => 'fa-solid fa-box'];
        }
    }
}
