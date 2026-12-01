<script setup>
// The Lemo mark from brand book v3 (docs/brand/brandbook-v3.html): a 12 x 12
// pixel lemon with an ink outline. It replaces the 🍋 emoji in the UI;
// plain-text channels (push titles, mail text) keep the emoji.
//
// The outline uses currentColor, so it follows the text colour in light and
// dark mode. A solid one-colour lemon reads as a bomb at small sizes, which is
// why the default keeps its yellow fill.
//
// Sizes with the surrounding text (1em) unless a size class is passed.
// Standing alone, use 12, 24, 36 or 48 px so the pixels stay sharp.
// Decorative by default: give `label` when the icon stands alone.
defineProps({
    // 'color': yellow lemon, ink outline (default).
    // 'mono': the outline only, in currentColor.
    variant: { type: String, default: 'color' },
    label: { type: String, default: '' },
})

const OUTLINE = 'M8 1h2v1h-2zM7 2h1v1h-1zM10 2h1v1h-1zM4 3h3v1h-3zM9 3h1v1h-1zM3 4h1v1h-1zM8 4h1v1h-1zM2 5h1v1h-1zM9 5h1v1h-1zM1 6h1v1h-1zM10 6h1v1h-1zM0 7h1v1h-1zM11 7h1v1h-1zM1 8h1v1h-1zM10 8h1v1h-1zM2 9h1v1h-1zM9 9h1v1h-1zM3 10h1v1h-1zM8 10h1v1h-1zM4 11h4v1h-4z'
const LEMON = 'M4 4h4v1h-4zM3 5h1v1h-1zM6 5h3v1h-3zM2 6h1v1h-1zM4 6h6v1h-6zM1 7h10v1h-10zM2 8h7v1h-7zM3 9h4v1h-4z'
const SHADE = 'M9 8h1v1h-1zM7 9h2v1h-2zM4 10h4v1h-4z'
const SHINE = 'M4 5h2v1h-2zM3 6h1v1h-1z'
const LEAF = 'M8 2h2v1h-2zM7 3h2v1h-2z'
</script>

<template>
    <svg
        viewBox="0 0 12 12"
        class="lemo-icon shrink-0"
        shape-rendering="crispEdges"
        xmlns="http://www.w3.org/2000/svg"
        :role="label ? 'img' : undefined"
        :aria-label="label || undefined"
        :aria-hidden="label ? undefined : 'true'"
        focusable="false"
    >
        <template v-if="variant !== 'mono'">
            <path :d="LEMON" fill="#FFD94D" />
            <path :d="SHADE" fill="#F2B528" />
            <path :d="SHINE" fill="#FFFFFF" />
            <path :d="LEAF" fill="#6FE3A6" />
        </template>
        <path :d="OUTLINE" fill="currentColor" />
    </svg>
</template>

<style>
/* Same box as an emoji glyph, sitting on the text baseline. :where() keeps
   this at zero specificity, so a size class (h-3 w-3) always wins. */
:where(.lemo-icon) {
    width: 1em;
    height: 1em;
    vertical-align: -0.125em;
}
</style>
