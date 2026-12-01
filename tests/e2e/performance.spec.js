import { test, expect } from '@playwright/test'

for (const width of [390, 1440]) {
    test(`dashboard bootstrap at ${width}px avoids history downloads and layout jumps`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 })
        await page.addInitScript(() => {
            localStorage.setItem('hml_cookie_consent_v1', 'rejected')
            window.testCLS = 0
            new PerformanceObserver(list => {
                for (const entry of list.getEntries()) {
                    if (!entry.hadRecentInput) window.testCLS += entry.value
                }
            }).observe({ type: 'layout-shift', buffered: true })
        })
        const downloads = []
        page.on('request', request => downloads.push(new URL(request.url()).pathname))
        await page.goto('/demo/start/parent')
        await expect(page.getByRole('main')).toBeVisible()
        await expect(page.getByRole('heading', { name: /Hi, / })).toBeVisible()
        await page.waitForTimeout(500)
        expect(await page.evaluate(() => window.testCLS)).toBeLessThan(0.1)
        const redundant = ['/dashboard/summary', '/goals/list-web', '/awards/redemptions-family-web',
            '/awards/list-web', '/awards/suggestions-family-web']
        expect(downloads.filter(path => redundant.includes(path))).toEqual([])
    })
}

test('switching the app language loads translations before rendering the selected language', async ({ page }) => {
    await page.goto('/demo/start/parent')
    await expect(page.getByRole('main')).toBeVisible()
    await page.waitForLoadState('networkidle')
    await page.getByRole('button', { name: 'EN', exact: true }).click()
    await page.evaluate(() => {
        window.testNavigationFinished = false
        document.addEventListener('inertia:finish', () => { window.testNavigationFinished = true }, { once: true })
    })
    await page.getByRole('menuitem', { name: 'Lietuvių', exact: true }).click()
    await page.waitForFunction(() => window.testNavigationFinished)
    await page.waitForLoadState('networkidle')
    await expect(page.getByRole('heading', { name: /Labas, / })).toBeVisible()
    await page.getByRole('button', { name: 'LT', exact: true }).click()
    await page.evaluate(() => {
        window.testNavigationFinished = false
        document.addEventListener('inertia:finish', () => { window.testNavigationFinished = true }, { once: true })
    })
    await page.getByRole('menuitem', { name: 'Deutsch', exact: true }).click()
    await page.waitForFunction(() => window.testNavigationFinished)
    await page.waitForLoadState('networkidle')
    await expect(page.getByRole('heading', { name: /Hallo/ })).toBeVisible()
})

test('a Lithuanian entry preloads its page and translations without unrelated languages', async ({ page }) => {
    await page.goto('/lt')
    await expect(page.getByRole('main')).toBeVisible()
    await expect(page.locator('link[rel="modulepreload"][href*="/Welcome-"]')).toHaveCount(1)
    await expect(page.locator('link[rel="modulepreload"][href*="/en-"]')).toHaveCount(1)
    await expect(page.locator('link[rel="modulepreload"][href*="/lt-"]')).toHaveCount(1)
    await expect(page.locator('link[rel="modulepreload"][href*="/de-"]')).toHaveCount(0)
    await expect(page.locator('link[rel="prefetch"]')).toHaveCount(0)
})
