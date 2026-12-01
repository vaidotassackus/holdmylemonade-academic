<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

const { t } = useI18n()

const props = defineProps({
    pack: { type: Object, required: true },
    busy: { type: Boolean, default: false },
    tone: { type: String, default: 'indigo' },
})

defineEmits(['install'])

const showDetails = ref(false)
const summary = computed(() =>
    t('starterPacks.summary', { goals: props.pack.goal_count, rewards: props.pack.reward_count }),
)

const toneClasses = computed(() => {
    const tones = {
        amber: {
            shell: 'border-amber-200 bg-gradient-to-br from-amber-50 via-white to-yellow-50 dark:border-amber-500/30 dark:from-slate-900 dark:via-slate-900 dark:to-slate-800',
            badge: 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200',
            accent: 'text-amber-900 dark:text-amber-200',
            dot: 'bg-amber-500',
            button: 'bg-amber-500 hover:bg-amber-600 text-white',
        },
        emerald: {
            shell: 'border-emerald-200 bg-gradient-to-br from-emerald-50 via-white to-lime-50 dark:border-emerald-900/60 dark:from-emerald-950/30 dark:via-slate-900 dark:to-lime-950/20',
            badge: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-200',
            accent: 'text-emerald-900 dark:text-emerald-200',
            dot: 'bg-emerald-500',
            button: 'bg-emerald-600 hover:bg-emerald-700 text-white',
        },
        indigo: {
            shell: 'border-indigo-200 bg-gradient-to-br from-indigo-50 via-white to-sky-50 dark:border-indigo-900/60 dark:from-indigo-950/30 dark:via-slate-900 dark:to-sky-950/20',
            badge: 'bg-indigo-100 text-indigo-900 dark:bg-indigo-900/40 dark:text-indigo-200',
            accent: 'text-indigo-900 dark:text-indigo-200',
            dot: 'bg-indigo-500',
            button: 'bg-indigo-600 hover:bg-indigo-700 text-white',
        },
    }

    return tones[props.tone] ?? tones.indigo
})
// 'v3': the flat v3 card (see resources/css/v3.css) in place of a tinted one.
const isV3 = computed(() => props.tone === 'v3')
</script>

<template>
    <div v-if="isV3" class="v3-card flex flex-col items-start gap-3 p-[18px]">
        <div class="flex flex-wrap items-center gap-2">
            <h3 class="v3-h3">{{ pack.title }}</h3>
            <span class="v3-pill v3-pastel v3-lilac">{{ pack.age_label }}</span>
        </div>
        <p class="v3-muted m-0 text-[15px]">{{ pack.lead }}</p>
        <p class="v3-label m-0">{{ summary }}</p>
        <div class="mt-1 flex flex-wrap gap-2">
            <button
                type="button"
                :disabled="busy"
                class="v3-btn v3-btn-ink v3-btn-wrap"
                @click="$emit('install', pack.id)"
            >
                {{ busy ? t('starterPacks.installing') : t('starterPacks.install') }}
            </button>
            <button type="button" class="v3-btn v3-btn-line" @click="showDetails = true">
                {{ t('starterPacks.viewContents') }}
            </button>
        </div>
    </div>

    <div v-else :class="['rounded-3xl border p-5 shadow-sm', toneClasses.shell]">
        <div class="flex flex-col gap-3">
            <div>
                <h3 class="text-base font-semibold text-gray-900">{{ pack.title }}</h3>
                <div :class="['mt-2 inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold shadow-sm', toneClasses.badge]">
                    {{ pack.age_label }}
                </div>
                <p class="mt-3 text-sm leading-6 text-gray-600">{{ pack.lead }}</p>
            </div>

            <p class="text-sm font-semibold text-gray-900">
                {{ summary }}
            </p>

            <button
                type="button"
                :class="['inline-flex w-fit items-center gap-2 rounded-full border border-white/80 bg-white/90 px-3 py-1.5 text-sm font-medium text-gray-700 shadow-sm transition hover:bg-white', toneClasses.accent]"
                @click="showDetails = true"
            >
                <span>{{ t('starterPacks.viewContents') }}</span>
                <span aria-hidden="true">+</span>
            </button>

            <button
                type="button"
                :disabled="busy"
                :class="['mt-2 inline-flex items-center justify-center rounded-2xl px-4 py-2.5 text-sm font-semibold transition disabled:cursor-not-allowed disabled:opacity-60', toneClasses.button]"
                @click="$emit('install', pack.id)"
            >
                {{ busy ? t('starterPacks.installing') : t('starterPacks.install') }}
            </button>
        </div>
    </div>

    <Teleport to="body">
        <div
            v-if="showDetails && isV3"
            class="hml-safe-overlay fixed inset-0 z-50 flex items-end justify-center sm:items-center"
            @click.self="showDetails = false"
        >
            <div class="v3-shade absolute inset-0" @click="showDetails = false" />
            <div
                class="hml-modal-panel v3 v3-card v3-dialog relative z-10 w-full max-w-2xl"
                role="dialog"
                aria-modal="true"
            >
                <div class="v3-dialog-head">
                    <div class="flex min-w-0 flex-col items-start gap-2">
                        <span class="v3-pill v3-pastel v3-lilac">{{ pack.age_label }}</span>
                        <h3 class="v3-h3">{{ pack.title }}</h3>
                        <p class="v3-muted m-0 text-[15px]">{{ pack.lead }}</p>
                        <p class="v3-label m-0">{{ summary }}</p>
                    </div>
                    <button
                        type="button"
                        class="v3-btn v3-btn-soft v3-btn-round shrink-0"
                        :aria-label="t('common.close')"
                        @click="showDetails = false"
                    >
                        <PixelIcon name="close" :size="14" />
                    </button>
                </div>

                <div class="v3-dialog-body">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <section class="pack-list">
                            <div class="flex items-baseline justify-between gap-3">
                                <h4 class="v3-label m-0 flex items-center gap-1.5"><PixelIcon name="check" :size="14" />{{ t('starterPacks.goalsTitle') }}</h4>
                                <span class="v3-muted v3-num v3-small">{{ pack.goal_count }}</span>
                            </div>
                            <ul class="m-0 flex list-none flex-col gap-2 p-0">
                                <li v-for="goal in pack.goals" :key="goal" class="text-[15px] font-medium leading-snug">{{ goal }}</li>
                            </ul>
                        </section>
                        <section class="pack-list">
                            <div class="flex items-baseline justify-between gap-3">
                                <h4 class="v3-label m-0 flex items-center gap-1.5"><PixelIcon name="gift" :size="14" />{{ t('starterPacks.rewardsTitle') }}</h4>
                                <span class="v3-muted v3-num v3-small">{{ pack.reward_count }}</span>
                            </div>
                            <ul class="m-0 flex list-none flex-col gap-2 p-0">
                                <li v-for="award in pack.awards" :key="award" class="text-[15px] font-medium leading-snug">{{ award }}</li>
                            </ul>
                        </section>
                    </div>
                </div>

                <div class="v3-dialog-foot">
                    <button type="button" class="v3-btn v3-btn-line" @click="showDetails = false">
                        {{ t('common.close') }}
                    </button>
                </div>
            </div>
        </div>

        <div
            v-else-if="showDetails"
            class="hml-safe-overlay fixed inset-0 z-50 flex items-center justify-center"
            @click.self="showDetails = false"
        >
            <div class="absolute inset-0 bg-slate-950/55 backdrop-blur-sm" />

            <div
                class="hml-modal-panel relative z-10 w-full max-w-2xl rounded-[28px] bg-white p-5 shadow-2xl sm:p-6"
                role="dialog"
                aria-modal="true"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <div :class="['inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold shadow-sm', toneClasses.badge]">
                            {{ pack.age_label }}
                        </div>
                        <h3 class="mt-3 text-xl font-semibold text-gray-900">{{ pack.title }}</h3>
                        <p class="mt-2 text-sm leading-6 text-gray-600">{{ pack.lead }}</p>
                        <p class="mt-4 text-sm font-semibold text-gray-900">{{ summary }}</p>
                    </div>

                    <button
                        type="button"
                        class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-gray-200 bg-white text-lg text-gray-500 transition hover:border-gray-300 hover:text-gray-700"
                        @click="showDetails = false"
                    >
                        ×
                    </button>
                </div>

                <div class="mt-6 grid gap-4 sm:grid-cols-2">
                    <section class="rounded-3xl border border-gray-200 bg-gray-50/90 p-4">
                        <div class="flex items-center justify-between gap-3">
                            <h4 class="text-sm font-semibold text-gray-900">{{ t('starterPacks.goalsTitle') }}</h4>
                            <span class="inline-flex items-center rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-gray-600 ring-1 ring-inset ring-gray-200">
                                {{ pack.goal_count }}
                            </span>
                        </div>

                        <ul class="mt-4 space-y-3">
                            <li
                                v-for="goal in pack.goals"
                                :key="goal"
                                class="flex items-start gap-3 text-sm text-gray-700"
                            >
                                <span :class="['mt-1.5 h-2 w-2 rounded-full shrink-0', toneClasses.dot]" />
                                <span>{{ goal }}</span>
                            </li>
                        </ul>
                    </section>

                    <section class="rounded-3xl border border-gray-200 bg-gray-50/90 p-4">
                        <div class="flex items-center justify-between gap-3">
                            <h4 class="text-sm font-semibold text-gray-900">{{ t('starterPacks.rewardsTitle') }}</h4>
                            <span class="inline-flex items-center rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-gray-600 ring-1 ring-inset ring-gray-200">
                                {{ pack.reward_count }}
                            </span>
                        </div>

                        <ul class="mt-4 space-y-3">
                            <li
                                v-for="award in pack.awards"
                                :key="award"
                                class="flex items-start gap-3 text-sm text-gray-700"
                            >
                                <span :class="['mt-1.5 h-2 w-2 rounded-full shrink-0', toneClasses.dot]" />
                                <span>{{ award }}</span>
                            </li>
                        </ul>
                    </section>
                </div>

                <div class="mt-6 flex justify-end">
                    <button
                        type="button"
                        class="inline-flex items-center justify-center rounded-2xl border border-gray-200 bg-white px-4 py-2 text-sm font-semibold text-gray-700 transition hover:border-gray-300 hover:text-gray-900"
                        @click="showDetails = false"
                    >
                        {{ t('common.close') }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.pack-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 16px;
    border-radius: 20px;
    background-color: rgb(var(--v3-text) / 0.05);
}
</style>
