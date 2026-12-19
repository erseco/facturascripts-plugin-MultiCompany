// This file is part of MultiCompany plugin for FacturaScripts.
// Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>

const { expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');

const ADMIN = { nick: 'admin', password: 'admin' };
const DEMO_PASSWORD = 'Demo1234!';

function query(sql) {
    return execFileSync('docker', ['compose', 'exec', '-T', 'mariadb', 'mariadb', '-N', '-B',
        '-ufacturascripts', '-pfacturascripts', 'facturascripts', '-e', sql], { encoding: 'utf8' }).trim();
}

async function login(page, nick = ADMIN.nick, password = ADMIN.password) {
    await page.goto('/login');
    await page.locator('input[name="fsNick"]').fill(nick);
    await page.locator('input[name="fsPassword"]').fill(password);
    await page.locator('form:has(input[name="fsNick"]) button[type="submit"]').click();
    await page.waitForURL(/SelectCompany/, { timeout: 30000 });
}

async function cardNames(page) {
    return page.locator('.mc-company-card-name').allTextContents();
}

async function companyIdFromCard(page, name) {
    const form = page.locator('form:has(.mc-company-card)', { hasText: name }).first();
    return form.locator('input[name="idempresa"]').inputValue();
}

async function selectCompany(page, name) {
    await page.locator('.mc-company-card', { hasText: name }).first().click();
    await page.waitForLoadState('networkidle');
}

async function switchCompany(page, name) {
    await page.locator('.mc-company-switcher .dropdown-toggle').click();
    await page.locator('.mc-company-switcher form.mc-switch-form', { hasText: name }).first()
        .locator('button[type="submit"]').click();
    await page.waitForLoadState('networkidle');
}

async function logout(page) {
    const href = await page.locator('a[href*="action=logout"]').first().getAttribute('href');
    expect(href).toBeTruthy();
    await page.goto(href.replace(/&amp;/g, '&'));
}

async function primaryColor(page) {
    return page.evaluate(() => getComputedStyle(document.documentElement)
        .getPropertyValue('--bs-primary').trim());
}

module.exports = {
    ADMIN,
    DEMO_PASSWORD,
    cardNames,
    companyIdFromCard,
    login,
    logout,
    primaryColor,
    query,
    selectCompany,
    switchCompany
};
