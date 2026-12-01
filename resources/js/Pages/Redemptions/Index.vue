<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import axios from 'axios'
import { router, usePage } from '@inertiajs/vue3'
import { useBalanceRefresh } from '@/composables/useBalanceRefresh'
import LemoIcon from '@/Components/LemoIcon.vue'

const page = usePage()

const props = defineProps({
    pending: { type: Array, default: () => [] },
})

const approving = new Set()

async function approve(id) {
    try {
        approving.add(id)
        await axios.post(`/api/v1/redemptions/${id}/approve`)
        // atnaujinam balansą ir sąrašą
        await router.reload({ only: ['balance'] })
        await router.visit('/redemptions', { preserveScroll: true })
    } finally {
        approving.delete(id)
    }
}
</script>

<template>
    <AppLayout>
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-xl font-semibold">Laukiančios išpirkos</h1>
            <span class="text-sm text-gray-600">Iš viso: {{ pending.length }}</span>
        </div>

        <!-- Flash sėkmės pranešimas (jei grįžta iš backendo) -->
        <div
            v-if="page.props.flash?.success"
            class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-2 text-green-700"
        >
            {{ page.props.flash.success }}
        </div>

        <!-- Tuščia būsena -->
        <div v-if="!pending.length" class="rounded-xl border bg-white p-6 text-gray-600">
            Kol kas nėra laukiančių prašymų. Paprašyk vaiką „Išsipirkti“ atlygį Rewards puslapyje.
        </div>

        <!-- Sąrašas -->
        <ul v-else class="space-y-3">
            <li
                v-for="r in pending"
                :key="r.id"
                class="rounded-xl border bg-white p-4 flex items-center justify-between"
            >
                <div>
                    <div class="font-medium">
                        {{ r.reward?.title ?? ('Atlygis #' + r.reward_id) }}
                    </div>
                    <div class="text-sm text-gray-500">
                        {{ r.child?.name ?? ('Vaikas #' + r.user_id) }}
                        · statusas: {{ r.status }}
                        <span v-if="r.reward?.price"> · {{ r.reward.price }} <LemoIcon /></span>
                    </div>
                </div>

                <button
                    class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-sm hover:bg-emerald-500 disabled:opacity-50"
                    :disabled="approving.has(r.id)"
                    @click="approve(r.id)"
                >
                    {{ approving.has(r.id) ? 'Tvirtinama…' : 'Patvirtinti' }}
                </button>
            </li>
        </ul>
    </AppLayout>
</template>
