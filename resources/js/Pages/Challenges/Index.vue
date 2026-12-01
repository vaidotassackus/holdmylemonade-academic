<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppLayout from '@/Layouts/AppLayout.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import LedDisplay from '@/Components/V3/LedDisplay.vue'
import PastelCheckbox from '@/Components/V3/PastelCheckbox.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import { kidPastelMap } from '@/utils/pixelArt'
import { isIosInApp } from '@/utils/isIosInApp'
import { usePremiumState } from '@/composables/usePremiumState'

const { t, locale } = useI18n()
const { effectiveIsPremium } = usePremiumState()

const props = defineProps({
    isPremium: { type: Boolean, default: false },
    challenges: { type: Array, default: () => [] },
    defaultReward: { type: Number, default: 10 },
    kidsCount: { type: Number, default: 0 },
    weekStart: { type: String, default: '' },
    weekEnd: { type: String, default: '' },
    canEditReward: { type: Boolean, default: false },
})

const rewardPerKid = ref(props.defaultReward || 10)
const isSubmitting = ref(false)
const isIosApp = typeof window !== 'undefined' ? isIosInApp() : false
const isPremium = computed(() => effectiveIsPremium.value || props.isPremium)
const sortedChallenges = computed(() => props.challenges || [])
const challengeTotal = computed(() => sortedChallenges.value.length || 3)
const completedChallenges = computed(() => sortedChallenges.value.filter((challenge) => ['completed', 'rewarded'].includes(challenge.status)).length)
const averageProgress = computed(() => {
    if (!sortedChallenges.value.length) return 0

    const totalProgress = sortedChallenges.value.reduce((total, challenge) => total + Number(challenge.progress_percent || 0), 0)

    return Math.round(totalProgress / sortedChallenges.value.length)
})
const weekRangeLabel = computed(() => {
    if (props.weekStart && props.weekEnd) {
        return `${props.weekStart} → ${props.weekEnd}`
    }

    return t('challenges.weekLabel')
})
const allChallengesComplete = computed(() => sortedChallenges.value.length > 0 && completedChallenges.value === sortedChallenges.value.length)
// v3 look: the pill says the state by its pastel. Mint is done, peach did
// not work out, sky is on its way.
const STATUS_MARK = {
    rewarded: { tone: 'mint', icon: 'gift' },
    completed: { tone: 'mint', icon: 'check' },
    failed: { tone: 'peach', icon: 'close' },
    in_progress: { tone: 'sky', icon: '' },
}

function statusMark(status) {
    return STATUS_MARK[status] || { tone: '', icon: '' }
}

// A kid's pastel by place in the family; the members of a challenge are the family's kids.
const memberTones = computed(() => kidPastelMap(sortedChallenges.value.flatMap((challenge) => challenge.members || [])))

function memberTone(member) {
    return memberTones.value.get(Number(member?.id || 0)) || 'lemon'
}

function withIosSource(path) {
    if (!isIosApp || typeof path !== 'string') return path
    if (path.includes('hml_source=ios_app')) return path
    const [base, hash] = path.split('#')
    const joiner = base.includes('?') ? '&' : '?'
    return `${base}${joiner}hml_source=ios_app${hash ? `#${hash}` : ''}`
}

function updateReward() {
    if (!props.canEditReward || isSubmitting.value) return
    isSubmitting.value = true
    router.post('/challenges/reward-settings', {
        reward_per_kid: rewardPerKid.value,
    }, {
        preserveScroll: true,
        onFinish: () => {
            isSubmitting.value = false
        },
    })
}

function memberProgressLabel(member) {
    if (member.progress_kind === 'days') {
        return t('challenges.memberDayProgress', {
            count: member.progress_count,
            target: member.target_count,
        })
    }

    return t('challenges.memberGoalProgress', { count: member.progress_count })
}

function memberPillTone(status) {
    if (status === 'completed') return 'mint'
    if (status === 'failed') return 'peach'
    return 'sky'
}

function isGoalSplitChallenge(type) {
    return ['team_sprint', 'weekend_boost'].includes(type)
}

function familyGoalSlots(challenge, member, memberIndex) {
    const members = challenge.members || []
    const progress = members.map(item => Math.max(0, Number(item.progress_count || 0)))
    const slots = members.map(item => Math.max(0, Number(item.initial_slots || 0)))

    progress.forEach((memberProgress, index) => {
        let needed = Math.max(0, memberProgress - slots[index])

        if (needed === 0) return

        slots.forEach((availableSlots, donorIndex) => {
            if (needed === 0 || donorIndex === index) return

            const transferable = Math.max(0, availableSlots - progress[donorIndex])
            const transferred = Math.min(needed, transferable)

            slots[donorIndex] -= transferred
            slots[index] += transferred
            needed -= transferred
        })

        if (needed > 0) slots[index] += needed
    })

    const completed = Math.max(0, Number(member.progress_count || 0))
    const slotCount = Math.max(completed, slots[memberIndex] || 0)

    return Array.from({ length: slotCount }, (_, index) => ({
        index,
        completed: index < completed,
    }))
}

function memberDayLabel(date) {
    const parsed = new Date(`${date}T12:00:00`)

    return new Intl.DateTimeFormat(locale.value || 'lt', { weekday: 'short' })
        .format(parsed)
        .replace('.', '')
        .toUpperCase()
}

function memberDayClass(status) {
    return `cday--${['completed', 'missed', 'today', 'inactive'].includes(status) ? status : 'upcoming'}`
}
</script>

<template>
    <AppLayout look="v3">
        <Head :title="t('challenges.headTitle')" />

        <div class="v3 v3-page">
            <V3PageHeader :eyebrow="weekRangeLabel" :title="t('challenges.title')">
                <template #actions>
                    <span class="v3-pill v3-pastel v3-lilac"><PixelIcon name="star" :size="10" />{{ t('challenges.badgePremium') }}</span>
                </template>
            </V3PageHeader>

            <section v-if="!isPremium" class="v3-block v3-pastel v3-lemon flex flex-wrap items-center justify-between gap-4">
                <div class="flex min-w-0 items-start gap-3" style="flex: 1 1 320px">
                    <span class="v3-icon-tile" style="background-color: #151515; color: #FFE58F"><PixelIcon name="lock" :size="20" /></span>
                    <div class="min-w-0">
                        <h2 class="v3-h3">{{ t('challenges.lockedTitle') }}</h2>
                        <p class="m-0 mt-1.5 text-[15px] font-medium">{{ t('challenges.lockedBody') }}</p>
                    </div>
                </div>
                <Link :href="withIosSource('/premium?entry=challenges_lock')" class="v3-btn v3-btn-ink">
                    {{ t('challenges.lockedCta') }}
                </Link>
            </section>

            <div :class="!isPremium ? 'pointer-events-none select-none blur-sm' : ''" class="flex flex-col gap-8" :aria-hidden="!isPremium ? 'true' : undefined">
                <!-- Lilac is the colour of challenges; the display wears the crown. -->
                <section class="v3-hero v3-pastel v3-lilac flex flex-wrap items-center gap-x-7 gap-y-5">
                    <LedDisplay show="crown" size="clamp(96px, 20vw, 120px)" />
                    <div class="flex min-w-0 flex-col items-start gap-2.5" style="flex: 1 1 280px">
                        <span class="flex flex-wrap items-baseline gap-x-3">
                            <span class="v3-num challenge-count">{{ completedChallenges }} / {{ challengeTotal }}</span>
                            <span class="text-xl font-bold">{{ t('challenges.statCompleted') }}</span>
                        </span>
                        <span class="text-[15px] font-semibold">
                            {{ t('challenges.statProgress') }}: <span class="v3-num">{{ averageProgress }}%</span>
                            · {{ t('challenges.statReward') }}: <span class="v3-amt">{{ rewardPerKid }}<LemoIcon /></span>
                        </span>
                        <span class="text-[15px] font-medium">{{ t('challenges.rewardAuto') }}</span>
                        <span class="v3-pill v3-pill-card">{{ t('challenges.kidsCount', { count: kidsCount }) }}</span>
                    </div>
                </section>

                <section v-if="allChallengesComplete" class="v3-tile v3-pastel v3-mint" style="flex-direction: row; align-items: center; gap: 14px">
                    <PastelCheckbox state="on" size="lg" />
                    <div class="min-w-0">
                        <h2 class="v3-h3">{{ t('challenges.readyTitle') }}</h2>
                        <p class="m-0 mt-1 text-[15px] font-medium">{{ t('challenges.readyBody') }}</p>
                    </div>
                </section>

                <div class="v3-cols">
                    <div class="v3-cols-main" style="gap: 16px">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                            <h2 class="v3-h2">{{ t('challenges.sectionActive') }}</h2>
                            <span class="v3-eyebrow">{{ t('challenges.weekLabel') }}</span>
                        </div>

                        <p v-if="!sortedChallenges.length" class="v3-card v3-muted m-0 p-8 text-center text-[15px] font-semibold">
                            {{ t('challenges.empty') }}
                        </p>

                        <article
                            v-for="challenge in sortedChallenges"
                            :key="challenge.id"
                            :data-challenge-status="challenge.status"
                            class="v3-card flex flex-col gap-4 p-[18px]"
                        >
                            <div class="flex items-start justify-between gap-4">
                                <div class="min-w-0">
                                    <h3 class="v3-h3">{{ t(`challenges.types.${challenge.type}`) }}</h3>
                                    <p class="v3-muted v3-small m-0 mt-1">{{ weekRangeLabel }}</p>
                                </div>
                                <span
                                    class="v3-pill shrink-0"
                                    :class="statusMark(challenge.status).tone ? `v3-pastel v3-${statusMark(challenge.status).tone}` : 'v3-pill-card'"
                                >
                                    <PixelIcon v-if="statusMark(challenge.status).icon" :name="statusMark(challenge.status).icon" :size="10" />
                                    {{ t(`challenges.status.${challenge.status}`) }}
                                </span>
                            </div>

                            <p class="v3-muted m-0 text-[15px]">
                                {{ t(`challenges.templates.${challenge.type}.body`, { count: challenge.target_count }) }}
                            </p>

                            <div class="flex flex-col gap-1.5">
                                <div class="v3-small flex items-center justify-between">
                                    <span>{{ t('challenges.progress') }}</span>
                                    <span class="v3-num">{{ challenge.progress_count }} / {{ challenge.target_count }}</span>
                                </div>
                                <PixelProgress :value="Math.min(100, Math.max(0, Number(challenge.progress_percent || 0)))" large />
                            </div>

                            <div v-if="challenge.members?.length" class="flex flex-col gap-2">
                                <p class="v3-eyebrow m-0" style="font-size: 12px">
                                    {{ t(isGoalSplitChallenge(challenge.type) ? 'challenges.goalSplitTitle' : 'challenges.memberProgressTitle') }}
                                </p>
                                <div
                                    v-for="(member, memberIndex) in challenge.members"
                                    :key="member.id"
                                    class="member-row"
                                    data-challenge-member
                                >
                                    <div class="flex items-center gap-2.5">
                                        <V3Avatar :name="member.name" :src="member.avatar_url || ''" :tone="memberTone(member)" :size="32" />
                                        <p class="m-0 min-w-0 flex-1 truncate text-base font-bold">
                                            {{ member.name }}
                                            <span v-if="isGoalSplitChallenge(challenge.type)" class="v3-num ml-1">{{ member.progress_count }}</span>
                                        </p>
                                        <span
                                            v-if="!isGoalSplitChallenge(challenge.type)"
                                            class="v3-pill v3-pastel shrink-0"
                                            :class="`v3-${memberPillTone(member.status)}`"
                                            :title="t(`challenges.memberStatus.${member.status}`)"
                                            :aria-label="`${member.name}: ${t(`challenges.memberStatus.${member.status}`)}, ${memberProgressLabel(member)}`"
                                        >
                                            <PixelIcon v-if="member.status === 'completed'" name="check" :size="10" />
                                            <PixelIcon v-else-if="member.status === 'failed'" name="close" :size="10" />
                                            {{ memberProgressLabel(member) }}
                                        </span>
                                    </div>

                                    <div v-if="isGoalSplitChallenge(challenge.type)" class="flex flex-wrap gap-1.5">
                                        <span
                                            v-for="slot in familyGoalSlots(challenge, member, memberIndex)"
                                            :key="slot.index"
                                            role="img"
                                            :title="t(`challenges.goalSlot.${slot.completed ? 'completed' : 'empty'}`)"
                                            :aria-label="t(`challenges.goalSlot.${slot.completed ? 'completed' : 'empty'}`)"
                                        >
                                            <PastelCheckbox :state="slot.completed ? 'on' : ''" size="sm" />
                                        </span>
                                    </div>

                                    <div v-else class="grid grid-cols-7 gap-1">
                                        <div
                                            v-for="day in member.days"
                                            :key="day.date"
                                            class="flex min-w-0 flex-col items-center gap-1"
                                        >
                                            <span class="v3-muted text-[9px] font-bold tracking-wide" aria-hidden="true">{{ memberDayLabel(day.date) }}</span>
                                            <span
                                                class="cday"
                                                :class="memberDayClass(day.status)"
                                                role="img"
                                                :title="t(`challenges.memberDayStatus.${day.status}`)"
                                                :aria-label="`${memberDayLabel(day.date)}: ${t(`challenges.memberDayStatus.${day.status}`)}`"
                                            >
                                                <PixelIcon v-if="day.status === 'missed'" name="close" :size="10" />
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="v3-small flex items-center justify-between border-t pt-3.5" style="border-color: rgb(var(--v3-line))">
                                <span class="v3-muted">{{ t('challenges.target') }}: <span class="v3-num">{{ challenge.target_count }}</span></span>
                                <span class="v3-num" style="font-weight: 800">{{ Math.round(Number(challenge.progress_percent || 0)) }}%</span>
                            </div>
                        </article>
                    </div>

                    <aside class="v3-cols-side">
                        <section class="v3-card flex flex-col gap-3 p-[18px]">
                            <div class="flex items-start justify-between gap-4">
                                <div class="min-w-0">
                                    <h3 class="v3-h3">{{ t('challenges.rewardTitle') }}</h3>
                                    <p class="v3-muted m-0 mt-1.5 text-sm">{{ t('challenges.rewardRule') }}</p>
                                </div>
                                <span class="v3-balance shrink-0">{{ rewardPerKid }}<LemoIcon /></span>
                            </div>

                            <div v-if="canEditReward" class="flex items-center gap-2">
                                <input
                                    v-model.number="rewardPerKid"
                                    type="number"
                                    min="1"
                                    class="v3-input"
                                    style="width: 6.5rem"
                                    :aria-label="t('challenges.rewardTitle')"
                                >
                                <button type="button" class="v3-btn v3-btn-ink" style="min-height: 48px" :disabled="isSubmitting" @click="updateReward">
                                    {{ t('challenges.rewardSave') }}
                                </button>
                            </div>
                        </section>
                    </aside>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.challenge-count {
    font-size: clamp(48px, 9vw, 72px);
    line-height: 0.9;
    font-weight: 800;
    letter-spacing: -0.04em;
}

.member-row {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 12px;
    border-radius: 18px;
    background-color: rgb(var(--v3-text) / 0.05);
}

/* A day of the week for one kid: a square that says how the day went. */
.cday {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    border-radius: 6px;
    box-sizing: border-box;
    color: #151515;
}
.cday--completed { background-color: rgb(var(--v3-text)); }
.cday--missed { background-color: #FFD5B8; }
.cday--today { border: 2px solid rgb(var(--v3-text)); }
.cday--upcoming { background-color: rgb(var(--v3-text) / 0.16); }
.cday--inactive { border: 1.5px dashed rgb(var(--v3-text) / 0.16); }
</style>
