<template>
    <div class="p-4 bg-white rounded-2xl shadow dark:bg-slate-900">
        <h3 class="font-semibold dark:text-slate-100">{{ award.title }}</h3>
        <p class="text-gray-500 text-sm dark:text-slate-400">{{ award.description }}</p>
        <div class="mt-2">
            <LemoBadge :value="award.price_lemo" size="sm" :show-label="true" />
        </div>
    </div>
</template>

<script setup>
import LemoBadge from '@/Components/LemoBadge.vue'
const props = defineProps({
    award: { type: Object, required: true }
})
</script>
