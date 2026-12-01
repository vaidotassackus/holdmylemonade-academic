import { test, expect } from '@playwright/test'

// CSS viewport stress cases, not claims about iPhone Duo's Safari/point sizes.
const viewports = [
    { name: 'narrow split window', width: 320, height: 640 },
    { name: 'small phone', width: 360, height: 640 },
    { name: 'compact outer display', width: 466, height: 678 },
    { name: 'expanded landscape', width: 890, height: 626 },
    { name: 'expanded portrait', width: 626, height: 890 },
]

test.use({ isMobile: true, hasTouch: true, reducedMotion: 'reduce' })

test.beforeEach(async ({ page }) => {
    await page.addInitScript(() => localStorage.setItem('hml_cookie_consent_v1', 'rejected'))
})

test.afterEach(async ({ page }, testInfo) => {
    if (testInfo.status === testInfo.expectedStatus) return
    await testInfo.attach('responsive-failure', {
        body: await page.screenshot({ fullPage: true }),
        contentType: 'image/png',
    })
    const layout = await page.evaluate(() => ({
        url: location.pathname,
        viewport: { width: innerWidth, height: innerHeight },
        documentWidth: document.documentElement.scrollWidth,
        overflowingElements: Array.from(document.querySelectorAll('body *')).flatMap((element) => {
            const bounds = element.getBoundingClientRect()
            if (!bounds.width || (bounds.left >= -1 && bounds.right <= innerWidth + 1)) return []
            return [{
                tag: element.tagName,
                id: element.id,
                class: element.getAttribute('class'),
                left: bounds.left,
                right: bounds.right,
                text: element.children.length ? undefined : element.textContent?.slice(0, 100),
            }]
        }).slice(0, 50),
    }))
    await testInfo.attach('responsive-layout', {
        body: Buffer.from(JSON.stringify(layout, null, 2)),
        contentType: 'application/json',
    })
})

async function startDemo(page, role = 'parent') {
    await page.goto(`/demo/start/${role}`)
    await page.waitForURL(/\/app/, { timeout: 15_000 })
    await expect(page.getByRole('main')).toBeVisible()
}

async function expectNoHorizontalOverflow(page) {
    await expect.poll(() => page.evaluate(() => (
        document.documentElement.scrollWidth - document.documentElement.clientWidth
    ))).toBeLessThanOrEqual(1)
}

async function expectWithinViewport(locator, insets = {}) {
    await expect(locator).toBeVisible()
    await expect.poll(() => locator.evaluate((element, safe) => {
        const bounds = element.getBoundingClientRect()
        return bounds.left >= (safe.left ?? 0) - 1
            && bounds.top >= (safe.top ?? 0) - 1
            && bounds.right <= window.innerWidth - (safe.right ?? 0) + 1
            && bounds.bottom <= window.innerHeight - (safe.bottom ?? 0) + 1
    }, insets)).toBe(true)
}

for (const viewport of viewports) {
    test(`${viewport.name}: public entry and registration fit the viewport`, async ({ page }) => {
        await page.setViewportSize(viewport)
        await page.goto('/')
        await expect(page.getByRole('heading', { name: 'Asking for the same things every day?' })).toBeVisible()
        await expectNoHorizontalOverflow(page)

        const registerLink = page.locator('section[aria-labelledby="family-start-title"] a[href="/register?entry=home"]')
        await registerLink.scrollIntoViewIfNeeded()
        await expectWithinViewport(registerLink)
        await registerLink.click()
        await expect(page).toHaveURL(/\/register\?entry=home/)
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
        await expectNoHorizontalOverflow(page)
    })

    test(`${viewport.name}: parent dashboard and family pages fit the viewport`, async ({ page }) => {
        await page.setViewportSize(viewport)
        await startDemo(page)
        await expect(page.getByRole('heading', { name: 'Today', exact: true })).toBeVisible()
        await expectNoHorizontalOverflow(page)

        for (const path of ['/family-goals', '/awards-manage', '/insights', '/family']) {
            await page.goto(path)
            await expect(page.getByRole('main').getByRole('heading', { level: 1 })).toBeVisible()
            await expectNoHorizontalOverflow(page)
        }
    })
}

test('the navigation stays reachable through folding and releases scroll at desktop width', async ({ page }) => {
    await page.setViewportSize({ width: 466, height: 678 })
    await startDemo(page)
    await page.evaluate(() => { window.foldableDocumentMarker = 'same-document' })

    const menu = page.locator('#hml-mobile-menu')
    await page.getByRole('button', { name: 'Open menu', exact: true }).click()

    for (const viewport of [{ width: 890, height: 626 }, { width: 678, height: 466 }, { width: 320, height: 640 }]) {
        await page.setViewportSize(viewport)
        await expect(menu).toBeVisible()
        await expectWithinViewport(menu)
        await expect.poll(() => page.evaluate(() => (
            document.getElementById('hml-mobile-menu').getBoundingClientRect().top
            - document.querySelector('.hml-header').getBoundingClientRect().bottom
        ))).toBeGreaterThanOrEqual(-1)

        const logout = menu.getByRole('button', { name: 'Log out', exact: true })
        await logout.scrollIntoViewIfNeeded()
        await expectWithinViewport(logout)
        await expectNoHorizontalOverflow(page)
    }

    await page.setViewportSize({ width: 1280, height: 720 })
    await expect(menu).toBeHidden()
    await expect.poll(() => page.evaluate(() => getComputedStyle(document.body).overflowY)).not.toBe('hidden')
    await page.setViewportSize({ width: 466, height: 678 })
    await expect(menu).toBeHidden()
    await page.getByRole('button', { name: 'Open menu', exact: true }).click()
    await menu.getByRole('link', { name: 'Goals', exact: true }).click()
    await expect(page).toHaveURL(/\/family-goals/)
    await expect(menu).toBeHidden()
    expect(await page.evaluate(() => window.foldableDocumentMarker)).toBe('same-document')
})

test('compact menu leaves context visible and supports keyboard dismissal', async ({ page }) => {
    await page.setViewportSize({ width: 890, height: 626 })
    await startDemo(page)
    const trigger = page.getByRole('button', { name: 'Open menu', exact: true })
    const drawer = page.locator('#hml-mobile-menu')
    await trigger.click()
    await expect(drawer).toHaveAttribute('aria-modal', 'true')
    expect((await drawer.boundingBox()).width).toBeLessThan(400)
    await expect(page.locator('.hml-app-workspace')).toHaveAttribute('inert', '')

    const logout = drawer.getByRole('button', { name: 'Log out', exact: true })
    await logout.focus()
    await page.keyboard.press('Tab')
    await expect.poll(() => drawer.evaluate(el => el.contains(document.activeElement))).toBe(true)
    await page.keyboard.press('Shift+Tab')
    await expect(logout).toBeFocused()
    await page.keyboard.press('Escape')
    await expect(drawer).toBeHidden()
    await expect(trigger).toBeFocused()
    await expect(page.locator('.hml-app-workspace')).not.toHaveAttribute('inert', '')
    await expect.poll(() => page.evaluate(() => document.body.style.overflow)).not.toBe('hidden')

    await trigger.click()
    await page.mouse.click(10, 200)
    await expect(drawer).toBeHidden()
})

for (const role of ['parent', 'kid']) {
    test(`${role} can navigate expanded pages without opening the menu`, async ({ page }) => {
        await page.setViewportSize({ width: 890, height: 626 })
        await startDemo(page, role)
        const welcome = page.getByRole('button', { name: 'Got it', exact: true })
        if (await welcome.isVisible()) await welcome.click()
        const rail = page.locator('.hml-app-rail')
        await expect(rail).toBeVisible()
        await rail.getByRole('link', { name: 'Goals', exact: true }).click()
        await expect(page).toHaveURL(role === 'kid' ? /\/goals$/ : /\/family-goals$/)
        await expect(rail.getByRole('link', { name: 'Goals', exact: true })).toHaveAttribute('aria-current', 'page')
        await expect(page.locator('#hml-mobile-menu')).toBeHidden()
        await expectNoHorizontalOverflow(page)

        for (const width of [626, 1024, 1279]) {
            await page.setViewportSize({ width, height: 890 })
            const [nav, main] = await Promise.all([rail.boundingBox(), page.locator('.hml-app-workspace > main').boundingBox()])
            expect(nav.x + nav.width).toBeLessThanOrEqual(main.x + 1)
            await expectNoHorizontalOverflow(page)
        }
        await page.setViewportSize({ width: 390, height: 844 })
        await expect(rail).toBeHidden()
        await expect(page.getByRole('button', { name: 'Open menu', exact: true })).toBeVisible()
        await page.setViewportSize({ width: 1280, height: 900 })
        await expect(rail).toBeHidden()
        await expect(page.locator('.app-navigation--horizontal').getByRole('link', { name: 'Goals', exact: true })).toBeVisible()
    })
}

test('an unfinished goal survives unfolding, rotation and reduced window height with reachable actions', async ({ page }) => {
    await page.setViewportSize({ width: 466, height: 678 })
    await startDemo(page)
    await page.goto('/family-goals')
    let releaseCsrf
    const csrfReady = new Promise(resolve => { releaseCsrf = resolve })
    await page.route('**/_csrf-json', async route => {
        await csrfReady
        await route.continue()
    })
    await page.getByRole('button', { name: 'New goal', exact: true }).click()

    const dialog = page.getByRole('dialog')
    const title = dialog.getByPlaceholder('e.g., 10 pages of a book every day')
    const draft = 'Read together after unfolding'
    await title.fill(draft)
    await page.evaluate(() => { window.foldableDocumentMarker = 'goal-draft' })

    for (const viewport of [
        { width: 890, height: 626 },
        { width: 626, height: 890 },
        { width: 320, height: 440 },
        { width: 466, height: 678 },
    ]) {
        await page.setViewportSize(viewport)
        await expect(title).toHaveValue(draft)
        await expectWithinViewport(page.locator('#goalForm').locator('..'))
        await expectWithinViewport(dialog.getByRole('button', { name: 'Create', exact: true }))
        await expectWithinViewport(dialog.getByRole('button', { name: 'Cancel', exact: true }))
        await expectNoHorizontalOverflow(page)
    }

    const [csrfResponse] = await Promise.all([
        page.waitForResponse(response => response.url().includes('/_csrf-json') && response.ok()),
        Promise.resolve().then(releaseCsrf),
    ])
    await csrfResponse.finished()
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(resolve)))
    await expect(title).toHaveValue(draft)
    await dialog.getByRole('button', { name: 'Cancel', exact: true }).click()
    await expect(dialog).toBeHidden()
    expect(await page.evaluate(() => window.foldableDocumentMarker)).toBe('goal-draft')
})

test('asymmetric native safe areas keep navigation and goal actions clear of screen edges', async ({ page }) => {
    await page.setViewportSize({ width: 678, height: 466 })
    await startDemo(page)
    const safe = { top: 28, right: 8, bottom: 18, left: 44 }
    await page.evaluate((insets) => {
        for (const [edge, value] of Object.entries(insets)) {
            document.documentElement.style.setProperty(`--hml-native-safe-area-${edge}`, `${value}px`)
        }
        window.dispatchEvent(new Event('resize'))
    }, safe)

    const menu = page.locator('#hml-mobile-menu')
    await page.getByRole('button', { name: 'Open menu', exact: true }).click()
    const logout = menu.getByRole('button', { name: 'Log out', exact: true })
    await logout.scrollIntoViewIfNeeded()
    await expectWithinViewport(logout, safe)
    await menu.getByRole('link', { name: 'Goals', exact: true }).click()
    await expect(page).toHaveURL(/\/family-goals/)
    const newGoal = page.getByRole('button', { name: 'New goal', exact: true })
    await newGoal.scrollIntoViewIfNeeded()
    await expectWithinViewport(newGoal, safe)
    await newGoal.click()
    const dialog = page.getByRole('dialog')
    await expectWithinViewport(dialog.getByRole('button', { name: 'Create', exact: true }), safe)
    await expectWithinViewport(dialog.getByRole('button', { name: 'Cancel', exact: true }), safe)
})

test('a kid can read their goal history in a narrow window and after unfolding', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 })
    await startDemo(page, 'kid')
    await page.goto('/goals/history')
    await expect(page.getByRole('main').getByRole('heading', { level: 1 })).toBeVisible()
    await expectNoHorizontalOverflow(page)
    await page.setViewportSize({ width: 890, height: 626 })
    await expectNoHorizontalOverflow(page)
    await page.setViewportSize({ width: 626, height: 890 })
    await expectNoHorizontalOverflow(page)
})

test('the reward creator preserves its draft and reachable actions through asymmetric window changes', async ({ page }) => {
    await page.setViewportSize({ width: 466, height: 678 })
    await startDemo(page)
    await page.goto('/awards-manage')
    await page.getByRole('button', { name: 'New reward', exact: true }).first().click()
    const dialog = page.locator('[role="dialog"][aria-labelledby="award-creator-title"]')
    const title = dialog.locator('#award-title')
    await title.fill('A family picnic')

    for (const viewport of [
        { width: 890, height: 626 },
        { width: 320, height: 440 },
        { width: 626, height: 890 },
    ]) {
        await page.setViewportSize(viewport)
        const safe = { top: 28, right: 8, bottom: 18, left: 44 }
        await page.evaluate(insets => {
            for (const [edge, value] of Object.entries(insets)) {
                document.documentElement.style.setProperty(`--hml-native-safe-area-${edge}`, `${value}px`)
            }
            window.dispatchEvent(new Event('hml:viewport-change'))
        }, safe)
        await expect(title).toHaveValue('A family picnic')
        await expectWithinViewport(dialog.locator('section').first(), safe)
        await expectWithinViewport(dialog.locator('footer').getByRole('button', { name: 'Create', exact: true }), safe)
        await expectWithinViewport(dialog.locator('footer').getByRole('button', { name: 'Cancel', exact: true }), safe)
        await expectNoHorizontalOverflow(page)
    }

    await dialog.getByRole('button', { name: 'Cancel', exact: true }).click()
    await expect(dialog).toBeHidden()
})

test('goal selection actions remain reachable in a narrow window and after unfolding', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 })
    await startDemo(page)
    await page.goto('/family-goals')
    await page.getByRole('button', { name: 'Select', exact: true }).first().click()
    await page.locator('[data-goal-id]').first().getByRole('heading').click()

    const actions = page.locator('.goal-bulk-actions')
    for (const viewport of [{ width: 320, height: 640 }, { width: 890, height: 626 }, { width: 626, height: 890 }]) {
        await page.setViewportSize(viewport)
        await expectWithinViewport(actions)
        for (const button of await actions.getByRole('button').all()) {
            await expectWithinViewport(button)
        }
        await expectNoHorizontalOverflow(page)
    }

    await actions.getByRole('button', { name: 'Cancel', exact: true }).click()
    await expect(actions).toBeHidden()
})

test('the weekly TOP popover stays on a phone screen and keeps normal text spacing', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 812 })
    await startDemo(page, 'kid')
    // The demo kid has no weekly rank yet: give it one, with a name that puts
    // the badge at the right edge of the greeting, as on a real phone.
    await page.evaluate(() => {
        const user = document.querySelector('#app').__vue_app__.config.globalProperties.$page.props.auth.user
        user.global_weekly_rank = { rank: 3 }
        user.name = 'Lukas'
    })

    // "What's new" opens once the activity feed has loaded: close it first.
    await page.waitForLoadState('networkidle')
    const openDialog = page.locator('dialog[open]')
    for (let i = 0; i < 3 && await openDialog.count(); i++) {
        await page.keyboard.press('Escape')
        await page.waitForTimeout(300)
    }
    await expect(openDialog).toHaveCount(0)

    const badge = page.locator('h1 [tabindex]')
    await badge.scrollIntoViewIfNeeded()
    await badge.tap()

    const popover = page.locator('h1 [role="tooltip"]')
    await expectWithinViewport(popover, { left: 12, right: 12 })
    await expectNoHorizontalOverflow(page)
    await expect(popover).toHaveCSS('letter-spacing', 'normal')
})
