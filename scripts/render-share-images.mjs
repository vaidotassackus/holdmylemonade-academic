// Draws the link preview images (Open Graph / Twitter) in the v3 look, one per
// site language: public/og-image-lt.png, -en.png, -de.png, 1200 x 630.
// public/og-image.png is the English one, for anything that asks without a
// language. Run: node scripts/render-share-images.mjs
import { chromium } from '@playwright/test'
import fs from 'node:fs/promises'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { LED_DIM_PATH, ledFrame, ledLayers } from '../resources/js/utils/pixelArt.js'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const font = path.join(root, 'resources/fonts/google-sans-flex/GoogleSansFlex-latin.woff2')
const logo = path.join(root, 'public/holdmylemonade.png')

// The landing page's headline, and two goals like the ones in its hero.
const TEXTS = {
    lt: {
        title: 'Kasdien prašote to paties?',
        lead: 'Tikslai, Lemo ir apdovanojimai visai šeimai.',
        goals: [['Skaityti 15 minučių', 15], ['Sutvarkyti kambarį', 10]],
    },
    en: {
        title: 'Asking for the same things every day?',
        lead: 'Goals, Lemo and rewards for the whole family.',
        goals: [['Read for 15 minutes', 15], ['Tidy your room', 10]],
    },
    de: {
        title: 'Jeden Tag dieselben Bitten?',
        lead: 'Ziele, Lemo und Belohnungen für die ganze Familie.',
        goals: [['15 Minuten lesen', 15], ['Zimmer aufräumen', 10]],
    },
}

function ledSvg() {
    const lit = ledLayers(ledFrame('lemo'))
        .map(({ color, d }) => `<path class="lit" stroke="${color}" d="${d}"/>`)
        .join('')
    return `<svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg"><path class="dim" d="${LED_DIM_PATH}"/>${lit}</svg>`
}

function page(lang) {
    const t = TEXTS[lang]
    const goals = t.goals
        .map(([title, lemo]) => `<div class="goal"><i class="box"></i><span>${title}</span><b>+${lemo}</b></div>`)
        .join('')
    return `<!DOCTYPE html><html lang="${lang}"><head><meta charset="utf-8"><style>
@font-face { font-family: 'Flex'; src: url('file://${font}') format('woff2'); font-weight: 400 800; }
* { box-sizing: border-box; margin: 0; }
html, body { width: 1200px; height: 630px; }
body {
    background: #FBF8F1; color: #151515;
    font-family: 'Flex', system-ui, sans-serif;
    display: grid; grid-template-columns: 1fr 400px; gap: 56px;
    padding: 64px 72px; align-items: center;
}
.words { display: flex; flex-direction: column; gap: 28px; }
.logo { height: 64px; width: auto; align-self: flex-start; }
h1 {
    font-variation-settings: 'ROND' 100; font-weight: 800;
    font-size: 72px; line-height: 1.02; letter-spacing: -0.02em; text-wrap: balance;
}
p { text-wrap: balance; font-size: 28px; line-height: 1.3; color: #5F5B52; font-weight: 500; }
.side { display: flex; flex-direction: column; gap: 14px; align-items: stretch; }
.led {
    width: 236px; height: 236px; align-self: center; margin-bottom: 18px;
    background: #141414; border-radius: 23%; display: grid; place-items: center;
}
.led svg { width: 80%; height: 80%; }
.dim, .lit { fill: none; stroke-width: 0.72; stroke-linecap: round; stroke-dasharray: 0 1; }
.dim { stroke: #262626; }
.goal {
    display: flex; align-items: center; gap: 16px;
    background: #FFE58F; border-radius: 24px; padding: 18px 22px;
    font-size: 24px; font-weight: 700;
}
.goal span { flex: 1; }
.goal b { font-weight: 800; }
.box { width: 26px; height: 26px; border: 3px solid #151515; border-radius: 8px; flex: none; }
</style></head><body>
<div class="words">
    <img class="logo" src="file://${logo}" alt="">
    <h1>${t.title}</h1>
    <p>${t.lead}</p>
</div>
<div class="side"><div class="led">${ledSvg()}</div>${goals}</div>
</body></html>`
}

const browser = await chromium.launch()
const tab = await browser.newPage({ viewport: { width: 1200, height: 630 }, deviceScaleFactor: 1 })
const tmp = await fs.mkdtemp(path.join(root, 'storage/framework/share-'))

for (const lang of Object.keys(TEXTS)) {
    const file = path.join(tmp, `${lang}.html`)
    await fs.writeFile(file, page(lang))
    await tab.goto(`file://${file}`)
    await tab.evaluate(() => document.fonts.ready)
    const out = path.join(root, `public/og-image-${lang}.png`)
    await tab.screenshot({ path: out })
    if (lang === 'en') await fs.copyFile(out, path.join(root, 'public/og-image.png'))
    console.log(out)
}

await fs.rm(tmp, { recursive: true })
await browser.close()
