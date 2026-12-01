import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync, readdirSync } from 'node:fs'
import { join } from 'node:path'

// Laravel paginator links have url: null for a disabled "Previous", a disabled
// "Next" and "...". Inertia 1 turned a null href into "", but Inertia 2's Link
// calls href.toString() and throws, so a <Link :href="link.url"> must only
// render when link.url is set.
const root = new URL('../../resources/js/', import.meta.url).pathname

function* vueFiles(dir) {
    for (const entry of readdirSync(dir, { withFileTypes: true })) {
        const path = join(dir, entry.name)
        if (entry.isDirectory()) {
            yield* vueFiles(path)
        } else if (entry.name.endsWith('.vue')) {
            yield path
        }
    }
}

test('paginator Links only render when the link has a URL', () => {
    let checked = 0

    for (const file of vueFiles(root)) {
        const source = readFileSync(file, 'utf8')
        for (const [tag] of source.matchAll(/<Link\b[^>]*?:href="link\.url"[^>]*>/gs)) {
            checked++
            assert.match(tag, /v-if="link\.url"/, `${file.replace(root, '')} renders a Link for a paginator link that may have no URL`)
        }
    }

    assert.ok(checked > 0, 'expected the articles index pagination')
})
