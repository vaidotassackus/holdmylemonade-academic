import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

// vue-i18n reads { } @ $ | as message syntax: "Contact | Hold My Lemonade"
// renders as just "Contact", because "|" separates plural forms. Page titles
// and descriptions are also sent as written by app/Support/SeoTranslations.php,
// so they must stay plain text. The brand is added by the title callback in
// resources/js/app.js and by ShareSeoWithBlade, not written into the title.
const SYNTAX = /[{}@$|]/

function* metaEntries(node, path = '') {
    for (const [key, value] of Object.entries(node)) {
        const keyPath = path ? `${path}.${key}` : key
        if (value && typeof value === 'object') {
            yield* metaEntries(value, keyPath)
        } else if (typeof value === 'string' && /meta(Title|Description)$/.test(keyPath)) {
            yield [keyPath, value]
        }
    }
}

for (const locale of ['en', 'lt', 'de']) {
    test(`${locale}: page titles and descriptions are plain text`, () => {
        const messages = JSON.parse(readFileSync(new URL(`../../resources/js/i18n/${locale}.json`, import.meta.url), 'utf8'))
        const entries = [...metaEntries(messages)]

        assert.ok(entries.length > 30, 'expected the static, home and article meta keys')
        for (const [key, value] of entries) {
            assert.doesNotMatch(value, SYNTAX, `${locale}.json ${key} uses vue-i18n syntax: ${value}`)
        }
    })
}
