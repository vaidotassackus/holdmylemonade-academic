<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { computed, reactive, ref, onMounted } from 'vue'
import { usePage, router } from '@inertiajs/vue3'
import axios from 'axios'
import LemoBadge from '@/Components/LemoBadge.vue'

const page = usePage()
const balance = computed(() => page.props.balance ?? 0)

const props = defineProps({
    initial: { type: Object, default: () => ({ rewards: [] }) },
})

const state = reactive({
    rewards: props.initial.rewards ?? [],
    query: '',
    sort: 'cheapest', // cheapest|priciest|az|za
    loading: false,
    redeemingId: null,
    toast: null, // {type:'success'|'error', text:''}
    confirm: { open: false, id: null },
})

const filtered = computed(() => {
    let list = [...state.rewards]
    const q = state.query.trim().toLowerCase()
    if (q) {
        list = list.filter(r =>
            (r.title || '').toLowerCase().includes(q) ||
            (r.description || '').toLowerCase().includes(q)
        )
    }
    switch (state.sort) {
        case 'cheapest': list.sort((a,b)=>a.price-b.price); break
        case 'priciest': list.sort((a,b)=>b.price-a.price); break
        case 'az': list.sort((a,b)=>a.title.localeCompare(b.title)); break
        case 'za': list.sort((a,b)=>b.title.localeCompare(a.title)); break
    }
    return list
})

function canRedeem(reward) {
    return Number(balance.value) >= Number(reward.price)
}

async function refreshRewards() {
    state.loading = true
    try {
        const { data } = await axios.get('/api/v1/rewards')
        state.rewards = data?.data ?? data ?? []
    } catch (e) {
        // tyliai: API gali grąžinti plain array arba paginated
    } finally {
        state.loading = false
    }
}

function askRedeem(id) {
    state.confirm = { open: true, id }
}
function closeConfirm() {
    state.confirm = { open: false, id: null }
}

async function redeemConfirmed() {
    const id = state.confirm.id
    if (!id) return
    state.redeemingId = id
    try {
        await axios.post(`/api/v1/rewards/${id}/redeem`)
        state.toast = { type: 'success', text: 'Prašymas išpirkti nusiųstas tėvams.' }
        await router.reload({ only: ['balance'] }) // atnaujins citrinų balansą
        await refreshRewards() // jei reikia atnaujinti sąrašą (pvz. paslepiate ką tik išpirktą)
    } catch (e) {
        const msg = e?.response?.data?.message || 'Nepavyko išpirkti atlygio.'
        state.toast = { type: 'error', text: msg }
    } finally {
        state.redeemingId = null
        closeConfirm()
        // paslėpti toast po kelių sekundžių
        setTimeout(() => (state.toast = null), 3500)
    }
}

onMounted(() => {
    // jei norėsi realaus laiko, gali periodiškai kviesti refresh
})
</script>

<template>
    <AppLayout>
        <!-- Viršus: antraštė + balansas -->
        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between mb-6">
            <h1 class="text-xl font-semibold">Atlygiai vaikui</h1>
            <div class="inline-flex items-center gap-2 rounded-xl border bg-white px-3 py-2 text-sm">
                <span class="opacity-70">Balansas:</span>
                <LemoBadge :value="balance" size="sm" />
            </div>
        </div>

        <!-- Valdikliai -->
        <div class="mb-4 grid gap-3 md:grid-cols-3">
            <input
                v-model="state.query"
                type="text"
                placeholder="Paieška pagal pavadinimą ar aprašą…"
                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm"
            />
            <select v-model="state.sort" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                <option value="cheapest">Pigiausi viršuje</option>
                <option value="priciest">Brangiausi viršuje</option>
                <option value="az">A → Z</option>
                <option value="za">Z → A</option>
            </select>
            <button
                type="button"
                class="rounded-lg border px-3 py-2 text-sm bg-white"
                @click="refreshRewards"
                :disabled="state.loading"
            >
                {{ state.loading ? 'Atnaujinama…' : 'Atnaujinti sąrašą' }}
            </button>
        </div>

        <!-- Toast -->
        <div
            v-if="state.toast"
            :class="[
        'mb-4 rounded-lg border px-4 py-2 text-sm',
        state.toast.type==='success' ? 'bg-green-50 border-green-200 text-green-700' : 'bg-red-50 border-red-200 text-red-700'
      ]"
            role="alert"
        >
            {{ state.toast.text }}
        </div>

        <!-- Empty state -->
        <div v-if="!filtered.length && !state.loading" class="rounded-xl border bg-white p-8 text-center text-gray-600">
            Kol kas nėra atlygų. Paprašyk tėvų pridėti! 👨‍👩‍👧
        </div>

        <!-- Grid -->
        <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div
                v-for="r in filtered"
                :key="r.id"
                class="rounded-2xl border bg-white p-5 shadow-sm flex flex-col"
            >
                <div class="flex-1">
                    <h3 class="font-semibold mb-1">{{ r.title }}</h3>
                    <p v-if="r.description" class="text-sm text-gray-600 mb-3">{{ r.description }}</p>
                </div>
                <div class="mt-2 flex items-center justify-between">
          <span class="inline-flex items-center gap-1 rounded-full border px-2 py-1 text-xs">
            <LemoBadge :value="r.price" size="sm" />
          </span>
                    <button
                        class="px-3 py-1.5 rounded-lg text-sm text-white"
                        :class="[
              canRedeem(r) ? 'bg-indigo-600 hover:bg-indigo-700' : 'bg-gray-300 cursor-not-allowed'
            ]"
                        :disabled="!canRedeem(r) || state.redeemingId === r.id"
                        @click="askRedeem(r.id)"
                    >
                        <span v-if="state.redeemingId === r.id">Siunčiama…</span>
                        <span v-else> Išsipirkti </span>
                    </button>
                </div>
                <p v-if="!canRedeem(r)" class="mt-2 text-xs text-gray-500">Trūksta citrinų balansui.</p>
            </div>
        </div>

        <!-- Confirm modal -->
        <div
            v-if="state.confirm.open"
            class="fixed inset-0 z-50 grid place-items-center bg-black/40 px-4"
            @click.self="closeConfirm"
        >
            <div class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl">
                <h4 class="font-semibold mb-2">Patvirtinti išpirkimą?</h4>
                <p class="text-sm text-gray-600 mb-4">
                    Šį prašymą turės patvirtinti tėvai. Ar tikrai siųsti?
                </p>
                <div class="flex justify-end gap-2">
                    <button class="rounded-lg border px-3 py-1.5 text-sm" @click="closeConfirm">Atšaukti</button>
                    <button
                        class="rounded-lg bg-indigo-600 px-3 py-1.5 text-sm text-white"
                        @click="redeemConfirmed"
                    >
                        Taip, siųsti
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
