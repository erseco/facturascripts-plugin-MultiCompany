// MultiCompany for FacturaScripts, LGPL-3.0-or-later.
const { test, expect } = require('@playwright/test');
const { companyIdFromCard, login, query, selectCompany, switchCompany, DEMO_PASSWORD } = require('./helpers');

test('new native records belong only to the active catalog', async ({ page }) => {
    await login(page, 'mc_demo_multiuser', DEMO_PASSWORD);
    const company = await companyIdFromCard(page, 'Norte');
    await selectCompany(page, 'Norte');
    const label = 'MCFORM' + Date.now().toString(36).toUpperCase();
    for (const [model, table, column, key] of [
        ['Cliente', 'clientes', 'nombre', 'codcliente'],
        ['Proveedor', 'proveedores', 'nombre', 'codproveedor'],
        ['Producto', 'productos', 'descripcion', 'idproducto']
    ]) {
        await page.goto('/Edit' + model);
        const form = page.locator('#formEdit' + model);
        await form.locator('[name="' + column + '"]').fill(label);
        if (model === 'Producto') {
            await form.locator('[name="referencia"]').fill(label);
        }
        await form.locator('button[type="submit"]').click();
        await expect(page.getByTitle('Desvincular de esta empresa').first()).toBeVisible();
        expect(query(`SELECT c.idempresa FROM ${table} m LEFT JOIN multicompany_catalog c USING (${key})
            WHERE m.${column}='${label}'`)).toBe(company);
    }
});

test('an unsaved product stays on cancellation and cannot be saved from a stale tab', async ({ page }) => {
    await login(page, 'mc_demo_multiuser', DEMO_PASSWORD);
    await selectCompany(page, 'Atlántico');
    await page.goto('/EditProducto');
    const form = page.locator('#formEditProducto');
    const reference = 'MCSTALE' + Date.now().toString(36).toUpperCase();
    await form.locator('[name="referencia"]').fill(reference);
    await form.locator('[name="descripcion"]').fill(reference);
    let message;
    page.once('dialog', async dialog => {
        message = dialog.message();
        await dialog.dismiss();
    });
    await switchCompany(page, 'Norte');
    expect(message).toContain('cambios sin guardar');
    await expect(page).toHaveTitle(/Atlántico/);
    await expect(form.locator('[name="referencia"]')).toHaveValue(reference);

    const second = await page.context().newPage();
    await second.goto('/SelectCompany');
    await selectCompany(second, 'Norte');
    await page.bringToFront();
    const saved = page.waitForResponse(r => r.url().includes('/EditProducto') && r.request().method() === 'POST');
    await form.locator('button[type="submit"]').click();
    expect((await saved).status()).toBe(403);
    expect(query(`SELECT COUNT(*) FROM productos WHERE referencia='${reference}'`)).toBe('0');
});

for (const [model, dialog] of [['Cliente', 'Customer'], ['Proveedor', 'Supplier']]) {
    test(`${model} invoices offer the active warehouse and catalog`, async ({ page }) => {
        await login(page, 'mc_demo_multiuser', DEMO_PASSWORD);
        await selectCompany(page, 'Atlántico');
        await page.goto('/EditFactura' + model);
        const parties = page.locator('#find' + dialog + 'Modal');
        await expect(parties).toBeVisible();
        await expect(parties).toContainText(model + ' Atlántico Demo');
        await expect(parties).toContainText(model + ' Demo MultiCompany');
        await expect(parties).not.toContainText(model + ' Norte Demo');
        await parties.locator('tr').filter({ hasText: model + ' Atlántico Demo' }).first().click();
        const warehouses = page.locator('select[name="codalmacen"]');
        await expect(warehouses).toContainText('Atlántico');
        await expect(warehouses).not.toContainText('Norte');
        await page.locator('#findProductInput + button').click();
        const products = page.locator('#findProductModal');
        await expect(products).toBeVisible();
        await expect(products.locator('[data-reference="MC-ATLANTICO"]')).toBeVisible();
        await expect(products.locator('[data-reference="MC-DEMO-001"]')).toBeVisible();
        await expect(products.locator('[data-reference="MC-NORTE"]')).toHaveCount(0);
    });
}

test('orders, quotes, purchases and stock follow the active company', async ({ page }) => {
    await login(page, 'mc_demo_multiuser', DEMO_PASSWORD);
    await selectCompany(page, 'Atlántico');
    for (const [own, other] of [['Atlántico', 'Norte'], ['Norte', 'Atlántico']]) {
        if (own === 'Norte') {
            await switchCompany(page, own);
        }
        for (const list of ['ListPedidoCliente', 'ListPresupuestoCliente', 'ListFacturaProveedor']) {
            await page.goto('/' + list);
            const form = page.locator('#form' + list);
            await expect(form).toContainText(own + ' Demo');
            await expect(form).not.toContainText(other + ' Demo');
        }
        await page.goto('/ListProducto?activetab=ListStock');
        const stock = page.locator('#formListStock');
        await expect(stock).toContainText('Producto ' + own + ' Demo');
        await expect(stock).not.toContainText('Producto ' + other + ' Demo');
    }
});

for (const model of ['Cliente', 'Proveedor', 'Producto']) {
    test(`${model} catalog follows the company and links the same record`, async ({ page }) => {
        await login(page, 'mc_demo_multiuser', DEMO_PASSWORD);
        await selectCompany(page, 'Atlántico');
        const list = '/List' + model;
        const own = model + ' Atlántico Demo';
        const other = model + ' Norte Demo';
        const shared = new RegExp(model + ' demo MultiCompany', 'i');
        const rows = page.locator('#formList' + model);
        await page.goto(list);
        await expect(page).toHaveTitle(/Catálogo de esta empresa/);
        await expect(rows).toContainText(own);
        await expect(rows).toContainText(shared);
        await expect(rows).not.toContainText(other);
        await page.getByTitle('Ver catálogo completo', { exact: true }).first().click();
        await expect(page).toHaveTitle(/Catálogo completo/);
        await expect(rows).toContainText(other);
        const search = rows.locator('input[name="query"]');
        await search.fill('Norte');
        await search.press('Enter');
        await expect(rows).not.toContainText(own);
        await expect(rows).toContainText(other);
        await rows.locator('tr').filter({ hasText: other }).first().click();
        await expect(page).toHaveURL(new RegExp('Edit' + model + '\\?code='));
        await expect(page).toHaveTitle(/Ficha compartida/);
        const url = page.url();
        await page.getByTitle('Vincular a esta empresa', { exact: true }).first().click();
        await page.locator('#saveDynamicConfirmActionModalBtn').click();
        await expect(page.getByTitle('Desvincular de esta empresa').first()).toBeVisible();

        await page.goto(list);
        await expect(rows).toContainText(other);
        await page.goto(url);
        await page.getByTitle('Desvincular de esta empresa').first().click();
        await page.locator('#saveDynamicConfirmActionModalBtn').click();
        await expect(page.getByTitle('Vincular a esta empresa', { exact: true }).first()).toBeVisible();
        await page.goto(list);
        await expect(rows).toContainText(own);
        await expect(rows).not.toContainText(other);
        await switchCompany(page, 'Norte');
        await page.goto(list);
        await expect(rows).toContainText(other);
        await expect(rows).toContainText(shared);
        await expect(rows).not.toContainText(own);
    });
}
