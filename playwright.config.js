import { defineConfig, devices } from '@playwright/test';

// Run through docker/compose.e2e.yml, which provides the isolated application at http://php:8000.
export default defineConfig({
    testDir: './tests/e2e',
    timeout: 60000,
    expect: { timeout: 7000 },
    workers: 1,
    retries: 0,
    use: { baseURL: 'http://php:8000', trace: 'retain-on-failure', actionTimeout: 10000 },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 1000 } } }]
});
