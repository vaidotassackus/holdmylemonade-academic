import { chromium, devices } from '@playwright/test'
import fs from 'node:fs/promises'
import path from 'node:path'

const baseURL = process.env.PLAYWRIGHT_BASE_URL || 'http://127.0.0.1:8020'
const outputDir = process.env.HML_STORE_SCREENSHOT_DIR || 'public/store-assets/app-flow'
const localePath = process.env.HML_STORE_SCREENSHOT_LOCALE === 'en'
    ? '/'
    : `/${process.env.HML_STORE_SCREENSHOT_LOCALE || 'lt'}`

const appStoreDevice = devices['iPhone 15 Pro Max']
const googlePlayDevice = devices['Pixel 7']
const targets = [
    {
        name: 'app-store',
        outputDir,
        device: appStoreDevice,
        viewport: appStoreDevice.screen,
        deviceScaleFactor: appStoreDevice.deviceScaleFactor,
    },
    {
        name: 'google-play',
        outputDir: path.join(outputDir, 'google-play'),
        device: googlePlayDevice,
        viewport: { width: 360, height: 640 },
        deviceScaleFactor: 3,
    },
]
const consentChoiceKey = 'hml_cookie_consent_v1'
const consentCookieName = 'hml_meta_consent'
const screenshotStyles = `
    [data-demo-banner] {
        display: none !important;
    }
`
const flows = [
    {
        role: 'parent',
        shots: [
            ['01-parent-dashboard.png', '/app'],
            ['02-parent-goals.png', '/family-goals'],
            ['03-parent-rewards.png', '/awards-manage'],
        ],
    },
    {
        role: 'kid',
        shots: [
            ['04-kid-dashboard.png', '/app'],
            ['05-kid-goals.png', '/goals'],
            ['06-kid-rewards.png', '/awards'],
        ],
    },
]

async function waitForAppSettled(page) {
    await page.waitForLoadState('domcontentloaded')
    await page.addStyleTag({ content: screenshotStyles }).catch(() => {})
    await page.waitForTimeout(900)
    // Dismiss any modal that greets a returning user (for example kid updates),
    // otherwise it covers the screen the shot is meant to show. It only opens
    // once the activity feed has loaded, so this has to run after the wait above.
    await page.keyboard.press('Escape').catch(() => {})
    await page.waitForTimeout(600)
}

async function primeConsent(context) {
    await context.addCookies([
        {
            name: consentCookieName,
            value: 'rejected',
            url: baseURL,
            sameSite: 'Lax',
            expires: Math.floor(Date.now() / 1000) + (60 * 60 * 24 * 180),
        },
    ])

    await context.addInitScript((key) => {
        window.localStorage.setItem(key, 'rejected')
    }, consentChoiceKey)
}

async function assertNotLoginPage(page, route) {
    const currentUrl = new URL(page.url())

    if (currentUrl.pathname === '/login') {
        throw new Error(`Expected ${route} to render an authenticated app screen, got ${currentUrl.pathname}`)
    }
}

async function main() {
    const browser = await chromium.launch()
    try {
        for (const target of targets) {
            await fs.mkdir(target.outputDir, { recursive: true })

            for (const flow of flows) {
                const context = await browser.newContext({
                    ...target.device,
                    viewport: target.viewport,
                    screen: target.viewport,
                    deviceScaleFactor: target.deviceScaleFactor,
                    locale: 'lt-LT',
                })
                await primeConsent(context)

                const page = await context.newPage()

                await page.goto(new URL(localePath, baseURL).toString())
                await waitForAppSettled(page)

                await page.goto(new URL(`/demo/start/${flow.role}`, baseURL).toString())
                await waitForAppSettled(page)
                await assertNotLoginPage(page, `/demo/start/${flow.role}`)

                for (const [filename, route] of flow.shots) {
                    await page.goto(new URL(route, baseURL).toString())
                    await waitForAppSettled(page)
                    await assertNotLoginPage(page, route)
                    await page.screenshot({
                        path: path.join(target.outputDir, filename),
                        fullPage: false,
                    })
                    console.log(`Captured ${target.name}/${filename}`)
                }

                await context.close()
            }
        }
    } finally {
        await browser.close()
    }
}

main().catch((error) => {
    console.error(error)
    process.exit(1)
})
