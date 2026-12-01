<script setup>
// Questions and answers as in Pages/FAQ.vue: a card a question, one open at
// a time. Closed answers stay in the page (v-show), so search engines and
// the FAQPage schema still match what is there.
import { ref, useId } from 'vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

defineProps({
    // { q, a }
    items: { type: Array, required: true },
})

const uid = useId()
const openIndex = ref(0)

function toggle(index) {
    openIndex.value = openIndex.value === index ? -1 : index
}
</script>

<template>
    <div class="flex flex-col gap-2.5">
        <div
            v-for="(item, index) in items"
            :key="index"
            class="v3-card overflow-hidden"
            style="border-radius: 24px"
        >
            <h3 class="m-0">
                <button
                    type="button"
                    class="pub-faq-q"
                    :aria-expanded="openIndex === index ? 'true' : 'false'"
                    :aria-controls="`${uid}-a${index}`"
                    @click="toggle(index)"
                >
                    <span class="pub-faq-n v3-num">{{ index + 1 }}</span>
                    <span class="min-w-0 flex-1 break-words text-[17px] font-bold leading-snug">{{ item.q }}</span>
                    <PixelIcon :name="openIndex === index ? 'close' : 'plus'" :size="12" class="mt-1.5" />
                </button>
            </h3>
            <div v-show="openIndex === index" :id="`${uid}-a${index}`" class="pub-faq-a">
                <p class="v3-muted m-0 max-w-[68ch] text-[17px] leading-[1.65]">{{ item.a }}</p>
            </div>
        </div>
    </div>
</template>

<style scoped>
.pub-faq-q {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    width: 100%;
    min-height: 56px;
    padding: 16px 18px;
    border: 0;
    background: transparent;
    font: inherit;
    color: inherit;
    text-align: left;
    cursor: pointer;
}

.pub-faq-n {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    margin-top: -2px;
    border-radius: 9px;
    background-color: #FFE58F;
    color: #151515;
    font-size: 13px;
    font-weight: 800;
}

.pub-faq-a {
    padding: 16px 18px 20px;
    border-top: 1px solid rgb(var(--v3-line));
}
</style>
