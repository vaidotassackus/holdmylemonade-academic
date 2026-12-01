<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import SeoHead from '@/Components/SeoHead.vue'
import PublicPage from '@/Components/V3/Public/PublicPage.vue'
import PublicHero from '@/Components/V3/Public/PublicHero.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import { useForm, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { computed } from 'vue'

const { t } = useI18n()
const page = usePage()
const seo = computed(() => page.props.seo || {})

const form = useForm({
    name: '',
    email: '',
    message: '',
    website: '',
})

function submit() {
    form.post('/contact', {
        onSuccess: () => {
            form.reset('message')
        },
    })
}
</script>

<template>
    <GuestLayout look="v3">
        <SeoHead
            :title="t('static.contact.metaTitle')"
            :description="t('static.contact.metaDescription', '')"
            :seo="seo"
        />

        <PublicPage compact>
            <PublicHero :title="t('static.contact.title')" :lead="t('static.contact.lead')" />

            <transition name="fade">
                <div
                    v-if="form.recentlySuccessful"
                    class="v3-block v3-pastel v3-mint flex items-start gap-3"
                    role="status"
                >
                    <span class="v3-icon-tile v3-card" style="border-radius: 14px">
                        <PixelIcon name="check" :size="24" />
                    </span>
                    <div class="min-w-0">
                        <p class="m-0 text-[17px] font-bold">
                            {{ t('static.contact.formSuccessTitle') }}
                        </p>
                        <p class="m-0 mt-1 text-[15px]">
                            {{ t('static.contact.formSuccess') }}
                        </p>
                    </div>
                </div>
            </transition>

            <section class="v3-card p-6">
                <form class="flex flex-col gap-5" @submit.prevent="submit">
                    <div class="hidden" aria-hidden="true">
                        <label for="contact-website">Website</label>
                        <input id="contact-website" v-model="form.website" name="website" type="text" tabindex="-1" autocomplete="off" />
                    </div>

                    <div class="v3-field">
                        <label for="contact-name">{{ t('static.contact.formName') }}</label>
                        <input
                            id="contact-name"
                            v-model="form.name"
                            type="text"
                            autocomplete="name"
                            class="v3-input"
                        />
                        <p v-if="form.errors.name" class="v3-field-error m-0">
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <div class="v3-field">
                        <label for="contact-email">{{ t('static.contact.formEmail') }}</label>
                        <input
                            id="contact-email"
                            v-model="form.email"
                            type="email"
                            autocomplete="email"
                            class="v3-input"
                        />
                        <p v-if="form.errors.email" class="v3-field-error m-0">
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <div class="v3-field">
                        <label for="contact-message">{{ t('static.contact.formMessage') }}</label>
                        <textarea
                            id="contact-message"
                            v-model="form.message"
                            rows="5"
                            class="v3-input resize-y"
                        ></textarea>
                        <p v-if="form.errors.message" class="v3-field-error m-0">
                            {{ form.errors.message }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="v3-field-hint m-0 max-w-xs">
                            {{ t('static.contact.formHint') }}
                        </p>

                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="v3-btn v3-btn-ink"
                        >
                            <span v-if="!form.processing">
                                {{ t('static.contact.formSubmit') }}
                            </span>
                            <span v-else>
                                {{ t('static.contact.formSubmitting') }}
                            </span>
                        </button>
                    </div>
                </form>
            </section>

            <section class="v3-muted text-[14px]">
                <p class="m-0">
                    {{ t('static.contact.footerInfo') }}
                    <span class="font-mono" style="color: rgb(var(--v3-text))">support@example.test</span>
                </p>
            </section>
        </PublicPage>
    </GuestLayout>
</template>

<style scoped>
.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.25s ease;
}
.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}
</style>
