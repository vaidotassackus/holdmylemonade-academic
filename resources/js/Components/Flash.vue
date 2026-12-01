<script setup>
import { usePage } from '@inertiajs/vue3';
const page = usePage();

defineProps({
    // 'v3': mint for what went well, peach for what did not.
    look: { type: String, default: '' },
});
</script>

<template>
    <div v-if="look === 'v3'" class="v3 flex flex-col gap-2">
        <div v-if="page.props.flash?.success" class="v3-pastel v3-mint mb-4 px-4 py-3 text-[15px] font-semibold" style="border-radius: 18px" role="status">
            {{ page.props.flash.success }}
        </div>
        <div v-if="page.props.flash?.error" class="v3-pastel v3-peach mb-4 px-4 py-3 text-[15px] font-semibold" style="border-radius: 18px" role="alert">
            {{ page.props.flash.error }}
        </div>
    </div>

    <div v-else class="space-y-2">
        <div v-if="page.props.flash?.success" class="rounded-lg bg-green-50 border border-green-200 px-3 py-2 text-green-800 text-sm">
            {{ page.props.flash.success }}
        </div>
        <div v-if="page.props.flash?.error" class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-red-800 text-sm">
            {{ page.props.flash.error }}
        </div>
    </div>
</template>
