<script setup>
import { Link } from '@inertiajs/vue3'

defineProps({
    items: { type: Array, required: true },
    variant: { type: String, default: 'list' },
})
defineEmits(['navigate'])

const icons = {
    home: 'm3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1Z',
    goals: 'M9 5h11M9 12h11M9 19h11M3 5l1 1 2-2M3 12l1 1 2-2M3 19l1 1 2-2',
    history: 'M3 11a9 9 0 1 1 2.6 7M3 4v7h7m2-4v5l3 2',
    awards: 'M3 8h18v4H3zM5 12v9h14v-9M12 8v13M12 8H8a3 3 0 1 1 3-3Zm0 0h4a3 3 0 1 0-3-3Z',
    challenges: 'M8 3h8v6a4 4 0 0 1-8 0ZM8 5H4v3a4 4 0 0 0 4 4m8-7h4v3a4 4 0 0 1-4 4m-4 1v5m-4 3h8m-7-3h6v3',
    insights: 'M4 3v18h17M8 16v-5m5 5V7m5 9V4',
    family: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.87M9 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8m8 .13a4 4 0 0 1 0 7.75',
    faq: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18m-3 6a3 3 0 0 1 6 0c0 2-3 2-3 4m0 3h.01',
    settings: 'M4 7h16M4 17h16M9 4v6m6 4v6',
}
</script>

<template>
    <nav class="app-navigation" :class="`app-navigation--${variant}`">
        <Link
            v-for="item in items"
            :key="item.path"
            :href="item.href"
            :aria-current="item.active ? 'page' : undefined"
            class="app-navigation-link"
            @click="$emit('navigate')"
        >
            <svg v-if="variant !== 'horizontal'" aria-hidden="true" class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                <path :d="icons[item.icon]" />
            </svg>
            <span>{{ item.label }}</span>
        </Link>
    </nav>
</template>

<style scoped>
.app-navigation { display: grid; gap: 0.375rem; }
.app-navigation-link { display: flex; align-items: center; gap: 0.75rem; min-height: 44px; padding: 0.625rem 0.75rem; border-radius: 0.75rem; color: #475569; font-size: 0.875rem; font-weight: 500; }
.app-navigation-link:hover { background: #eef2ff; color: #4338ca; }
.app-navigation-link[aria-current="page"] { background: #eef2ff; color: #4338ca; font-weight: 700; }
.app-navigation-link:focus-visible { outline: 2px solid #6366f1; outline-offset: 2px; }
.app-navigation-link > span { min-width: 0; overflow-wrap: anywhere; }
.app-navigation--horizontal { display: flex; align-items: center; gap: 0.25rem; }
.app-navigation--horizontal .app-navigation-link { padding: 0.625rem 0.5rem; font-size: 1rem; white-space: nowrap; }
:global(html.dark .app-navigation-link) { color: #cbd5e1; }
:global(html.dark .app-navigation-link:hover),
:global(html.dark .app-navigation-link[aria-current="page"]) { background: #1e293b; color: #c7d2fe; }
@media (max-width: 1023px) {
    .app-navigation--rail .app-navigation-link { flex-direction: column; justify-content: center; gap: 0.375rem; padding: 0.625rem 0.125rem; text-align: center; font-size: 0.6875rem; line-height: 1.2; overflow-wrap: anywhere; }
}
</style>
