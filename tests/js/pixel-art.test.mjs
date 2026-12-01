import test from 'node:test'
import assert from 'node:assert/strict'
import {
    FLAME_FRAMES,
    ICON_NAMES,
    KID_PASTELS,
    LED_SIZE,
    PIXEL_ICONS,
    blankLedFrame,
    iconPath,
    kidPastel,
    kidPastelMap,
    ledFrame,
    ledLayers,
    ledSweep,
} from '../../resources/js/utils/pixelArt.js'

const lit = (frame) => frame.join('').replace(/\./g, '').length

test('every pixel icon is a 12 x 12 map with a path', () => {
    assert.ok(ICON_NAMES.length >= 20)
    for (const name of ICON_NAMES) {
        const rows = PIXEL_ICONS[name]
        assert.equal(rows.length, 12, name)
        for (const row of rows) assert.equal(row.length, 12, name)
        assert.match(iconPath(name), /^M\d/, name)
    }
    assert.equal(iconPath('no-such-icon'), '')
})

test('back is next mirrored', () => {
    assert.deepEqual(PIXEL_ICONS.back, PIXEL_ICONS.next.map((row) => [...row].reverse().join('')))
})

test('the lit flame has two different frames in red, orange and yellow', () => {
    assert.equal(FLAME_FRAMES.length, 2)
    for (const frame of FLAME_FRAMES) {
        assert.deepEqual(frame.map((layer) => layer.fill), ['#E8412A', '#FF9F1C', '#FFD94D'])
    }
    assert.notEqual(FLAME_FRAMES[0][0].d, FLAME_FRAMES[1][0].d)
})

test('the LED display is 16 x 16 and shows the Lemo mark, an icon or a number', () => {
    for (const what of ['lemo', 'gift', 'flame', 3, '12', '+5', '+10', 1234]) {
        const frame = ledFrame(what)
        assert.equal(frame.length, LED_SIZE, String(what))
        for (const row of frame) assert.equal(row.length, LED_SIZE, String(what))
        assert.ok(lit(frame) > 0, String(what))
    }
    assert.equal(lit(blankLedFrame()), 0)
    // Lemo is drawn in more than one colour, a number in one.
    assert.ok(ledLayers(ledFrame('lemo')).length > 1)
    assert.equal(ledLayers(ledFrame(7)).length, 1)
})

test('a short number is drawn double size and centred', () => {
    const frame = ledFrame(3)
    const columns = frame.flatMap((row) => [...row].map((char, x) => (char === '.' ? -1 : x)).filter((x) => x >= 0))
    assert.equal(Math.min(...columns), 5)
    assert.equal(Math.max(...columns), 10)
    assert.equal(lit(frame), lit(ledFrame('333')) / 3 * 4)
})

test('a number too long for the display shows its ceiling, not half of itself', () => {
    assert.deepEqual(ledFrame(123456), ledFrame(9999))
    assert.deepEqual(ledFrame('+12345'), ledFrame('+999'))
})

test('a new picture comes in column by column, left to right', () => {
    const prev = ledFrame('lemo')
    const next = ledFrame(3)
    const half = ledSweep(prev, next, 7)
    half.forEach((row, y) => {
        assert.equal(row.slice(0, 8), next[y].slice(0, 8))
        assert.equal(row.slice(8), prev[y].slice(8))
    })
    assert.deepEqual(ledSweep(prev, next, LED_SIZE - 1), next)
})

test('a kid gets a pastel by place in the family, oldest account first', () => {
    assert.deepEqual(KID_PASTELS, ['mint', 'sky', 'berry', 'peach', 'lilac', 'lemon'])
    assert.equal(kidPastel(0), 'mint')
    assert.equal(kidPastel(6), 'mint')
    assert.equal(kidPastel(undefined), 'mint')

    const tones = kidPastelMap([{ id: 9, name: 'Jonas' }, { id: 4, name: 'Ema' }, { name: 'no id' }])
    assert.equal(tones.get(4), 'mint')
    assert.equal(tones.get(9), 'sky')
    assert.equal(tones.size, 2)
    assert.equal(kidPastelMap(null).size, 0)

    // The same kid listed twice still has one place.
    const repeated = kidPastelMap([{ id: 9 }, { id: 4 }, { id: 9 }, { id: 4 }])
    assert.equal(repeated.get(4), 'mint')
    assert.equal(repeated.get(9), 'sky')
})
