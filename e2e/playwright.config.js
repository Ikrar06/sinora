// @ts-check
const { defineConfig, devices } = require('@playwright/test');

module.exports = defineConfig({
    testDir: './tests',
    // Satu alur utama yang panjang: AI mock, antrean lewat cron tiap menit, penerbitan PDF.
    timeout: 10 * 60 * 1000,
    expect: { timeout: 15_000 },
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never', outputFolder: 'playwright-report' }]] : 'list',
    outputDir: 'test-results',
    use: {
        baseURL: process.env.E2E_BASE_URL || 'http://localhost:8010',
        locale: 'id-ID',
        timezoneId: 'Asia/Makassar',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        permissions: ['clipboard-read', 'clipboard-write'],
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 1000 } } }],
});
