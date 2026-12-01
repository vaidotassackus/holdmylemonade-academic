<script setup>
// The landing page hero's picture: a piece of the kid's v3 "Today", built
// from the same parts as the app (the mint block with the LED display and the
// balance, pastel goal rows, the reward on berry). A moment after it scrolls
// into view the first goal ticks itself, the LED shows "+15", the balance
// counts up and the reward fills. The visitor can tick the other goal too.
// Under prefers-reduced-motion nothing moves by itself.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import LedDisplay from '@/Components/V3/LedDisplay.vue'
import PastelGoalRow from '@/Components/V3/PastelGoalRow.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'
import LemoIcon from '@/Components/LemoIcon.vue'

const { t, tm } = useI18n()

const REWARD_PRICE = 60
const START_BALANCE = 30

const sampleGoals = computed(() => {
    const v = typeof tm === 'function' ? tm('home.samples.goals') : []
    return Array.isArray(v) ? v : []
})

const goals = ref([
    { key: 'read', lemo: 15, done: false },
    { key: 'room', lemo: 15, done: false },
])
const goalTitle = (goal) => (goal.key === 'read'
    ? t('growthEntry.demoGoal')
    : (sampleGoals.value[2]?.title || t('growthEntry.demoGoal')))

const balance = ref(START_BALANCE)
const shown = ref(START_BALANCE)
const led = ref('lemo')
const remaining = computed(() => goals.value.filter((g) => !g.done).length)
const progress = computed(() => Math.min(100, Math.round((balance.value / REWARD_PRICE) * 100)))
const rewardReady = computed(() => balance.value >= REWARD_PRICE)

const REDUCED_MOTION = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

const timers = []
const later = (fn, ms) => timers.push(window.setTimeout(fn, ms))
let frame = null

function countTo(to) {
    if (REDUCED_MOTION) {
        shown.value = to
        return
    }
    const from = shown.value
    const start = performance.now()
    const step = (now) => {
        const k = Math.min(1, (now - start) / 700)
        shown.value = Math.round(from + (to - from) * (1 - (1 - k) ** 3))
        frame = k < 1 ? requestAnimationFrame(step) : null
    }
    if (frame) cancelAnimationFrame(frame)
    frame = requestAnimationFrame(step)
}

function complete(goal) {
    if (goal.done) return
    goal.done = true
    balance.value += goal.lemo
    led.value = `+${goal.lemo}`
    later(() => countTo(balance.value), 380)
    later(() => { led.value = rewardReady.value ? 'gift' : 'lemo' }, 1900)
}

const root = ref(null)
let io = null

onMounted(() => {
    if (REDUCED_MOTION || typeof IntersectionObserver === 'undefined' || !root.value) return
    io = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) return
        io.disconnect()
        later(() => complete(goals.value[0]), 1600)
    }, { threshold: 0.4 })
    io.observe(root.value)
})

onBeforeUnmount(() => {
    timers.forEach((id) => window.clearTimeout(id))
    if (frame) cancelAnimationFrame(frame)
    io?.disconnect()
})
</script>

<template>
    <div ref="root" class="moment flex w-full flex-col gap-3">
        <!-- The kid's block: LED, greeting, balance -->
        <div class="v3-hero v3-pastel v3-mint moment-hero">
            <LedDisplay :show="led" size="var(--moment-led)" class="shrink-0" />
            <div class="min-w-0 flex-1">
                <p class="v3-eyebrow m-0 truncate" style="color: inherit; opacity: 0.7">{{ t('growthEntry.demoToday') }}</p>
                <p class="moment-hi v3-display m-0">{{ t('greeting', { name: 'Ema' }) }}</p>
            </div>
            <div class="moment-balance shrink-0 text-right">
                <span class="moment-num v3-display v3-num" aria-live="polite">{{ shown }}</span>
                <span class="v3-label inline-flex items-center gap-1"><LemoIcon /> Lemo</span>
            </div>
        </div>

        <!-- Today's goals: the whole row is the button, as in the app -->
        <div class="flex flex-col gap-2.5">
            <PastelGoalRow
                v-for="goal in goals"
                :key="goal.key"
                :title="goalTitle(goal)"
                :lemo="goal.lemo"
                :done="goal.done"
                tone="lemon"
                :label="goal.done ? '' : `${t('growthEntry.demoCompleted')}: ${goalTitle(goal)}`"
                @press="complete(goal)"
            />
        </div>

        <!-- The reward the family agreed on -->
        <div class="v3-block v3-pastel v3-berry flex items-center gap-4">
            <span class="v3-icon-tile v3-card moment-gift" :class="{ 'moment-gift-ready': rewardReady }">
                <PixelIcon name="gift" :size="24" />
            </span>
            <div class="flex min-w-0 flex-1 flex-col gap-2">
                <div class="flex items-baseline justify-between gap-3">
                    <div class="min-w-0">
                        <p class="v3-small m-0" style="opacity: 0.75">{{ t('growthEntry.demoRewardLabel') }}</p>
                        <p class="m-0 text-[17px] font-bold leading-snug">{{ t('growthEntry.demoReward') }}</p>
                    </div>
                    <span class="v3-amt shrink-0 text-[15px]">{{ Math.min(shown, REWARD_PRICE) }} / {{ REWARD_PRICE }}<LemoIcon /></span>
                </div>
                <PixelProgress :value="progress" :label="`${t('growthEntry.demoProgress')}: ${progress}%`" />
            </div>
        </div>

        <p class="sr-only" aria-live="polite">{{ remaining === 0 ? t('growthEntry.demoCompleted') : '' }}</p>
    </div>
</template>

<style scoped>
.moment { --moment-led: 88px; }

.moment-hero {
    display: flex;
    align-items: center;
    gap: 20px;
}

.moment-hi {
    margin-top: 4px;
    font-size: 34px;
    line-height: 1;
    font-weight: 800;
    letter-spacing: -0.04em;
}

.moment-balance { display: flex; flex-direction: column; align-items: flex-end; gap: 2px; }

.moment-num {
    display: block;
    font-size: 56px;
    line-height: 0.9;
    font-weight: 800;
    letter-spacing: -0.05em;
}

.moment-gift { transition: transform 380ms cubic-bezier(0.3, 0.7, 0.4, 1.6); }
.moment-gift-ready { transform: rotate(-8deg) scale(1.08); }

@media (max-width: 599px) {
    .moment { --moment-led: 64px; }
    .moment-hero { gap: 14px; }
    .moment-hi { font-size: 26px; }
    .moment-num { font-size: 40px; }
}

@media (prefers-reduced-motion: reduce) {
    .moment-gift { transition: none; }
}
</style>
