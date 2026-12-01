<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'

const props = defineProps({
    moment: { type: Object, required: true },
    isParent: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
})

const emit = defineEmits(['dismiss', 'praise', 'cta'])
const { t } = useI18n()

const isComeback = computed(() => props.moment?.type === 'comeback')
const title = computed(() => {
    if (isComeback.value) {
        return props.isParent
            ? t('dashboard.productMoment.comebackTitleParent', { child: props.moment.child_name })
            : t('dashboard.productMoment.comebackTitleKid')
    }

    return props.isParent
        ? t('dashboard.productMoment.nearRewardTitleParent', {
            child: props.moment.child_name,
            award: props.moment.award_title,
        })
        : t('dashboard.productMoment.nearRewardTitleKid', { award: props.moment.award_title })
})
const body = computed(() => {
    if (isComeback.value) {
        return props.isParent
            ? t('dashboard.productMoment.comebackBodyParent', {
                child: props.moment.child_name,
                days: props.moment.inactive_days,
            })
            : t('dashboard.productMoment.comebackBodyKid', { days: props.moment.inactive_days })
    }

    return props.isParent
        ? t('dashboard.productMoment.nearRewardBodyParent', { remaining: props.moment.remaining_lemo })
        : t('dashboard.productMoment.nearRewardBodyKid', {
            progress: props.moment.progress,
            remaining: props.moment.remaining_lemo,
        })
})
const cta = computed(() => {
    if (isComeback.value && props.isParent) return t('dashboard.productMoment.praise')
    if (isComeback.value) return t('dashboard.productMoment.openAchievement')
    if (props.isParent) return t('dashboard.productMoment.createGoal')
    return t('dashboard.productMoment.openRewards')
})
</script>

<!-- v3 look: a comeback is mint (something got done), a near reward is berry. -->
<template>
    <section class="v3-block v3-pastel" :class="isComeback ? 'v3-mint' : 'v3-berry'">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex min-w-0 flex-col items-start gap-2" style="flex: 1 1 320px">
                <span class="v3-pill v3-pill-card">
                    {{ isComeback ? t('dashboard.productMoment.comebackBadge') : t('dashboard.productMoment.nearRewardBadge') }}
                </span>
                <h2 class="v3-h3 mt-1">{{ title }}</h2>
                <p class="m-0 text-[15px]">{{ body }}</p>
                <PixelProgress
                    v-if="!isComeback"
                    class="mt-1 w-full max-w-md"
                    :value="Math.max(0, Math.min(100, Number(moment.progress || 0)))"
                />
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <button
                    v-if="isComeback && isParent"
                    type="button"
                    class="v3-btn v3-btn-ink"
                    :disabled="busy"
                    @click="emit('praise')"
                >
                    {{ busy ? t('dashboard.productMoment.praising') : cta }}
                </button>
                <a v-else :href="moment.href" class="v3-btn v3-btn-ink" @click="emit('cta')">
                    {{ cta }}
                </a>
                <button
                    type="button"
                    class="v3-btn v3-btn-round"
                    :aria-label="t('dashboard.productMoment.dismiss')"
                    :title="t('dashboard.productMoment.dismiss')"
                    @click="emit('dismiss')"
                >
                    <PixelIcon name="close" :size="14" />
                </button>
            </div>
        </div>
    </section>
</template>
