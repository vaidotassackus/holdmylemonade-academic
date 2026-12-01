<script setup>
import { computed, ref } from 'vue'
import { trackEvent } from '@/utils/analytics'
import { smartGoalWorksheetCopy as copy } from '@/utils/smartGoalWorksheetCopy'

const props = defineProps({
    locale: { type: String, default: 'en' },
    articleSlug: { type: String, default: '' },
})


const content = computed(() => copy[props.locale] || copy.en)

// Blank printable version, generated from this same wording by
// scripts/render-worksheet-pdf.js.
const pdfFiles = {
    en: '/downloads/smart-goal-worksheet-for-kids.pdf',
    lt: '/downloads/smart-tikslo-darbo-lapas-vaikams.pdf',
    de: '/downloads/smart-ziele-arbeitsblatt-fuer-kinder.pdf',
}
const pdfHref = computed(() => pdfFiles[props.locale] || pdfFiles.en)
const fields = ref({
    name: '',
    date: '',
    wish: '',
    specific: '',
    measurable: '',
    achievable: '',
    relevant: '',
    timeBound: '',
    steps: ['', '', ''],
    obstacle: '',
    obstaclePlan: '',
    reward: '',
    review: '',
})

function printWorksheet() {
    trackEvent('smart_goal_worksheet_printed', {
        locale: props.locale,
        article_slug: props.articleSlug,
    })
    window.print()
}

function clearWorksheet() {
    fields.value = {
        name: '',
        date: '',
        wish: '',
        specific: '',
        measurable: '',
        achievable: '',
        relevant: '',
        timeBound: '',
        steps: ['', '', ''],
        obstacle: '',
        obstaclePlan: '',
        reward: '',
        review: '',
    }
}
</script>

<template>
    <section class="smart-goal-worksheet mx-auto mt-12 max-w-3xl">
        <div class="no-print v3-card mb-4 flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between" style="border-radius: 24px">
            <div class="flex min-w-0 flex-col gap-1">
                <p class="v3-eyebrow m-0">
                    {{ content.eyebrow }}
                </p>
                <p class="v3-muted m-0 text-[15px]">
                    {{ content.subtitle }}
                </p>
            </div>
            <div class="flex shrink-0 flex-wrap gap-2">
                <button
                    type="button"
                    class="v3-btn v3-btn-line v3-btn-sm"
                    @click="clearWorksheet"
                >
                    {{ content.clear }}
                </button>
                <a
                    :href="pdfHref"
                    download
                    class="v3-btn v3-btn-line v3-btn-sm"
                    @click="trackEvent('smart_goal_worksheet_downloaded', { locale, article_slug: articleSlug })"
                >
                    {{ content.download }}
                </a>
                <button
                    type="button"
                    class="v3-btn v3-btn-ink v3-btn-sm"
                    @click="printWorksheet"
                >
                    {{ content.print }}
                </button>
            </div>
        </div>

        <div class="printable-sheet v3-card flex flex-col gap-6 p-5 sm:p-8">
            <header class="sheet-head flex flex-col items-center gap-1 pb-5 text-center">
                <p class="v3-eyebrow m-0">
                    SMART
                </p>
                <h2 class="v3-h2">
                    {{ content.title }}
                </h2>
            </header>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="v3-field">
                    <span class="v3-field-label">{{ content.name }}</span>
                    <input v-model="fields.name" type="text" class="v3-input worksheet-input" />
                </label>
                <label class="v3-field">
                    <span class="v3-field-label">{{ content.date }}</span>
                    <input v-model="fields.date" type="date" class="v3-input worksheet-input" />
                </label>
            </div>

            <label class="v3-field">
                <span class="v3-field-label">{{ content.wish }}</span>
                <input
                    v-model="fields.wish"
                    type="text"
                    :placeholder="content.wishPlaceholder"
                    class="v3-input worksheet-input"
                />
            </label>

            <div class="flex flex-col gap-3">
                <label
                    v-for="key in ['specific', 'measurable', 'achievable', 'relevant', 'timeBound']"
                    :key="key"
                    class="sheet-row grid gap-2 p-4 sm:grid-cols-[9rem_minmax(0,1fr)]"
                >
                    <span class="flex flex-col gap-1">
                        <span class="v3-label">{{ content[key] }}</span>
                        <span class="v3-field-hint">
                            {{ content[`${key}Help`] }}
                        </span>
                    </span>
                    <textarea
                        v-model="fields[key]"
                        rows="2"
                        class="v3-input worksheet-input resize-none"
                    />
                </label>
            </div>

            <div class="flex flex-col gap-3">
                <h3 class="v3-h3">
                    {{ content.steps }}
                </h3>
                <label
                    v-for="(_, index) in fields.steps"
                    :key="index"
                    class="flex items-center gap-3"
                >
                    <span class="step-num v3-num" aria-hidden="true">
                        {{ index + 1 }}
                    </span>
                    <span class="sr-only">{{ content.step }} {{ index + 1 }}</span>
                    <input v-model="fields.steps[index]" type="text" class="v3-input worksheet-input" />
                </label>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="v3-field">
                    <span class="v3-field-label">{{ content.obstacle }}</span>
                    <textarea v-model="fields.obstacle" rows="3" class="v3-input worksheet-input resize-none" />
                </label>
                <label class="v3-field">
                    <span class="v3-field-label">{{ content.obstaclePlan }}</span>
                    <textarea v-model="fields.obstaclePlan" rows="3" class="v3-input worksheet-input resize-none" />
                </label>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="v3-field">
                    <span class="v3-field-label">{{ content.reward }}</span>
                    <input v-model="fields.reward" type="text" class="v3-input worksheet-input" />
                </label>
                <label class="v3-field">
                    <span class="v3-field-label">{{ content.review }}</span>
                    <input v-model="fields.review" type="date" class="v3-input worksheet-input" />
                </label>
            </div>

            <div class="pt-2">
                <p class="v3-eyebrow m-0">
                    {{ content.signature }}
                </p>
                <div class="mt-8 grid grid-cols-2 gap-8">
                    <div class="sign-line" />
                    <div class="sign-line" />
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.sheet-head { border-bottom: 1px solid rgb(var(--v3-line)); }

.sheet-row {
    border: 1px solid rgb(var(--v3-line));
    border-radius: 20px;
}

/* An outline, not a fill, so it prints without background graphics. */
.step-num {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    border: 2px solid rgb(var(--v3-text));
    font-size: 14px;
    font-weight: 800;
}

.sign-line { border-bottom: 1px solid rgb(var(--v3-text)); }

@media print {
    :global(body *) {
        visibility: hidden;
    }

    .printable-sheet,
    .printable-sheet * {
        visibility: visible;
    }

    .printable-sheet {
        position: absolute;
        inset: 0;
        width: 100%;
        border: 0;
        border-radius: 0;
        padding: 12mm;
        background: #fff;
        color: #151515;
    }

    /* On paper the fields are lines to write on. */
    .printable-sheet .worksheet-input {
        min-height: 0;
        border: 0;
        border-bottom: 1px solid #5F5B52;
        border-radius: 0;
        background: transparent;
        color: #151515;
        padding: 0.35rem 0.15rem;
    }

    .printable-sheet textarea.worksheet-input { min-height: 3.2em; }

    .sheet-row { border-color: #ECE6D8; }

    .step-num,
    .sign-line { border-color: #151515; }

    .no-print {
        display: none !important;
    }
}
</style>
