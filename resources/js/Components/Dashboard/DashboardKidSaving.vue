<script setup>
// What the kid is saving for, on berry (the colour of rewards).
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'

const { t } = useI18n()

defineProps({
    savingGoal: { type: Object, required: true },
    awardsActiveHref: { type: String, required: true },
})

function go(href) {
    if (!href) return

    router.visit(href, {
        preserveScroll: false,
        preserveState: false,
    })
}
</script>

<template>
    <section class="v3-tile v3-pastel v3-berry" style="gap: 12px" :aria-label="t('stats.kid.savingBadge')">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="v3-label flex items-center gap-1.5">
                    <PixelIcon name="gift" :size="18" />{{ t('stats.kid.savingBadge') }}
                </div>
                <div class="v3-display mt-2 break-words text-2xl font-extrabold leading-[1.1] tracking-[-0.03em]">
                    {{ savingGoal.title }}
                </div>
            </div>
            <div class="v3-num shrink-0 text-2xl font-extrabold leading-none">{{ savingGoal.progress }}%</div>
        </div>

        <PixelProgress :value="Number(savingGoal.progress) || 0" large />

        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <span class="v3-amt text-[15px]">{{ savingGoal.balance }} / {{ savingGoal.price_lemo }}<LemoIcon /></span>
        </div>
        <p class="v3-small m-0" style="font-weight: 500">
            {{
                savingGoal.can_redeem
                    ? t('stats.kid.savingReady')
                    : t('stats.kid.savingRemaining', { count: savingGoal.remaining_lemo })
            }}
        </p>

        <button type="button" class="v3-btn v3-btn-ink v3-btn-wrap self-start" @click="go(awardsActiveHref)">
            {{ savingGoal.can_redeem ? t('stats.kid.savingRedeemCta') : t('stats.kid.savingCta') }}
        </button>
    </section>
</template>
