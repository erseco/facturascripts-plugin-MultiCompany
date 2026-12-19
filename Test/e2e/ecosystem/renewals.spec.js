// MultiCompany for FacturaScripts, LGPL-3.0-or-later.
const { test, expect } = require('@playwright/test');
const { login, selectCompany, switchCompany, companyIdFromCard, query, DEMO_PASSWORD } = require('../tests/helpers');

test('ServiceRenewals keeps the subscription, dashboard and quote in the selected company', async ({ page }) => {
    const name = 'mc-' + Date.now().toString(36) + '.example.invalid';
    await login(page, 'mc_demo_multiuser', DEMO_PASSWORD);
    const owner = await companyIdFromCard(page, 'Atlántico');
    await selectCompany(page, 'Atlántico');
    await page.goto('/EditServiceRenewal');
    const form = page.locator('#formEditServiceRenewal');
    await expect(form.locator('[name=idempresa]')).toHaveValue(owner);
    for (const field of ['codcustomer', 'idproduct']) {
        const input = form.locator('[data-field=' + field + ']');
        await input.click();
        await input.fill('Demo');
        const options = page.locator('ul.ui-autocomplete:visible');
        await expect(options).toContainText('Atlántico');
        await expect(options).toContainText('MultiCompany');
        await expect(options).not.toContainText('Norte');
        await options.locator('li').filter({ hasText: 'Atlántico' }).first().click();
        await expect(form.locator('input[name=' + field + ']')).toHaveValue(/^\d+$/);
        await expect(options).toBeHidden();
    }
    await form.locator('[name=service_identifier]').fill(name);
    await form.locator('[name=expiration_date]').fill('2030-07-01');
    await form.locator('[name=auto_send_quote]').selectOption('0');
    await form.getByRole('button', { name: 'Guardar', exact: true }).click();
    await expect(page).toHaveURL(/EditServiceRenewal\?.*code=\d+/);
    const subscription = page.url();
    await form.getByRole('button', { name: 'Generar presupuesto' }).click();
    await expect(form.locator('[name=service_identifier]')).toHaveValue(name);
    const tab = await page.context().newPage();
    await tab.goto('/ServiceRenewalsDashboard');
    const row = tab.locator('tr').filter({ hasText: name });
    await expect(row).toContainText('Cliente Atlántico');
    await expect(row.locator('a[href*="EditPresupuestoCliente"]')).toHaveCount(1);
    await tab.goto('/ListServiceRenewal');
    await expect(tab.locator('body')).toContainText(name);
    await switchCompany(tab, 'Norte');
    for (const path of ['/ListServiceRenewal', '/ServiceRenewalsDashboard']) {
        const response = await tab.goto(path);
        expect(response.status()).toBe(200);
        await expect(tab.locator('.mc-company-switcher')).toContainText('Norte');
        await expect(tab.locator('body')).not.toContainText(name);
    }
    await form.getByRole('button', { name: 'Suspender' }).click();
    await switchCompany(tab, 'Atlántico');
    await tab.goto(subscription);
    await expect(tab.locator('#formEditServiceRenewal [name=status]')).toHaveValue('active');
    const id = Number(new URL(subscription).searchParams.get('code'));
    const record = query(`SELECT r.status, r.idempresa, p.idempresa, a.idempresa, e.idempresa
        FROM service_renewals r JOIN service_renewal_cycles c ON c.service_renewal_id=r.id
        JOIN presupuestoscli p ON p.idpresupuesto=c.quote_id
        JOIN almacenes a ON a.codalmacen=p.codalmacen JOIN ejercicios e ON e.codejercicio=p.codejercicio
        WHERE r.id=${id}`);
    expect(record.split('\t')).toEqual(['active', owner, owner, owner, owner]);
    await tab.close();
});
