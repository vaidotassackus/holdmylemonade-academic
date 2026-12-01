<script setup>
import { ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import LottieAnimation from '@/Components/LottieAnimation.vue'
import { LOTTIE_ANIMATIONS } from '@/utils/lottieAnimations'

const props = defineProps({
    user: { type: Object, required: true },       // { name, role }
    balance: { type: [Number, String], default: 0 },
    showGoToApp: { type: Boolean, default: false } // Welcome: true, App viduje: false
})

const menuOpen = ref(false)

function toggleMenu(){ menuOpen.value = !menuOpen.value }
function closeMenu(){ menuOpen.value = false }

function doLogout () {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? ''
    window.HML_APPLY_LIGHT_THEME?.()
    router.post('/logout', {}, { headers: { 'X-CSRF-TOKEN': token } })
}
</script>

<template>
    <div class="relative flex items-center gap-4">
        <!-- Lemo badge (tik vaikams) -->
        <span
            v-if="props.user?.role === 'kid'"
            class="inline-flex items-center rounded-full border border-yellow-100 bg-yellow-50/80 px-2 py-0.5 text-sm text-gray-900 shadow-sm"
            style="box-shadow: inset 0 1px 0 rgba(255,255,255,.6);"
        >
            <LottieAnimation
                :src="LOTTIE_ANIMATIONS.coin"
                :width="28"
                :height="28"
                :loop="true"
                :speed="0.7"
            />
            <span class="font-extrabold ml-0.5">{{ props.balance }}</span>
        </span>

        <!-- Vardas -->
        <span class="hidden sm:inline-block font-medium text-gray-900">
      {{ props.user?.name }}
    </span>

        <!-- (tik Welcome): „Eiti į programą“ -->
        <Link
            v-if="props.showGoToApp"
            href="/app"
            class="hidden sm:inline-block rounded-xl bg-amber-600 px-4 py-2 text-white hover:bg-amber-700 transition"
        >
            Eiti į programą
        </Link>

        <!-- Settings (⚙️) -->
        <button
            type="button"
            class="inline-flex items-center justify-center rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50"
            @click.stop="toggleMenu"
            title="Settings"
            aria-haspopup="menu"
            :aria-expanded="menuOpen ? 'true' : 'false'"
        >
            ⚙️
        </button>

        <!-- Dropdown -->
        <div
            v-show="menuOpen"
            class="absolute right-0 top-10 z-50 w-44 overflow-hidden rounded-xl border bg-white shadow-lg"
            role="menu"
            @click="closeMenu"
        >
            <Link href="/settings" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" role="menuitem">
                Settings
            </Link>
            <button class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" role="menuitem" @click="doLogout">
                Logout
            </button>
        </div>
    </div>
</template>
