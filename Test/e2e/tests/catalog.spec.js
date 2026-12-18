// MultiCompany for FacturaScripts, LGPL-3.0-or-later.
const { test, expect } = require('@playwright/test');
const { login, selectCompany, switchCompany, DEMO_PASSWORD } = require('./helpers');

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
        await expect(rows).toContainText(own);
        await expect(rows).toContainText(shared);
        await expect(rows).not.toContainText(other);
        await page.getByTitle('Ver catálogo completo', { exact: true }).first().click();
        await expect(rows).toContainText(other);
        await rows.locator('tr').filter({ hasText: other }).first().click();
        await expect(page).toHaveURL(new RegExp('Edit' + model + '\\?code='));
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
