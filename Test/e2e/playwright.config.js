// This file is part of MultiCompany plugin for FacturaScripts.
// Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>

const { defineConfig, devices } = require('@playwright/test');

module.exports = defineConfig({
    testDir: process.env.MC_E2E_SUITE || './tests',
    timeout: 90000,
    expect: { timeout: 15000 },
    fullyParallel: false,
    retries: process.env.CI ? 1 : 0,
    workers: 1,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: process.env.FS_BASE_URL || 'http://localhost:8080',
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
        video: 'retain-on-failure'
    },
    projects: [
        { name: 'chromium', use: { ...devices['Desktop Chrome'] } }
    ]
});
