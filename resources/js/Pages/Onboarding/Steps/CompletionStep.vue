<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import StarterPackCard from '@/Components/StarterPackCard.vue'
import LedDisplay from '@/Components/V3/LedDisplay.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import LemoIcon from '@/Components/LemoIcon.vue'

const { t } = useI18n()

const props = defineProps({
    completionSummary: { type: Object, default: () => ({}) },
    starterPacks: { type: Array, default: () => [] },
})

const emit = defineEmits(['complete'])
const installingStarterPackId = ref(null)
const childName = computed(() => props.completionSummary?.child_name || t('onboarding.completion.childFallback'))
const goalId = computed(() => Number(props.completionSummary?.goal_id || 0) || null)
const goalTitle = computed(() => props.completionSummary?.goal_title || t('onboarding.completion.goalFallback'))
const awardId = computed(() => Number(props.completionSummary?.award_id || 0) || null)
const awardTitle = computed(() => props.completionSummary?.award_title || t('onboarding.completion.awardFallback'))
const goalLemo = computed(() => Number(props.completionSummary?.goal_target_lemo || 0))
const awardPrice = computed(() => props.completionSummary?.award_price_lemo || 0)

function goToFamilyGoals() {
    const params = new URLSearchParams({
        tab: 'active',
        onboarding: '1',
    })

    if (goalId.value) {
        params.set('goal', String(goalId.value))
    }

    router.visit(`/family-goals?${params.toString()}`)
}

function goToFamilyAwards() {
    if (!awardId.value) {
        emit('complete')
        return
    }

    const params = new URLSearchParams({
        tab: 'active',
        onboarding: '1',
        award: String(awardId.value),
    })

    router.visit(`/awards-manage?${params.toString()}`)
}

function installStarterPack(packId) {
    if (!packId) return

    installingStarterPackId.value = packId
    router.post(`/starter-packs/${packId}/install`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            router.visit(`${window.location.pathname}${window.location.search}`, {
                replace: true,
                preserveScroll: true,
                preserveState: false,
            })
        },
        onFinish: () => {
            installingStarterPackId.value = null
        },
    })
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-col items-center gap-4 text-center">
            <span class="v3-pill v3-pastel v3-mint">{{ t('onboarding.completion.badge') }}</span>
            <LedDisplay show="check" :size="120" />
            <h1 class="v3-h1">{{ t('onboarding.completion.title') }}</h1>
            <p class="v3-muted m-0 text-lg">{{ t('onboarding.completion.subtitle') }}</p>
        </div>

        <!-- What was created -->
        <div class="v3-card overflow-hidden">
            <div class="v3-li">
                <!-- The first kid of a family is mint. -->
                <V3Avatar :name="childName" tone="mint" :size="44" />
                <div class="min-w-0 flex-1">
                    <p class="v3-small v3-muted m-0">{{ t('onboarding.completion.childAdded') }}</p>
                    <p class="v3-label m-0 truncate">{{ childName }}</p>
                </div>
            </div>
            <div class="v3-li">
                <span class="v3-icon-tile v3-pastel v3-mint"><PixelIcon name="check" :size="20" /></span>
                <div class="min-w-0 flex-1">
                    <p class="v3-small v3-muted m-0">{{ t('onboarding.completion.goalCreated') }}</p>
                    <p class="v3-label m-0 truncate">{{ goalTitle }}</p>
                </div>
                <span v-if="goalLemo" class="v3-amt shrink-0">+{{ goalLemo }}<LemoIcon /></span>
            </div>
            <div class="v3-li">
                <span class="v3-icon-tile v3-pastel v3-berry"><PixelIcon name="gift" :size="20" /></span>
                <div class="min-w-0 flex-1">
                    <p class="v3-small v3-muted m-0">{{ t('onboarding.completion.awardCreated') }}</p>
                    <p class="v3-label m-0 truncate">{{ awardTitle }}</p>
                </div>
                <span v-if="awardPrice" class="v3-amt shrink-0">{{ awardPrice }}<LemoIcon /></span>
            </div>
            <div class="v3-li v3-pastel v3-lemon">
                <p class="v3-small m-0">
                    {{ t('onboarding.completion.nextStep1', { name: childName, title: goalTitle }) }}
                </p>
            </div>
        </div>

        <div class="flex flex-col gap-3">
            <button
                type="button"
                class="v3-btn v3-btn-ink v3-btn-wrap w-full min-h-[56px]"
                @click="goToFamilyGoals"
            >
                {{ t('onboarding.completion.openFirstGoal') }}
            </button>

            <button
                type="button"
                class="v3-btn v3-btn-line v3-btn-wrap w-full min-h-[56px]"
                @click="goToFamilyAwards"
            >
                {{ t('onboarding.completion.openFamilyAwards') }}
            </button>
        </div>

        <section v-if="starterPacks.length" class="flex flex-col gap-3">
            <div class="flex flex-col gap-1">
                <h2 class="v3-h3">{{ t('starterPacks.sectionTitle') }}</h2>
                <p class="v3-muted m-0 text-[15px]">{{ t('starterPacks.sectionLead') }}</p>
            </div>

            <div class="grid gap-3">
                <StarterPackCard
                    v-for="pack in starterPacks"
                    :key="pack.id"
                    :pack="pack"
                    tone="v3"
                    :busy="installingStarterPackId === pack.id"
                    @install="installStarterPack"
                />
            </div>
        </section>
    </div>
</template>
