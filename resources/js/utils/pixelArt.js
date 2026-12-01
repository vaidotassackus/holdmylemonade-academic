// Pixel art of the v3 look: the 12 x 12 icon maps, the two flame frames and
// the 16 x 16 LED display (the Lemo mark, the icons and a 3 x 5 digit font).
// Ported from the mockup generator (tmp/v3-mockups/v3kit.py), which is the
// source the iPhone and Android apps were drawn from too.
//
// A map is 12 rows of 12 characters. A dot is empty, any other character is a
// pixel; the character says which colour the pixel takes on the LED display.

const ICONS = {
    gift: ['............', '..BBB..BBB..', '..B..BB..B..', '...BBBBBB...', '.PPPPRRPPPP.', '.PPPPRRPPPP.', '..QQQRRQQQ..', '..QQQRRQQQ..', '..QQQRRQQQ..', '..QQQRRQQQ..', '..QQQRRQQQ..', '............'],
    flame: ['............', '.....F......', '.....FF.....', '....FFF.....', '....FFFF.F..', '...FFFFFFF..', '..FFFOFFFF..', '..FFOOOFFF..', '..FOOYOOFF..', '..FOYYYOFF..', '...FOYYOF...', '....FFFF....'],
    check: ['............', '............', '..........MM', '.........MMM', '........MMM.', 'MM.....MMM..', 'MMM...MMM...', '.MMM.MMM....', '..MMMMM.....', '...MMM......', '....M.......', '............'],
    wait: ['.SSSSSSSSSS.', '.S........S.', '..SAAAAAAS..', '...SAAAAS...', '....SAAS....', '.....SS.....', '.....SS.....', '....S.tS....', '...S..t.S...', '..S..AA..S..', '.S.AAAAAA.S.', '.SSSSSSSSSS.'],
    crown: ['............', '............', 'C....CC....C', 'CC..CCCC..CC', 'CCCCCCCCCCCC', 'CCCCCCCCCCCC', 'CCJCCJJCCJCC', 'CCCCCCCCCCCC', '............', '.CCCCCCCCCC.', '............', '............'],
    people: ['............', '..KK....KK..', '.KKKK..KKKK.', '.KKKK..KKKK.', '..KK....KK..', '............', '.KKKK..KKKK.', 'KKKKKKKKKKKK', 'KKKKKKKKKKKK', 'KKKKKKKKKKKK', '............', '............'],
    plus: ['............', '............', '.....KK.....', '.....KK.....', '.....KK.....', '..KKKKKKKK..', '..KKKKKKKK..', '.....KK.....', '.....KK.....', '.....KK.....', '............', '............'],
    next: ['............', '....KK......', '.....KK.....', '......KK....', '.......KK...', '........KK..', '........KK..', '.......KK...', '......KK....', '.....KK.....', '....KK......', '............'],
    bars: ['............', '............', '.........KK.', '.........KK.', '.....KK..KK.', '.....KK..KK.', '.KK..KK..KK.', '.KK..KK..KK.', '.KK..KK..KK.', '.KK..KK..KK.', '............', '............'],
    close: ['............', '.KK......KK.', '.KKK....KKK.', '..KKK..KKK..', '...KKKKKK...', '....KKKK....', '....KKKK....', '...KKKKKK...', '..KKK..KKK..', '.KKK....KKK.', '.KK......KK.', '............'],
    heart: ['............', '..KK....KK..', '.KKKK..KKKK.', 'KKKKKKKKKKKK', 'KKKKKKKKKKKK', 'KKKKKKKKKKKK', '.KKKKKKKKKK.', '..KKKKKKKK..', '...KKKKKK...', '....KKKK....', '.....KK.....', '............'],
    bell: ['.....KK.....', '....KKKK....', '...KKKKKK...', '..KKKKKKKK..', '..KKKKKKKK..', '..KKKKKKKK..', '..KKKKKKKK..', '.KKKKKKKKKK.', 'KKKKKKKKKKKK', '............', '....KKKK....', '.....KK.....'],
    gear: ['.....KK.....', '.K..KKKK..K.', '.KKKKKKKKKK.', '..KKKKKKKK..', '.KKK....KKK.', 'KKKK....KKKK', 'KKKK....KKKK', '.KKK....KKK.', '..KKKKKKKK..', '.KKKKKKKKKK.', '.K..KKKK..K.', '.....KK.....'],
    cal: ['............', '..K......K..', '.KKKKKKKKKK.', '.KKKKKKKKKK.', '.K........K.', '.K.KK.KK..K.', '.K........K.', '.K.KK.KK..K.', '.K........K.', '.KKKKKKKKKK.', '............', '............'],
    loop: ['............', '............', '............', '..KKK..KKK..', '.K...KK...K.', '.K...KK...K.', '.K...KK...K.', '..KKK..KKK..', '............', '............', '............', '............'],
    star: ['.....KK.....', '.....KK.....', '....KKKK....', 'KKKKKKKKKKKK', '.KKKKKKKKKK.', '..KKKKKKKK..', '...KKKKKK...', '...KKKKKK...', '..KKK..KKK..', '..KK....KK..', '.KK......KK.', '............'],
    bulb: ['....KKKK....', '...KKKKKK...', '..KKKKKKKK..', '..KKKKKKKK..', '..KKKKKKKK..', '...KKKKKK...', '....KKKK....', '....KKKK....', '............', '....KKKK....', '.....KK.....', '............'],
    lock: ['............', '....KKKK....', '...KK..KK...', '...K....K...', '...K....K...', '..KKKKKKKK..', '..KKKKKKKK..', '..KKK..KKK..', '..KKK..KKK..', '..KKKKKKKK..', '..KKKKKKKK..', '............'],
    cam: ['............', '............', '....KKKK....', '.KKKKKKKKKK.', '.KKKK..KKKK.', '.KKK....KKK.', '.KKK....KKK.', '.KKKK..KKKK.', '.KKKKKKKKKK.', '............', '............', '............'],
    edit: ['............', '........KK..', '.......KKKK.', '......KKKKK.', '.....KKKKK..', '....KKKKK...', '...KKKKK....', '..KKKKK.....', '.KKKKK......', '.KKKK.......', '.KKK........', '............'],
}

// Three dots: the menu of a row.
ICONS.more = ['............', '............', '............', '............', '............', '.KK..KK..KK.', '.KK..KK..KK.', '............', '............', '............', '............', '............']
// A bin: delete.
ICONS.bin = ['............', '....KKKK....', '.KKKKKKKKKK.', '............', '..KKKKKKKK..', '..K.KK.KK.K.', '..K.KK.KK.K.', '..K.KK.KK.K.', '..K.KK.KK.K.', '..KKKKKKKK..', '............', '............']
ICONS.back = ICONS.next.map((row) => [...row].reverse().join(''))

// Pixels of a map that the one-colour icon leaves out, so the shape keeps its
// holes: the ribbon of the gift, the core of the flame, the jewels of the crown.
const HOLES = { gift: 'R', flame: 'Y', crown: 'J' }

// The second frame of the lit flame; the first is ICONS.flame.
const FLAME_B = ['............', '......F.....', '......FF....', '.....FFF....', '..F.FFFF....', '..FFFFFFF...', '..FFFFOFFF..', '..FFFOOOFF..', '..FFOOYOOF..', '..FFOYYYOF..', '...FOYYOF...', '....FFFF....']

// The Lemo mark as the LED display shows it (wider than the UI mark).
const LEMO_LED = ['............', '............', '.........GG.', '........GGG.', '....LLLLG...', '..LLWWLLLL..', '.LLWLLLLLLL.', 'LLLLLLLLLLLL', '.LLLLLLLLLE.', '..LLLLLLEE..', '....EEEE....', '............']

export const FLAME_COLORS = { F: '#E8412A', O: '#FF9F1C', Y: '#FFD94D' }

// The colour a map character lights up in on the LED display.
const LED_COLORS = {
    L: '#FFD94D', W: '#FFF6CC', E: '#F2B528', G: '#6FE3A6', B: '#FFD94D', R: '#FFD94D',
    P: '#FF8FAE', Q: '#FFB8CA', F: '#FF9F6E', O: '#FFC07A', Y: '#FFE680', M: '#6FE3A6',
    D: '#FFD94D', S: '#8FBCFF', A: '#FFD94D', t: '#FFD94D', C: '#FFD94D', J: '#FF8FAE',
    K: '#FFD94D',
}

const DIGITS = {
    0: ['111', '101', '101', '101', '111'],
    1: ['010', '110', '010', '010', '111'],
    2: ['111', '001', '111', '100', '111'],
    3: ['111', '001', '111', '001', '111'],
    4: ['101', '101', '111', '001', '001'],
    5: ['111', '100', '111', '001', '111'],
    6: ['111', '100', '111', '101', '111'],
    7: ['111', '001', '001', '001', '001'],
    8: ['111', '101', '111', '101', '111'],
    9: ['111', '101', '111', '001', '111'],
    '+': ['000', '010', '111', '010', '000'],
}

export const PIXEL_ICONS = ICONS
export const ICON_NAMES = Object.keys(ICONS)
export const LED_SIZE = 16

// Horizontal runs of pixels: [x, y, length].
function runs(cells) {
    const byRow = new Map()
    for (const [x, y] of cells) {
        if (!byRow.has(y)) byRow.set(y, [])
        byRow.get(y).push(x)
    }

    const out = []
    for (const y of [...byRow.keys()].sort((a, b) => a - b)) {
        const xs = byRow.get(y).sort((a, b) => a - b)
        let start = xs[0]
        let prev = xs[0]
        for (const x of xs.slice(1)) {
            if (x === prev + 1) {
                prev = x
                continue
            }
            out.push([start, y, prev - start + 1])
            start = prev = x
        }
        out.push([start, y, prev - start + 1])
    }
    return out
}

// Square pixels as one path of rectangles.
function rectPath(cells) {
    return runs(cells).map(([x, y, n]) => `M${x} ${y}h${n}v1h-${n}z`).join('')
}

// Round dots: a dashed line with round caps, one dash of zero length a unit.
function dotPath(cells) {
    return runs(cells).map(([x, y, n]) => `M${x + 0.5} ${y + 0.5}h${n > 1 ? n - 1 : 0.01}`).join('')
}

function cellsOf(rows, keep = () => true) {
    const cells = []
    rows.forEach((row, y) => {
        [...row].forEach((char, x) => {
            if (char !== '.' && keep(char)) cells.push([x, y])
        })
    })
    return cells
}

const iconPathCache = new Map()

// The one-colour path of an icon, for a 12 x 12 viewBox.
export function iconPath(name) {
    if (!ICONS[name]) return ''
    if (!iconPathCache.has(name)) {
        const holes = HOLES[name] || ''
        iconPathCache.set(name, rectPath(cellsOf(ICONS[name], (char) => !holes.includes(char))))
    }
    return iconPathCache.get(name)
}

function flameLayers(rows) {
    return ['F', 'O', 'Y'].map((char) => ({
        fill: FLAME_COLORS[char],
        d: rectPath(cellsOf(rows, (c) => c === char)),
    }))
}

// The two frames of the lit flame, each as coloured layers.
export const FLAME_FRAMES = [flameLayers(ICONS.flame), flameLayers(FLAME_B)]

const BLANK_ROW = '.'.repeat(LED_SIZE)

export function blankLedFrame() {
    return Array.from({ length: LED_SIZE }, () => BLANK_ROW)
}

// What the display can show of a number: up to four characters of the digit
// font. Longer numbers show their ceiling (9999) instead of running off.
function ledText(value) {
    const text = String(value).replace(/[^0-9+]/g, '')
    if (text.length <= 4) return text
    return text.startsWith('+') ? '+999' : '9999'
}

// The 16 x 16 picture for 'lemo', an icon name, or a number such as 3 or '+5'.
export function ledFrame(what) {
    const grid = Array.from({ length: LED_SIZE }, () => Array(LED_SIZE).fill('.'))
    const key = String(what ?? '')
    const map = key === 'lemo' ? LEMO_LED : ICONS[key]

    if (map) {
        map.forEach((row, y) => {
            [...row].forEach((char, x) => {
                if (char !== '.') grid[y + 2][x + 2] = char
            })
        })
    } else {
        const text = ledText(key)
        const scale = text.length <= 2 ? 2 : 1
        const width = text.length * 3 * scale + (text.length - 1) * scale
        const x0 = Math.floor((LED_SIZE - width) / 2)
        const y0 = Math.floor((LED_SIZE - 5 * scale) / 2)

        ;[...text].forEach((char, index) => {
            (DIGITS[char] || []).forEach((row, ry) => {
                [...row].forEach((bit, rx) => {
                    if (bit !== '1') return
                    for (let dy = 0; dy < scale; dy++) {
                        for (let dx = 0; dx < scale; dx++) {
                            grid[y0 + ry * scale + dy][x0 + index * 4 * scale + rx * scale + dx] = 'D'
                        }
                    }
                })
            })
        })
    }

    return grid.map((row) => row.join(''))
}

// The lit dots of a frame, one path a colour.
export function ledLayers(frame) {
    const byColor = new Map()
    frame.forEach((row, y) => {
        [...row].forEach((char, x) => {
            if (char === '.') return
            const color = LED_COLORS[char] || LED_COLORS.D
            if (!byColor.has(color)) byColor.set(color, [])
            byColor.get(color).push([x, y])
        })
    })
    return [...byColor.entries()].map(([color, cells]) => ({ color, d: dotPath(cells) }))
}

// Every dot of the display, unlit.
export const LED_DIM_PATH = Array.from({ length: LED_SIZE }, (_, y) => `M.5 ${y + 0.5}h15`).join('')

// Columns 0..upTo come from `next`, the rest from `prev`: the picture changes
// column by column, left to right.
export function ledSweep(prev, next, upTo) {
    return next.map((row, y) => row.slice(0, upTo + 1) + (prev[y] ?? BLANK_ROW).slice(upTo + 1))
}

// A kid's colour is given, not picked: by place in the family, oldest account
// first, then round again. A grown-up is lemon.
export const KID_PASTELS = ['mint', 'sky', 'berry', 'peach', 'lilac', 'lemon']

export function kidPastel(place) {
    const index = Number.isFinite(Number(place)) && Number(place) >= 0 ? Number(place) : 0
    return KID_PASTELS[index % KID_PASTELS.length]
}

// Kid id -> pastel name, from the family's kids in any order.
export function kidPastelMap(kids) {
    // A kid may be listed more than once (a row a challenge, say): count them once.
    const ids = [...new Set((Array.isArray(kids) ? kids : [])
        .map((kid) => Number(kid?.id || 0))
        .filter((id) => id > 0))]
        .sort((a, b) => a - b)
    return new Map(ids.map((id, index) => [id, kidPastel(index)]))
}
