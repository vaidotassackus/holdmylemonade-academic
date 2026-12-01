<script setup>
// The home page hero: a real screen recording of the store app (v1) on an
// iPhone simulator, recorded against a local test family. Kid marks a goal
// done, redeems a reward, a parent approves it.
//
// It plays muted and loops only while it is on screen, and never autoplays
// for people who turned motion off: they get the poster and the play button.
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

defineProps({
    src: { type: String, required: true },
    poster: { type: String, required: true },
})

const { t } = useI18n()

const REDUCED = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

const root = ref(null)
const video = ref(null)
const playing = ref(false)
const userPaused = ref(REDUCED)

let io = null
let visible = false

function play() {
    const el = video.value
    if (!el) return
    const attempt = el.play()
    if (attempt?.catch) attempt.catch(() => { playing.value = false })
}

function toggle() {
    userPaused.value = !userPaused.value
    if (userPaused.value) video.value?.pause()
    else play()
}

onMounted(() => {
    if (typeof IntersectionObserver === 'undefined') {
        if (!userPaused.value) play()
        return
    }
    io = new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting
        if (visible && !userPaused.value) play()
        else video.value?.pause()
    }, { threshold: 0.35 })
    io.observe(root.value)
})

onBeforeUnmount(() => io?.disconnect())
</script>

<template>
    <div ref="root" class="relative mx-auto w-full max-w-[280px]">
        <!-- v3 look: a plain rounded frame, no phone bezel and no shadow. -->
        <div class="hero-video-frame">
            <video
                ref="video"
                class="block aspect-[600/1304] w-full"
                :src="src"
                :poster="poster"
                muted
                loop
                playsinline
                preload="metadata"
                width="600"
                height="1304"
                :aria-label="t('home.phone.videoLabel')"
                @play="playing = true"
                @pause="playing = false"
            ></video>
        </div>
        <button
            type="button"
            class="v3-btn v3-btn-soft v3-btn-round absolute -bottom-3 -right-3"
            :aria-label="playing ? t('home.phone.pause') : t('home.phone.play')"
            :aria-pressed="!playing"
            @click="toggle"
        >
            <svg v-if="playing" class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="6" y="5" width="4" height="14" rx="1" /><rect x="14" y="5" width="4" height="14" rx="1" /></svg>
            <svg v-else class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.5-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5z" /></svg>
        </button>
    </div>
</template>

<style scoped>
.hero-video-frame {
    overflow: hidden;
    border-radius: 32px;
    border: 1px solid rgb(var(--v3-line));
    background-color: rgb(var(--v3-card));
}
</style>
