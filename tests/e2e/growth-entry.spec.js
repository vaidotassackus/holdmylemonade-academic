import { test, expect } from '@playwright/test'

const locales = [
    { locale: 'en', home: '/', title: 'Asking for the same things every day?', smart: '/learn/how-to-set-goals-for-kids-smart-method', routine: '/learn/daily-routine-for-kids-by-age', preset: 'Read for 15 minutes', goal: 'Read for 15 minutes today', age: "Child's age", time: 'Part of the day', save: 'Save for my family', useRoutine: 'Use this routine', read15: 'Read for 15 minutes' },
    { locale: 'lt', home: '/lt', title: 'Kasdien prašote to paties?', smart: '/lt/straipsniai/kaip-kelti-tikslus-vaikams-smart-metodas', routine: '/lt/straipsniai/vaiku-dienos-rutina-pagal-amziu', preset: 'Skaityti 15 minučių', goal: 'Šiandien skaityti 15 min.', age: 'Vaiko amžius', time: 'Dienos dalis', save: 'Išsaugoti šeimai', useRoutine: 'Naudoti šią rutiną', read15: 'Skaityti 15 minučių' },
    { locale: 'de', home: '/de', title: 'Jeden Tag dieselben Bitten?', smart: '/de/artikel/ziele-setzen-fuer-kinder-smart-methode', routine: '/de/artikel/morgenroutine-fuer-kinder-schritt-fuer-schritt', preset: '15 Minuten lesen', goal: 'Heute 15 Minuten lesen', age: 'Alter des Kindes', time: 'Tageszeit', save: 'Für meine Familie speichern', useRoutine: 'Diese Routine verwenden', read15: '15 Minuten lesen' },
]

test.beforeEach(async ({ page }) => {
    await page.addInitScript(() => localStorage.setItem('hml_cookie_consent_v1', 'rejected'))
})

for (const copy of locales) {
    test(`${copy.locale}: homepage shows a concrete family example and one primary hero CTA`, async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 })
        await page.goto(copy.home)
        await expect(page.getByRole('heading', { name: copy.title })).toBeVisible()
        const hero = page.locator('section[aria-labelledby="family-start-title"]')
        await expect(hero.locator('a[href="/register?entry=home"]')).toHaveCount(1)
        // The hero shows a live piece of the app in the page's language.
        await expect(hero.getByRole('button', { name: new RegExp(copy.read15) })).toBeVisible()
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    })

    test(`${copy.locale}: early article CTA opens the tool and a preset survives registration`, async ({ page }) => {
        await page.goto(copy.smart)
        const shortcut = page.locator('a[href="#article-family-tool"]')
        await expect(shortcut).toHaveCount(1)
        expect(await shortcut.evaluate(link => Boolean(link.compareDocumentPosition(document.querySelector('article.prose')) & Node.DOCUMENT_POSITION_FOLLOWING))).toBe(true)
        await shortcut.click()
        await page.getByRole('button', { name: copy.preset, exact: true }).click()
        await expect(page.locator('input[name="smart-goal-timeframe"][value="today"]')).toBeChecked()
        await expect(page.locator('input[name="smart-goal-timeframe"][value="week"]')).not.toBeChecked()
        await expect(page.getByRole('heading', { name: copy.goal, exact: true })).toBeVisible()
        await page.getByRole('button', { name: copy.save, exact: true }).click()
        await expect(page).toHaveURL(/\/register\?entry=smart_goal_generator/)
        const draft = await page.evaluate(() => JSON.parse(localStorage.getItem('hml_article_routine_draft_v1')))
        expect(draft.locale).toBe(copy.locale)
        expect(draft.goals[0].title).toBe(copy.goal)
        await page.reload()
        expect(await page.evaluate(() => JSON.parse(localStorage.getItem('hml_article_routine_draft_v1')).goals[0].title)).toBe(copy.goal)
    })

    test(`${copy.locale}: age and evening choices preserve the selected routine`, async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 })
        await page.goto(copy.routine)
        await page.locator('a[href="#article-family-tool"]').click()
        await page.getByLabel(copy.age, { exact: true }).selectOption('10-12')
        await page.getByLabel(copy.time, { exact: true }).selectOption('evening')
        await expect(page.locator('#article-family-tool').getByText(copy.read15, { exact: true })).toBeVisible()
        const checkboxes = page.locator('#article-family-tool input[type="checkbox"]')
        await checkboxes.nth(0).uncheck()
        await checkboxes.nth(1).uncheck()
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
        await page.getByRole('button', { name: copy.useRoutine, exact: true }).click()
        await expect(page).toHaveURL(url => url.pathname === '/register' && url.searchParams.get('entry') === 'article_routine')
        const draft = await page.evaluate(() => JSON.parse(localStorage.getItem('hml_article_routine_draft_v1')))
        expect(draft.locale).toBe(copy.locale)
        expect(draft.goals).toHaveLength(1)
        expect(draft.goals[0].title).toBe(copy.read15)
    })
}
