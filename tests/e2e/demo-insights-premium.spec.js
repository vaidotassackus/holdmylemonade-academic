import { test, expect } from '@playwright/test'

async function startDemoParent(page) {
    await page.goto('/demo/start/parent')
    await page.waitForURL(/\/app/, { timeout: 15_000 })
}

async function startDemoKid(page) {
    await page.goto('/demo/start/kid')
    await page.waitForURL(/\/app/, { timeout: 15_000 })
}

// Alter the initial document; mutation refreshes use the real summary endpoint.
async function mockDashboardBootstrap(page, mutate) {
    await page.route('**/app', async route => {
        if (route.request().headers()['x-inertia']) return route.continue()
        const response = await route.fetch()
        const html = await response.text()
        const match = html.match(/data-page="([^"]+)"/)
        const decode = text => text.replace(/&quot;/g, '"').replace(/&#039;/g, "'")
            .replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&')
        const encode = text => text.replace(/&/g, '&amp;').replace(/"/g, '&quot;')
            .replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/'/g, '&#039;')
        const data = JSON.parse(decode(match[1]))
        mutate(data.props.dashboardSummary)
        await route.fulfill({ response, body: html.replace(match[0], `data-page="${encode(JSON.stringify(data))}"`) })
    })
}

test.describe('demo parent premium and insights smoke', () => {
    test('premium page renders for a demo parent', async ({ page }) => {
        await startDemoParent(page)
        await page.goto('/premium')

        await expect(
            page.getByRole('heading', { name: 'Less admin. More family rhythm.' })
        ).toBeVisible()
        await expect(page.getByText('Automatic goals', { exact: true })).toBeVisible()
    })

    test('insights page renders without action suggestions', async ({ page }) => {
        await startDemoParent(page)
        await page.goto('/insights')

        await expect(page.getByRole('heading', { name: 'Weekly completions' })).toBeVisible()
        await expect(page.getByRole('heading', { name: 'Actionable nudges' })).toHaveCount(0)
    })
})

test('completing a dashboard goal refreshes the child streak without a page reload', async ({ page }) => {
    let familyStreakRequests = 0

    await page.route('**/streaks/family-web*', async (route) => {
        const response = await route.fetch()
        const payload = await response.json()
        familyStreakRequests += 1

        const currentStreak = familyStreakRequests === 1 ? 0 : 9
        for (const streak of Object.values(payload?.streaks ?? {})) {
            streak.current_streak = currentStreak
            streak.longest_streak = currentStreak
            streak.completed_today = currentStreak > 0
        }

        await route.fulfill({ response, json: payload })
    })
    await page.route('**/goals/*/complete-web', async (route) => {
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            json: {
                message: 'Goal completed.',
                is_first_family_completion: false,
            },
        })
    })

    await startDemoParent(page)
    await expect.poll(() => familyStreakRequests).toBeGreaterThanOrEqual(1)

    const childRow = page.locator('.py-2.flex.items-center.gap-3').filter({ hasText: 'Mike' })
    const streakButton = childRow.locator('button').first()

    await expect(childRow).toHaveCount(1)
    await expect(streakButton).toContainText('0')

    await page.getByRole('button', { name: 'Complete' }).first().click()

    await expect.poll(() => familyStreakRequests).toBeGreaterThanOrEqual(2)
    await expect(streakButton).toContainText('9')
})

test('a kid completing a dashboard goal refreshes the family sidebar streak', async ({ page }) => {
    let familyStreakRequests = 0

    await page.route('**/streaks/family-web*', async (route) => {
        const response = await route.fetch()
        const payload = await response.json()
        familyStreakRequests += 1

        const currentStreak = familyStreakRequests === 1 ? 0 : 9
        for (const streak of Object.values(payload?.streaks ?? {})) {
            streak.current_streak = currentStreak
            streak.longest_streak = currentStreak
            streak.completed_today = currentStreak > 0
        }

        await route.fulfill({ response, json: payload })
    })
    await page.route('**/goals/*/complete-web', async (route) => {
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            json: {
                message: 'Goal completed.',
                is_first_family_completion: false,
            },
        })
    })

    await startDemoKid(page)
    await expect.poll(() => familyStreakRequests).toBeGreaterThanOrEqual(1)

    const kidUpdatesDone = page.getByRole('button', { name: 'Got it' })
    if (await kidUpdatesDone.isVisible()) {
        await kidUpdatesDone.click()
    }

    const childRow = page.locator('.py-2.flex.items-center.gap-3').filter({ hasText: 'Mike' })
    const streakButton = childRow.locator('button').first()

    await expect(childRow).toHaveCount(1)
    await expect(streakButton).toContainText('0')

    await page.getByRole('button', { name: 'Complete' }).first().click()

    await expect.poll(() => familyStreakRequests).toBeGreaterThanOrEqual(2)
    await expect(streakButton).toContainText('9')
})

test('a kid reaching three daily goals sees the local momentum celebration', async ({ page }) => {
    await mockDashboardBootstrap(page, payload => {
        const template = payload?.today?.goals?.[0] ?? {
            child_id: 1,
            child_name: 'Mike',
            target_lemo: 2,
            progress_lemo: 0,
            deadline_at: null,
            is_overdue: false,
            is_due_today: false,
        }

        payload.goals.open = 1
        payload.today.active_count = 1
        payload.today.completed_today = 2
        payload.today.completed_total = 2
        payload.today.first_win_ready = false
        payload.today.goals = [{
            ...template,
            id: 92_001,
            child_name: 'Mike',
            title: 'Third goal today',
        }]

    })
    await page.route('**/goals/*/complete-web', async (route) => {
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            json: {
                message: 'Goal completed.',
                is_first_family_completion: false,
                daily_momentum: {
                    reached: true,
                    child_name: 'Mike',
                    badge_earned: true,
                    goals_completed: 3,
                },
            },
        })
    })

    await startDemoKid(page)
    await page.reload() // Apply the bootstrap fixture after the demo sign-in redirect.

    const momentumGoal = page.locator('[data-child-id]').filter({ hasText: 'Third goal today' })
    await expect(momentumGoal).toBeVisible()

    const kidUpdatesDone = page.getByRole('button', { name: 'Got it' })
    await kidUpdatesDone.waitFor({ state: 'visible', timeout: 3_000 }).catch(() => {})
    if (await kidUpdatesDone.isVisible()) {
        await kidUpdatesDone.click()
    }

    await momentumGoal.getByRole('button', { name: 'Complete', exact: true }).click()

    const celebrationOverlay = page.locator('[data-animation-src]')
    await expect(celebrationOverlay).toHaveAttribute('data-animation-src', '/animations/fireworks.json')
    await expect(celebrationOverlay.getByRole('status')).toContainText('Unstoppable!')
    await expect(celebrationOverlay.getByRole('status')).toContainText('3 different goals today. Great momentum!')
    await page.waitForLoadState('networkidle')
    await page.unrouteAll({ behavior: 'wait' })
})

test('dashboard status popovers escape the clipped sidebar and stay in the viewport', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 720 })
    await startDemoParent(page)

    const childRow = page.locator('.py-2.flex.items-center.gap-3').filter({ hasText: 'Mike' })
    const streakButton = childRow.locator('button').first()
    const panelId = await streakButton.getAttribute('aria-controls')
    const panel = page.locator(`[data-status-popover-panel][id="${panelId}"]`)

    await streakButton.click()
    await expect(panel).toBeVisible()

    const placement = await panel.evaluate((element) => {
        const rect = element.getBoundingClientRect()

        return {
            parentIsBody: element.parentElement === document.body,
            top: rect.top,
            right: rect.right,
            bottom: rect.bottom,
            left: rect.left,
            viewportWidth: window.innerWidth,
            viewportHeight: window.innerHeight,
        }
    })

    expect(placement.parentIsBody).toBe(true)
    expect(placement.top).toBeGreaterThanOrEqual(0)
    expect(placement.left).toBeGreaterThanOrEqual(0)
    expect(placement.right).toBeLessThanOrEqual(placement.viewportWidth)
    expect(placement.bottom).toBeLessThanOrEqual(placement.viewportHeight)
})

test('today panel keeps a large family goal list compact', async ({ page }) => {
    await mockDashboardBootstrap(page, payload => {
        const template = payload?.today?.goals?.[0] ?? {
            child_id: 1,
            child_name: 'Mike',
            target_lemo: 2,
            progress_lemo: 0,
            deadline_at: null,
            is_overdue: false,
            is_due_today: false,
        }

        payload.goals.open = 8
        payload.today.active_count = 8
        payload.today.completed_today = 2
        payload.today.completed_total = 6
        payload.today.first_win_ready = false
        payload.today.goals = Array.from({ length: 8 }, (_, index) => ({
            ...template,
            id: 90_000 + index,
            child_id: index % 2 === 0 ? template.child_id : Number(template.child_id || 1) + 1,
            child_name: index % 2 === 0 ? 'Vakaris' : 'Vilma',
            title: `Family goal ${index + 1}`,
        }))
        const rewardTemplate = payload?.today?.reward_progresses?.[0] ?? {
            award_id: 1,
            balance: 4,
            price_lemo: 10,
            progress: 40,
        }
        payload.today.reward_progresses = [
            {
                ...rewardTemplate,
                child_id: template.child_id,
                child_name: 'Vakaris',
                award_id: 91_001,
                award_title: 'Family movie night',
                is_saving_goal: true,
            },
            {
                ...rewardTemplate,
                child_id: Number(template.child_id || 1) + 1,
                child_name: 'Vilma',
                award_id: 91_002,
                award_title: 'Water park trip',
                is_saving_goal: true,
            },
            {
                ...rewardTemplate,
                child_id: Number(template.child_id || 1) + 2,
                child_name: 'Anna',
                award_id: 91_003,
                award_title: 'Automatic fallback reward',
                is_saving_goal: false,
            },
        ]

    })

    await startDemoParent(page)
    await page.reload() // Apply the bootstrap fixture after the demo sign-in redirect.

    const todayHeading = page.getByRole('heading', { name: 'Today', exact: true })
    await expect(todayHeading).toBeVisible()
    await expect(page.getByRole('heading', { name: "Today's actions", exact: true })).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Complete', exact: true })).toHaveCount(4)
    await expect(page.getByText('4 more goals', { exact: true })).toBeVisible()
    await expect(page.getByText("Kids' reward goals", { exact: true })).toBeVisible()
    await expect(page.getByText('Closest reward', { exact: true })).toHaveCount(0)
    await expect(page.getByText('Family movie night', { exact: true })).toBeVisible()
    await expect(page.getByText('Water park trip', { exact: true })).toBeVisible()
    await expect(page.getByText('Automatic fallback reward', { exact: true })).toHaveCount(0)

    const vakarisAvatar = page.locator('[data-child-id]').filter({ hasText: 'Vakaris' }).first().locator('[data-child-avatar]')
    const vilmaAvatar = page.locator('[data-child-id]').filter({ hasText: 'Vilma' }).first().locator('[data-child-avatar]')
    await expect(vakarisAvatar).toHaveText('VA')
    await expect(vilmaAvatar).toHaveText('VI')

    const [vakarisColor, vilmaColor] = await Promise.all([
        vakarisAvatar.evaluate(element => getComputedStyle(element).backgroundColor),
        vilmaAvatar.evaluate(element => getComputedStyle(element).backgroundColor),
    ])
    expect(vakarisColor).not.toBe(vilmaColor)
})

test('a parent can praise a completed goal from the archive only once', async ({ page }) => {
    await page.route('**/goals/*/praise-web', async (route) => {
        await route.fulfill({
            status: 201,
            contentType: 'application/json',
            json: {
                created: true,
                message_key: 'great_job',
            },
        })
    })

    await startDemoParent(page)
    await page.goto('/family-goals?tab=completed')

    const praiseButton = page.getByRole('button', { name: 'Praise', exact: true }).first()

    await expect(praiseButton).toBeVisible()
    const goalId = await praiseButton.locator('xpath=ancestor::*[@data-goal-id][1]').getAttribute('data-goal-id')
    const goalCard = page.locator(`[data-goal-id="${goalId}"]`)
    await praiseButton.click()

    await expect(goalCard.getByText('Praised', { exact: true })).toBeVisible()
    await expect(goalCard.getByRole('button', { name: 'Praise', exact: true })).toHaveCount(0)
})

test('asset reload guard survives app mount and covers different error types', async ({ page }) => {
    const landingPath = '/lt/meta/maziau-kartojimo'

    await page.goto('/login')
    await page.evaluate((path) => {
        window.sessionStorage.setItem('hml_asset_reload_marker', JSON.stringify({
            kind: 'asset_load_error',
            path,
            at: Date.now(),
        }))
    }, landingPath)

    await page.goto(`${landingPath}?_v=first-reload`)
    await expect(page.getByRole('heading', {
        name: 'Kai kartojimas nebeveikia, padarykite kitą žingsnį matomą.',
    })).toBeVisible()
    await expect.poll(() => page.getByAltText('Download on the App Store').evaluate(
        (image) => image.naturalWidth
    )).toBeGreaterThan(0)

    const urlBeforeRepeatedError = page.url()

    await page.evaluate(() => {
        window.dispatchEvent(new Event('vite:preloadError', { cancelable: true }))
    })
    await page.waitForTimeout(250)

    expect(page.url()).toBe(urlBeforeRepeatedError)
})
