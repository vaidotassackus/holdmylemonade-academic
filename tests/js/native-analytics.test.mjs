import test from 'node:test'
import assert from 'node:assert/strict'
import vm from 'node:vm'
import { build } from 'esbuild'

const bundle = await build({
    entryPoints: ['resources/js/utils/nativeAnalytics.js'], bundle: true, write: false,
    format: 'iife', globalName: 'nativeAnalytics', platform: 'browser',
})

function environment({ failFirstConsent = false } = {}) {
    const calls = []
    let consentFailures = failFirstConsent ? 1 : 0
    const context = vm.createContext({
        URLSearchParams, navigator: { userAgent: 'QA Browser' },
        HML_IS_NATIVE_APP: true,
        location: { search: '' },
        setTimeout: fn => setTimeout(fn, 0),
        Capacitor: { Plugins: { HMLAnalytics: {
            setConsent: async ({ enabled }) => {
                if (consentFailures > 0) {
                    consentFailures -= 1
                    throw new Error('Bridge not ready')
                }
                calls.push(['setConsent', enabled])
            },
            resetAnalyticsData: async () => { calls.push(['resetAnalyticsData']) },
            logEvent: async ({ name }) => { calls.push(['logEvent', name]) },
        } } },
    })
    vm.runInContext('window = globalThis', context)
    vm.runInContext(bundle.outputFiles[0].text, context)
    return { api: context.nativeAnalytics, calls, settle: () => new Promise(resolve => setImmediate(resolve)) }
}

test('repeated navigations with an unchanged preference send native consent once', async () => {
    const env = environment()
    env.api.initializeNativeAnalytics()
    await env.settle()
    for (let visit = 0; visit < 5; visit += 1) {
        env.api.setNativeAnalyticsEligibility(true, true)
        await env.settle()
    }

    assert.deepEqual(env.calls, [['setConsent', false], ['setConsent', true]])
})

test('preference changes still reach native analytics', async () => {
    const env = environment()
    env.api.setNativeAnalyticsEligibility(true, true)
    await env.settle()
    await env.api.setNativeAnalyticsEnabled(false)
    env.api.setNativeAnalyticsEligibility(true, false)
    await env.settle()
    await env.api.setNativeAnalyticsEnabled(true)
    env.api.setNativeAnalyticsEligibility(false, true)
    await env.settle()

    assert.deepEqual(env.calls, [
        ['setConsent', true],
        ['setConsent', false],
        ['resetAnalyticsData'],
        ['setConsent', true],
        ['setConsent', false],
    ])
})

test('a failed consent sync is retried on the next navigation', async () => {
    const env = environment({ failFirstConsent: true })
    env.api.setNativeAnalyticsEligibility(true, true)
    await env.settle()
    env.api.setNativeAnalyticsEligibility(true, true)
    await env.settle()
    env.api.setNativeAnalyticsEligibility(true, true)
    await env.settle()

    assert.deepEqual(env.calls, [['setConsent', true]])
})
