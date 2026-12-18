// MultiCompany for FacturaScripts, LGPL-3.0-or-later.
const { test, expect } = require('@playwright/test');
const { login, selectCompany, switchCompany, DEMO_PASSWORD } = require('./helpers');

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
