// MultiCompany for FacturaScripts, LGPL-3.0-or-later.
const { test, expect } = require('@playwright/test');
const { login, logout, selectCompany, switchCompany, companyIdFromCard, query, DEMO_PASSWORD } = require('../tests/helpers');

test('ModelosIGIC keeps the annual draft and the selected year in their company', async ({ page }) => {
    await login(page, 'mc_demo_multiuser', DEMO_PASSWORD);
    const owner = await companyIdFromCard(page, 'Atlántico');
    await selectCompany(page, 'Atlántico');
    await page.goto('/Modelo420');
    await expect(page.locator('form:has([name=proceso]) [name=idempresa]').first()).toHaveValue(owner);

    await page.goto('/Modelo425');
    const year = page.locator('select[name=codejercicio]');
    const code = await year.inputValue();
    expect(code).toBeTruthy();
    const save = page.locator('form:has([name=proceso][value=guardar]) button');
    await expect(save).toBeVisible();

    const tab = await page.context().newPage();
    await tab.goto('/ListDeclaracionIGIC');
    await switchCompany(tab, 'Norte');
    const drafts = "SELECT COUNT(*) FROM declaraciones_igic WHERE tipo='425'";
    await save.click();
    expect(query(drafts)).toBe('0');
    await tab.goto('/Modelo425');
    await expect(tab.locator('select[name=codejercicio]')).not.toHaveValue(code);
    await expect(tab.locator('select[name=codejercicio] option[value="' + code + '"]')).toHaveCount(0);
    await expect(tab.locator('form:has([name=proceso][value=guardar]) button')).toBeVisible();
    await switchCompany(tab, 'Atlántico');
    await expect(tab.locator('.mc-company-switcher .dropdown-toggle')).toContainText('Atlántico');
    await page.goto('/Modelo425');
    await expect(year).toHaveValue(code);
    await save.click();
    await expect(page.locator('form:has([name=proceso][value=actualizar]) button')).toBeVisible();

    expect(query(drafts)).toBe('1');
    const invoices = query(`SELECT DISTINCT f.tipofactura, e.idempresa, COALESCE(c.idempresa, p.idempresa)
        FROM declaraciones_igic d JOIN ejercicios e USING(codejercicio)
        JOIN declaraciones_igic_facturas f USING(idmodelo)
        LEFT JOIN facturascli c ON f.tipofactura='cliente' AND f.idfactura=c.idfactura
        LEFT JOIN facturasprov p ON f.tipofactura='proveedor' AND f.idfactura=p.idfactura
        WHERE d.tipo='425' ORDER BY f.tipofactura`);
    expect(invoices).toBe(`cliente\t${owner}\t${owner}\nproveedor\t${owner}\t${owner}`);

    await page.goto('/ListDeclaracionIGIC');
    const rows = page.locator('#formListDeclaracionIGIC tbody');
    await expect(rows).toContainText(code);
    await expect(rows).toContainText(/borrador/i);
    await rows.getByText('425', { exact: true }).click();
    await expect(page.locator('#formEditDeclaracionIGIC [name=codejercicio]')).toHaveValue(code);
    await switchCompany(page, 'Norte');
    await page.goto('/ListDeclaracionIGIC');
    await expect(page.locator('#formListDeclaracionIGIC')).toBeVisible();
    await expect(rows).not.toContainText('425');
    await tab.close();

    // Only the administrator can remove the draft we just created.
    await logout(page);
    await login(page);
    await selectCompany(page, 'Atlántico');
    await page.goto('/Modelo425');
    await expect(year).toHaveValue(code);
    page.once('dialog', dialog => dialog.accept());
    await page.locator('form:has([name=proceso][value=eliminar]) button').click();
    await expect(save).toBeVisible();
    expect(query(drafts)).toBe('0');
});
