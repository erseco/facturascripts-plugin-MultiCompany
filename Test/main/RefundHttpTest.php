<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Lib\Calculator;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Asiento;
use FacturaScripts\Dinamic\Model\Producto;
use FacturaScripts\Dinamic\Model\Stock;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

/**
 * Rectifying invoices made with the native workflows of the invoice page:
 * partial and full refunds, paid receipts, accounting regeneration and
 * deletion stay in the company of the original invoice and leave the other
 * companies untouched.
 */
final class RefundHttpTest extends TestCase
{
    use DocumentFixtures;
    use HttpTestClient;
    use MultiCompanyFixtures;

    /** @var Producto|null */
    private $product;

    protected function setUp(): void
    {
        if (getenv('MC_REQUIRE_HTTP')) {
            self::assertTrue(function_exists('curl_init') && $this->serverIsReady());
        }
        if (false === function_exists('curl_init') || false === $this->serverIsReady()) {
            self::markTestSkipped('The FacturaScripts server is not available');
        }

        $this->setUpFixtures();
        CompanyContext::withoutContext(static function () {
            DemoData::install();
        });
        $this->cookieJar = tempnam(sys_get_temp_dir(), 'mc-cookies-');
    }

    protected function tearDown(): void
    {
        CompanyContext::withoutContext(function () {
            $this->tearDownFixtures();
        });
        $this->purgeDocuments();
        if (null !== $this->product) {
            $dataBase = new DataBase();
            $reference = $dataBase->var2str($this->product->referencia);
            $dataBase->exec('DELETE FROM stocks WHERE referencia = ' . $reference);
            $dataBase->exec('DELETE FROM variantes WHERE referencia = ' . $reference);
            $dataBase->exec('DELETE FROM productos WHERE idproducto = ' . (int)$this->product->idproducto);
        }
        if (is_string($this->cookieJar) && is_file($this->cookieJar)) {
            unlink($this->cookieJar);
        }
    }

    /**
     * @dataProvider invoiceKinds
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invoiceKinds')]
    public function testRefundsStayInTheInvoiceCompany(string $model, bool $admin): void
    {
        [$own, $other] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $this->product = $this->createStockProduct();
        $class = '\\FacturaScripts\\Dinamic\\Model\\' . $model;
        $controller = 'Edit' . $model;
        $receiptsTab = 'ListRecibo' . substr($model, 7);
        if ($admin) {
            $this->login('admin', 'admin');
        } else {
            $user = $this->createFullAccessUser([$own, $other]);
            $this->login($user->nick, 'Demo1234!');
        }
        $this->selectCompany($own);

        $paid = $this->createDocument($model, $own, [100.0, 50.0]);
        $full = $this->createDocument($model, $own, [80.0, 20.0], '', false, $this->product->referencia);
        $draft = $this->createDocument($model, $own, [30.0]);
        $stockAfterSale = $this->stock($own);
        $otherBefore = $this->companySnapshot($other);

        // the original invoice is paid through its receipts tab, from the page a save leaves
        // behind (its URL keeps action=save-ok while the form posts its own action)
        $codes = array_map(static fn ($receipt) => $receipt->idrecibo, $paid->getReceipts());
        $page = $this->pageToken('/' . $controller . '?code=' . $paid->idfactura . '&action=save-ok');
        $this->request('POST', '/' . $controller . '?code=' . $paid->idfactura . '&action=save-ok', [
            'action' => 'paid', 'activetab' => $receiptsTab, 'codes' => $codes,
        ] + $page['fields']);
        self::assertTrue((bool)$class::find($paid->idfactura)->pagada, 'the original invoice is paid');

        // partial refund: only the second line
        $lines = $paid->getLines();
        $partial = $this->refund($controller, $class, $paid, [$lines[1]->idlinea => 1]);
        $this->assertRefund($partial, $paid, -50.0, $own);
        foreach ($partial->getReceipts() as $receipt) {
            self::assertTrue((bool)$receipt->pagado, 'a refund of a paid invoice is paid');
        }

        // an invoice without entry is posted by the native action, in its company and balanced
        self::assertEmpty($full->idasiento);
        $page = $this->pageToken('/' . $controller . '?code=' . $full->idfactura);
        $this->request('POST', '/' . $controller . '?code=' . $full->idfactura . '&action=generate-accounting', [
            'action' => 'generate-accounting',
        ] + $page['fields']);
        $full = $class::find($full->idfactura);
        self::assertNotEmpty($full->idasiento, 'the entry is generated');
        $this->assertEntry((int)$full->idasiento, $own, (float)$full->total);

        // full refund: every line, with the stock product back in the warehouse
        $quantities = [];
        foreach ($full->getLines() as $line) {
            $quantities[$line->idlinea] = $line->cantidad;
        }
        $refund = $this->refund($controller, $class, $full, $quantities);
        $this->assertRefund($refund, $full, -100.0, $own);
        $original = Calculator::getSubtotals($full, $full->getLines());
        self::assertEqualsWithDelta(-$original['total'], (float)$refund->total, 0.01);
        // the product was new: the sale moved one unit and the refund brings it back
        self::assertEqualsWithDelta('FacturaCliente' === $model ? -1.0 : 1.0, $stockAfterSale, 0.001);
        self::assertEqualsWithDelta(0.0, $this->stock($own), 0.001);

        // the core keeps an invoice that has refunds
        $page = $this->pageToken('/' . $controller . '?code=' . $paid->idfactura);
        $this->request('POST', '/' . $controller . '?code=' . $paid->idfactura, [
            'action' => 'delete-doc', 'code' => $paid->idfactura,
        ] + $page['fields']);
        self::assertNotNull($class::find($paid->idfactura), 'an invoice with refunds is kept');

        // an editable invoice without refunds is deleted with its entry and receipts
        $entry = (int)$draft->idasiento;
        $receipts = array_map(static fn ($receipt) => $receipt->idrecibo, $draft->getReceipts());
        self::assertNotEmpty($receipts);
        $page = $this->pageToken('/' . $controller . '?code=' . $draft->idfactura);
        $this->request('POST', '/' . $controller . '?code=' . $draft->idfactura, [
            'action' => 'delete-doc', 'code' => $draft->idfactura,
        ] + $page['fields']);
        self::assertNull($class::find($draft->idfactura), 'the invoice is deleted');
        self::assertNull(Asiento::find($entry), 'its entry is deleted');
        $receiptClass = '\\FacturaScripts\\Dinamic\\Model\\Recibo' . substr($model, 7);
        foreach ($receipts as $receipt) {
            self::assertNull($receiptClass::find($receipt), 'its receipts are deleted');
        }

        $this->assertSame($otherBefore, $this->companySnapshot($other), 'company B is untouched');
    }

    public static function invoiceKinds(): array
    {
        return [
            'sales, administrator' => ['FacturaCliente', true],
            'sales, restricted user' => ['FacturaCliente', false],
            'purchases, administrator' => ['FacturaProveedor', true],
            'purchases, restricted user' => ['FacturaProveedor', false],
        ];
    }

    private function assertEntry(int $idasiento, int $companyId, float $amount): void
    {
        $entry = Asiento::find($idasiento);
        self::assertNotNull($entry);
        self::assertSame($companyId, (int)$entry->idempresa);
        $debit = 0.0;
        $credit = 0.0;
        foreach ($entry->getLines() as $line) {
            $debit += (float)$line->debe;
            $credit += (float)$line->haber;
        }
        self::assertEqualsWithDelta($debit, $credit, 0.001, 'the entry is balanced');
        self::assertEqualsWithDelta($amount, abs((float)$entry->importe), 0.01);
    }

    private function assertRefund($refund, $invoice, float $net, int $companyId): void
    {
        self::assertSame((int)$invoice->idfactura, (int)$refund->idfacturarect);
        self::assertSame($invoice->codigo, $refund->codigorect);
        self::assertSame($companyId, (int)$refund->idempresa);
        self::assertSame($invoice->codejercicio, $refund->codejercicio);
        self::assertSame($invoice->codalmacen, $refund->codalmacen);
        self::assertEqualsWithDelta($net, (float)$refund->neto, 0.001);

        // native tax: the same calculation as the core
        $subtotals = Calculator::getSubtotals($refund, $refund->getLines());
        self::assertEqualsWithDelta($subtotals['total'], (float)$refund->total, 0.01);
        self::assertLessThan(0, (float)$refund->totaliva);

        self::assertNotEmpty($refund->idasiento, 'the refund is posted');
        $this->assertEntry((int)$refund->idasiento, $companyId, abs((float)$refund->total));

        $receipts = 0.0;
        foreach ($refund->getReceipts() as $receipt) {
            self::assertSame($companyId, (int)$receipt->idempresa);
            $receipts += (float)$receipt->importe;
        }
        self::assertEqualsWithDelta((float)$refund->total, $receipts, 0.01, 'receipts match the refund');
    }

    /** @return array<string, float|int> */
    private function companySnapshot(int $companyId): array
    {
        $dataBase = new DataBase();
        $snapshot = [];
        $amounts = [
            'facturascli' => 'total', 'facturasprov' => 'total', 'asientos' => 'importe',
            'recibospagoscli' => 'importe', 'recibospagosprov' => 'importe',
        ];
        foreach ($amounts as $table => $column) {
            $row = $dataBase->select('SELECT COUNT(*) AS n, COALESCE(SUM(' . $column . '), 0) AS s FROM ' . $table
                . ' WHERE idempresa = ' . $companyId);
            $snapshot[$table] = $row[0]['n'] . '/' . round((float)$row[0]['s'], 2);
        }
        $snapshot['stock'] = $this->stock($companyId);

        return $snapshot;
    }

    private function createStockProduct(): Producto
    {
        $product = new Producto();
        $product->referencia = 'MCREF' . random_int(100000, 999999);
        $product->descripcion = self::$marker;
        $product->precio = 80;
        $product->nostock = false;
        $product->ventasinstock = true;
        self::assertTrue($product->save());

        return $product;
    }

    private function refund(string $controller, string $class, $invoice, array $quantities)
    {
        $url = '/' . $controller . '?code=' . $invoice->idfactura;
        $page = $this->request('GET', $url);
        self::assertSame(200, $page['status']);
        $fields = $this->formFields($page['body'], 'motivorect');
        self::assertSame('new-refund', $fields['action'] ?? '');
        foreach ($invoice->getLines() as $line) {
            $fields['refund_' . $line->idlinea] = (string)($quantities[$line->idlinea] ?? 0);
        }
        $fields['observaciones'] = self::$marker;
        $before = array_map(static fn ($row) => $row->idfactura, $invoice->getRefunds());
        $response = $this->request('POST', $url, $fields);
        self::assertNotSame(403, $response['status']);

        $refunds = $class::all([Where::eq('idfacturarect', $invoice->idfactura)], ['idfactura' => 'DESC']);
        self::assertNotEmpty($refunds, 'the refund is created');
        self::assertNotContains($refunds[0]->idfactura, $before);

        return $refunds[0];
    }

    /** Stock of the test product in the warehouses of a company. */
    private function stock(int $companyId): float
    {
        $total = 0.0;
        $where = [
            Where::eq('referencia', $this->product->referencia),
            Where::in('codalmacen', 'SELECT codalmacen FROM almacenes WHERE idempresa = ' . $companyId),
        ];
        foreach (Stock::all($where) as $stock) {
            $total += (float)$stock->cantidad;
        }

        return $total;
    }
}
