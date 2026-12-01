// Captures the Google Play listing screenshots: six demo screens per language,
// each framed at 1080x1920 with a caption on top.
//
// Run against the demo server from scripts/playwright-web-server.sh:
//   npm run store:play-listing
//
// That server uses SQLite, where today's streak check misses completions stored
// with a time part, so the header flame shows grey. Before capturing run:
//   sqlite3 /tmp/holdmylemonade-playwright.sqlite \
//     "update daily_completions set completion_date = substr(completion_date, 1, 10)"
import { chromium, devices } from '@playwright/test'
import fs from 'node:fs/promises'
import path from 'node:path'

const baseURL = process.env.PLAYWRIGHT_BASE_URL || 'http://127.0.0.1:8020'
const outputDir = process.env.HML_PLAY_LISTING_DIR || 'public/store-assets/play-listing'
const locales = (process.env.HML_PLAY_LISTING_LOCALES || 'lt,en,de').split(',')

const contextLocale = { lt: 'lt-LT', en: 'en-GB', de: 'de-DE' }
const weekPulseTitle = { lt: 'Savaitės pulsas', en: 'This Week Pulse', de: 'Wochen-Puls' }

const captions = {
    lt: {
        '01-kid-today': 'Vaikas mato, ką sutarėte šiandien',
        '02-kid-goals': 'Vaikas mato, kam taupo Lemo',
        '03-parent-approvals': 'Patvirtinate vienu paspaudimu',
        '04-kid-rewards': 'Lemo keičiami į jūsų apdovanojimus',
        '05-kid-week': 'Matote savaitės pažangą',
        '06-parent-goals': 'Visi šeimos tikslai vienoje vietoje',
    },
    en: {
        '01-kid-today': 'Your child sees what you agreed today',
        '02-kid-goals': 'Your child sees what they’re saving for',
        '03-parent-approvals': 'Approve with one tap',
        '04-kid-rewards': 'Swap Lemo for rewards you choose',
        '05-kid-week': 'Follow the week’s progress',
        '06-parent-goals': 'All family goals in one place',
    },
    de: {
        '01-kid-today': 'Das Kind sieht, was heute ansteht',
        '02-kid-goals': 'Das Kind sieht, wofür es spart',
        '03-parent-approvals': 'Mit einem Tippen bestätigen',
        '04-kid-rewards': 'Lemo gegen eure Belohnungen tauschen',
        '05-kid-week': 'Den Wochenfortschritt im Blick',
        '06-parent-goals': 'Alle Familienziele an einem Ort',
    },
}

// `input` scrolls the list's search box to that many CSS pixels from the top,
// so the cards under it are what the shot shows.
const flows = [
    {
        role: 'kid',
        shots: [
            { name: '01-kid-today', route: '/app' },
            { name: '02-kid-goals', route: '/goals' },
            { name: '04-kid-rewards', route: '/awards', input: 70 },
            { name: '05-kid-week', route: '/app', weekPulse: true },
        ],
    },
    {
        role: 'parent',
        shots: [
            { name: '03-parent-approvals', route: '/app' },
            { name: '06-parent-goals', route: '/family-goals', input: 215 },
        ],
    },
]

const screenshotStyles = `
    [data-demo-banner] {
        display: none !important;
    }
`

async function waitForAppSettled(page) {
    await page.waitForLoadState('domcontentloaded')
    await page.waitForLoadState('networkidle').catch(() => {})
    await page.addStyleTag({ content: screenshotStyles }).catch(() => {})
    await page.waitForTimeout(1200)
    // Dismiss any modal that greets a returning user, otherwise it covers the screen.
    await page.keyboard.press('Escape').catch(() => {})
    await page.waitForTimeout(600)
}

async function scrollForShot(page, shot, locale) {
    if (shot.weekPulse) {
        await page.getByText(weekPulseTitle[locale], { exact: true }).first().evaluate((node) => {
            const card = node.closest('section, article, [class*="rounded"]') || node
            window.scrollTo(0, Math.max(0, card.getBoundingClientRect().top + window.scrollY - 84))
        })
    } else if (shot.input !== undefined) {
        await page.locator('main input').first().evaluate((node, offset) => {
            window.scrollTo(0, Math.max(0, node.getBoundingClientRect().top + window.scrollY - offset))
        }, shot.input)
    } else {
        await page.evaluate(() => window.scrollTo(0, 0))
    }
    await page.waitForTimeout(500)
}

async function captureRawScreens(browser, locale) {
    const screens = {}

    for (const flow of flows) {
        const context = await browser.newContext({
            ...devices['Pixel 7'],
            viewport: { width: 430, height: 932 },
            screen: { width: 430, height: 932 },
            deviceScaleFactor: 3,
            locale: contextLocale[locale],
        })
        await context.addCookies([{ name: 'hml_meta_consent', value: 'rejected', url: baseURL, sameSite: 'Lax' }])
        await context.addInitScript(() => window.localStorage.setItem('hml_cookie_consent_v1', 'rejected'))
        const page = await context.newPage()

        await page.goto(new URL(locale === 'en' ? '/' : `/${locale}`, baseURL).toString())
        await waitForAppSettled(page)
        await page.goto(new URL(`/demo/start/${flow.role}`, baseURL).toString())
        await waitForAppSettled(page)

        for (const shot of flow.shots) {
            await page.goto(new URL(shot.route, baseURL).toString())
            await waitForAppSettled(page)
            if (new URL(page.url()).pathname === '/login') {
                throw new Error(`Expected ${shot.route} to render an app screen, got /login`)
            }
            await scrollForShot(page, shot, locale)
            screens[shot.name] = await page.screenshot()
        }

        await context.close()
    }

    return screens
}

function frameHtml(caption, screen) {
    return `<!doctype html><html><head><meta charset="utf-8">
<link href="https://fonts.googleapis.com/css2?family=Archivo:wght@800&display=block" rel="stylesheet">
<style>
    html, body { margin: 0; width: 1080px; height: 1920px; overflow: hidden; background: #F2C233; }
    .caption {
        position: absolute; top: 118px; left: 84px; right: 84px; height: 220px;
        display: flex; align-items: center; justify-content: center; text-align: center;
        font-family: 'Archivo', system-ui, sans-serif; font-weight: 800; color: #14110C;
        font-size: 84px; line-height: 1.06; letter-spacing: -0.015em; text-wrap: balance;
    }
    .phone {
        position: absolute; top: 420px; left: 100px; width: 880px; box-sizing: border-box;
        border: 14px solid #17140F; border-radius: 64px; background: #17140F;
        box-shadow: 0 30px 80px rgba(20, 17, 12, .28);
    }
    .phone img { display: block; width: 100%; border-radius: 50px; }
</style></head><body>
<div class="caption"><span id="caption">${caption}</span></div>
<div class="phone"><img src="data:image/png;base64,${screen.toString('base64')}"></div>
</body></html>`
}

async function frameScreens(browser, locale, screens) {
    const page = await browser.newPage({ viewport: { width: 1080, height: 1920 }, deviceScaleFactor: 1 })
    const dir = path.join(outputDir, locale)
    await fs.mkdir(dir, { recursive: true })

    for (const [name, caption] of Object.entries(captions[locale])) {
        await page.setContent(frameHtml(caption, screens[name]), { waitUntil: 'networkidle' })
        await page.evaluate(() => document.fonts.ready)
        // Shrink a long caption until it fits in two lines.
        await page.evaluate(() => {
            const box = document.querySelector('.caption')
            const text = document.getElementById('caption')
            let size = 84
            while (text.getBoundingClientRect().height > size * 1.06 * 2.5 && size > 60) {
                size -= 2
                box.style.fontSize = `${size}px`
            }
        })
        await page.screenshot({ path: path.join(dir, `${name}.png`) })
        console.log(`Captured ${locale}/${name}.png`)
    }

    await page.close()
}

async function main() {
    const browser = await chromium.launch()
    try {
        for (const locale of locales) {
            const screens = await captureRawScreens(browser, locale)
            await frameScreens(browser, locale, screens)
        }
    } finally {
        await browser.close()
    }
}

main().catch((error) => {
    console.error(error)
    process.exit(1)
})
