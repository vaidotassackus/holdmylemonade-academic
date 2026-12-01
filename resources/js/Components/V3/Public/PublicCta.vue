<script setup>
import { useI18n } from 'vue-i18n'
import LedDisplay from '@/Components/V3/LedDisplay.vue'

const { t } = useI18n()
</script>

<template>
    <!-- The page's final call to action: the one lemon block, a title and
         a line next to the page's own button (the slot). -->
    <section class="v3-block v3-pastel v3-lemon pub-cta" aria-labelledby="pub-cta-title">
        <LedDisplay show="lemo" :size="64" class="pub-cta-led" />
        <div class="pub-cta-text">
            <h2 id="pub-cta-title" class="v3-h2 m-0">{{ t('v3.public.ctaTitle') }}</h2>
            <p class="m-0 mt-1 text-[15px] leading-snug">{{ t('growthEntry.homeCtaHint') }}</p>
        </div>
        <slot />
    </section>
</template>

<style scoped>
.pub-cta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 16px 20px;
    padding: 28px;
}

.pub-cta-text { flex: 1 1 16rem; min-width: 0; }

@media (max-width: 599px) {
    .pub-cta { padding: 22px; }
    .pub-cta-led { display: none; }
    .pub-cta > :deep(.v3-btn) { flex: 1 1 100%; }
}
</style>
