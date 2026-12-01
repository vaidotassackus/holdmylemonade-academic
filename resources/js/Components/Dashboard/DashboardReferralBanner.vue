<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { toast } from '@/utils/toast'
import { trackEvent } from '@/utils/analytics'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

const { t } = useI18n()

const props = defineProps({
    referralLink: {
        type: String,
        default: '',
    },
    referralCode: {
        type: String,
        default: '',
    },
    source: {
        type: String,
        default: 'dashboard_referral',
    },
    // 'v3': the flat v3 card (see resources/css/v3.css).
    look: {
        type: String,
        default: '',
    },
})

const copied = ref(false)
let copiedTimer = null

onMounted(() => {
    if (!props.referralLink) return

    trackEvent('referral_prompt_viewed', {
        source: props.source,
        trigger: 'family_milestone',
    })
})

function fallbackCopy(text) {
    if (typeof document === 'undefined') return false

    const el = document.createElement('textarea')
    el.value = text
    el.setAttribute('readonly', '')
    el.style.position = 'fixed'
    el.style.opacity = '0'
    document.body.appendChild(el)
    el.select()

    let ok = false
    try {
        ok = document.execCommand('copy')
    } catch (_) {
        ok = false
    }

    el.remove()
    return ok
}

async function copyReferralLink() {
    if (!props.referralLink) return

    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(props.referralLink)
        } else if (!fallbackCopy(props.referralLink)) {
            throw new Error('copy_failed')
        }
    } catch (_) {
        toast(t('referral.copyFailed', 'Could not copy link'), 'error')
        return
    }

    copied.value = true
    clearTimeout(copiedTimer)
    copiedTimer = setTimeout(() => {
        copied.value = false
    }, 1800)
    toast(t('referral.copied', 'Copied link'))
    trackEvent('referral_copy', {
        source: props.source,
    })
}

onBeforeUnmount(() => clearTimeout(copiedTimer))
</script>

<template>
    <section
        v-if="referralLink && look === 'v3'"
        class="v3-card flex flex-col gap-4 p-[18px]"
    >
        <div class="flex items-start gap-3">
            <span class="v3-pastel v3-berry flex h-11 w-11 shrink-0 items-center justify-center" style="border-radius: 14px">
                <PixelIcon name="gift" :size="22" />
            </span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="v3-h3">{{ t('referral.title') }}</h3>
                    <span class="v3-pill v3-pastel v3-lemon">{{ t('referral.badge', 'Premium') }}</span>
                </div>
                <p class="v3-muted m-0 mt-1.5 text-[15px]">{{ t('referral.lead') }}</p>
            </div>
        </div>

        <div class="grid gap-2 sm:grid-cols-2">
            <div class="referral-box">
                <div class="v3-label">{{ t('referral.friendRewardTitle', 'They get') }}</div>
                <div class="v3-muted text-sm">{{ t('referral.friendRewardBody', '1 free Premium month') }}</div>
            </div>
            <div class="referral-box">
                <div class="v3-label">{{ t('referral.yourRewardTitle', 'You get') }}</div>
                <div class="v3-muted text-sm">{{ t('referral.yourRewardBody', '1 free Premium month') }}</div>
            </div>
        </div>

        <div class="flex flex-col gap-2">
            <div class="flex items-center justify-between gap-3">
                <span class="v3-muted v3-small">{{ t('referral.linkLabel', 'Invite link') }}</span>
                <span v-if="referralCode" class="v3-pill v3-pill-card font-mono">{{ referralCode }}</span>
            </div>
            <div class="flex flex-wrap gap-2">
                <div class="referral-box min-w-0 truncate font-mono text-xs" style="flex: 1 1 180px; display: flex; align-items: center; min-height: 44px">
                    <span class="truncate">{{ referralLink }}</span>
                </div>
                <button type="button" class="v3-btn v3-btn-ink" @click="copyReferralLink">
                    {{ copied ? t('referral.copyDone', 'Copied') : t('referral.copy') }}
                </button>
            </div>
        </div>
    </section>

    <div
        v-else-if="referralLink"
        class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900"
    >
        <div class="h-1 bg-gradient-to-r from-amber-300 via-lime-300 to-cyan-300"></div>

        <div class="p-4 sm:p-5">
            <div class="flex items-start gap-3">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-amber-100 text-2xl ring-1 ring-amber-200 dark:bg-amber-950/50 dark:ring-amber-900">
                    🎁
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="text-base font-semibold text-slate-950 dark:text-slate-50">
                            {{ t('referral.title') }}
                        </p>
                        <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 ring-1 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-200 dark:ring-emerald-900">
                            {{ t('referral.badge', 'Premium') }}
                        </span>
                    </div>
                    <p class="mt-1 text-sm leading-5 text-slate-600 dark:text-slate-300">
                        {{ t('referral.lead') }}
                    </p>
                </div>
            </div>

            <div class="mt-4 grid gap-2 text-xs sm:grid-cols-2">
                <div class="flex items-start gap-2 rounded-xl bg-slate-50 px-3 py-2 text-slate-700 ring-1 ring-slate-200 dark:bg-slate-800/70 dark:text-slate-200 dark:ring-slate-700">
                    <span aria-hidden="true">+</span>
                    <div>
                        <div class="font-semibold">{{ t('referral.friendRewardTitle', 'They get') }}</div>
                        <div>{{ t('referral.friendRewardBody', '1 free Premium month') }}</div>
                    </div>
                </div>
                <div class="flex items-start gap-2 rounded-xl bg-slate-50 px-3 py-2 text-slate-700 ring-1 ring-slate-200 dark:bg-slate-800/70 dark:text-slate-200 dark:ring-slate-700">
                    <span aria-hidden="true">+</span>
                    <div>
                        <div class="font-semibold">{{ t('referral.yourRewardTitle', 'You get') }}</div>
                        <div>{{ t('referral.yourRewardBody', '1 free Premium month') }}</div>
                    </div>
                </div>
            </div>

            <div class="mt-4 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200 dark:bg-slate-950/40 dark:ring-slate-800">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-xs font-medium text-slate-500 dark:text-slate-400">
                        {{ t('referral.linkLabel', 'Invite link') }}
                    </span>
                    <span
                        v-if="referralCode"
                        class="shrink-0 rounded-full bg-white px-2 py-0.5 font-mono text-[11px] font-semibold text-slate-600 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-700"
                    >
                        {{ referralCode }}
                    </span>
                </div>
                <div class="mt-2 flex flex-col gap-2 sm:flex-row">
                    <div class="min-w-0 flex-1 truncate rounded-lg bg-white px-3 py-2 font-mono text-[11px] text-slate-600 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-700">
                        {{ referralLink }}
                    </div>
                    <button
                        type="button"
                        class="hml-btn-primary shrink-0 px-3 text-xs"
                        @click="copyReferralLink"
                    >
                        {{ copied ? t('referral.copyDone', 'Copied') : t('referral.copy') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.referral-box {
    border-radius: 16px;
    padding: 10px 14px;
    background-color: rgb(var(--v3-text) / 0.05);
}
</style>
