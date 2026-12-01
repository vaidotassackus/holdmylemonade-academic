<script setup>
defineProps({
    currentStep: { type: Number, required: true },
    totalSteps: { type: Number, default: 5 },
})
</script>

<template>
    <div class="flex items-center justify-center gap-2 mb-8">
        <template v-for="step in totalSteps" :key="step">
            <div
                class="w-3 h-3 rounded-full transition-all duration-300"
                :class="{
                    'bg-amber-500 scale-110': step - 1 === currentStep,
                    'bg-amber-400': step - 1 < currentStep,
                    'bg-amber-200': step - 1 > currentStep,
                }"
            />
            <div
                v-if="step < totalSteps"
                class="w-8 h-0.5 transition-all duration-300"
                :class="{
                    'bg-amber-400': step - 1 < currentStep,
                    'bg-amber-200': step - 1 >= currentStep,
                }"
            />
        </template>
    </div>
</template>
