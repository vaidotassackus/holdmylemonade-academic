import test from 'node:test'
import assert from 'node:assert/strict'
import vm from 'node:vm'
import { build } from 'esbuild'

async function bundle(entryPoints, plugins = [], define = {}) {
    const result = await build({ entryPoints: [entryPoints], bundle: true, write: false,
        format: 'iife', globalName: 'subject', platform: 'browser', plugins, define })
    return result.outputFiles[0].text
}

const localeCode = await bundle('resources/js/i18n/index.js')
test('lazy locales preserve fallback, Lithuanian messages and the last selected language', async () => {
    const env = vm.createContext({ console, setTimeout })
    vm.runInContext(localeCode, env)
    assert.equal(env.subject.default.global.availableLocales.length, 0)
    await env.subject.setLocale('lt')
    assert.deepEqual(Array.from(env.subject.default.global.availableLocales), ['en', 'lt'])
    assert.equal(env.subject.default.global.locale.value, 'lt')
    assert.equal(env.subject.default.global.t('overview'), 'Trumpa apžvalga ir greiti veiksmai.')
    await Promise.all([env.subject.setLocale('lt'), env.subject.setLocale('de')])
    assert.equal(env.subject.default.global.locale.value, 'de')
    await env.subject.setLocale('invalid')
    assert.equal(env.subject.default.global.locale.value, 'en')
})

const purchaseCode = await bundle('resources/js/utils/revenuecat.js', [{
    name: 'sdk-spy', setup(builder) {
        builder.onResolve({ filter: /^@capacitor\/core$/ }, () => ({ path: 'core-spy', namespace: 'hml-sdk-test' }))
        builder.onLoad({ filter: /.*/, namespace: 'hml-sdk-test' }, () => ({ loader: 'js', contents: `
            export const Capacitor = { isNativePlatform: () => Boolean(window.HML_IS_NATIVE_APP), getPlatform: () => 'ios' };
        ` }))
        builder.onLoad({ filter: /purchases-capacitor\/dist\/esm\/index\.js$/ }, () => ({ loader: 'js', contents: `
            window.sdkLoads.push('purchases');
            export const LOG_LEVEL = { DEBUG: 'debug' };
            export const Purchases = {
                configure: async options => window.calls.push(['configure', options.appUserID]),
                logIn: async options => window.calls.push(['login', options.appUserID]),
                logOut: async () => window.calls.push(['logout']),
            };
        ` }))
        builder.onLoad({ filter: /purchases-capacitor-ui\/dist\/esm\/index\.js$/ }, () => ({ loader: 'js', contents: `
            window.sdkLoads.push('ui');
            export const RevenueCatUI = { presentPaywall: async () => window.calls.push(['paywall']) };
        ` }))
    },
}], { 'import.meta.env.VITE_RC_IOS_API_KEY': '"test-ios"', 'import.meta.env.VITE_RC_ANDROID_API_KEY': '"test-android"',
    'import.meta.env.VITE_RC_ENTITLEMENT_ID': '"premium"', 'import.meta.env.DEV': 'false' })

test('purchase SDKs stay unloaded on web and still configure, change user and show a native paywall', async () => {
    const env = vm.createContext({ navigator: { userAgent: 'QA Browser' }, URLSearchParams,
        location: { search: '' }, sdkLoads: [], calls: [] })
    vm.runInContext('window = globalThis', env)
    vm.runInContext(purchaseCode, env)
    env.subject.getRevenueCatBridge()
    await env.subject.syncRevenueCatUser(12)
    assert.equal(env.sdkLoads.length, 0)
    env.HML_IS_NATIVE_APP = true
    env.Capacitor = { isNativePlatform: () => true, getPlatform: () => 'ios' }
    await env.subject.syncRevenueCatUser(12)
    await env.subject.syncRevenueCatUser(13)
    await env.subject.syncRevenueCatUser(null)
    assert.deepEqual(Array.from(env.sdkLoads), ['purchases'])
    await env.subject.presentRevenueCatPaywall()
    assert.deepEqual(Array.from(env.sdkLoads), ['purchases', 'ui'])
    assert.equal(JSON.stringify(env.calls), JSON.stringify([['configure', '12'], ['login', '13'], ['logout'], ['paywall']]))
})

const vitalsCode = await bundle('resources/js/utils/webVitals.js', [{ name: 'vitals-spy', setup(builder) {
    builder.onLoad({ filter: /web-vitals\/dist\/web-vitals\.js$/ }, () => ({ loader: 'js', contents: `
        export const onCLS = callback => window.reports.push(callback);
        export const onINP = onCLS;
        export const onLCP = onCLS;
    ` }))
} }])
test('web vitals require consent at send time and exclude native runtimes', async () => {
    let choice = 'rejected'
    const events = []
    const env = vm.createContext({ URL, URLSearchParams, reports: [], navigator: { userAgent: 'QA' },
        location: { href: 'https://holdmylemonade.com/app?token=secret', search: '?token=secret' },
        localStorage: { getItem: () => choice }, HML_GA_ID: 'G-QA', gtag: (...args) => events.push(args) })
    vm.runInContext('window = globalThis', env)
    vm.runInContext(vitalsCode, env)
    await env.subject.initializeWebVitals('Dashboard')
    const report = env.reports[0]
    report({ name: 'CLS', value: 0.0034, rating: 'good', navigationType: 'navigate' })
    assert.equal(events.length, 0)
    choice = 'accepted'
    report({ name: 'CLS', value: 0.0034, rating: 'good', navigationType: 'navigate' })
    assert.equal(events.length, 1)
    assert.equal(events[0][2].send_to, 'G-QA')
    assert.equal(events[0][2].page_location, 'https://holdmylemonade.com/app')
    env.HML_IS_NATIVE_APP = true
    report({ name: 'CLS', value: 0.4 })
    await env.subject.initializeWebVitals('Dashboard')
    assert.equal(events.length, 1)
    assert.equal(env.reports.length, 3)
})
