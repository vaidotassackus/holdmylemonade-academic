<script setup>
import { computed, onMounted } from 'vue'
import { Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { trackEvent } from '@/utils/analytics'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'

const props = defineProps({
    continuation: { type: Object, required: true },
})

const { t } = useI18n()

const step = computed(() => props.continuation?.step || 'child')
const completed = computed(() => Number(props.continuation?.completed || 0))
const total = computed(() => Number(props.continuation?.total || 3))
const childName = computed(() => props.continuation?.child_name || t('dashboard.familyStart.childFallback'))

const copy = computed(() => ({
    child: {
        title: t('dashboard.familyStart.childTitle'),
        lead: t('dashboard.familyStart.childLead'),
        cta: t('dashboard.familyStart.childCta'),
    },
    goal: {
        title: t('dashboard.familyStart.goalTitle', { name: childName.value }),
        lead: t('dashboard.familyStart.goalLead', { name: childName.value }),
        cta: t('dashboard.familyStart.goalCta'),
    },
    award: {
        title: t('dashboard.familyStart.awardTitle'),
        lead: t('dashboard.familyStart.awardLead', { name: childName.value }),
        cta: t('dashboard.familyStart.awardCta'),
    },
}[step.value]))

const steps = computed(() => [
    { key: 'child', label: t('dashboard.familyStart.stepChild') },
    { key: 'goal', label: t('dashboard.familyStart.stepGoal') },
    { key: 'award', label: t('dashboard.familyStart.stepAward') },
])

function trackResumeClick() {
    trackEvent('family_start_continuation_clicked', {
        step: step.value,
        completed_steps: completed.value,
    })
}

onMounted(() => {
    trackEvent('family_start_continuation_viewed', {
        step: step.value,
        completed_steps: completed.value,
    })
})
</script>

<template>
    <section class="v3-card mx-auto flex w-full max-w-4xl flex-col gap-6" style="border-radius: 32px; padding: 24px">
        <div class="flex flex-wrap items-start justify-between gap-5">
            <div class="flex min-w-0 flex-col gap-2.5" style="flex: 1 1 320px">
                <p class="v3-eyebrow m-0">{{ t('dashboard.familyStart.eyebrow') }}</p>
                <h1 class="v3-h2">{{ copy.title }}</h1>
                <p class="v3-muted m-0">{{ copy.lead }}</p>
            </div>

            <div class="flex w-full shrink-0 flex-col gap-2 sm:w-44">
                <div class="v3-small flex items-center justify-between">
                    <span>{{ t('dashboard.familyStart.progress') }}</span>
                    <span class="v3-num">{{ completed }}/{{ total }}</span>
                </div>
                <PixelProgress :on="completed" :total="total" large />
            </div>
        </div>

        <ol class="m-0 grid list-none grid-cols-3 gap-2 border-y p-0 py-4" style="border-color: rgb(var(--v3-line))">
            <li
                v-for="(item, index) in steps"
                :key="item.key"
                class="flex min-w-0 flex-col items-center gap-2 text-center sm:flex-row sm:text-left"
            >
                <span
                    class="v3-num flex h-8 w-8 shrink-0 items-center justify-center text-sm font-extrabold"
                    :class="index < completed ? 'v3-pastel v3-mint' : (index === completed ? 'v3-pastel v3-lemon' : 'start-step--later')"
                    style="border-radius: 10px"
                >
                    <PixelIcon v-if="index < completed" name="check" :size="16" />
                    <template v-else>{{ index + 1 }}</template>
                </span>
                <span class="min-w-0 break-words text-sm font-bold" :class="{ 'v3-muted': index > completed }">
                    {{ item.label }}
                </span>
            </li>
        </ol>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="v3-muted m-0 text-[15px]">{{ t('dashboard.familyStart.resumeHint') }}</p>
            <Link :href="continuation.href" class="v3-btn v3-btn-ink" @click="trackResumeClick">
                {{ copy.cta }}<PixelIcon name="next" :size="12" />
            </Link>
        </div>
    </section>
</template>

<style scoped>
.start-step--later { background-color: rgb(var(--v3-text) / 0.08); color: rgb(var(--v3-muted)); }
</style>
