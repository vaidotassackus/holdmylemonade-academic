<script setup>
import { Link } from '@inertiajs/vue3'
import { computed, onMounted, ref } from 'vue'

// WebP (optimized) with PNG fallback
const lightWebp = '/holdmylemonade.webp'
const lightPng = '/holdmylemonade.png'
const darkWebp = '/holdmylemonade_dark.webp'
const darkPng = '/holdmylemonade_dark.png'

const props = defineProps({
    height:  { type: [Number, String], default: 75 },
    compact: { type: Boolean, default: false },
    to:      { type: String, default: '/' },
    alt:     { type: String, default: 'Hold My Lemonade' },
})

function toPx(v) { return typeof v === 'number' ? `${v}px` : v }

const isDark = ref(false)
onMounted(() => {
    try {
        isDark.value = document.documentElement.classList.contains('dark')
    } catch {
        isDark.value = false
    }
})

const webpSrc = computed(() => (isDark.value ? darkWebp : lightWebp))
const pngSrc = computed(() => (isDark.value ? darkPng : lightPng))
</script>

<template>
    <Link :href="to" class="inline-flex min-w-0 items-center" title="Hold My Lemonade">
        <picture class="min-w-0">
            <source :srcset="webpSrc" type="image/webp">
            <img
                :src="pngSrc"
                :alt="alt"
                class="hml-logo"
                :style="{ '--h': toPx(height) }"
                draggable="false"
                width="161"
                height="70"
                loading="eager"
                fetchpriority="high"
            />
        </picture>
    </Link>
</template>

<style scoped>
/* ⬇️ vienoje vietoje su !important „užrakinam“ aukštį */
.hml-logo{
    height: var(--h) !important;
    max-height: var(--h) !important;
    width: auto !important;
    display: block;
    object-fit: contain;
}
</style>
