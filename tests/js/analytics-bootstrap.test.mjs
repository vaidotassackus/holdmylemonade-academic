import test from 'node:test'
import assert from 'node:assert/strict'
import vm from 'node:vm'
import { readFileSync } from 'node:fs'
import { build } from 'esbuild'

const blade = readFileSync('resources/views/partials/google-analytics.blade.php', 'utf8')
const script = blade.match(/<script[^>]*>([\s\S]*)<\/script>/)[1]
    .replace("@json(config('services.ga.measurement_id'))", '"G-QA"')
const bundle = await build({
    entryPoints: ['resources/js/utils/analytics.js'], bundle: true, write: false,
    format: 'iife', globalName: 'analytics', platform: 'browser',
    plugins: [{ name: 'native-test-bridge', setup(builder) {
        builder.onLoad({ filter: /\/nativeAnalytics\.js$/ }, () => ({
            contents: 'export function logNativeAnalyticsEvent() { return true }', loader: 'js',
        }))
    } }],
})

function environment({ native = false, idle = true, choice = null, storageBlocked = false } = {}) {
    const scheduled = [], scripts = [], requests = [], listeners = {}
    const context = vm.createContext({
        URL, URLSearchParams, Date, navigator: { userAgent: 'QA Browser' },
        HML_IS_NATIVE_APP: native,
        localStorage: { getItem: key => {
            if (storageBlocked) throw new Error('Storage unavailable')
            assert.equal(key, 'hml_cookie_consent_v1')
            return choice
        } },
        location: { href: 'https://holdmylemonade.com/onboarding', search: '' },
        document: {
            documentElement: { lang: 'lt' },
            createElement: () => ({}), head: { appendChild: s => scripts.push(s) },
            querySelector: () => ({ getAttribute: () => 'qa-csrf' }),
        },
        crypto: { randomUUID: () => 'qa-event' },
        fetch: async (url, options) => { requests.push({ url, ...options }); return { ok: true } },
        setTimeout: callback => scheduled.push(callback),
        addEventListener: (name, callback) => { listeners[name] = callback },
        ...(idle ? { requestIdleCallback: callback => scheduled.push(callback) } : {}),
    })
    vm.runInContext('window = globalThis', context)
    vm.runInContext(script, context)
    vm.runInContext(bundle.outputFiles[0].text, context)
    return { context, scripts, requests, ready: () => listeners['hml:app-ready']?.(), flush: () => { while (scheduled.length) scheduled.shift()() } }
}

test('a fresh onboarding document restores saved consent before registration without a cookie banner', () => {
    const env = environment({ choice: 'accepted' })
    env.context.analytics.trackEvent('sign_up', { method: 'magic_link' })
    const queue = Array.from(env.context.dataLayer, args => Array.from(args))
    const update = queue.findIndex(a => a[0] === 'consent' && a[1] === 'update')
    assert.ok(update > 0)
    for (const key of ['analytics_storage', 'ad_storage', 'ad_user_data', 'ad_personalization']) {
        assert.equal(queue[update][2][key], 'granted')
    }
    assert.ok(update < queue.findIndex(a => a[0] === 'config'))
    assert.ok(update < queue.findIndex(a => a[0] === 'event' && a[1] === 'sign_up'))
    assert.equal(env.requests.length, 1)
})

for (const options of [{ choice: null }, { choice: 'rejected' }, { choice: 'unknown' }, { storageBlocked: true }]) {
    test(`missing or rejected consent remains denied: ${JSON.stringify(options)}`, () => {
        const env = environment(options)
        env.flush()
        const consent = Array.from(env.context.dataLayer, args => Array.from(args)).filter(a => a[0] === 'consent')
        assert.equal(consent.length, 1)
        assert.equal(consent[0][2].analytics_storage, 'denied')
    })
}

for (const idle of [true, false]) {
    test(`registration and consent survive deferred GA loading (idle=${idle})`, () => {
        const env = environment({ idle })
        assert.equal(typeof env.context.gtag, 'function')
        assert.equal(env.scripts.length, 0, 'network loading remains deferred')
        env.context.gtag('consent', 'update', { analytics_storage: 'granted' })
        env.context.analytics.trackEvent('sign_up', { method: 'magic_link' })
        const before = JSON.stringify(env.context.dataLayer)
        env.flush()
        assert.equal(JSON.stringify(env.context.dataLayer), before, 'loading must not reset consent or replay events')
        assert.equal(env.scripts.length, 1)
        assert.equal(env.scripts[0].src, 'https://www.googletagmanager.com/gtag/js?id=G-QA')
        const queue = Array.from(env.context.dataLayer, args => Array.from(args))
        assert.equal(queue.filter(a => a[0] === 'consent' && a[1] === 'default').length, 1)
        assert.equal(queue[0][2].analytics_storage, 'denied')
        assert.equal(queue.filter(a => a[0] === 'event' && a[1] === 'sign_up').length, 1)
        assert.equal(queue.at(-1)[2].client_type, 'web')
        assert.equal(env.requests.length, 1, 'server registration mirror remains exactly once')
    })
}

test('native runtime does not create a web analytics queue or load the tag', () => {
    const env = environment({ native: true })
    env.flush()
    assert.equal(env.context.gtag, undefined)
    assert.equal(env.context.dataLayer, undefined)
    assert.equal(env.scripts.length, 0)
})

test('a native bridge discovered before idle prevents the deferred tag request', () => {
    const env = environment()
    env.context.HML_IS_NATIVE_APP = true
    env.flush()
    assert.equal(env.scripts.length, 0)
})

test('the app paint signal schedules one shared GA/Ads loader and keeps both destinations configured', () => {
    const env = environment()
    assert.equal(env.scripts.length, 0)
    env.ready()
    env.ready()
    env.flush()
    assert.equal(env.scripts.length, 1)
    const configs = Array.from(env.context.dataLayer, args => Array.from(args)).filter(a => a[0] === 'config')
    assert.deepEqual(configs.map(a => a[1]), ['G-QA', 'AW-17927605550'])
})
