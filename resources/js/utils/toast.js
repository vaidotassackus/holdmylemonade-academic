/**
 * Display a toast notification
 * @param {string} msg - Message to display
 * @param {string} type - 'success' or 'error'
 */
export function toast(msg, type = 'success') {
    if (!msg) return

    const el = document.createElement('div')
    // A page in the v3 look (AppLayout look="v3") gets the flat pill.
    const isV3 = Boolean(document.querySelector('.hml-app-shell.v3-ground'))
    el.className = isV3
        ? `v3-toast${type === 'error' ? ' v3-toast-error' : ''}`
        : 'fixed bottom-6 left-1/2 -translate-x-1/2 z-[100] px-4 py-2 rounded-xl shadow-lg text-white ' +
            (type === 'error' ? 'bg-red-600' : 'bg-emerald-600')
    el.setAttribute('role', type === 'error' ? 'alert' : 'status')
    el.textContent = msg
    document.body.appendChild(el)
    setTimeout(() => el.remove(), 2200)
}
