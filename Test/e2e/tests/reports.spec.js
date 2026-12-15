// This file is part of MultiCompany plugin for FacturaScripts.
// Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { login, selectCompany, DEMO_PASSWORD } = require('./helpers');

function query(sql) {
    return execFileSync('docker', ['compose', 'exec', '-T', 'mariadb', 'mariadb', '-N', '-B',
        '-ufacturascripts', '-pfacturascripts', 'facturascripts', '-e', sql], { encoding: 'utf8' }).trim();
}

test('accounting reports are company scoped and exportable', async ({ page }) => {
    const nick = query("SELECT idrecord FROM multicompany_demo WHERE entity='user' AND reference='atlantico'");
    const atlantico = query("SELECT idrecord FROM multicompany_demo WHERE entity='company' AND reference='atlantico'");
    const teide = query("SELECT idrecord FROM multicompany_demo WHERE entity='company' AND reference='teide'");
    const exerciseA = query(`SELECT codejercicio FROM ejercicios WHERE idempresa=${atlantico} LIMIT 1`);
    const exerciseB = query(`SELECT codejercicio FROM ejercicios WHERE idempresa=${teide} LIMIT 1`);

    await login(page, nick, DEMO_PASSWORD);
    await selectCompany(page, 'Atlántico');

    for (const report of ['TrialBalance', 'TaxSummary']) {
        const response = await page.goto('/' + report);
        expect(response.status()).toBe(200);
        await expect(page.locator('body')).not.toContainText('Undefined');
        await expect(page.locator('body')).toContainText('Atlántico Demo');
    }

    for (const removed of ['BalanceSheet', 'ProfitAndLoss']) {
        await page.goto('/' + removed);
        await expect(page).not.toHaveURL(new RegExp('/' + removed + '$'));
    }

    // a fiscal year of another company cannot be requested by URL
    const denied = await page.goto(`/TrialBalance?codejercicio=${exerciseB}`);
    expect(denied.status()).toBe(403);

    const pdf = await page.request.get(`/TrialBalance?action=export&option=PDF&codejercicio=${exerciseA}`);
    expect(pdf.status()).toBe(200);
    expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');

    const csv = await page.request.get(`/TrialBalance?action=export&option=CSV&codejercicio=${exerciseA}`);
    expect(csv.status()).toBe(200);
    const csvText = await csv.text();
    expect(csvText).toContain('Subcuenta');
    expect(csvText).toContain('Saldo inicial');
    expect(csvText).toContain('Saldo final');
    const csvLines = csvText.trim().split(/\r?\n/);
    expect(csvLines.length).toBeGreaterThan(1);
    // CSV amounts are plain numbers with a dot decimal separator
    expect(csvLines[1]).toMatch(/;"?\d+\.\d{2}"?;"?\d+\.\d{2}"?;"?\d+\.\d{2}"?;"?\d+\.\d{2}"?$/);
});
