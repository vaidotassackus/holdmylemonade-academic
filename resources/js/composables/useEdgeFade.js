import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'

// A row that scrolls sideways on a narrow screen (the top menu, a segmented
// filter, the reward board). The edge with more content behind it fades out
// (the `v3-fade-start` / `v3-fade-end` classes in v3.css), so a cut item
// reads as "there is more", and the chosen item can be scrolled into view.
// Twin of `edgeScrollRow` in the iOS app and `EdgeScrollRow` on Android.
export function useEdgeFade(elRef, { selected = null, watchSource = null } = {}) {
    const moreStart = ref(false)
    const moreEnd = ref(false)
    let observer = null

    function measure() {
        const el = elRef.value
        if (!el) return
        const max = el.scrollWidth - el.clientWidth
        moreStart.value = max > 1 && el.scrollLeft > 1
        moreEnd.value = max > 1 && el.scrollLeft < max - 1
    }

    // Puts the chosen item in the middle of the row. The first time it jumps,
    // after that it glides (unless the person asks for less motion).
    let revealed = false
    function reveal({ instant = false } = {}) {
        const el = elRef.value
        if (!el || !selected) return
        const item = el.querySelector(selected)
        if (item && el.scrollWidth > el.clientWidth) {
            const left = Math.max(0, item.offsetLeft - (el.clientWidth - item.offsetWidth) / 2)
            const calm = typeof window !== 'undefined'
                && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
            el.scrollTo({ left, behavior: revealed && !calm && !instant ? 'smooth' : 'auto' })
        }
        revealed = true
        measure()
    }

    function onScroll() {
        measure()
    }

    // The row may appear later (after data loads), so follow the element.
    let bound = null
    function bind(el) {
        if (bound === el) return
        bound?.removeEventListener('scroll', onScroll)
        observer?.disconnect()
        bound = el || null
        if (!bound) return
        bound.addEventListener('scroll', onScroll, { passive: true })
        if (typeof ResizeObserver !== 'undefined') {
            observer = observer || new ResizeObserver(measure)
            observer.observe(bound)
        }
        nextTick(() => reveal({ instant: true }))
    }

    onMounted(() => {
        bind(elRef.value)
        // The web font widens the items once it arrives: measure again then.
        if (typeof document !== 'undefined') document.fonts?.ready?.then(() => reveal({ instant: true }))
    })
    watch(elRef, (el) => bind(el), { flush: 'post' })

    onBeforeUnmount(() => {
        bound?.removeEventListener('scroll', onScroll)
        observer?.disconnect()
    })

    if (watchSource) {
        watch(watchSource, () => nextTick(reveal))
    }

    return { moreStart, moreEnd, measure, reveal }
}
