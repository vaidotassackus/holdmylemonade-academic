<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import PastelCheckbox from '@/Components/V3/PastelCheckbox.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import { useI18n } from 'vue-i18n'
import { usePremiumState } from '@/composables/usePremiumState'

const { t } = useI18n()
const page = usePage()
const { effectiveIsPremium } = usePremiumState()
const isPremium = computed(() => effectiveIsPremium.value)

const props = defineProps({
    infinityAwards: Array,
})

const showModal = ref(false)
const editingAward = ref(null)
const isSubmitting = ref(false)
const openMenuId = ref(null)

const form = ref({
    title: '',
    description: '',
    price_lemo: 10,
    is_active: true,
})

const primaryActionLabel = computed(() =>
    isPremium.value ? t('infinityAwards.new', 'New Infinity Award') : t('menu.premiumSettings')
)

function openPrimaryAction() {
    if (isPremium.value) {
        openCreateModal()
        return
    }

    router.visit('/premium?entry=infinity_awards_lock')
}

function openCreateModal() {
    editingAward.value = null
    form.value = {
        title: '',
        description: '',
        price_lemo: 10,
        is_active: true,
    }
    showModal.value = true
}

function openEditModal(award) {
    editingAward.value = award
    form.value = {
        title: award.title,
        description: award.description || '',
        price_lemo: award.price_lemo,
        is_active: award.is_active,
    }
    showModal.value = true
}

function toggleMenu(id) {
    openMenuId.value = openMenuId.value === id ? null : id
}

function closeMenu() {
    openMenuId.value = null
}

function handleDocumentPointerDown(event) {
    if (openMenuId.value === null) return

    const target = event?.target

    if (!(target instanceof Element) || !target.closest('[data-floating-menu=\"infinity-award\"]')) {
        closeMenu()
    }
}

function handleDocumentKeydown(event) {
    if (event?.key === 'Escape') {
        closeMenu()
    }
}

onMounted(() => {
    document.addEventListener('pointerdown', handleDocumentPointerDown)
    document.addEventListener('keydown', handleDocumentKeydown)
})

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', handleDocumentPointerDown)
    document.removeEventListener('keydown', handleDocumentKeydown)
})

function submitForm() {
    isSubmitting.value = true

    if (editingAward.value) {
        router.put(`/infinity-awards/${editingAward.value.id}`, form.value, {
            preserveScroll: true,
            onSuccess: () => {
                showModal.value = false
                isSubmitting.value = false
            },
            onError: () => {
                isSubmitting.value = false
            },
        })
    } else {
        router.post('/infinity-awards', form.value, {
            preserveScroll: true,
            onSuccess: () => {
                showModal.value = false
                isSubmitting.value = false
            },
            onError: () => {
                isSubmitting.value = false
            },
        })
    }
}

function deleteAward(award) {
    closeMenu()
    if (!confirm(t('infinityAwards.confirmDelete', 'Are you sure you want to delete this infinity award?'))) {
        return
    }

    router.delete(`/infinity-awards/${award.id}`, {
        preserveScroll: true,
    })
}
</script>

<template>
    <AppLayout look="v3">
        <Head :title="t('infinityAwards.pageTitle', 'Infinity Awards')" />

        <div class="v3 v3-page">
            <V3PageHeader
                :eyebrow="`${infinityAwards?.length ?? 0} ${t('infinityAwards.title', 'Infinity Awards').toLocaleLowerCase()}`"
                :title="t('infinityAwards.title', 'Infinity Awards')"
                :description="t('infinityAwards.lead', 'Create awards that automatically regenerate after redeeming')"
            >
                <template #actions>
                    <span class="v3-pill v3-pastel v3-lilac">
                        <PixelIcon name="star" :size="10" />{{ isPremium ? t('premium.familyStatusActive') : t('dashboard.premium.badge') }}
                    </span>
                    <button v-if="isPremium" type="button" class="v3-btn v3-btn-ink" @click="openPrimaryAction">
                        <PixelIcon name="plus" :size="14" />{{ primaryActionLabel }}
                    </button>
                </template>
            </V3PageHeader>

            <!-- Without Premium the page's one action leads to Premium. -->
            <section v-if="!isPremium" class="v3-block v3-pastel v3-lemon flex flex-wrap items-center justify-between gap-4">
                <div class="flex min-w-0 items-start gap-3" style="flex: 1 1 320px">
                    <span class="v3-icon-tile" style="background-color: #151515; color: #FFE58F"><PixelIcon name="lock" :size="20" /></span>
                    <div class="min-w-0">
                        <h2 class="v3-h3">{{ t('infinityAwards.premium.title') }}</h2>
                        <p class="m-0 mt-1.5 text-[15px] font-medium">{{ t('infinityAwards.premium.body') }}</p>
                    </div>
                </div>
                <button type="button" class="v3-btn v3-btn-ink" @click="openPrimaryAction">
                    <PixelIcon name="crown" :size="14" />{{ primaryActionLabel }}
                </button>
            </section>

            <!-- Awards List -->
            <div v-if="infinityAwards && infinityAwards.length > 0" class="v3-card">
                <div
                    v-for="award in infinityAwards"
                    :key="award.id"
                    class="v3-li award-row"
                    :data-infinity-award-id="award.id"
                >
                    <span class="v3-icon-tile v3-pastel v3-berry" :class="{ 'opacity-60': !award.is_active }">
                        <PixelIcon name="gift" :size="20" />
                    </span>

                    <div class="flex min-w-0 flex-1 flex-col gap-1" :class="{ 'opacity-60': !award.is_active }">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <h2 class="v3-label m-0 min-w-0 break-words">{{ award.title }}</h2>
                            <span class="v3-pill" :class="award.is_active ? 'v3-pastel v3-mint' : 'v3-pill-card'">
                                {{ award.is_active ? t('infinityAwards.status.active', 'Active') : t('infinityAwards.status.inactive', 'Inactive') }}
                            </span>
                        </div>
                        <p v-if="award.description" class="v3-muted m-0 break-words text-sm">{{ award.description }}</p>
                        <div class="v3-muted flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[13px] font-semibold">
                            <PixelIcon name="loop" :size="12" />
                            <span>{{ t('infinityAwards.badge') }}</span>
                            <span v-if="award.last_generated_at">
                                · {{ t('infinityAwards.last') }} <span class="v3-num">{{ award.last_generated_at }}</span>
                            </span>
                        </div>
                    </div>

                    <span class="v3-amt shrink-0" :class="{ 'opacity-60': !award.is_active }">{{ award.price_lemo }}<LemoIcon /></span>

                    <div class="relative shrink-0" data-floating-menu="infinity-award">
                        <button
                            type="button"
                            class="v3-btn v3-btn-round"
                            :aria-label="t('actions.more', 'More actions')"
                            :aria-expanded="openMenuId === award.id ? 'true' : 'false'"
                            @click="toggleMenu(award.id)"
                        >
                            <PixelIcon name="more" :size="16" />
                        </button>
                        <div v-if="openMenuId === award.id" class="v3-card v3-popover v3-rowmenu">
                            <button type="button" class="v3-menu-item" @click="openEditModal(award); closeMenu()">
                                <PixelIcon name="edit" :size="14" />{{ t('actions.edit', 'Edit') }}
                            </button>
                            <button type="button" class="v3-menu-item v3-danger" @click="deleteAward(award)">
                                <PixelIcon name="bin" :size="14" />{{ t('actions.delete', 'Delete') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Empty State -->
            <EmptyState
                v-else
                look="v3"
                icon="gift"
                tone="berry"
                :title="t('infinityAwards.empty.title', 'No infinity awards yet')"
                :description="t('infinityAwards.empty.body', 'Create your first infinity award that automatically regenerates after redeeming')"
            >
                <button type="button" class="v3-btn v3-btn-ink mt-2" @click="openPrimaryAction">
                    <PixelIcon :name="isPremium ? 'plus' : 'crown'" :size="14" />
                    {{ isPremium ? t('infinityAwards.createFirst', 'Create Infinity Award') : t('menu.premiumSettings') }}
                </button>
            </EmptyState>
        </div>

        <!-- Create/Edit Modal -->
        <Teleport to="body">
            <div
                v-if="showModal"
                class="hml-safe-overlay fixed inset-0 z-50 flex items-end justify-center overscroll-contain sm:items-center sm:p-4"
                role="dialog"
                aria-modal="true"
                aria-labelledby="infinity-award-modal-title"
            >
                <div class="v3-shade absolute inset-0" @click="showModal = false" />

                <div class="hml-modal-panel v3 v3-card v3-dialog relative max-h-[85vh] w-full max-w-lg">
                    <div class="v3-dialog-head">
                        <h2 id="infinity-award-modal-title" class="v3-h3">
                            {{ editingAward ? t('infinityAwards.modal.editTitle', 'Edit Infinity Award') : t('infinityAwards.modal.createTitle', 'Create Infinity Award') }}
                        </h2>
                        <button
                            type="button"
                            class="v3-btn v3-btn-soft v3-btn-round shrink-0"
                            :disabled="isSubmitting"
                            :aria-label="t('actions.close')"
                            @click="showModal = false"
                        >
                            <PixelIcon name="close" :size="14" />
                        </button>
                    </div>

                    <form id="infinityAwardForm" class="v3-dialog-body" @submit.prevent="submitForm">
                        <!-- Title -->
                        <div class="v3-field">
                            <label for="infinity-award-title">{{ t('infinityAwards.form.titleLabel', 'Title *') }}</label>
                            <input
                                id="infinity-award-title"
                                v-model="form.title"
                                type="text"
                                required
                                class="v3-input"
                                :placeholder="t('infinityAwards.form.titlePlaceholder', 'e.g., 30 minutes screen time, Ice cream')"
                            >
                        </div>

                        <!-- Description -->
                        <div class="v3-field">
                            <label for="infinity-award-description">{{ t('infinityAwards.form.descriptionLabel', 'Description (optional)') }}</label>
                            <textarea
                                id="infinity-award-description"
                                v-model="form.description"
                                rows="3"
                                class="v3-input"
                                :placeholder="t('infinityAwards.form.descriptionPlaceholder', 'Add more details...')"
                            />
                        </div>

                        <!-- Lemo Price -->
                        <div class="v3-field">
                            <label for="infinity-award-price">{{ t('infinityAwards.form.priceLabel', 'Lemo Price *') }}</label>
                            <input
                                id="infinity-award-price"
                                v-model.number="form.price_lemo"
                                type="number"
                                required
                                min="1"
                                class="v3-input"
                            >
                        </div>

                        <!-- Active Status (only when editing) -->
                        <label v-if="editingAward" class="v3-choice check-choice">
                            <input id="is_active" v-model="form.is_active" type="checkbox" class="sr-only">
                            <PastelCheckbox :state="form.is_active ? 'on' : ''" />
                            <span>{{ t('infinityAwards.form.activeLabel', 'Active (new awards will be created automatically after redeeming)') }}</span>
                        </label>

                        <!-- Info Box -->
                        <div class="v3-tile v3-pastel v3-berry" style="flex-direction: row; align-items: flex-start; gap: 12px">
                            <PixelIcon name="loop" :size="20" class="mt-0.5 shrink-0" />
                            <p class="m-0 text-sm font-medium">
                                <strong>{{ t('infinityAwards.info.title', 'How it works:') }}</strong>
                                {{ t('infinityAwards.info.body', 'When a kid redeems this award, a new identical award will automatically be created, making it available again. Perfect for recurring rewards!') }}
                            </p>
                        </div>
                    </form>

                    <!-- Actions -->
                    <div class="v3-dialog-foot">
                        <button type="button" class="v3-btn v3-btn-line" :disabled="isSubmitting" @click="showModal = false">
                            {{ t('actions.cancel', 'Cancel') }}
                        </button>
                        <button
                            type="submit"
                            form="infinityAwardForm"
                            class="v3-btn v3-btn-ink"
                            :disabled="isSubmitting"
                            :aria-busy="isSubmitting ? 'true' : undefined"
                        >
                            {{ editingAward ? t('actions.save') : t('actions.create', 'Create') }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>

<style scoped>
/* On a phone the price and the menu keep their place and the text wraps. */
.award-row { align-items: flex-start; padding-right: 10px; }
.award-row > .v3-amt { min-height: 44px; }

/* A checkbox as a choice: the real input is hidden, so the label shows the focus. */
.check-choice { display: flex; align-items: center; gap: 12px; }
.check-choice:focus-within { outline: 2px solid rgb(var(--v3-text)); outline-offset: 2px; }
</style>
