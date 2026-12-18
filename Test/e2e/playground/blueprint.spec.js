// MultiCompany for FacturaScripts, LGPL-3.0-or-later.
const { test, expect } = require('@playwright/test');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

for (const file of ['blueprint.json', 'blueprint-ecosystem.json']) {
    test(file + ' provisions four companies, switches catalogs and survives a reload', async ({ page }) => {
        test.setTimeout(360000);
        const base = process.env.MC_BLUEPRINT_BASE_URL;
        const source = base ? new URL(file, base).href :
            Buffer.from(JSON.stringify(JSON.parse(readFileSync(resolve(__dirname, '../../..', file))))).toString('base64url');
        await page.goto('./?blueprint=' + encodeURIComponent(source), { waitUntil: 'domcontentloaded' });
        const app = page.frameLocator('#site-frame').frameLocator('#remote-frame');
        const cards = app.locator('.mc-company-card');
        const users = app.locator('.mc-demo-accounts tbody tr');
        const menu = app.locator('.mc-company-switcher');

        async function enter(company) {
            await expect(cards).toHaveCount(4, { timeout: 180000 });
            await expect(users).toHaveCount(7);
            await users.filter({ hasText: 'mc_demo_multiuser' }).locator('button').click();
            await expect(cards).toHaveCount(2);
            await cards.filter({ hasText: company }).click();
            await expect(menu.locator('.dropdown-toggle')).toContainText(company);
        }

        async function open(path) {
            const frame = page.frames().find(frame => /\/playground\/[^/]+\/php\d+\//.test(frame.url()));
            const response = await frame.goto(new URL(path, frame.url()).href, { waitUntil: 'domcontentloaded' });
            expect(response.status(), path).toBe(200);
        }

        await enter('Atlántico');
        for (const [own, other, code] of [['Atlántico', 'Norte', 'AT'], ['Norte', 'Atlántico', 'NO']]) {
            if (own === 'Norte') {
                await menu.locator('.dropdown-toggle').click();
                await menu.locator('form.mc-switch-form').filter({ hasText: own }).locator('button').first().click();
            }
            await expect(menu.locator('.dropdown-toggle')).toContainText(own);
            for (const model of ['Cliente', 'Proveedor', 'Producto', 'PedidoCliente', 'PresupuestoCliente',
                'FacturaCliente', 'FacturaProveedor', 'Stock']) {
                await open(model === 'Stock' ? 'ListProducto?activetab=ListStock' : 'List' + model);
                const list = app.locator('#formList' + model);
                await expect(list).toContainText(own + ' Demo');
                await expect(list).not.toContainText(other + ' Demo');
                if (['Cliente', 'Proveedor', 'Producto'].includes(model)) {
                    await expect(list).toContainText(new RegExp(model + ' demo MultiCompany', 'i'));
                }
            }
            await open('ListAsiento');
            await expect(app.locator('#formListAsiento')).toContainText('MultiCompany demo entry');
            for (const type of ['Cliente', 'Proveedor']) {
                await open('ListFactura' + type + '?activetab=ListRecibo' + type);
                const receipts = app.locator('#formListRecibo' + type + ' tbody a[href*="EditFactura"]');
                await expect(receipts).toHaveCount(1);
                await expect(receipts).toContainText((type === 'Cliente' ? 'F' : 'FP') + code);
            }
        }

        if (file === 'blueprint-ecosystem.json') {
            await expect(app.locator('.command-palette-trigger')).toBeVisible();
            await open('ServiceRenewalsDashboard');
            await expect(app.locator('a.btn[href$="ListServiceRenewal"]').first()).toBeVisible();
            await open('Modelo425');
            await expect(app.locator('select[name=codejercicio]')).toHaveValue(/^NO/);
            await open('EditFacturaCliente');
            await app.locator('#findCustomerModal tr').filter({ hasText: 'Cliente Norte Demo' }).first().click();
            await app.locator('#findProductInput + button').click();
            await expect(app.locator('#findProductModal .quick-create-product-btn')).toBeVisible();
        }

        // A saved link distinguishes a restored workspace from a freshly seeded one.
        await open('ListProducto?mc_catalog=all');
        await app.locator('#formListProducto tr').filter({ hasText: 'Producto Atlántico Demo' }).first().click();
        await app.getByTitle('Vincular a esta empresa', { exact: true }).first().click();
        await app.locator('#saveDynamicConfirmActionModalBtn').click();
        await expect(app.getByTitle('Desvincular de esta empresa').first()).toBeVisible();
        await open('ListProducto');
        await expect(app.locator('#formListProducto')).toContainText('Producto Atlántico Demo');

        // Playground writes to IndexedDB asynchronously. Its PHP restart waits for the pending journal.
        await page.locator('#panel-toggle-button').click();
        await page.locator('#info-tab').click();
        const opcache = page.locator('#info-opcache');
        await opcache.setChecked(!await opcache.isChecked());
        await page.locator('#config-apply').click();
        await expect(page.locator('#log-panel')).toContainText('Persistence journal flushed');
        await expect(cards).toHaveCount(4, { timeout: 90000 });
        await page.reload({ waitUntil: 'domcontentloaded' });
        await enter('Norte');
        await open('ListProducto');
        await expect(app.locator('#formListProducto')).toContainText('Producto Atlántico Demo');
    });
}
