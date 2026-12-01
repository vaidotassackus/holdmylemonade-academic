<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue'
const show = ref(false)
const msg = ref('')

function onToast(e){ msg.value = e.detail || 'OK'; show.value = true; setTimeout(()=> show.value=false, 2200) }
onMounted(()=> window.addEventListener('toast', onToast))
onBeforeUnmount(()=> window.removeEventListener('toast', onToast))
</script>

<template>
    <div v-if="show" class="fixed bottom-[max(1.5rem,var(--hml-safe-area-bottom))] left-[max(1rem,var(--hml-safe-area-left))] right-[max(1rem,var(--hml-safe-area-right))] z-50 flex justify-center">
        <div class="max-w-lg break-words px-4 py-2 rounded-xl bg-indigo-600 text-white shadow-lg">
            {{ msg }}
        </div>
    </div>
</template>
