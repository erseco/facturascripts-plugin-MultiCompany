// This file is part of MultiCompany plugin for FacturaScripts.
// Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>

const { test, expect } = require('@playwright/test');
const {
    DEMO_PASSWORD,
    cardNames,
    companyIdFromCard,
    login,
    logout,
    primaryColor,
    query,
    selectCompany,
    switchCompany
} = require('./helpers');

test.describe('MultiCompany', () => {
    test('login requires an explicit company selection kept during navigation', async ({ page }) => {
        await login(page);
        await expect(page).toHaveURL(/\/SelectCompany/);
        await expect(page.locator('.mc-company-card').first()).toBeVisible();

        await selectCompany(page, 'Atlántico');

        await expect(page.locator('.mc-company-switcher')).toBeVisible();
        await expect(page.locator('.mc-company-switcher')).toContainText('Atlántico');

        await page.goto('/Dashboard');
        await expect(page.locator('.mc-company-switcher')).toContainText('Atlántico');

        await page.reload();
        await expect(page).not.toHaveURL(/SelectCompany/);
    });

    test('a user with a single company still has to select it', async ({ page }) => {
        const nick = query("SELECT idrecord FROM multicompany_demo WHERE entity='user' AND reference='norte'");
        await login(page, nick, DEMO_PASSWORD);

        const names = await cardNames(page);
        expect(names.some((name) => name.includes('Norte'))).toBeTruthy();
        expect(names.some((name) => name.includes('Atlántico'))).toBeFalsy();
        expect(names.some((name) => name.includes('Teide'))).toBeFalsy();

        await selectCompany(page, 'Norte');

        await page.goto('/Dashboard');
        await expect(page).toHaveURL(/MultiCompanyHome\?denied=Dashboard/);
        await expect(page.locator('.alert-warning').first()).toBeVisible();
    });

    test('a user without companies cannot enter', async ({ page }) => {
        const nick = query("SELECT idrecord FROM multicompany_demo WHERE entity='user' AND reference='restricted'");
        await login(page, nick, DEMO_PASSWORD);

        await expect(page.locator('.alert-danger')).toContainText(/empresa|company/i);
        expect(await cardNames(page)).toHaveLength(0);
    });

    test('branding follows the active company', async ({ page }) => {
        await login(page);
        const teideId = await companyIdFromCard(page, 'Teide');
        const atlanticoCard = page.locator('.mc-company-card', { hasText: 'Atlántico' }).first();
        const stripe = await atlanticoCard.locator('.mc-company-card-color')
            .evaluate((element) => getComputedStyle(element).backgroundColor);
        expect(stripe).toBe('rgb(37, 99, 235)');
        await selectCompany(page, 'Atlántico');
        expect(await primaryColor(page)).toBe('#2563eb');

        await switchCompany(page, 'Teide');
        expect(await primaryColor(page)).toBe('#15803d');
        await expect(page.locator('.mc-company-switcher')).toContainText('Teide');

        await page.goto(`/EditEmpresa?code=${teideId}`);
        await expect(page.getByText('Identidad visual de la aplicación')).toBeVisible();
        await expect(page.locator('input[name="mc_color"]')).toHaveValue(/#15803d/i);
    });

    test('switcher can return to the full selection screen', async ({ page }) => {
        await login(page);
        await selectCompany(page, 'Atlántico');

        await page.locator('.mc-company-switcher .dropdown-toggle').click();
        await page.locator('.mc-company-switcher a', { hasText: 'Todas las empresas' }).click();

        await expect(page).toHaveURL(/\/SelectCompany/);
        await expect(page.locator('.mc-company-card').first()).toBeVisible();
    });

    test('administrator configuration pages expose the company tabs', async ({ page }) => {
        await login(page);
        await selectCompany(page, 'Atlántico');

        await page.goto('/EditUser?code=admin&activetab=ListMultiCompanyUserCompanySub');
        await expect(page.locator('#formListMultiCompanyUserCompanySubNew')).toHaveCount(1);

        await page.goto('/ListMultiCompanyUserCompany');
        await expect(page.locator('table').first()).toBeVisible();
    });

    test('a stale form from another company tab is rejected', async ({ page }) => {
        await login(page);
        await selectCompany(page, 'Atlántico');

        await page.goto('/ListAlmacen');
        const editLink = page.locator('a[href*="EditAlmacen"]').first();
        await expect(editLink).toBeVisible();
        await editLink.click();
        await page.waitForLoadState('networkidle');

        const name = 'Stale E2E ' + Date.now();
        await page.locator('input[name="nombre"]').first().fill(name);

        const secondPage = await page.context().newPage();
        await secondPage.goto('/SelectCompany');
        await selectCompany(secondPage, 'Teide');

        await page.bringToFront();
        await page.locator('form:has(input[name="nombre"]) button[type="submit"]').first().click();
        await page.waitForLoadState('networkidle');

        await expect(page.locator('body')).toContainText(
            /Acceso denegado|Access denied|no tiene permiso|not allowed/i
        );

        await secondPage.goto('/ListAlmacen');
        await expect(secondPage.locator('body')).not.toContainText(name);

        // back in the company that owns the warehouse, the same form is a
        // legitimate edit of its own data (ADR 0008) and stays in that company
        await switchCompany(secondPage, 'Atlántico');
        await page.goBack();
        await page.locator('input[name="nombre"]').first().fill(name);
        await page.locator('form:has(input[name="nombre"]) button[type="submit"]').first().click();
        await page.waitForLoadState('networkidle');
        await secondPage.goto('/ListAlmacen');
        await expect(secondPage.locator('body')).toContainText(name);
        await switchCompany(secondPage, 'Teide');
        await secondPage.goto('/ListAlmacen');
        await expect(secondPage.locator('body')).not.toContainText(name);
        await secondPage.close();
    });

    test('a link to another assigned company asks to switch before opening it', async ({ page }) => {
        await login(page, 'mc_demo_multiuser', DEMO_PASSWORD);
        await selectCompany(page, 'Norte');
        await page.goto('/ListFacturaCliente');
        // the rows carry a hidden "open in a new tab" link with the record URL
        const link = page.locator('table a[href*="EditFacturaCliente?code="]').first();
        await expect(link).toBeAttached();
        const href = await link.getAttribute('href');

        await page.goto('/SelectCompany');
        await selectCompany(page, 'Atlántico');
        await page.goto(href);
        await expect(page).toHaveURL(/SelectCompany\?switch-to=/);
        const card = page.locator('.mc-switch-card');
        await expect(card).toContainText('Norte');
        await expect(card).toContainText('Atlántico');

        await card.locator('button[type="submit"]').click();
        await page.waitForLoadState('networkidle');
        await expect(page).toHaveURL(/EditFacturaCliente\?code=/);
        await expect(page.locator('.mc-company-switcher')).toContainText('Norte');
        await expect(page.locator('.mc-form-company')).toContainText('Norte');
    });

    test('logout starts a new authentication session', async ({ page }) => {
        await login(page);
        await selectCompany(page, 'Atlántico');
        await logout(page);

        await login(page);
        await expect(page).toHaveURL(/\/SelectCompany/);
    });
});

test.describe('Mobile navigation', () => {
    test.use({ viewport: { width: 390, height: 844 } });

    test('selection and switcher are usable on a phone viewport', async ({ page }) => {
        await login(page);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
        expect(overflow).toBeFalsy();
        await expect(page.locator('.mc-company-card').first()).toBeVisible();

        await selectCompany(page, 'Atlántico');
        const label = page.locator('.mc-company-switcher .mc-switcher-label');
        for (const width of [390, 320, 768]) {
            await page.setViewportSize({ width, height: 844 });
            await expect(label).toBeInViewport({ ratio: 1 });
            await expect(label).toHaveText('Atlántico');
            await page.locator('#mcCompanySwitcher').click();
            await expect(page.locator('.mc-company-switcher .dropdown-menu')).toBeInViewport({ ratio: 1 });
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
            await page.keyboard.press('Escape');
        }
        await page.setViewportSize({ width: 320, height: 640 });
        await switchCompany(page, 'Norte');
        await expect(label).toHaveText('Norte');
        await expect(label).toBeInViewport({ ratio: 1 });
    });
});
