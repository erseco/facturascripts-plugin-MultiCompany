// MultiCompany for FacturaScripts, LGPL-3.0-or-later.
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { login, selectCompany, switchCompany, DEMO_PASSWORD, companyIdFromCard } = require('./helpers');

function query(sql) {
    return execFileSync('docker', ['compose', 'exec', '-T', 'mariadb', 'mariadb', '-N', '-B',
        '-ufacturascripts', '-pfacturascripts', 'facturascripts', '-e', sql], { encoding: 'utf8' }).trim();
}

function accounting(id, company, suffix = 'cli') {
    expect(id).toMatch(/^\d+$/);
    const rows = query(`
        SELECT f.codigo, f.idempresa, r.idempresa, a.idempresa, f.pagada, f.total,
            ROUND(SUM(l.debe),2), ROUND(SUM(l.haber),2), a.idasiento
        FROM facturas${suffix} f JOIN recibospagos${suffix} r ON r.idfactura=f.idfactura
        JOIN pagos${suffix} p ON p.idrecibo=r.idrecibo JOIN asientos a ON a.idasiento IN (f.idasiento,p.idasiento)
        JOIN partidas l ON l.idasiento=a.idasiento JOIN subcuentas s ON s.idsubcuenta=l.idsubcuenta
        WHERE f.idfactura=${id} AND s.codejercicio=a.codejercicio
        GROUP BY f.codigo,f.idempresa,r.idempresa,a.idempresa,f.pagada,f.total,a.idasiento ORDER BY a.idasiento`);
    expect(rows.split('\n')).toHaveLength(2);
    for (const row of rows.split('\n')) {
        const [, invoice, receipt, entry, paid, total, debit, credit] = row.split('\t');
        expect([invoice, receipt, entry, paid]).toEqual([company, company, company, '1']);
        expect(Number(debit)).toBeGreaterThan(0);
        expect(Number(debit)).toBe(Number(credit));
        expect(Number(debit)).toBeCloseTo(Number(total), 2);
    }
    return rows;
}

async function ledger(page, invoice, excluded) {
    const account = query(`SELECT l.idsubcuenta FROM partidas l JOIN facturascli f USING (idasiento)
        WHERE f.idfactura=${invoice.id} AND l.debe>0 ORDER BY l.debe DESC LIMIT 1`);
    expect(account).toMatch(/^\d+$/);
    await page.goto('/EditSubcuenta?code=' + account);
    await page.locator('button[title=Imprimir]').first().click();
    await page.locator('.modal:visible select[name=format]').selectOption({ label: 'Archivo CSV' });
    const download = page.waitForEvent('download');
    await page.locator('.modal:visible button[type=submit]').click();
    const csv = require('node:fs').readFileSync(await (await download).path(), 'utf8');
    expect(csv).toContain(invoice.code);
    expect(csv).toContain(invoice.rows.split('\t')[5]);
    expect(csv).not.toContain(excluded.code);
    expect(csv).not.toContain(excluded.rows.split('\t')[5]);
    return account;
}

async function issue(page, company, amount, purchase = false) {
    const suffix = purchase ? 'prov' : 'cli';
    const party = purchase ? 'Proveedor' : 'Cliente';
    await page.goto('/EditFactura' + party);
    await page.getByText(party + ' Demo MultiCompany', { exact: false }).first().click();
    await page.getByText('Línea', { exact: true }).first().click();
    await page.locator('[name=descripcion_n1]').fill('Servicio de contabilidad ' + amount);
    await page.locator('[name=pvpunitario_n1]').fill(amount);
    await page.locator('[name=pvpunitario_n1]').press('Tab');
    await page.waitForLoadState('networkidle');
    await page.getByText('Guardar', { exact: true }).first().click();
    await expect(page).toHaveURL(/code=\d+/);
    const id = new URL(page.url()).searchParams.get('code');
    expect(id).toMatch(/^\d+$/);
    expect(query(`SELECT idempresa FROM facturas${suffix} WHERE idfactura=${id} AND idasiento IS NOT NULL`)).toBe(company);
    if (!purchase) {
        await page.getByText('Boceto', { exact: true }).first().click();
        await page.locator('a.dropdown-item:visible').filter({ hasText: 'Emitida' }).click();
        await expect(page.locator('button:visible').filter({ hasText: 'Emitida' }).first()).toBeVisible();
    }
    await page.locator('button.dropdown-toggle:visible').filter({ hasText: /Vencida|Impagado/ }).first().click();
    await page.locator('button.dropdown-item.text-success:visible').click();
    await page.locator('.modal:visible .modal-footer .btn-primary').click();
    await expect(page.locator('button.dropdown-toggle:visible').filter({ hasText: 'Pagado' })).toBeVisible();
    const pdfLink = await page.locator('a[href*="action=export"][href*="option=PDF"]').first().getAttribute('href');
    const pdf = await page.request.get(new URL(pdfLink, page.url()).href);
    expect(pdf.status()).toBe(200);
    expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');
    const rows = accounting(id, company, suffix);
    expect(Number(rows.split('\t')[5])).toBeCloseTo(Number(amount) * 1.21, 2);
    return { id, rows, code: rows.split('\t')[0] };
}

test('accountant issues and collects sales in two companies', async ({ page }) => {
    const nick = query("SELECT idrecord FROM multicompany_demo WHERE entity='user' AND reference='multiuser'");
    await login(page, nick, DEMO_PASSWORD);
    const a = await companyIdFromCard(page, 'Atlántico');
    const b = await companyIdFromCard(page, 'Norte');
    await selectCompany(page, 'Atlántico');
    const first = await issue(page, a, '137.21');
    await switchCompany(page, 'Norte');
    const deniedPdf = await page.request.get('/EditFacturaCliente?code=' + first.id + '&action=export&option=PDF');
    expect(deniedPdf.status()).toBe(403);
    const second = await issue(page, b, '243.82');
    await page.goto('/ListAsiento');
    await expect(page.locator('body')).toContainText(second.code);
    await expect(page.locator('body')).not.toContainText(first.code);
    const foreign = await ledger(page, second, first);
    await page.goto('/ListAsiento');
    await switchCompany(page, 'Atlántico');
    // the other company's ledger account is not shown: the user is asked to switch first
    await page.goto('/EditSubcuenta?code=' + foreign);
    await expect(page).toHaveURL(/SelectCompany\?switch-to=/);
    await expect(page.locator('.mc-switch-card')).toContainText('Norte');
    await expect(page.locator('body')).not.toContainText(second.code);
    await expect(page.locator('.mc-company-switcher')).toContainText('Atlántico');
    await ledger(page, first, second);
    await page.goto('/ListAsiento');
    await expect(page.locator('body')).toContainText(first.code);
    await expect(page.locator('body')).not.toContainText(second.code);
    expect(accounting(first.id, a)).toBe(first.rows);
});

test('accountant records a purchase and pays the supplier', async ({ page }) => {
    const nick = query("SELECT idrecord FROM multicompany_demo WHERE entity='user' AND reference='multiuser'");
    await login(page, nick, DEMO_PASSWORD);
    const company = await companyIdFromCard(page, 'Norte');
    await selectCompany(page, 'Norte');
    const purchase = await issue(page, company, '82.19', true);
    await page.goto('/ListAsiento');
    await expect(page.locator('body')).toContainText(purchase.code);
    await switchCompany(page, 'Atlántico');
    await page.goto('/ListAsiento');
    await expect(page.locator('body')).not.toContainText(purchase.code);
});

test('accountant edits an existing draft invoice', async ({ page }) => {
    const nick = query("SELECT idrecord FROM multicompany_demo WHERE entity='user' AND reference='atlantico'");
    await login(page, nick, DEMO_PASSWORD);
    await selectCompany(page, 'Atlántico');

    await page.goto('/EditFacturaCliente');
    await page.getByText('Cliente Demo MultiCompany', { exact: false }).first().click();
    await page.getByText('Línea', { exact: true }).first().click();
    await page.locator('[name=descripcion_n1]').fill('Borrador editable');
    await page.locator('[name=pvpunitario_n1]').fill('50');
    await page.locator('[name=pvpunitario_n1]').press('Tab');
    await page.waitForLoadState('networkidle');
    await page.getByText('Guardar', { exact: true }).first().click();
    await expect(page).toHaveURL(/code=\d+/);
    const id = new URL(page.url()).searchParams.get('code');

    await page.locator('[name=observaciones]').first().fill('Borrador modificado');
    await page.getByText('Guardar', { exact: true }).first().click();
    await expect(page).toHaveURL(new RegExp('code=' + id));
    expect(query(`SELECT observaciones FROM facturascli WHERE idfactura=${id}`)).toContain('Borrador modificado');
});

test('shared customer list hides company-global risk for restricted users', async ({ page }) => {
    const nick = query("SELECT idrecord FROM multicompany_demo WHERE entity='user' AND reference='atlantico'");
    await login(page, nick, DEMO_PASSWORD);
    await selectCompany(page, 'Atlántico');

    const response = await page.goto('/ListCliente');
    expect(response.status()).toBe(200);
    const header = await page.locator('table thead').first().innerText();
    expect(header).not.toContain('Riesgo actual');
});
