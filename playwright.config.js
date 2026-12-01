import { defineConfig, devices } from '@playwright/test'

const baseURL = process.env.PLAYWRIGHT_BASE_URL || 'http://127.0.0.1:8020'
const webServerURL = `${baseURL}/login`

export default defineConfig({
    testDir: './tests/e2e',
    testIgnore: '**/growth/**',
    timeout: 30_000,
    fullyParallel: false,
    retries: process.env.CI ? 2 : 0,
    reporter: 'list',
    use: {
        baseURL,
        trace: 'on-first-retry',
        ...devices['Desktop Chrome'],
    },
    webServer: process.env.PLAYWRIGHT_BASE_URL ? undefined : {
        command: './scripts/playwright-web-server.sh',
        url: webServerURL,
        reuseExistingServer: false,
        timeout: 120_000,
    },
})
