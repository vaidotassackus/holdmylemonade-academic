<script setup>
import { Head } from '@inertiajs/vue3'
import { onMounted } from 'vue'
import Logo from '@/Components/Logo.vue'

defineProps({
    title: { type: String, default: 'Onboarding' },
})

onMounted(() => {
    window.HML_APPLY_LIGHT_THEME?.()
})
</script>

<!-- v3 look: the milk ground edge to edge, the logo above, no line under it. -->
<template>
    <div class="hml-app-shell v3 v3-ground [&_button]:min-h-11">
        <Head :title="title" />

        <header class="sticky sticky-safe-top v3-ground z-40">
            <div class="mx-auto flex max-w-4xl items-center justify-center px-4 py-3">
                <Logo :height="44" to="/" />
            </div>
        </header>

        <main class="mx-auto min-w-0 max-w-2xl px-4 pb-10 pt-4">
            <slot />
        </main>
    </div>
</template>
