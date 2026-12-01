import { chromium } from '@playwright/test'
import fs from 'node:fs/promises'
import path from 'node:path'
import { smartGoalWorksheetCopy } from '../resources/js/utils/smartGoalWorksheetCopy.js'

// A blank worksheet people can download and print, which is what searches like
// "smart ziele arbeitsblatt pdf" are actually asking for. The interactive sheet
// on the article stays as it is; this is the paper version of the same wording.
const OUT_DIR = 'public/downloads'
const FILENAMES = {
    en: 'smart-goal-worksheet-for-kids.pdf',
    lt: 'smart-tikslo-darbo-lapas-vaikams.pdf',
    de: 'smart-ziele-arbeitsblatt-fuer-kinder.pdf',
}

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')

function line(height = 34) {
    return `<div class="line" style="height:${height}px"></div>`
}

function page(c) {
    const smart = ['specific', 'measurable', 'achievable', 'relevant', 'timeBound']
        .map((k) => `
            <tr>
                <td class="smart-key">
                    <strong>${esc(c[k])}</strong>
                    <span>${esc(c[`${k}Help`])}</span>
                </td>
                <td>${line(40)}</td>
            </tr>`).join('')

    const steps = [1, 2, 3].map((n) => `
        <div class="step">
            <span class="bullet">${n}</span>
            ${line(30)}
        </div>`).join('')

    return `<!doctype html>
<html><head><meta charset="utf-8"><style>
    @page { size: A4; margin: 14mm 14mm 12mm; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: Helvetica, Arial, sans-serif; color: #0f172a; font-size: 11px; }
    .sheet { border: 2px solid #0f172a; border-radius: 12px; padding: 18px 20px; }
    header { border-bottom: 2px solid #0f172a; padding-bottom: 12px; text-align: center; }
    .eyebrow { font-size: 9px; font-weight: 700; letter-spacing: .18em; color: #4338ca; margin: 0; }
    h1 { font-size: 21px; font-weight: 800; margin: 4px 0 0; }
    .row { display: flex; gap: 18px; margin-top: 14px; }
    .row > div { flex: 1; }
    .label { font-size: 10px; font-weight: 700; display: block; margin-bottom: 2px; }
    .line { border-bottom: 1px solid #64748b; }
    table { width: 100%; border-collapse: separate; border-spacing: 0 7px; margin-top: 12px; }
    .smart-key { width: 122px; vertical-align: top; padding-right: 10px; }
    .smart-key strong { display: block; font-size: 10.5px; }
    .smart-key span { display: block; font-size: 8.5px; color: #64748b; line-height: 1.25; margin-top: 2px; }
    td { vertical-align: bottom; }
    h2 { font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; margin: 16px 0 6px; }
    .step { display: flex; align-items: flex-end; gap: 9px; margin-top: 7px; }
    .bullet { width: 17px; height: 17px; border-radius: 50%; background: #4338ca; color: #fff;
              font-size: 9px; font-weight: 800; display: flex; align-items: center; justify-content: center; flex: 0 0 17px; }
    .step .line { flex: 1; }
    .sign { margin-top: 20px; }
    .sign p { font-size: 9px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #64748b; margin: 0 0 22px; }
    .sign .row > div { border-bottom: 1px solid #0f172a; height: 1px; }
    footer { margin-top: 10px; text-align: center; font-size: 8.5px; color: #64748b; }
</style></head><body>
    <div class="sheet">
        <header>
            <p class="eyebrow">SMART</p>
            <h1>${esc(c.title)}</h1>
        </header>

        <div class="row">
            <div><span class="label">${esc(c.name)}</span>${line()}</div>
            <div><span class="label">${esc(c.date)}</span>${line()}</div>
        </div>

        <div style="margin-top:14px">
            <span class="label">${esc(c.wish)}</span>${line()}
        </div>

        <table>${smart}</table>

        <h2>${esc(c.steps)}</h2>
        ${steps}

        <div class="row">
            <div><span class="label">${esc(c.obstacle)}</span>${line()}</div>
            <div><span class="label">${esc(c.obstaclePlan)}</span>${line()}</div>
        </div>

        <div class="row">
            <div><span class="label">${esc(c.reward)}</span>${line()}</div>
            <div><span class="label">${esc(c.review)}</span>${line()}</div>
        </div>

        <div class="sign">
            <p>${esc(c.signature)}</p>
            <div class="row"><div></div><div></div></div>
        </div>
    </div>
    <footer>holdmylemonade.com</footer>
</body></html>`
}

const browser = await chromium.launch()
await fs.mkdir(OUT_DIR, { recursive: true })

for (const [locale, filename] of Object.entries(FILENAMES)) {
    const copy = smartGoalWorksheetCopy[locale]
    if (!copy) {
        console.error(`No copy for ${locale}, skipping.`)
        continue
    }

    const p = await browser.newPage()
    await p.setContent(page(copy), { waitUntil: 'load' })
    await p.pdf({ path: path.join(OUT_DIR, filename), format: 'A4', printBackground: true })
    await p.close()
    console.log(`Rendered ${filename}`)
}

await browser.close()
