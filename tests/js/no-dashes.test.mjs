import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync, readdirSync } from 'node:fs'

// The site never uses dashes as punctuation: no en or em dash, and no spaced
// hyphen standing in for one. Commas, colons, periods or parentheses take
// their place. Hyphens inside words and unspaced ranges (3-4) are fine.
const DASH = /(?<=\S) [-–—] (?=\S)|[–—]/

function* strings(node, path = '') {
    if (typeof node === 'string') {
        yield [path, node]
    } else if (node && typeof node === 'object') {
        for (const [key, value] of Object.entries(node)) {
            yield* strings(value, path ? `${path}.${key}` : key)
        }
    }
}

const files = [
    ...['en', 'lt', 'de'].map((locale) => `i18n/${locale}.json`),
    ...readdirSync(new URL('../../resources/js/data/', import.meta.url)).filter((f) => f.endsWith('.json')).map((f) => `data/${f}`),
]

for (const file of files) {
    test(`${file} has no dashes used as punctuation`, () => {
        const json = JSON.parse(readFileSync(new URL(`../../resources/js/${file}`, import.meta.url), 'utf8'))
        for (const [key, value] of strings(json)) {
            assert.doesNotMatch(value, DASH, `${file} ${key}: ${value}`)
        }
    })
}
