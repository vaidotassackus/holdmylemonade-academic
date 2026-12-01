<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppLayout from '@/Layouts/AppLayout.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import PastelCheckbox from '@/Components/V3/PastelCheckbox.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import { providePageKidTones } from '@/composables/useKidTones'

const { t } = useI18n()
const kidTone = providePageKidTones()

const props = defineProps({
    planner: {
        type: Object,
        default: () => ({
            focus: 'balanced',
            week_intensity: 'normal',
            goals_per_kid: 2,
            selected_kid_ids: [],
            locked_candidate_ids: [],
            available_kids: [],
            available_focus_modes: [],
            available_week_intensities: [],
            available_goal_counts: [1, 2, 3, 4],
            family_snapshot: {},
            weekly_session: {},
            algorithm: {},
            fitness_model: {},
            baselines: [],
            kid_profiles: [],
            plans: [],
            has_kids: false,
        }),
    },
})

const form = reactive({
    focus: props.planner.focus ?? 'balanced',
    week_intensity: props.planner.week_intensity ?? 'normal',
    goals_per_kid: props.planner.goals_per_kid ?? 2,
    kids: Array.isArray(props.planner.selected_kid_ids) ? [...props.planner.selected_kid_ids] : [],
    locked: Array.isArray(props.planner.locked_candidate_ids) ? [...props.planner.locked_candidate_ids] : [],
})
const applyingPlanRank = ref(null)
const isSubmitting = ref(false)

watch(() => props.planner, (nextPlanner) => {
    form.focus = nextPlanner?.focus ?? 'balanced'
    form.week_intensity = nextPlanner?.week_intensity ?? 'normal'
    form.goals_per_kid = nextPlanner?.goals_per_kid ?? 2
    form.kids = Array.isArray(nextPlanner?.selected_kid_ids) ? [...nextPlanner.selected_kid_ids] : []
    form.locked = Array.isArray(nextPlanner?.locked_candidate_ids) ? [...nextPlanner.locked_candidate_ids] : []
}, { deep: true })

const focusCards = computed(() => props.planner.available_focus_modes ?? [])
const intensityCards = computed(() => props.planner.available_week_intensities ?? [])
const bestPlan = computed(() => props.planner.plans?.[0] ?? null)
const plannerHighlights = computed(() => {
    const lockedCount = props.planner.weekly_session?.locked_count ?? 0

    return [
        {
            key: 'fit',
            title: t('aiPlanner.simpleReason.fitTitle'),
            body: t('aiPlanner.simpleReason.fitBody'),
        },
        {
            key: 'load',
            title: t('aiPlanner.simpleReason.loadTitle'),
            body: t('aiPlanner.simpleReason.loadBody'),
        },
        {
            key: lockedCount > 0 ? 'locked' : 'variety',
            title: lockedCount > 0 ? t('aiPlanner.simpleReason.lockedTitle') : t('aiPlanner.simpleReason.varietyTitle'),
            body: lockedCount > 0
                ? t('aiPlanner.simpleReason.lockedBody', { count: lockedCount })
                : t('aiPlanner.simpleReason.varietyBody'),
        },
    ]
})

function submit(overrides = {}) {
    const locked = Array.isArray(overrides.locked) ? [...overrides.locked] : [...form.locked]
    const query = {
        focus: overrides.focus ?? form.focus,
        week_intensity: overrides.week_intensity ?? form.week_intensity,
        goals_per_kid: overrides.goals_per_kid ?? form.goals_per_kid,
    }

    if (form.kids.length) {
        query.kids = [...form.kids]
    }

    if (locked.length) {
        query.locked = locked
    }

    isSubmitting.value = true

    router.get('/weekly-planner', query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onFinish: () => {
            isSubmitting.value = false
        },
    })
}

function toggleKid(kidId) {
    if (form.kids.includes(kidId)) {
        form.kids = form.kids.filter((value) => value !== kidId)
        return
    }

    form.kids = [...form.kids, kidId]
}

function selectAllKids() {
    form.kids = (props.planner?.available_kids ?? []).map((kid) => kid.id)
}

function setFocus(value) {
    if (form.focus === value) {
        return
    }

    form.focus = value
    submit({ focus: value })
}

function setWeekIntensity(value) {
    if (form.week_intensity === value) {
        return
    }

    form.week_intensity = value
}

// The pastel of a plan's metric: mint is strong, peach is weak.
function metricTone(value) {
    if (value >= 80) return 'mint'
    if (value >= 60) return 'sky'
    if (value >= 40) return 'lemon'
    return 'peach'
}

function applyPlan(rank) {
    applyingPlanRank.value = rank

    router.post('/weekly-planner/apply', {
        rank,
        focus: form.focus,
        week_intensity: form.week_intensity,
        goals_per_kid: form.goals_per_kid,
        kids: [...form.kids],
        locked: [...form.locked],
        seed: props.planner?.algorithm?.seed ?? null,
    }, {
        preserveScroll: true,
        onFinish: () => {
            applyingPlanRank.value = null
        },
    })
}

function isLocked(itemId) {
    return form.locked.includes(itemId)
}

function lockedCountForKid(kidId) {
    return form.locked.filter((itemId) => itemId.startsWith(`${kidId}:`)).length
}

function toggleLock(itemId, kidId) {
    if (isLocked(itemId)) {
        form.locked = form.locked.filter((value) => value !== itemId)
        return
    }

    if (lockedCountForKid(kidId) >= form.goals_per_kid) {
        return
    }

    form.locked = [...form.locked, itemId]
}

function clearLocks() {
    form.locked = []
}

function regenerateChild(plan, kidId) {
    const planLocks = (plan?.kids ?? [])
        .filter((kid) => kid.id !== kidId)
        .flatMap((kid) => (kid.items ?? []).map((item) => item.id))

    submit({
        locked: Array.from(new Set([...form.locked, ...planLocks])),
    })
}

function focusDescription(value) {
    return t(`aiPlanner.focusDescription.${value}`)
}

function focusLabel(value) {
    return t(`aiPlanner.focusLabel.${value}`)
}

function weekIntensityLabel(value) {
    return t(`aiPlanner.weekIntensityLabel.${value}`)
}

function metricLabel(key) {
    return t(`aiPlanner.metric.${key}`, key.replace('_', ' '))
}

function planFitLabel(plan) {
    if (plan?.rank === 1) {
        return t('aiPlanner.bestMatch')
    }

    return t('aiPlanner.alternativeMatch')
}
</script>

<template>
    <AppLayout look="v3">
        <Head :title="t('aiPlanner.pageTitle')" />

        <div class="v3 v3-page">
            <V3PageHeader
                :eyebrow="planner.weekly_session?.date_label || t('aiPlanner.pageTitle')"
                :title="t('aiPlanner.title')"
                :description="t('aiPlanner.lead')"
            />

            <p class="v3-muted v3-small m-0 flex flex-wrap gap-x-2 gap-y-1">
                <span>{{ t('aiPlanner.hero.focus') }}: {{ focusLabel(planner.focus) }}</span>
                <span>· {{ t('aiPlanner.hero.energy') }}: {{ weekIntensityLabel(planner.week_intensity) }}</span>
                <span>· {{ t('aiPlanner.hero.locked') }}: <span class="v3-num">{{ planner.weekly_session?.locked_count ?? 0 }}</span></span>
                <span>· {{ t('aiPlanner.stats.kids') }}: <span class="v3-num">{{ planner.family_snapshot?.kids ?? 0 }}</span></span>
                <span>· {{ t('aiPlanner.stats.activeGoals') }}: <span class="v3-num">{{ planner.family_snapshot?.active_goals ?? 0 }}</span></span>
            </p>

            <div class="v3-cols">
                <!-- The settings come first, as they do on a phone. -->
                <aside class="v3-cols-side">
                    <section class="v3-card flex flex-col gap-5 p-[18px]">
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0">
                                <h2 class="v3-h3">{{ t('aiPlanner.planThisWeek') }}</h2>
                                <p class="v3-muted m-0 mt-1.5 text-sm">{{ t('aiPlanner.planThisWeekLead') }}</p>
                            </div>
                            <button v-if="form.locked.length" type="button" class="v3-link shrink-0 text-[13px]" @click="clearLocks">
                                {{ t('aiPlanner.clearLocks') }}
                            </button>
                        </div>

                        <div class="v3-field" role="group" aria-labelledby="planner-focus-label">
                            <span id="planner-focus-label" class="v3-field-label">{{ t('aiPlanner.weekFocus') }}</span>
                            <div class="grid gap-2">
                                <button
                                    v-for="mode in focusCards"
                                    :key="mode.value"
                                    type="button"
                                    class="v3-choice flex flex-col gap-1"
                                    :class="{ 'v3-choice-on': form.focus === mode.value }"
                                    :aria-pressed="form.focus === mode.value ? 'true' : 'false'"
                                    @click="setFocus(mode.value)"
                                >
                                    <span class="font-bold">{{ focusLabel(mode.value) }}</span>
                                    <span class="text-[13px] font-medium opacity-70">{{ focusDescription(mode.value) }}</span>
                                </button>
                            </div>
                        </div>

                        <div class="v3-field" role="group" aria-labelledby="planner-energy-label">
                            <span id="planner-energy-label" class="v3-field-label">{{ t('aiPlanner.familyEnergy') }}</span>
                            <div class="grid gap-2">
                                <button
                                    v-for="intensity in intensityCards"
                                    :key="intensity.value"
                                    type="button"
                                    class="v3-choice flex flex-col gap-1"
                                    :class="{ 'v3-choice-on': form.week_intensity === intensity.value }"
                                    :aria-pressed="form.week_intensity === intensity.value ? 'true' : 'false'"
                                    @click="setWeekIntensity(intensity.value)"
                                >
                                    <span class="font-bold">{{ intensity.label }}</span>
                                    <span class="text-[13px] font-medium opacity-70">{{ intensity.description }}</span>
                                </button>
                            </div>
                        </div>

                        <div class="v3-field">
                            <label for="planner-goals-per-kid">{{ t('aiPlanner.goalsPerKid') }}</label>
                            <select id="planner-goals-per-kid" v-model="form.goals_per_kid" class="v3-input">
                                <option
                                    v-for="count in planner.available_goal_counts ?? []"
                                    :key="count"
                                    :value="count"
                                >
                                    {{ count }}
                                </option>
                            </select>
                        </div>

                        <div class="v3-field" role="group" aria-labelledby="planner-kids-label">
                            <div class="flex items-center justify-between gap-3">
                                <span id="planner-kids-label" class="v3-field-label">{{ t('aiPlanner.kids') }}</span>
                                <button type="button" class="v3-link text-[13px]" @click="selectAllKids">
                                    {{ t('aiPlanner.selectAllKids') }}
                                </button>
                            </div>

                            <div class="grid gap-2">
                                <label
                                    v-for="kid in planner.available_kids ?? []"
                                    :key="kid.id"
                                    class="v3-choice check-choice"
                                >
                                    <input
                                        :checked="form.kids.includes(kid.id)"
                                        type="checkbox"
                                        class="sr-only"
                                        @change="toggleKid(kid.id)"
                                    >
                                    <V3Avatar :name="kid.name" :src="kid.avatar_url || ''" :tone="kidTone(kid)" :size="28" />
                                    <span class="min-w-0 flex-1 truncate">{{ kid.name }}</span>
                                    <PastelCheckbox :state="form.kids.includes(kid.id) ? 'on' : ''" size="sm" />
                                </label>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="v3-btn v3-btn-ink w-full"
                            :disabled="isSubmitting"
                            :aria-busy="isSubmitting ? 'true' : undefined"
                            @click="submit()"
                        >
                            {{ isSubmitting ? t('aiPlanner.rebuilding') : t('aiPlanner.generate') }}
                        </button>
                    </section>

                    <section class="v3-card flex flex-col gap-3 p-[18px]">
                        <h2 class="v3-h3">{{ t('aiPlanner.sessionNotes') }}</h2>
                        <div class="flex flex-col gap-1">
                            <span class="v3-eyebrow" style="font-size: 12px">{{ t('aiPlanner.attention') }}</span>
                            <p class="m-0 text-sm font-medium">{{ planner.weekly_session?.attention_note }}</p>
                        </div>
                        <div class="v3-li-top flex flex-col gap-1 pt-3">
                            <span class="v3-eyebrow" style="font-size: 12px">{{ t('aiPlanner.rewardNote') }}</span>
                            <p class="m-0 text-sm font-medium">{{ planner.weekly_session?.reward_note }}</p>
                        </div>
                    </section>

                    <section class="v3-card flex flex-col gap-3 p-[18px]">
                        <h2 class="v3-h3">{{ t('aiPlanner.howItWorks') }}</h2>
                        <p class="v3-muted m-0 text-sm">{{ t('aiPlanner.howItWorksLine1') }}</p>
                        <p class="v3-muted m-0 text-sm">{{ t('aiPlanner.howItWorksLine2') }}</p>
                        <p class="v3-muted v3-li-top m-0 pt-3 text-sm">
                            {{ t('aiPlanner.checkedManyOptions', { count: planner.algorithm?.population_size ?? 0 }) }}
                        </p>
                    </section>

                    <section v-if="bestPlan" class="v3-card flex flex-col gap-3 p-[18px]">
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0">
                                <h2 class="v3-h3">{{ t('aiPlanner.whyRecommendedTitle') }}</h2>
                                <p class="v3-muted m-0 mt-1.5 text-sm">{{ t('aiPlanner.whyRecommendedLead') }}</p>
                            </div>
                            <span class="v3-pill v3-pastel v3-mint v3-num shrink-0">{{ bestPlan.score }}%</span>
                        </div>
                        <div
                            v-for="highlight in plannerHighlights"
                            :key="highlight.key"
                            class="v3-li-top flex flex-col gap-1 pt-3"
                        >
                            <span class="v3-label">{{ highlight.title }}</span>
                            <p class="v3-muted m-0 text-sm">{{ highlight.body }}</p>
                        </div>
                    </section>
                </aside>

                <div class="v3-cols-main" style="gap: 24px">
                    <p v-if="!planner.has_kids" class="v3-tile v3-pastel v3-peach m-0 text-[15px] font-semibold" style="flex-direction: row; align-items: center; gap: 12px">
                        <PixelIcon name="people" :size="20" class="shrink-0" />{{ t('aiPlanner.empty.noKids') }}
                    </p>

                    <p v-else-if="!planner.plans?.length" class="v3-tile v3-pastel v3-peach m-0 text-[15px] font-semibold" style="flex-direction: row; align-items: center; gap: 12px">
                        <PixelIcon name="bulb" :size="20" class="shrink-0" />{{ t('aiPlanner.empty.noPlans') }}
                    </p>

                    <section v-if="planner.kid_profiles?.length" class="flex flex-col gap-3">
                        <h2 class="v3-h2">{{ t('aiPlanner.kidProfiles') }}</h2>
                        <div class="v3-card">
                            <div
                                v-for="profile in planner.kid_profiles"
                                :key="profile.kid_id"
                                class="v3-li flex-wrap"
                            >
                                <V3Avatar :name="profile.name" :tone="kidTone({ id: profile.kid_id, name: profile.name })" :size="36" />
                                <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span class="v3-label truncate">{{ profile.name }}</span>
                                    <span class="v3-muted text-[13px] font-semibold">
                                        {{ t('aiPlanner.completionRate') }}: <span class="v3-num">{{ Math.round((profile.completion_rate ?? 0) * 100) }}%</span>
                                        · {{ t('aiPlanner.activeGoals') }}: <span class="v3-num">{{ profile.active_goal_count ?? 0 }}</span>
                                        · {{ t('aiPlanner.recommendedTarget') }}: <span class="v3-amt">{{ profile.recommended_target_lemo }}<LemoIcon /></span>
                                    </span>
                                </div>
                                <span class="v3-pill v3-pastel v3-peach shrink-0">
                                    <PixelIcon name="flame" :size="10" />{{ t('aiPlanner.streak') }} <span class="v3-num">{{ profile.current_streak }}</span>
                                </span>
                            </div>
                        </div>
                    </section>

                    <!-- While a new set of plans is on its way. -->
                    <div v-if="isSubmitting" class="flex flex-col gap-3" aria-hidden="true">
                        <div class="v3-skel" style="height: 28px; width: 45%" />
                        <div class="v3-skel" style="height: 180px; border-radius: 28px" />
                        <div class="v3-skel" style="height: 180px; border-radius: 28px" />
                    </div>

                    <template v-else>
                        <section
                            v-for="plan in planner.plans ?? []"
                            :key="plan.id"
                            class="flex flex-col gap-4"
                            :data-plan-rank="plan.rank"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div class="flex min-w-0 flex-col items-start gap-2" style="flex: 1 1 320px">
                                    <span class="v3-eyebrow">{{ t('aiPlanner.plan') }} {{ plan.rank }}</span>
                                    <h2 class="v3-h2">{{ planFitLabel(plan) }}</h2>
                                    <span class="v3-pill v3-pastel v3-mint">{{ t('aiPlanner.matchScore', { score: plan.score }) }}</span>
                                    <p class="v3-muted m-0 text-[15px]">{{ plan.summary }}</p>
                                </div>

                                <button
                                    type="button"
                                    class="v3-btn v3-btn-ink"
                                    :disabled="applyingPlanRank === plan.rank"
                                    :aria-busy="applyingPlanRank === plan.rank ? 'true' : undefined"
                                    @click="applyPlan(plan.rank)"
                                >
                                    {{ applyingPlanRank === plan.rank ? t('aiPlanner.applying') : t('aiPlanner.applyFullPlan') }}
                                </button>
                            </div>

                            <div class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="(value, key) in plan.metrics"
                                    :key="key"
                                    class="v3-pill v3-pastel"
                                    :class="`v3-${metricTone(value)}`"
                                >
                                    {{ metricLabel(key) }}: <span class="v3-num">{{ value }}</span>
                                </span>
                            </div>

                            <section
                                v-for="kid in plan.kids"
                                :key="kid.id"
                                class="v3-card"
                            >
                                <div class="flex flex-wrap items-center gap-3 px-4 py-3.5">
                                    <V3Avatar :name="kid.name" :src="kid.avatar_url || ''" :tone="kidTone(kid)" :size="40" />
                                    <div class="flex min-w-0 flex-1 flex-col gap-0.5" style="flex-basis: 180px">
                                        <h3 class="v3-h3 truncate">{{ kid.name }}</h3>
                                        <p class="v3-muted m-0 text-[13px] font-semibold">
                                            {{ t('aiPlanner.kidWorkload', { active: kid.workload.active_goals, pending: kid.workload.pending_goals, lemo: kid.workload.recommended_target_lemo }) }}
                                        </p>
                                    </div>
                                    <span class="v3-pill v3-pastel v3-peach shrink-0">
                                        <PixelIcon name="flame" :size="10" />{{ t('aiPlanner.streak') }} <span class="v3-num">{{ kid.workload.current_streak }}</span>
                                    </span>
                                    <button type="button" class="v3-link shrink-0 text-[13px]" @click="regenerateChild(plan, kid.id)">
                                        <PixelIcon name="loop" :size="12" />{{ t('aiPlanner.regenerateChild') }}
                                    </button>
                                </div>

                                <article
                                    v-for="item in kid.items"
                                    :key="item.id"
                                    class="v3-li v3-li-top plan-item"
                                >
                                    <!-- The checkbox keeps the idea in the plan when the rest is rebuilt. -->
                                    <button
                                        type="button"
                                        class="plan-keep"
                                        :aria-pressed="isLocked(item.id) ? 'true' : 'false'"
                                        :aria-label="`${isLocked(item.id) ? t('aiPlanner.doNotKeep') : t('aiPlanner.keepInPlan')}: ${item.title}`"
                                        :title="isLocked(item.id) ? t('aiPlanner.doNotKeep') : t('aiPlanner.keepInPlan')"
                                        @click="toggleLock(item.id, kid.id)"
                                    >
                                        <PastelCheckbox :state="isLocked(item.id) ? 'on' : ''" />
                                    </button>

                                    <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="v3-muted text-[13px] font-semibold">{{ item.category_label }}</span>
                                            <span class="v3-pill v3-pill-card">{{ t('aiPlanner.fit') }} <span class="v3-num">{{ item.fit_score }}</span></span>
                                            <span v-if="item.locked || isLocked(item.id)" class="v3-pill v3-pastel v3-sky">
                                                {{ t('aiPlanner.kept') }}
                                            </span>
                                        </div>
                                        <h4 class="v3-label m-0 break-words">{{ item.title }}</h4>
                                        <p class="v3-muted m-0 break-words text-sm">{{ item.description }}</p>
                                        <p class="m-0 text-sm font-medium">
                                            <span class="v3-muted font-bold">{{ t('aiPlanner.whyPicked') }}:</span>
                                            {{ item.reason || t('aiPlanner.strongFit') }}
                                        </p>
                                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                                            <button type="button" class="v3-link text-[13px]" @click="toggleLock(item.id, kid.id)">
                                                {{ isLocked(item.id) ? t('aiPlanner.doNotKeep') : t('aiPlanner.keepInPlan') }}
                                            </button>
                                            <Link :href="item.create_href" class="v3-link text-[13px]">
                                                {{ t('aiPlanner.useSuggestion') }}<PixelIcon name="next" :size="12" />
                                            </Link>
                                        </div>
                                    </div>

                                    <span class="v3-amt shrink-0">+{{ item.target_lemo }}<LemoIcon /></span>
                                </article>
                            </section>
                        </section>
                    </template>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
/* A checkbox as a choice: the real input is hidden, so the label shows the focus. */
.check-choice { display: flex; align-items: center; gap: 10px; }
.check-choice:focus-within { outline: 2px solid rgb(var(--v3-text)); outline-offset: 2px; }

.plan-item { align-items: flex-start; }
.plan-item > .v3-amt { min-height: 44px; }

/* The checkbox of a proposed goal, with a 44 px target around it. */
.plan-keep {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    margin: 0 -8px;
    padding: 0;
    border: 0;
    background: transparent;
    color: inherit;
    cursor: pointer;
}
</style>
