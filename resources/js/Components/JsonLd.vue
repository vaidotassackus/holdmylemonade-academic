<script setup>
import { onMounted, onUnmounted, watch } from 'vue'

const props = defineProps({
    schema: { type: [Object, Array], required: true },
})

let scriptEl = null

function update(data) {
    if (!scriptEl) {
        scriptEl = document.createElement('script')
        scriptEl.type = 'application/ld+json'
        scriptEl.nonce = document.querySelector('meta[name="csp-nonce"]')?.content || ''
        document.head.appendChild(scriptEl)
    }
    scriptEl.textContent = JSON.stringify(data)
}

onMounted(() => update(props.schema))
watch(() => props.schema, (v) => update(v), { deep: true })
onUnmounted(() => { if (scriptEl) scriptEl.remove() })
</script>

<template>
    <slot />
</template>
