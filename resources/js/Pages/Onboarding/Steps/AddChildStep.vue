<script setup>
import { ref, computed } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { trackEvent } from '@/utils/analytics'
import { useKidTone } from '@/composables/useKidTones'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'

const { t } = useI18n()

const props = defineProps({
    children: { type: Array, default: () => [] },
    journeySource: { type: String, default: 'direct' },
})

const emit = defineEmits(['next', 'skip', 'back'])
const kidTone = useKidTone()

const form = useForm({
    name: '',
    email: '',
    username: '',
})

const showForm = ref(props.children.length === 0)
const hasChildren = computed(() => props.children.length > 0)

function addChild() {
    form.post('/onboarding/child', {
        preserveScroll: true,
        onSuccess: () => {
            trackEvent('onboarding_child_created', {
                child_name_length: form.name.length,
                has_email: Boolean(form.email),
                has_username: Boolean(form.username),
                children_count: props.children.length + 1,
                journey_source: props.journeySource,
            })
            trackEvent('child_created', {
                source: 'onboarding',
                journey_source: props.journeySource,
                has_email: Boolean(form.email),
                has_username: Boolean(form.username),
            })
            form.reset()
            showForm.value = false
        },
    })
}

function proceedNext() {
    emit('next')
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-2 text-center">
            <h1 class="v3-h2">{{ t('onboarding.addChild.title') }}</h1>
            <p class="v3-muted m-0">{{ t('onboarding.addChild.subtitle') }}</p>
        </div>

        <!-- Existing children list -->
        <div v-if="children.length > 0" class="flex flex-col gap-2">
            <h3 class="v3-label m-0">{{ t('onboarding.addChild.existingChildren') }}</h3>
            <div class="v3-card overflow-hidden">
                <div v-for="child in children" :key="child.id" class="v3-li">
                    <V3Avatar :name="child.name" :tone="kidTone({ id: child.id, name: child.name })" :size="40" />
                    <div class="min-w-0 flex-1">
                        <div class="v3-label truncate">{{ child.name }}</div>
                        <div class="v3-small v3-muted truncate">
                            {{ child.username ? `@${child.username}` : child.email }}
                        </div>
                    </div>
                    <span class="v3-icon-tile v3-pastel v3-mint h-9 w-9"><PixelIcon name="check" :size="16" /></span>
                </div>
            </div>
        </div>

        <!-- Add child form -->
        <div v-if="showForm" class="flex flex-col gap-4">
            <h3 class="v3-h3">{{ t('onboarding.addChild.formTitle') }}</h3>

            <form @submit.prevent="addChild" class="flex flex-col gap-4">
                <div class="v3-field">
                    <label for="onboarding-child-name">{{ t('auth.childName') }} *</label>
                    <input
                        id="onboarding-child-name"
                        v-model="form.name"
                        type="text"
                        class="v3-input"
                        :placeholder="t('onboarding.addChild.namePlaceholder')"
                        required
                    />
                    <p v-if="form.errors.name" class="v3-field-error m-0">{{ form.errors.name }}</p>
                </div>

                <div class="v3-field">
                    <label for="onboarding-child-username">{{ t('auth.username') }} {{ t('family.optional') }}</label>
                    <input
                        id="onboarding-child-username"
                        v-model="form.username"
                        type="text"
                        class="v3-input"
                        :placeholder="t('family.usernameHint')"
                    />
                    <p v-if="form.errors.username" class="v3-field-error m-0">{{ form.errors.username }}</p>
                </div>

                <div class="v3-field">
                    <label for="onboarding-child-email">{{ t('auth.childEmail') }} {{ t('family.optional') }}</label>
                    <input
                        id="onboarding-child-email"
                        v-model="form.email"
                        type="email"
                        class="v3-input"
                        :placeholder="t('onboarding.addChild.emailPlaceholder')"
                    />
                    <p v-if="form.errors.email" class="v3-field-error m-0">{{ form.errors.email }}</p>
                </div>

                <p class="v3-field-hint m-0">
                    {{ t('family.hint.emailOrUsername') }}
                </p>

                <div class="flex gap-3">
                    <button
                        type="button"
                        class="v3-btn v3-btn-line flex-1 min-h-[56px]"
                        @click="showForm = false"
                        :disabled="!hasChildren"
                    >
                        {{ t('common.cancel') }}
                    </button>
                    <button
                        type="submit"
                        class="v3-btn v3-btn-ink flex-1 min-h-[56px]"
                        :disabled="form.processing"
                    >
                        {{ form.processing ? '...' : t('family.btn.createChild') }}
                    </button>
                </div>
            </form>
        </div>

        <!-- Add another child button -->
        <button
            v-if="!showForm && hasChildren"
            type="button"
            class="v3-btn v3-btn-line w-full min-h-[56px] border-dashed"
            @click="showForm = true"
        >
            <PixelIcon name="plus" :size="14" />
            {{ t('onboarding.addChild.addAnother') }}
        </button>

        <!-- Actions -->
        <div class="flex flex-col gap-2">
            <button
                v-if="hasChildren"
                type="button"
                class="v3-btn v3-btn-ink w-full min-h-[56px]"
                @click="proceedNext"
            >
                {{ t('onboarding.continue') }}
            </button>

            <div class="flex justify-between">
                <button type="button" class="v3-link" @click="emit('back')">
                    <PixelIcon name="back" :size="14" />
                    {{ t('onboarding.back') }}
                </button>
                <button type="button" class="v3-link" @click="emit('skip')">
                    {{ t('onboarding.skipForNow') }}
                </button>
            </div>
        </div>
    </div>
</template>
