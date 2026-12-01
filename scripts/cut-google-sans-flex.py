#!/usr/bin/env python3
"""Cuts Google Sans Flex down for the web (resources/fonts/google-sans-flex/).

The full font is 3.9 MB. The web needs Latin with the Lithuanian and German
letters, upright, at normal width, in weights 400 to 800. The roundness axis
(ROND) stays, because headings and numbers use it at 100 and text at 0, and so
does the optical size axis, which draws big headings finer.

    pip install fonttools brotli
    python3 scripts/cut-google-sans-flex.py google_sans_flex.ttf \
        resources/fonts/google-sans-flex/GoogleSansFlex-latin.woff2 A

Variant A is the one shipped (about 156 KB). B drops the optical size axis
(about 55 KB) if the file ever has to be smaller; C and D pin ROND at 100.
The source file is in the Android repo: app/src/main/res/font/. When the
character list changes, change unicode-range in resources/css/v3.css too.
"""
import io, os, sys
from fontTools.ttLib import TTFont
from fontTools.varLib import instancer
from fontTools import subset

U = [*range(0x20, 0x7F), *range(0xA0, 0x180), *range(0x2010, 0x2016), *range(0x2018, 0x201F),
     0x2022, 0x2026, 0x2030, 0x2039, 0x203A, 0x20AC, 0x2122, *range(0x2190, 0x2194), 0x2212]
VARIANTS = {
    'A': {'wdth': 100, 'slnt': 0, 'wght': (400, 800), 'ROND': (0, 100), 'opsz': (6, 144)},
    'B': {'wdth': 100, 'slnt': 0, 'wght': (400, 800), 'ROND': (0, 100), 'opsz': 18},
    'C': {'wdth': 100, 'slnt': 0, 'wght': (400, 800), 'ROND': 100, 'opsz': (6, 144)},
    'D': {'wdth': 100, 'slnt': 0, 'wght': (400, 800), 'ROND': 100, 'opsz': 18},
}

def build(src, out, variant):
    font = TTFont(src)
    opts = subset.Options()
    opts.layout_features = ['*']
    opts.name_IDs = ['*']
    opts.notdef_outline = True
    sub = subset.Subsetter(opts)
    sub.populate(unicodes=U)
    sub.subset(font)
    buf = io.BytesIO(); font.save(buf); buf.seek(0)
    font = instancer.instantiateVariableFont(TTFont(buf), VARIANTS[variant])
    font.flavor = 'woff2'
    font.save(out)
    axes = [(a.axisTag, a.minValue, a.maxValue) for a in font['fvar'].axes] if 'fvar' in font else 'static'
    print(variant, out, os.path.getsize(out) // 1024, 'KB', axes, len(font.getGlyphOrder()), 'glyphs')

if __name__ == '__main__':
    src, out = sys.argv[1], sys.argv[2]
    which = sys.argv[3] if len(sys.argv) > 3 else 'ABCD'
    for v in which:
        build(src, out if len(which) == 1 else f'{out}-{v}.woff2', v)
