import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'

// Keep the same menu and page mounted while a window folds, rotates, or resizes.
export function useResponsiveNavigation({ modalMobile = false } = {}) {
    const headerBar = ref(null)
    const menuOpen = ref(false)
    const mobileOpen = ref(false)
    const mobileMenuStyle = ref({})
    let desktopQuery
    let observer
    let frame = 0
    let previousOverflow = null
    let mobileTrigger = null

    function closeMenu() {
        menuOpen.value = false
    }

    function closeMobile() {
        const wasOpen = mobileOpen.value
        mobileOpen.value = false
        if (previousOverflow !== null) {
            document.body.style.overflow = previousOverflow
            previousOverflow = null
        }
        if (modalMobile && wasOpen) {
            nextTick(() => {
                if (mobileTrigger?.isConnected && mobileTrigger.getClientRects().length) mobileTrigger.focus()
            })
        }
    }

    function updateBounds() {
        frame = 0
        if (!headerBar.value) return

        const viewport = window.visualViewport
        const viewportTop = viewport?.offsetTop ?? 0
        const viewportBottom = viewportTop + (viewport?.height ?? window.innerHeight)
        const headerBottom = headerBar.value.getBoundingClientRect().bottom

        mobileMenuStyle.value = {
            top: `${Math.max(viewportTop, Math.min(headerBottom, viewportBottom))}px`,
            bottom: `${Math.max(0, window.innerHeight - viewportBottom)}px`,
        }
        headerBar.value.closest('.hml-app-shell')?.style.setProperty('--hml-header-bottom', `${Math.max(headerBottom, 0)}px`)
    }

    function scheduleBounds() {
        if (!frame) frame = window.requestAnimationFrame(updateBounds)
    }

    function onBreakpointChange() {
        closeMenu()
        closeMobile()
        scheduleBounds()
    }

    function toggleMobile(event) {
        if (mobileOpen.value) {
            closeMobile()
            return
        }
        closeMenu()
        // Safari does not necessarily focus a button after a pointer click.
        mobileTrigger = event?.currentTarget ?? document.activeElement
        updateBounds()
        previousOverflow = document.body.style.overflow
        document.body.style.overflow = 'hidden'
        mobileOpen.value = true
        if (modalMobile) nextTick(() => {
            if (!mobileOpen.value) return
            const panel = document.getElementById('hml-mobile-menu')
            ;(panel?.querySelector('button, a[href]') ?? panel)?.focus()
        })
    }

    function toggleMenu() {
        menuOpen.value = !menuOpen.value
    }

    function onKey(event) {
        if (modalMobile && mobileOpen.value && event.key === 'Tab') {
            const panel = document.getElementById('hml-mobile-menu')
            const focusable = Array.from(panel?.querySelectorAll('a[href], button, input, select, textarea, [tabindex="0"]') ?? [])
                .filter(element => !element.disabled && element.getClientRects().length)
            const first = focusable[0]
            const last = focusable[focusable.length - 1]
            if (!first) {
                event.preventDefault()
                panel?.focus()
            } else if (!panel.contains(document.activeElement) || (event.shiftKey && document.activeElement === first)) {
                event.preventDefault()
                ;(event.shiftKey ? last : first).focus()
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault()
                first.focus()
            }
        }
        if (event.key === 'Escape') {
            closeMenu()
            closeMobile()
        }
    }

    function onDocClick(event) {
        const userMenu = document.getElementById('hml-user-menu')
        const mobileMenu = document.getElementById('hml-mobile-menu')
        if (menuOpen.value && userMenu && !userMenu.contains(event.target)) closeMenu()
        if (mobileOpen.value && mobileMenu && !mobileMenu.contains(event.target)) closeMobile()
    }

    onMounted(() => {
        // Match the xl navigation breakpoint in both layouts.
        desktopQuery = window.matchMedia('(min-width: 1280px)')
        desktopQuery.addEventListener('change', onBreakpointChange)
        observer = new ResizeObserver(scheduleBounds)
        if (headerBar.value) observer.observe(headerBar.value)
        window.addEventListener('resize', scheduleBounds)
        window.addEventListener('scroll', scheduleBounds, { passive: true })
        window.addEventListener('hml:viewport-change', scheduleBounds)
        window.visualViewport?.addEventListener('resize', scheduleBounds)
        window.visualViewport?.addEventListener('scroll', scheduleBounds)
        document.addEventListener('keydown', onKey)
        document.addEventListener('click', onDocClick)
        updateBounds()
    })

    onBeforeUnmount(() => {
        observer?.disconnect()
        desktopQuery?.removeEventListener('change', onBreakpointChange)
        window.removeEventListener('resize', scheduleBounds)
        window.removeEventListener('scroll', scheduleBounds)
        window.removeEventListener('hml:viewport-change', scheduleBounds)
        window.visualViewport?.removeEventListener('resize', scheduleBounds)
        window.visualViewport?.removeEventListener('scroll', scheduleBounds)
        document.removeEventListener('keydown', onKey)
        document.removeEventListener('click', onDocClick)
        window.cancelAnimationFrame(frame)
        closeMobile()
    })

    return { headerBar, menuOpen, mobileOpen, mobileMenuStyle, toggleMenu, closeMenu, toggleMobile, closeMobile }
}
