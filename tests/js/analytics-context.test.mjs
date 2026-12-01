import test from 'node:test'
import assert from 'node:assert/strict'
import vm from 'node:vm'
import { build } from 'esbuild'
import { normalizeAnalyticsContext, validPurchaseContext, validConfirmedPurchase } from '../../resources/js/utils/analyticsContext.js'

const bundle = await build({
    entryPoints: ['resources/js/utils/analytics.js'], bundle: true, write: false,
    format: 'iife', globalName: 'analytics', platform: 'browser',
    plugins: [{ name: 'native-test-bridge', setup(builder) {
        builder.onLoad({ filter: /\/nativeAnalytics\.js$/ }, () => ({
            contents: 'export function logNativeAnalyticsEvent(name, params) { nativeEvents.push([name, params]); return true }', loader: 'js',
        }))
    } }],
})

function storage() {
    const values = new Map()
    return { getItem: key => values.get(key) ?? null, setItem: (key, value) => values.set(key, value), removeItem: key => values.delete(key) }
}

function environment(purchase = null, native = false) {
    const events = [], nativeEvents = [], requests = [], metaEvents = []
    const window = {
        HML_IS_NATIVE_APP: native,
        location: { href: 'https://holdmylemonade.com/goals?utm_source=search&token=secret', pathname: '/goals', search: '' },
        sessionStorage: storage(), localStorage: storage(),
        gtag: (...args) => events.push(args),
        hmlMetaTrack: (...args) => { metaEvents.push(args); return true },
        setTimeout: fn => setTimeout(fn, 0),
    }
    const context = vm.createContext({
        window, nativeEvents, URL, URLSearchParams, crypto: { randomUUID: () => 'random' },
        document: { documentElement: { lang: 'lt' }, querySelector: () => null },
        navigator: { userAgent: '' },
        fetch: async url => { requests.push(url); return { ok: true, json: async () => ({ purchase }) } },
    })
    vm.runInContext(bundle.outputFiles[0].text, context)
    return { ...context.analytics, window, events, nativeEvents, requests, metaEvents }
}

const paid = { transaction_id: 'a'.repeat(64), provider: 'stripe', value: 4, currency: 'EUR' }
const settle = () => new Promise(resolve => setTimeout(resolve, 30))

test('internal context never overrides GA4 acquisition fields', () => {
    assert.deepEqual(normalizeAnalyticsContext({ source: 'login', medium: 'button', campaign: 'internal', campaign_source: 'asset', campaign_medium: 'button', campaign_name: 'internal', goal_id: 12 }), { ui_source: 'login', goal_id: 12 })
    assert.equal(normalizeAnalyticsContext({ source: 'legacy', ui_source: 'explicit' }).ui_source, 'explicit')
})

test('web events send ui_source and client type without leaking URL secrets', () => {
    const env = environment()
    env.trackEvent('goal_complete', { source: 'dashboard_today' })
    const payload = env.events[0][2]
    assert.equal(payload.ui_source, 'dashboard_today')
    assert.equal(payload.source, undefined)
    assert.equal(payload.client_type, 'web')
    assert.ok(!JSON.stringify(payload).includes('secret'))
})

test('native payload preserves account-unlinked privacy and separate client type', () => {
    const env = environment(null, true)
    env.trackEvent('goal_complete', { source: 'dashboard_today', family_id: 9, transaction_id: paid.transaction_id, role: 'parent', goal_title: 'Private', email: 'secret@example.test', path: '/goals/45', value: 4 })
    const payload = env.nativeEvents[0][1]
    assert.equal(payload.client_type, 'native_app')
    assert.equal(payload.ui_source, 'dashboard_today')
    assert.equal(payload.screen, 'goals')
    assert.equal(payload.value, 4)
    for (const key of ['family_id', 'transaction_id', 'role', 'goal_title', 'email', 'path', 'source']) assert.equal(payload[key], undefined)
    assert.equal(env.events.length, 0)
})

test('legacy or expired checkout flags cannot imply purchases', () => {
    assert.ok(!validPurchaseContext({ provider: 'stripe' }))
    assert.ok(!validPurchaseContext({ provider: 'stripe', started_at: Date.now() - 86400001 }))
    assert.ok(!validConfirmedPurchase({ ...paid, value: 0 }))
    assert.ok(!validConfirmedPurchase({ ...paid, transaction_id: 'unverified' }))
    const env = environment(paid)
    env.window.sessionStorage.setItem('hml_purchase_started', 'stripe')
    assert.equal(env.trackPendingPremiumActivation(), false)
    assert.equal(env.requests.length, 0)
})

test('a grant, trial, or empty server confirmation is never a purchase', async () => {
    const env = environment()
    env.window.sessionStorage.setItem('hml_purchase_started', JSON.stringify({ provider: 'stripe', started_at: Date.now() }))
    assert.equal(env.trackPendingPremiumActivation(), true)
    await settle()
    assert.equal(env.events.length, 0)
    assert.ok(env.window.sessionStorage.getItem('hml_purchase_started'))
})

test('verified purchase has server amount, stable Meta ID and duplicate suppression', async () => {
    const env = environment(paid)
    const context = JSON.stringify({ provider: 'stripe', started_at: Date.now(), value: 999, entry_point: 'dashboard' })
    env.window.sessionStorage.setItem('hml_purchase_started', context)
    env.trackPendingPremiumActivation('hml_purchase_started', { value: 999 })
    env.trackPendingPremiumActivation()
    await settle()
    assert.equal(env.events.length, 1)
    assert.equal(env.events[0][1], 'purchase')
    assert.equal(env.events[0][2].value, 4)
    assert.equal(env.events[0][2].transaction_id, paid.transaction_id)
    assert.equal(env.metaEvents[0][2], `hml_purchase_${paid.transaction_id}`)
    assert.equal(env.window.sessionStorage.getItem('hml_purchase_started'), null)
    env.window.sessionStorage.setItem('hml_purchase_started', context)
    env.trackPendingPremiumActivation()
    await settle()
    assert.equal(env.events.length, 1)
})

test('confirmed native purchase does not export transaction/account IDs or web GA events', async () => {
    const env = environment(paid, true)
    env.window.sessionStorage.setItem('hml_purchase_started', JSON.stringify({ provider: 'stripe', started_at: Date.now() }))
    env.trackPendingPremiumActivation()
    await settle()
    assert.equal(env.nativeEvents.length, 1)
    assert.equal(env.nativeEvents[0][0], 'premium_purchase_confirmed')
    assert.equal(env.nativeEvents[0][1].transaction_id, undefined)
    assert.equal(env.events.length, 0)
})
