import { defineConfig, devices } from '@playwright/test'
import { mkdtempSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

process.env.HML_GROWTH_QA_DIR ||= mkdtempSync(join(tmpdir(), 'hml-growth-qa-'))

export default defineConfig({
    testDir: './tests/e2e/growth',
    testMatch: '**/*.spec.js',
    workers: 1,
    fullyParallel: false,
    timeout: 90_000,
    retries: 0,
    reporter: 'list',
    outputDir: './test-results/growth',
    use: { ...devices['Desktop Chrome'], baseURL: 'http://127.0.0.1:8022', actionTimeout: 15_000, trace: 'retain-on-failure' },
    webServer: [
        { command: 'node tests/e2e/growth/server.mjs web', url: 'http://127.0.0.1:8022/login', timeout: 120_000, reuseExistingServer: false },
        { command: 'node tests/e2e/growth/server.mjs admin', url: 'http://127.0.0.1:8023/login', timeout: 120_000, reuseExistingServer: false },
    ],
})
