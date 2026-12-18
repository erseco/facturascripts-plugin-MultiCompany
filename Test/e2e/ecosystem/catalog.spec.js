// MultiCompany for FacturaScripts, LGPL-3.0-or-later.
const { test, expect } = require('@playwright/test');
const { login, selectCompany, switchCompany, query, DEMO_PASSWORD } = require('../tests/helpers');

test.beforeEach(async ({ page }) => {
    await login(page, 'mc_demo_multiuser', DEMO_PASSWORD);
    await selectCompany(page, 'Atlántico');
});

test('CommandPalette requires both a visible list and permission to create', async ({ page }) => {
    await page.setViewportSize({ width: 768, height: 900 });
    await page.goto('/ListProducto');
    await expect(page.locator('#mcCompanySwitcher')).toBeInViewport({ ratio: 1 });
    await expect(page.locator('.command-palette-trigger')).toBeInViewport({ ratio: 1 });
    await page.locator('.command-palette-trigger').click();
    const results = page.locator('.command-palette-results');
    await expect(results).toContainText('Nuevo Producto');
    await expect(results).toContainText('Almacenes');
    await expect(results).not.toContainText('Nuevo Almacen');
    await expect(results).not.toContainText('AdminPlugins');
    await page.locator('.command-palette-item').filter({ hasText: 'Nuevo Producto' }).first().click();
    await expect(page).toHaveURL(/EditProducto/);
    await expect(page.locator('.mc-company-switcher')).toContainText('Atlántico');
});

async function options(page, action) {
    const response = await page.request.get('/QuickCreateAction', { params: { action } });
    expect(response.status(), action).toBe(200);
    expect(response.headers()['content-type'], action).toContain('application/json');
    const result = await response.json();
    expect(result.ok, action).toBe(true);
    return result.data;
}

function expectWarehouses(data, company) {
    expect(data.idempresa).toBeGreaterThan(0);
    const codes = query(`SELECT codalmacen FROM almacenes WHERE activo=1 AND idempresa=${Number(data.idempresa)}`);
    expect(data.almacenes.map(item => item.value).sort()).toEqual(codes.split('\n').sort());
    expect(data.almacenes.map(item => item.label)).toContain(company + ' Demo');
}

test('QuickCreate offers the correct warehouses, suppliers and fiscal years after a switch', async ({ page }) => {
    const a = await options(page, 'get-product-options');
    const first = await options(page, 'get-exercise-info');
    expectWarehouses(a, 'Atlántico');
    expect(a.proveedores.map(item => item.label)).toEqual(expect.arrayContaining([
        'Proveedor Atlántico Demo', 'Proveedor Demo MultiCompany'
    ]));
    expect(a.proveedores.map(item => item.label)).not.toContain('Proveedor Norte Demo');
    await switchCompany(page, 'Norte');
    const b = await options(page, 'get-product-options');
    const second = await options(page, 'get-exercise-info');
    expect(a.idempresa).not.toBe(b.idempresa);
    expect(first.codejercicio).not.toBe(second.codejercicio);
    expectWarehouses(b, 'Norte');
    expect(b.proveedores.map(item => item.label)).not.toContain('Proveedor Atlántico Demo');
    const stale = await page.request.post('/QuickCreateAction?action=create-product', {
        form: { idempresa: a.idempresa, referencia: 'MC-QC-STALE', descripcion: 'Old form' }
    });
    expect(stale.status()).toBe(403);
    const foreign = await page.request.post('/QuickCreateAction?action=create-product', {
        form: { idempresa: b.idempresa, referencia: 'MC-QC-WRONG', stock: 2, codalmacen: a.almacenes[0].value }
    });
    expect([400, 403]).toContain(foreign.status());
    expect(query("SELECT COUNT(*) FROM productos WHERE referencia IN ('MC-QC-STALE','MC-QC-WRONG')")).toBe('0');
});

test('a quick product created in a sales document enters only its own catalog and warehouse', async ({ page }) => {
    const reference = 'MC-QC-' + Date.now().toString(36).toUpperCase();
    await page.goto('/EditFacturaCliente');
    await page.locator('#findCustomerModal tr').filter({ hasText: 'Cliente Atlántico Demo' }).first().click();
    await page.locator('#findProductInput + button').click();
    await page.locator('#findProductModal .quick-create-product-btn').click();
    await page.locator('#quickCreateProductRef').fill(reference);
    await page.locator('#quickCreateProductDesc').fill(reference);
    const warehouse = page.locator('#quickCreateProductWarehouse');
    await expect(warehouse).toContainText('Atlántico');
    await expect(warehouse).not.toContainText('Norte');
    const [code] = await warehouse.selectOption({ label: 'Atlántico Demo' });
    await page.locator('#quickCreateProductStock').fill('7');
    await page.locator('#quickCreateProductPrice').fill('25');
    const saved = page.waitForResponse(response => response.url().includes('action=create-product'));
    await page.locator('#quickCreateProductSubmit').click();
    const response = await saved;
    expect(response.status()).toBe(200);
    expect((await response.json()).data.referencia).toBe(reference);
    const stock = query(`SELECT s.codalmacen, s.cantidad, a.idempresa, c.idempresa FROM stocks s
        JOIN almacenes a USING(codalmacen) JOIN multicompany_catalog c ON c.idproducto=s.idproducto
        WHERE s.referencia='${reference}'`);
    expect(stock.split('\n')).toHaveLength(1);
    const [stored, quantity, owner, linked] = stock.split('\t');
    expect(stored).toBe(code);
    expect(Number(quantity)).toBe(7);
    expect(linked).toBe(owner);
    await expect(page.locator('#quickCreateProductModal')).toBeHidden();
    await page.goto('/ListProducto?activetab=ListStock');
    await expect(page.locator('#formListStock')).toContainText(reference);
    await page.goto('/ListProducto');
    await expect(page.locator('#formListProducto')).toContainText(reference);
    await switchCompany(page, 'Norte');
    await page.goto('/ListProducto');
    await expect(page.locator('#formListProducto')).not.toContainText(reference);
});

test('a quick subaccount belongs to the selected company and open year', async ({ page }) => {
    const endpoint = '/QuickCreateAction';
    const year = await options(page, 'get-exercise-info');
    const search = await page.request.get(endpoint, {
        params: { action: 'search-cuentas', codejercicio: year.codejercicio, query: '700' }
    });
    const accounts = (await search.json()).data;
    const parent = accounts.find(row => row.codcuenta === '700');
    expect(parent).toBeTruthy();
    const params = { idcuenta: parent.idcuenta, codejercicio: year.codejercicio };
    const next = await page.request.get(endpoint, { params: { action: 'get-next-subcuenta-code', ...params } });
    const sub = (await next.json()).data;
    expect(sub.codejercicio).toBe(year.codejercicio);
    const create = await page.request.post(endpoint, {
        form: { action: 'create-subcuenta', ...params, codsubcuenta: sub.codsubcuenta, descripcion: 'MC quick test' }
    });
    expect(create.status()).toBe(200);
    const created = (await create.json()).data;
    expect(created.codejercicio).toBe(year.codejercicio);
    const accountId = Number(created.idsubcuenta);
    expect(query(`SELECT codejercicio FROM subcuentas WHERE idsubcuenta=${accountId}`)).toBe(year.codejercicio);
    await switchCompany(page, 'Norte');
    const otherYear = await options(page, 'get-exercise-info');
    const other = await page.request.get(endpoint, {
        params: { action: 'search-subcuenta', codejercicio: otherYear.codejercicio, query: 'MC quick test' }
    });
    expect((await other.json()).data).toEqual([]);
    const stale = await page.request.post(endpoint, {
        form: { action: 'create-subcuenta', ...params, codsubcuenta: sub.codsubcuenta }
    });
    expect([400, 403]).toContain(stale.status());
});
