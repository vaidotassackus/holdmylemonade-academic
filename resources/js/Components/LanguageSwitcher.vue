<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { setLocale } from '@/i18n'
import { router } from '@inertiajs/vue3'
import { useLocalizedRoutes } from '@/composables/useLocalizedRoutes'

defineProps({
    align: { type: String, default: 'right' } // 'left' or 'right'
})

const { locale } = useI18n()
const { getAlternateUrl, isLocalizedPage } = useLocalizedRoutes()

const isOpen = ref(false)
const dropdownRef = ref(null)

const languages = [
    { code: 'en', label: 'English', flag: 'EN' },
    { code: 'de', label: 'Deutsch', flag: 'DE' },
    { code: 'lt', label: 'Lietuvių', flag: 'LT' },
]

function toggleDropdown() {
    isOpen.value = !isOpen.value
}

function closeDropdown() {
    isOpen.value = false
}

async function setLang(lang) {
    if (locale.value === lang) {
        closeDropdown()
        return
    }

    // For localized pages, navigate to the alternate URL
    if (isLocalizedPage()) {
        const targetUrl = getAlternateUrl(lang)
        router.visit(targetUrl)
    } else {
        // For non-localized pages, use the session-based switch
        await setLocale(lang)
        router.get(`/locale/${lang}`)
    }

    closeDropdown()
}

function handleClickOutside(event) {
    if (dropdownRef.value && !dropdownRef.value.contains(event.target)) {
        closeDropdown()
    }
}

function handleKeydown(event) {
    if (event.key === 'Escape') {
        closeDropdown()
    }
}

onMounted(() => {
    document.addEventListener('click', handleClickOutside)
    document.addEventListener('keydown', handleKeydown)
})

onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside)
    document.removeEventListener('keydown', handleKeydown)
})

function getCurrentFlag() {
    return languages.find(l => l.code === locale.value)?.flag || 'EN'
}
</script>

<template>
    <div ref="dropdownRef" class="relative inline-block text-left">
        <!-- Trigger Button -->
        <button
            type="button"
            class="inline-flex min-h-10 items-center justify-center gap-2 rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-semibold text-gray-700 shadow-sm transition-colors hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-gray-300/70 focus:ring-offset-1 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
            @click="toggleDropdown"
            :aria-expanded="isOpen"
            aria-haspopup="true"
        >
            <svg class="h-3.5 w-3.5 text-gray-500 dark:text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M4 6h16M8 6l4 12m4-12l-4 12m-6 0h12" />
            </svg>
            <span class="tracking-wide">{{ getCurrentFlag() }}</span>
        </button>

        <!-- Dropdown Menu -->
        <Transition
            enter-active-class="transition ease-out duration-100"
            enter-from-class="transform opacity-0 scale-95"
            enter-to-class="transform opacity-100 scale-100"
            leave-active-class="transition ease-in duration-75"
            leave-from-class="transform opacity-100 scale-100"
            leave-to-class="transform opacity-0 scale-95"
        >
            <div
                v-if="isOpen"
                class="absolute z-50 mt-2 w-36 overflow-hidden rounded-xl bg-white shadow-lg ring-1 ring-black/5 focus:outline-none dark:bg-slate-900 dark:ring-white/10"
                :class="align === 'left' ? 'left-0 origin-top-left' : 'right-0 origin-top-right'"
                role="menu"
                aria-orientation="vertical"
            >
                <div class="py-1">
                    <button
                        v-for="lang in languages"
                        :key="lang.code"
                        class="flex min-h-11 w-full items-center px-4 py-2 text-left text-sm transition-colors"
                        :class="locale === lang.code
                            ? 'bg-gray-100 text-gray-900 font-medium dark:bg-slate-800 dark:text-white'
                            : 'text-gray-700 hover:bg-gray-50 dark:text-slate-200 dark:hover:bg-slate-800'"
                        role="menuitem"
                        @click="setLang(lang.code)"
                    >
                        <span>{{ lang.label }}</span>
                    </button>
                </div>
            </div>
        </Transition>
    </div>
</template>
