<script setup>
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

defineProps({
    award: { type: Object, required: true },
    // The home page lets visitors press Redeem; the card then waits for parents.
    waiting: { type: Boolean, default: false },
    // Not enough Lemo in the sample balance yet.
    disabled: { type: Boolean, default: false },
})
defineEmits(['redeem'])
</script>

<template>
    <!-- v3 look: a white card with the berry gift tile, like the kid's shop. -->
    <div class="v3-card flex min-w-0 items-center gap-3 p-3.5" style="border-radius: 24px">
        <span class="v3-icon-tile v3-pastel v3-berry"><PixelIcon name="gift" :size="24" /></span>

        <div class="flex min-w-0 flex-1 flex-col gap-1">
            <h3 class="m-0 line-clamp-2 text-[17px] font-bold leading-tight">
                {{ award.title }}
            </h3>
            <span class="v3-amt text-[14px]">{{ award.price_lemo }}<LemoIcon /></span>
            <p v-if="award.description" class="v3-muted m-0 line-clamp-2 text-[14px] leading-snug">
                {{ award.description }}
            </p>
        </div>

        <span v-if="waiting" class="v3-pill v3-pastel v3-sky shrink-0">
            <PixelIcon name="wait" :size="12" />
            {{ $t('home.phone.redeemWaiting') }}
        </span>
        <button
            v-else
            type="button"
            class="v3-btn v3-btn-ink v3-btn-sm shrink-0"
            :disabled="disabled"
            @click="$emit('redeem', award.id)"
        >
            {{ $t('awards.btn.redeem') }}
        </button>
    </div>
</template>
