<script setup>
import LottieAnimation from '@/Components/LottieAnimation.vue'
import { LOTTIE_ANIMATIONS } from '@/utils/lottieAnimations'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

const props = defineProps({
    // Animation key from LOTTIE_ANIMATIONS or custom URL
    animation: {
        type: String,
        default: 'emptyBox',
    },
    // Title text
    title: {
        type: String,
        default: '',
    },
    // Description text
    description: {
        type: String,
        default: '',
    },
    // Animation size
    size: {
        type: Number,
        default: 180,
    },
    // Show action button
    showAction: {
        type: Boolean,
        default: false,
    },
    // Action button text
    actionText: {
        type: String,
        default: '',
    },
    // 'v3': a flat v3 card with a pixel icon in place of the animation.
    look: {
        type: String,
        default: '',
    },
    // The pixel icon of the v3 look (see utils/pixelArt.js).
    icon: {
        type: String,
        default: 'star',
    },
    // The pastel behind the icon.
    tone: {
        type: String,
        default: 'lemon',
    },
})

const emit = defineEmits(['action'])

// Get animation URL: either from config or direct URL
const animationUrl = props.animation.startsWith('http')
    ? props.animation
    : LOTTIE_ANIMATIONS[props.animation] || LOTTIE_ANIMATIONS.emptyBox
</script>

<template>
    <div v-if="look === 'v3'" class="v3-card flex flex-col items-center gap-3 px-5 py-10 text-center">
        <span class="v3-pastel flex h-14 w-14 items-center justify-center" :class="`v3-${tone}`" style="border-radius: 18px">
            <PixelIcon :name="icon" :size="24" />
        </span>
        <h3 v-if="title" class="v3-h3 mt-1">{{ title }}</h3>
        <p v-if="description" class="v3-muted m-0 max-w-sm text-[15px]">{{ description }}</p>
        <slot />
        <button
            v-if="showAction && actionText"
            type="button"
            class="v3-btn v3-btn-ink mt-2"
            @click="emit('action')"
        >
            {{ actionText }}
        </button>
    </div>

    <div v-else class="hml-panel px-4 py-12 text-center">
        <div class="flex justify-center mb-4">
            <LottieAnimation
                :src="animationUrl"
                :width="size"
                :height="size"
                :loop="true"
                :speed="0.7"
            />
        </div>

        <h3
            v-if="title"
            class="text-lg font-medium text-gray-900 dark:text-slate-100 mb-1"
        >
            {{ title }}
        </h3>

        <p
            v-if="description"
            class="text-gray-500 dark:text-slate-400 text-sm max-w-sm mx-auto"
        >
            {{ description }}
        </p>

        <slot />

        <button
            v-if="showAction && actionText"
            type="button"
            class="hml-btn-primary mt-6"
            @click="emit('action')"
        >
            {{ actionText }}
        </button>
    </div>
</template>
