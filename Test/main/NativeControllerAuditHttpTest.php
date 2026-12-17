<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\ApiKey;
use FacturaScripts\Dinamic\Model\Asiento;
use FacturaScripts\Dinamic\Model\Cuenta;
use FacturaScripts\Dinamic\Model\CuentaBanco;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\EmailSent;
use FacturaScripts\Dinamic\Model\FormaPago;
use FacturaScripts\Dinamic\Model\FormatoDocumento;
use FacturaScripts\Dinamic\Model\LogMessage;
use FacturaScripts\Dinamic\Model\Role;
use FacturaScripts\Dinamic\Model\Subcuenta;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\ControllerPolicy;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

/**
 * Walks every native controller as a restricted user who may open every page
 * (native role) but works for one company only. Records of another company and
 * administrative records carry markers: none may reach the page, any of its
 * tabs, its exports or its autocomplete and select endpoints. Hiding buttons
 * is not enough, the data itself must never be sent.
 *
 * With MC_AUDIT_OUT set, the observed matrix is written there as JSON
 * (docs/native-audit.md is built from it).
 */
final class NativeControllerAuditHttpTest extends TestCase
{
    use DocumentFixtures;
    use HttpTestClient;
    use MultiCompanyFixtures;

    private const ADMIN = 'MCAUDITADMIN';
    private const FOREIGN = 'MCAUDITFOREIGN';
    private const OWN = 'MCAUDITOWN';

    /** Never requested: they change state on GET, or are not session pages. */
    private const SKIPPED = ['Cron', 'Deploy', 'Installer', 'Login', 'Updater', 'Wizard'];

    /**
     * Geographic master data: shared, without company references, and too
     * large to export within the request timeout. Their pages are still walked.
     */
    private const NO_EXPORT_TABS = ['ListCiudad', 'ListCodigoPostal', 'ListProvincia', 'ListPuntoInteresCiudad'];

    /** source table => [code field, title field] queried by autocomplete and select widgets */
    private const SOURCES = [
        'almacenes' => ['codalmacen', 'nombre'],
        'api_keys' => ['id', 'description'],
        'asientos' => ['idasiento', 'concepto'],
        'cuentas' => ['idcuenta', 'descripcion'],
        'cuentasbanco' => ['codcuenta', 'descripcion'],
        'ejercicios' => ['codejercicio', 'nombre'],
        'emails_sent' => ['id', 'subject'],
        'facturascli' => ['idfactura', 'observaciones'],
        'formaspago' => ['codpago', 'descripcion'],
        'formatos_documentos' => ['id', 'titulo'],
        'logs' => ['id', 'message'],
        'recibospagoscli' => ['idrecibo', 'observaciones'],
        'roles' => ['codrole', 'descripcion'],
        'subcuentas' => ['idsubcuenta', 'descripcion'],
        'users' => ['nick', 'email'],
    ];

    /** @var array<string, array<string, string>> company key => model => code of the marked record */
    private $codes = [];

    protected function setUp(): void
    {
        if (getenv('MC_REQUIRE_HTTP')) {
            self::assertTrue(function_exists('curl_init') && $this->serverIsReady());
        }
        if (false === function_exists('curl_init') || false === $this->serverIsReady()) {
            self::markTestSkipped('The FacturaScripts server is not available');
        }

        $this->setUpFixtures();
        CompanyContext::withoutContext(function () {
            DemoData::install();
            $this->createMarkedRecords('own', $this->demoCompanyId('atlantico'), self::OWN);
            $this->createMarkedRecords('foreign', $this->demoCompanyId('norte'), self::FOREIGN);
            $this->createAdministrativeRecords();
        });
        $this->cookieJar = tempnam(sys_get_temp_dir(), 'mc-cookies-');
    }

    protected function tearDown(): void
    {
        CompanyContext::withoutContext(function () {
            $this->tearDownFixtures();
        });
        $this->purgeDocuments();
        if (is_string($this->cookieJar) && is_file($this->cookieJar)) {
            unlink($this->cookieJar);
        }
    }

    public function testRestrictedUserNeverReceivesAnotherCompanysData(): void
    {
        $user = $this->createFullAccessUser([$this->demoCompanyId('atlantico')]);
        $this->login($user->nick, 'Demo1234!');
        $this->selectCompany($this->demoCompanyId('atlantico'));

        $matrix = [];
        $leaks = [];
        foreach ($this->controllers() as $controller) {
            $row = $this->audit($controller);
            $matrix[$controller] = $row;
            foreach ($row['leaks'] as $leak) {
                $leaks[] = $controller . ': ' . $leak;
            }
        }

        $out = getenv('MC_AUDIT_OUT');
        if (is_string($out) && '' !== $out) {
            file_put_contents($out, json_encode($matrix, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        self::assertSame([], $leaks, 'another company\'s or administrative data was sent');

        // the walk is meaningful only if the user's own data does show up
        $pages = ['ListAlmacen', 'ListFacturaCliente', 'ListAsiento', 'ListFormaPago', 'EditCliente'];
        foreach (array_intersect($pages, array_keys($matrix)) as $page) {
            self::assertTrue($matrix[$page]['own'], $page . ' must show the active company\'s records');
        }
    }

    /** @return array{status: int, own: bool, requests: int, tabs: string[], leaks: string[]} */
    private function audit(string $controller): array
    {
        $policy = ControllerPolicy::policyFor($controller);
        if (ControllerPolicy::SHARED === $policy && ControllerPolicy::isAdministrativeUi($controller)) {
            $policy = 'self-service';
        }
        $row = ['policy' => $policy, 'status' => 0, 'own' => false, 'requests' => 0, 'tabs' => [], 'leaks' => []];
        $paths = ['/' . $controller];
        foreach ($this->recordCodes($controller) as $code) {
            $paths[] = '/' . $controller . '?code=' . rawurlencode($code);
        }

        foreach ($paths as $index => $path) {
            $page = $this->check($row, $path);
            if (0 === $index) {
                $row['status'] = $page['status'];
            }
            if (200 !== $page['status']) {
                continue;
            }

            $glue = str_contains($path, '?') ? '&' : '?';
            preg_match_all('/(?:href|data-bs-target)="#((?:List|Edit)[A-Za-z0-9_-]+)"/', $page['body'], $matches);
            foreach (array_unique($matches[1]) as $tab) {
                $row['tabs'][] = $tab;
                $this->check($row, $path . $glue . 'activetab=' . $tab);
                foreach (in_array($tab, self::NO_EXPORT_TABS, true) ? [] : ['CSV', 'XLS'] as $format) {
                    $this->check($row, $path . $glue . 'activetab=' . $tab . '&action=export&option=' . $format);
                }
            }
            if (false === in_array($matches[1][0] ?? $controller, self::NO_EXPORT_TABS, true)) {
                $this->check($row, $path . $glue . 'action=export&option=CSV');
            }
            $this->searchSubaccounts($row, $path, $page['body'], array_merge([$controller], $matches[1]));
            foreach (self::SOURCES as $source => [$field, $title]) {
                $query = 'source=' . $source . '&fieldcode=' . $field . '&fieldtitle=' . $title;
                $this->check($row, $path . $glue . 'action=autocomplete&term=MCAUDIT&' . $query);
                $this->check($row, $path . $glue . 'action=select&' . $query);
            }
        }
        $row['tabs'] = array_values(array_unique($row['tabs']));

        return $row;
    }

    /**
     * The sub-account picker searches the fiscal year the browser sends: one of
     * another company must not list that company's sub-accounts.
     */
    private function searchSubaccounts(array &$row, string $path, string $body, array $tabs): void
    {
        preg_match_all('/id="modal_([A-Za-z0-9_]+)_ej"/', $body, $widgets);
        foreach (array_unique($widgets[1]) as $id) {
            if (
                1 !== preg_match('/<input[^>]*id="' . preg_quote($id, '/') . '"[^>]*>/', $body, $input)
                || 1 !== preg_match('/name="([^"]+)"/', $input[0], $name)
            ) {
                continue;
            }
            foreach (array_unique($tabs) as $tab) {
                $this->check($row, $path, [
                    'action' => 'widget-subcuenta-search',
                    'active_tab' => $tab,
                    'codejercicio' => $this->codes['foreign']['Ejercicio'],
                    'col_name' => $name[1],
                    'query' => 'MCAUDIT',
                ]);
            }
        }
    }

    /** One request: records whether the own marker shows and which forbidden markers leak. */
    private function check(array &$row, string $path, array $post = []): array
    {
        $start = microtime(true);
        $response = $this->request(empty($post) ? 'GET' : 'POST', $path, $post);
        $row['requests']++;
        $row['seconds'] = round(($row['seconds'] ?? 0) + microtime(true) - $start, 2);
        if (false !== stripos($response['body'], self::OWN)) {
            $row['own'] = true;
        }
        foreach ([self::FOREIGN, self::ADMIN] as $marker) {
            $position = stripos($response['body'], $marker);
            if (false !== $position) {
                $context = substr($response['body'], max(0, $position - 120), 160 + strlen($marker));
                $request = $path . (empty($post) ? '' : ' ' . json_encode($post));
                $row['leaks'][] = $marker . ' in ' . $request . ' near ' . preg_replace('/\s+/', ' ', $context);
            }
        }

        return $response;
    }

    /** @return string[] */
    private function controllers(): array
    {
        $names = [];
        foreach (glob(FS_FOLDER . '/Core/Controller/*.php') ?: [] as $file) {
            $name = basename($file, '.php');
            if (false === in_array($name, self::SKIPPED, true) && false === str_starts_with($name, 'Api')) {
                $names[] = $name;
            }
        }
        sort($names);

        // MC_AUDIT_ONLY=EditFamilia,ListCuenta walks only those pages while debugging
        $only = array_filter(explode(',', (string)getenv('MC_AUDIT_ONLY')));
        return empty($only) ? $names : array_values(array_intersect($names, $only));
    }

    /**
     * Records worth opening in an Edit page: the marked records of both
     * companies, and shared records that other companies' documents use.
     *
     * @return string[]
     */
    private function recordCodes(string $controller): array
    {
        if (false === str_starts_with($controller, 'Edit')) {
            return [];
        }

        $model = substr($controller, 4);
        $codes = [];
        foreach (['own', 'foreign'] as $key) {
            if (isset($this->codes[$key][$model])) {
                $codes[] = $this->codes[$key][$model];
            }
        }
        $shared = [
            'Cliente' => $this->demoRecordId('customer', 'demo'),
            'Proveedor' => $this->demoRecordId('supplier', 'demo'),
            'Divisa' => 'EUR',
            'Pais' => 'ESP',
        ];
        if (isset($shared[$model])) {
            $codes[] = $shared[$model];
        }

        return $codes;
    }

    private function createMarkedRecords(string $key, int $companyId, string $marker): void
    {
        $warehouse = new Almacen();
        $warehouse->codalmacen = $this->freeCode(Almacen::class, 'A', 3);
        $warehouse->nombre = $marker . ' warehouse';
        $warehouse->idempresa = $companyId;
        $this->save($warehouse);
        $this->cleanup[] = $warehouse;

        $payment = new FormaPago();
        $payment->codpago = $this->freeCode(FormaPago::class, 'P', 4);
        $payment->descripcion = $marker . ' payment';
        $payment->idempresa = $companyId;
        $this->save($payment);
        $this->cleanup[] = $payment;

        $bank = new CuentaBanco();
        $bank->codcuenta = $this->freeCode(CuentaBanco::class, '9', 5);
        $bank->descripcion = $marker . ' bank';
        $bank->idempresa = $companyId;
        $this->save($bank);
        $this->cleanup[] = $bank;

        $format = new FormatoDocumento();
        $format->titulo = $marker . ' format';
        $format->idempresa = $companyId;
        $this->save($format);
        $this->cleanup[] = $format;

        $exercise = $this->createMarkedExercise($companyId, $marker);
        $account = new Cuenta();
        $account->codcuenta = '57';
        $account->codejercicio = $exercise->codejercicio;
        $account->descripcion = $marker . ' account';
        $this->save($account);
        $subaccount = new Subcuenta();
        $subaccount->codcuenta = '57';
        $subaccount->codejercicio = $exercise->codejercicio;
        $subaccount->codsubcuenta = '5700000001';
        $subaccount->descripcion = $marker . ' subaccount';
        $this->save($subaccount);
        $entry = new Asiento();
        $entry->codejercicio = $exercise->codejercicio;
        $entry->concepto = $marker . ' entry';
        $entry->fecha = $exercise->fechainicio;
        $entry->idempresa = $companyId;
        $this->save($entry);
        array_push($this->cleanup, $subaccount, $account, $entry);

        $dataBase = new DataBase();
        $note = $dataBase->var2str($marker . ' document');
        $invoice = $this->createDocument('FacturaCliente', $companyId, [123.45], '', false);
        $invoiceId = (int)$invoice->idfactura;
        $dataBase->exec('UPDATE facturascli SET observaciones = ' . $note . ' WHERE idfactura = ' . $invoiceId);
        $dataBase->exec('UPDATE recibospagoscli SET observaciones = ' . $note . ' WHERE idfactura = ' . $invoiceId);
        $documents = [
            'FacturaProveedor' => ['facturasprov', 'idfactura'],
            'PresupuestoCliente' => ['presupuestoscli', 'idpresupuesto'],
            'PedidoProveedor' => ['pedidosprov', 'idpedido'],
        ];
        foreach ($documents as $model => [$table, $id]) {
            $document = $this->createDocument($model, $companyId, [67.89], '', false);
            $dataBase->exec(
                'UPDATE ' . $table . ' SET observaciones = ' . $note . ' WHERE ' . $id . ' = ' . (int)$document->id()
            );
            $this->codes[$key][$model] = (string)$document->id();
        }

        $receipt = $dataBase->select('SELECT idrecibo FROM recibospagoscli WHERE idfactura = ' . $invoiceId);
        $this->codes[$key] += [
            'Almacen' => $warehouse->codalmacen,
            'Asiento' => (string)$entry->idasiento,
            'Cuenta' => (string)$account->idcuenta,
            'CuentaBanco' => $bank->codcuenta,
            'Ejercicio' => $exercise->codejercicio,
            'FacturaCliente' => (string)$invoice->idfactura,
            'FormaPago' => $payment->codpago,
            'FormatoDocumento' => (string)$format->id,
            'ReciboCliente' => (string)($receipt[0]['idrecibo'] ?? ''),
            'Subcuenta' => (string)$subaccount->idsubcuenta,
        ];
    }

    private function createMarkedExercise(int $companyId, string $marker): Ejercicio
    {
        // a year no exercise of this company uses yet
        $year = 2070;
        while (
            null !== Ejercicio::findWhere([
            \FacturaScripts\Core\Where::eq('idempresa', $companyId),
            \FacturaScripts\Core\Where::eq('fechainicio', $year . '-01-01'),
            ])
        ) {
            $year++;
        }

        $exercise = new Ejercicio();
        $exercise->codejercicio = $this->freeCode(Ejercicio::class, 'X', 3);
        $exercise->nombre = $marker . ' exercise';
        $exercise->idempresa = $companyId;
        $exercise->fechainicio = $year . '-01-01';
        $exercise->fechafin = $year . '-12-31';
        $exercise->longsubcuenta = 10;
        $this->save($exercise);
        $this->cleanup[] = $exercise;

        return $exercise;
    }

    private function createAdministrativeRecords(): void
    {
        $log = new LogMessage();
        $log->channel = 'master';
        $log->level = 'warning';
        $log->message = self::ADMIN . ' log';
        $this->save($log);

        $email = new EmailSent();
        $email->addressee = 'audit@example.com';
        $email->body = self::ADMIN . ' body';
        $email->email_from = 'audit@example.com';
        $email->nick = 'admin';
        $email->subject = self::ADMIN . ' subject';
        $this->save($email);

        $key = new ApiKey();
        $key->apikey = bin2hex(random_bytes(10));
        $key->description = self::ADMIN . ' api key';
        $key->nick = 'admin';
        $this->save($key);

        $role = new Role();
        $role->codrole = $this->freeCode(Role::class, 'mca', 4);
        $role->descripcion = self::ADMIN . ' role';
        $this->save($role);

        $other = $this->createUser();
        $other->email = strtolower(self::ADMIN) . '@example.com';
        $this->save($other);

        array_push($this->cleanup, $log, $email, $key, $role);
    }

    /** Saves a fixture, with the model's own messages when it refuses. */
    private function save($model): void
    {
        $messages = array_column(Tools::log()::read('', ['warning', 'error', 'critical']), 'message');
        self::assertTrue($model->save(), get_class($model) . ': ' . implode('; ', $messages));
    }
}
