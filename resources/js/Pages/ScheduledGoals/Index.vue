<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import PastelCheckbox from '@/Components/V3/PastelCheckbox.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import { useI18n } from 'vue-i18n'
import { providePageKidTones } from '@/composables/useKidTones'
import { usePremiumState } from '@/composables/usePremiumState'
import { useInsightState } from '@/composables/useInsightState'
import { trackEvent } from '@/utils/analytics'

const { t } = useI18n()
const page = usePage()
const { effectiveIsPremium } = usePremiumState()
const { markInsightActedOn } = useInsightState()
const isPremium = computed(() => effectiveIsPremium.value)
const kidTone = providePageKidTones()

const props = defineProps({
    scheduledGoals: Array,
    kids: Array,
})

const showModal = ref(false)
const editingGoal = ref(null)
const isSubmitting = ref(false)
const openMenuId = ref(null)
const pendingInsightActionId = ref(null)

const form = ref({
    title: '',
    description: '',
    target_lemo: 10,
    frequency: 'daily',
    day_of_week: 0,
    day_of_month: 1,
    child_id: null,
})

const frequencyOptions = computed(() => ([
    { value: 'daily', label: t('scheduledGoals.daily', 'Daily') },
    { value: 'weekly', label: t('scheduledGoals.weekly', 'Weekly') },
    { value: 'monthly', label: t('scheduledGoals.monthly', 'Monthly') },
]))

const dayOfWeekOptions = computed(() => ([
    { value: 7, label: t('scheduledGoals.days.workdays', 'Work days (Monday-Friday)') },
    { value: 0, label: t('scheduledGoals.days.monday', 'Monday') },
    { value: 1, label: t('scheduledGoals.days.tuesday', 'Tuesday') },
    { value: 2, label: t('scheduledGoals.days.wednesday', 'Wednesday') },
    { value: 3, label: t('scheduledGoals.days.thursday', 'Thursday') },
    { value: 4, label: t('scheduledGoals.days.friday', 'Friday') },
    { value: 5, label: t('scheduledGoals.days.saturday', 'Saturday') },
    { value: 6, label: t('scheduledGoals.days.sunday', 'Sunday') },
]))

const primaryActionLabel = computed(() =>
    isPremium.value ? t('scheduledGoals.new', 'New') : t('menu.premiumSettings')
)

function openPrimaryAction() {
    if (isPremium.value) {
        openCreateModal()
        return
    }

    router.visit('/premium?entry=scheduled_goals_lock')
}

function openCreateModal() {
    editingGoal.value = null
    form.value = {
        title: '',
        description: '',
        target_lemo: 10,
        frequency: 'daily',
        day_of_week: 0,
        day_of_month: 1,
        child_id: null,
    }
    showModal.value = true
}

function readPageQuery() {
    try {
        const query = (page.url || '').split('?')[1] || ''
        return new URLSearchParams(query)
    } catch {
        return new URLSearchParams()
    }
}

function cleanInsightQueryFromUrl() {
    if (typeof window === 'undefined') return

    const url = new URL(window.location.href)
    ;['insight', 'insight_id', 'suggestion', 'title', 'description', 'target_lemo', 'child_id'].forEach((key) => {
        url.searchParams.delete(key)
    })

    const nextUrl = `${url.pathname}${url.search ? `?${url.searchParams.toString()}` : ''}${url.hash || ''}`
    window.history.replaceState({}, '', nextUrl)
}

function applyInsightSuggestionFromUrl() {
    const query = readPageQuery()
    const suggestion = String(query.get('suggestion') || '').trim().toLowerCase()

    if (suggestion !== 'turn_on_scheduled_goal') return

    openCreateModal()
    form.value.title = String(query.get('title') || '').trim()
    form.value.description = String(query.get('description') || '').trim()
    form.value.target_lemo = Math.max(1, Number.parseInt(query.get('target_lemo') || '10', 10) || 10)
    form.value.child_id = query.get('child_id') ? Number.parseInt(query.get('child_id'), 10) : null
    pendingInsightActionId.value = String(query.get('insight_id') || '').trim() || null
    cleanInsightQueryFromUrl()
}

function openEditModal(goal) {
    editingGoal.value = goal
    form.value = {
        title: goal.title,
        description: goal.description || '',
        target_lemo: goal.target_lemo,
        frequency: goal.frequency,
        day_of_week: goal.day_of_week ?? 0,
        day_of_month: goal.day_of_month ?? 1,
        child_id: goal.child_id,
        is_active: goal.is_active,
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

    if (!(target instanceof Element) || !target.closest('[data-floating-menu=\"scheduled-goal\"]')) {
        closeMenu()
    }
}

function handleDocumentKeydown(event) {
    if (event?.key === 'Escape') {
        closeMenu()
    }
}

function submitForm() {
    isSubmitting.value = true

    if (editingGoal.value) {
        router.put(`/scheduled-goals/${editingGoal.value.id}`, form.value, {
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
        router.post('/scheduled-goals', form.value, {
            preserveScroll: true,
            onSuccess: () => {
                if (pendingInsightActionId.value) {
                    trackEvent('insight_acted_on', {
                        insight_id: pendingInsightActionId.value,
                        action_type: 'turn_on_scheduled_goal',
                    })
                    markInsightActedOn(pendingInsightActionId.value).catch(() => {})
                }
                pendingInsightActionId.value = null
                showModal.value = false
                isSubmitting.value = false
            },
            onError: () => {
                isSubmitting.value = false
            },
        })
    }
}

watch(showModal, (isOpen) => {
    if (!isOpen) {
        pendingInsightActionId.value = null
    }
})

onMounted(() => {
    applyInsightSuggestionFromUrl()
    document.addEventListener('pointerdown', handleDocumentPointerDown)
    document.addEventListener('keydown', handleDocumentKeydown)
})

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', handleDocumentPointerDown)
    document.removeEventListener('keydown', handleDocumentKeydown)
})

function deleteGoal(goal) {
    closeMenu()
    if (!confirm(t('scheduledGoals.confirmDelete', 'Are you sure you want to delete "{title}"?', { title: goal.title }))) {
        return
    }

    router.delete(`/scheduled-goals/${goal.id}`, {
        preserveScroll: true,
    })
}

// The kid a routine is for, when it is for one kid (for the avatar).
function kidOf(goal) {
    if (!goal?.child_id) return null

    const kid = (props.kids || []).find((item) => Number(item.id) === Number(goal.child_id))

    return { id: goal.child_id, name: kid?.name ?? goal.child_name, avatar_url: kid?.avatar_url || '' }
}

function getFrequencyLabel(frequency) {
    const map = {
        daily: t('scheduledGoals.daily', 'Daily'),
        weekly: t('scheduledGoals.weekly', 'Weekly'),
        monthly: t('scheduledGoals.monthly', 'Monthly'),
    }
    return map[frequency] || frequency
}
</script>

<template>
    <AppLayout look="v3">
        <Head :title="t('scheduledGoals.pageTitle', 'Scheduled Goals')" />

        <div class="v3 v3-page">
            <V3PageHeader
                :eyebrow="`${scheduledGoals?.length ?? 0} ${t('scheduledGoals.title', 'Scheduled Goals').toLocaleLowerCase()}`"
                :title="t('scheduledGoals.title', 'Scheduled Goals')"
                :description="t('scheduledGoals.lead', 'Create recurring goals that automatically appear for your kids')"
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
                        <h2 class="v3-h3">{{ t('scheduledGoals.premium.title') }}</h2>
                        <p class="m-0 mt-1.5 text-[15px] font-medium">{{ t('scheduledGoals.premium.body') }}</p>
                    </div>
                </div>
                <button type="button" class="v3-btn v3-btn-ink" @click="openPrimaryAction">
                    <PixelIcon name="crown" :size="14" />{{ primaryActionLabel }}
                </button>
            </section>

            <!-- Goals List -->
            <div v-if="scheduledGoals && scheduledGoals.length > 0" class="v3-card">
                <div
                    v-for="goal in scheduledGoals"
                    :key="goal.id"
                    class="v3-li routine-row"
                    :data-scheduled-goal-id="goal.id"
                >
                    <span class="v3-icon-tile v3-pastel v3-lilac" :class="{ 'opacity-60': !goal.is_active }">
                        <PixelIcon name="loop" :size="20" />
                    </span>

                    <div class="flex min-w-0 flex-1 flex-col gap-1" :class="{ 'opacity-60': !goal.is_active }">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <h3 class="v3-label m-0 min-w-0 break-words">{{ goal.title }}</h3>
                            <span class="v3-pill" :class="goal.is_active ? 'v3-pastel v3-mint' : 'v3-pill-card'">
                                {{ goal.is_active ? t('scheduledGoals.status.active', 'Active') : t('scheduledGoals.status.inactive', 'Inactive') }}
                            </span>
                        </div>
                        <p v-if="goal.description" class="v3-muted m-0 break-words text-sm">{{ goal.description }}</p>
                        <div class="v3-muted flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[13px] font-semibold">
                            <V3Avatar
                                v-if="kidOf(goal)"
                                :name="kidOf(goal).name"
                                :src="kidOf(goal).avatar_url"
                                :tone="kidTone(kidOf(goal))"
                                :size="20"
                            />
                            <PixelIcon v-else name="people" :size="12" />
                            <span>{{ goal.child_name }}</span>
                            <span>· {{ getFrequencyLabel(goal.frequency) }}</span>
                            <span v-if="goal.next_generation_date">
                                · {{ t('scheduledGoals.next', 'Next') }} <span class="v3-num">{{ goal.next_generation_date }}</span>
                            </span>
                        </div>
                    </div>

                    <span class="v3-amt shrink-0" :class="{ 'opacity-60': !goal.is_active }">+{{ goal.target_lemo }}<LemoIcon /></span>

                    <div class="relative shrink-0" data-floating-menu="scheduled-goal">
                        <button
                            type="button"
                            class="v3-btn v3-btn-round"
                            :aria-label="t('actions.more', 'More actions')"
                            :aria-expanded="openMenuId === goal.id ? 'true' : 'false'"
                            @click="toggleMenu(goal.id)"
                        >
                            <PixelIcon name="more" :size="16" />
                        </button>

                        <div v-if="openMenuId === goal.id" class="v3-card v3-popover v3-rowmenu">
                            <button type="button" class="v3-menu-item" @click="openEditModal(goal); closeMenu()">
                                <PixelIcon name="edit" :size="14" />{{ t('actions.edit', 'Edit') }}
                            </button>
                            <button type="button" class="v3-menu-item v3-danger" @click="deleteGoal(goal)">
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
                icon="loop"
                tone="lilac"
                :title="t('scheduledGoals.empty.title', 'No scheduled goals yet')"
                :description="t('scheduledGoals.empty.body', 'Create your first scheduled goal to automate recurring tasks for your kids')"
            >
                <button type="button" class="v3-btn v3-btn-ink mt-2" @click="openCreateModal">
                    <PixelIcon name="plus" :size="14" />{{ t('scheduledGoals.createFirst', 'Create Scheduled Goal') }}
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
                aria-labelledby="scheduled-goal-modal-title"
            >
                <div class="v3-shade absolute inset-0" @click="showModal = false" />

                <div class="hml-modal-panel v3 v3-card v3-dialog relative max-h-[85vh] w-full max-w-lg">
                    <div class="v3-dialog-head">
                        <h2 id="scheduled-goal-modal-title" class="v3-h3">
                            {{ editingGoal ? t('scheduledGoals.modal.editTitle', 'Edit Scheduled Goal') : t('scheduledGoals.modal.createTitle', 'Create Scheduled Goal') }}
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

                    <form id="scheduledGoalForm" class="v3-dialog-body" @submit.prevent="submitForm">
                        <!-- Title -->
                        <div class="v3-field">
                            <label for="scheduled-goal-title">{{ t('scheduledGoals.form.titleLabel', 'Title *') }}</label>
                            <input
                                id="scheduled-goal-title"
                                v-model="form.title"
                                type="text"
                                required
                                class="v3-input"
                                :placeholder="t('scheduledGoals.form.titlePlaceholder', 'e.g., Make bed, Take out trash')"
                            >
                        </div>

                        <!-- Description -->
                        <div class="v3-field">
                            <label for="scheduled-goal-description">{{ t('scheduledGoals.form.descriptionLabel', 'Description (optional)') }}</label>
                            <textarea
                                id="scheduled-goal-description"
                                v-model="form.description"
                                rows="3"
                                class="v3-input"
                                :placeholder="t('scheduledGoals.form.descriptionPlaceholder', 'Add more details...')"
                            />
                        </div>

                        <!-- Lemo Amount -->
                        <div class="v3-field">
                            <label for="scheduled-goal-lemo">{{ t('scheduledGoals.form.lemoLabel', 'Lemo Reward *') }}</label>
                            <input
                                id="scheduled-goal-lemo"
                                v-model.number="form.target_lemo"
                                type="number"
                                required
                                min="1"
                                class="v3-input"
                            >
                        </div>

                        <!-- Kid Selection -->
                        <div class="v3-field">
                            <label for="scheduled-goal-child">{{ t('scheduledGoals.form.assignTo', 'Assign to') }}</label>
                            <select id="scheduled-goal-child" v-model="form.child_id" class="v3-input">
                                <option :value="null">{{ t('scheduledGoals.allKids', 'All kids') }}</option>
                                <option v-for="kid in kids" :key="kid.id" :value="kid.id">
                                    {{ kid.name }}
                                </option>
                            </select>
                        </div>

                        <!-- Frequency -->
                        <div class="v3-field" role="group" aria-labelledby="scheduled-goal-frequency-label">
                            <span id="scheduled-goal-frequency-label" class="v3-field-label">{{ t('scheduledGoals.form.frequency', 'Frequency *') }}</span>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="opt in frequencyOptions"
                                    :key="opt.value"
                                    type="button"
                                    class="v3-choice"
                                    :class="{ 'v3-choice-on': form.frequency === opt.value }"
                                    :aria-pressed="form.frequency === opt.value ? 'true' : 'false'"
                                    @click="form.frequency = opt.value"
                                >
                                    {{ opt.label }}
                                </button>
                            </div>
                        </div>

                        <!-- Day of Week (for weekly) -->
                        <div v-if="form.frequency === 'weekly'" class="v3-field" role="group" aria-labelledby="scheduled-goal-weekday-label">
                            <span id="scheduled-goal-weekday-label" class="v3-field-label">{{ t('scheduledGoals.form.dayOfWeek', 'Day of Week *') }}</span>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="opt in dayOfWeekOptions"
                                    :key="opt.value"
                                    type="button"
                                    class="v3-choice"
                                    :class="{ 'v3-choice-on': form.day_of_week === opt.value }"
                                    :aria-pressed="form.day_of_week === opt.value ? 'true' : 'false'"
                                    @click="form.day_of_week = opt.value"
                                >
                                    {{ opt.label }}
                                </button>
                            </div>
                        </div>

                        <!-- Day of Month (for monthly) -->
                        <div v-if="form.frequency === 'monthly'" class="v3-field">
                            <label for="scheduled-goal-day-of-month">{{ t('scheduledGoals.form.dayOfMonth', 'Day of Month *') }}</label>
                            <input
                                id="scheduled-goal-day-of-month"
                                v-model.number="form.day_of_month"
                                type="number"
                                required
                                min="1"
                                max="31"
                                class="v3-input"
                            >
                            <span class="v3-field-hint">
                                {{ t('scheduledGoals.form.dayOfMonthHint', 'For months with fewer days, the last day of the month will be used') }}
                            </span>
                        </div>

                        <!-- Active Status (only when editing) -->
                        <label v-if="editingGoal" class="v3-choice check-choice">
                            <input id="is_active" v-model="form.is_active" type="checkbox" class="sr-only">
                            <PastelCheckbox :state="form.is_active ? 'on' : ''" />
                            <span>{{ t('scheduledGoals.form.activeLabel', 'Active (goals will be created automatically)') }}</span>
                        </label>
                    </form>

                    <!-- Actions -->
                    <div class="v3-dialog-foot">
                        <button type="button" class="v3-btn v3-btn-line" :disabled="isSubmitting" @click="showModal = false">
                            {{ t('actions.cancel') }}
                        </button>
                        <button
                            type="submit"
                            form="scheduledGoalForm"
                            class="v3-btn v3-btn-ink"
                            :disabled="isSubmitting"
                            :aria-busy="isSubmitting ? 'true' : undefined"
                        >
                            {{ editingGoal ? t('actions.save') : t('actions.create') }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>

<style scoped>
/* On a phone the amount and the menu keep their place and the text wraps. */
.routine-row { align-items: flex-start; padding-right: 10px; }
.routine-row > .v3-amt { min-height: 44px; }

/* A checkbox as a choice: the real input is hidden, so the label shows the focus. */
.check-choice { display: flex; align-items: center; gap: 12px; }
.check-choice:focus-within { outline: 2px solid rgb(var(--v3-text)); outline-offset: 2px; }
</style>
