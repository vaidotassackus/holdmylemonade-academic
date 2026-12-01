// resources/js/utils/useSounds.js
// Celebration sounds using Web Audio API (no external files needed)

const SOUNDS_STORAGE_KEY = 'hml_sounds_enabled'

let audioContext = null
let audioUnlocked = false

function getAudioContext() {
    if (!audioContext && typeof window !== 'undefined' && window.AudioContext) {
        audioContext = new AudioContext()
    }
    return audioContext
}

function unlockAudio() {
    if (audioUnlocked) return
    const ctx = getAudioContext()
    if (!ctx) return
    if (ctx.state === 'suspended') {
        ctx.resume().catch(() => {})
    }
    audioUnlocked = true
}

export function isSoundsEnabled() {
    if (typeof window === 'undefined') return false
    try {
        const stored = window.localStorage.getItem(SOUNDS_STORAGE_KEY)
        // Default to true if not set
        return stored === null ? true : stored === 'true'
    } catch {
        return true
    }
}

export function setSoundsEnabled(enabled) {
    if (typeof window === 'undefined') return
    try {
        window.localStorage.setItem(SOUNDS_STORAGE_KEY, String(enabled))
    } catch {}
}

function setupAudioUnlock() {
    if (typeof window === 'undefined') return
    const handler = () => {
        unlockAudio()
        window.removeEventListener('pointerdown', handler)
        window.removeEventListener('keydown', handler)
        window.removeEventListener('touchstart', handler)
    }
    window.addEventListener('pointerdown', handler, { once: true, passive: true })
    window.addEventListener('keydown', handler, { once: true })
    window.addEventListener('touchstart', handler, { once: true, passive: true })
}

setupAudioUnlock()

// Simple synth sound for goal completion: cheerful "ding"
export function playGoalCompleteSound() {
    if (!isSoundsEnabled()) return

    const ctx = getAudioContext()
    if (!ctx) return

    // Resume context if suspended (required for autoplay policy)
    if (ctx.state === 'suspended') {
        ctx.resume()
    }

    const now = ctx.currentTime

    // Create a cheerful two-tone "ding ding"
    const frequencies = [880, 1108.73] // A5 and C#6 (happy major third)

    frequencies.forEach((freq, i) => {
        const oscillator = ctx.createOscillator()
        const gainNode = ctx.createGain()

        oscillator.connect(gainNode)
        gainNode.connect(ctx.destination)

        oscillator.type = 'sine'
        oscillator.frequency.setValueAtTime(freq, now)

        // Quick attack, medium decay
        gainNode.gain.setValueAtTime(0, now + i * 0.1)
        gainNode.gain.linearRampToValueAtTime(0.3, now + i * 0.1 + 0.02)
        gainNode.gain.exponentialRampToValueAtTime(0.01, now + i * 0.1 + 0.4)

        oscillator.start(now + i * 0.1)
        oscillator.stop(now + i * 0.1 + 0.5)
    })
}

// Status/alert sound: subtle single chime
export function playStatusAlertSound() {
    if (!isSoundsEnabled()) return

    const ctx = getAudioContext()
    if (!ctx) return

    const play = () => {
        const now = ctx.currentTime
        const oscillator = ctx.createOscillator()
        const gainNode = ctx.createGain()

        oscillator.connect(gainNode)
        gainNode.connect(ctx.destination)

        oscillator.type = 'sine'
        oscillator.frequency.setValueAtTime(660, now)

        gainNode.gain.setValueAtTime(0, now)
        gainNode.gain.linearRampToValueAtTime(0.06, now + 0.02)
        gainNode.gain.exponentialRampToValueAtTime(0.001, now + 0.18)

        oscillator.start(now)
        oscillator.stop(now + 0.2)
    }

    if (ctx.state === 'suspended') {
        ctx.resume().then(play).catch(() => {})
        return
    }

    play()
}

// Badge/milestone celebration: more elaborate sound
export function playBadgeEarnedSound() {
    if (!isSoundsEnabled()) return

    const ctx = getAudioContext()
    if (!ctx) return

    if (ctx.state === 'suspended') {
        ctx.resume()
    }

    const now = ctx.currentTime

    // Ascending arpeggio for achievement feel (C5, E5, G5, C6)
    const frequencies = [523.25, 659.25, 783.99, 1046.50]

    frequencies.forEach((freq, i) => {
        const oscillator = ctx.createOscillator()
        const gainNode = ctx.createGain()

        oscillator.connect(gainNode)
        gainNode.connect(ctx.destination)

        oscillator.type = 'sine'
        oscillator.frequency.setValueAtTime(freq, now)

        const startTime = now + i * 0.08
        gainNode.gain.setValueAtTime(0, startTime)
        gainNode.gain.linearRampToValueAtTime(0.25, startTime + 0.02)
        gainNode.gain.exponentialRampToValueAtTime(0.01, startTime + 0.5)

        oscillator.start(startTime)
        oscillator.stop(startTime + 0.6)
    })
}

// Coin/Lemo earned sound: quick satisfying "clink"
export function playLemoEarnedSound() {
    if (!isSoundsEnabled()) return

    const ctx = getAudioContext()
    if (!ctx) return

    if (ctx.state === 'suspended') {
        ctx.resume()
    }

    const now = ctx.currentTime

    // High-pitched metallic clink
    const oscillator = ctx.createOscillator()
    const gainNode = ctx.createGain()

    oscillator.connect(gainNode)
    gainNode.connect(ctx.destination)

    oscillator.type = 'triangle'
    oscillator.frequency.setValueAtTime(2500, now)
    oscillator.frequency.exponentialRampToValueAtTime(1800, now + 0.1)

    gainNode.gain.setValueAtTime(0, now)
    gainNode.gain.linearRampToValueAtTime(0.2, now + 0.01)
    gainNode.gain.exponentialRampToValueAtTime(0.01, now + 0.15)

    oscillator.start(now)
    oscillator.stop(now + 0.2)
}

// Award redeemed sound: rewarding "whoosh"
export function playAwardRedeemedSound() {
    if (!isSoundsEnabled()) return

    const ctx = getAudioContext()
    if (!ctx) return

    if (ctx.state === 'suspended') {
        ctx.resume()
    }

    const now = ctx.currentTime

    // Swoosh + chime combination
    const oscillator1 = ctx.createOscillator()
    const oscillator2 = ctx.createOscillator()
    const gainNode1 = ctx.createGain()
    const gainNode2 = ctx.createGain()

    oscillator1.connect(gainNode1)
    oscillator2.connect(gainNode2)
    gainNode1.connect(ctx.destination)
    gainNode2.connect(ctx.destination)

    // Swoosh (noise-like sweep)
    oscillator1.type = 'sawtooth'
    oscillator1.frequency.setValueAtTime(200, now)
    oscillator1.frequency.exponentialRampToValueAtTime(800, now + 0.15)

    gainNode1.gain.setValueAtTime(0, now)
    gainNode1.gain.linearRampToValueAtTime(0.1, now + 0.02)
    gainNode1.gain.exponentialRampToValueAtTime(0.01, now + 0.2)

    // Chime
    oscillator2.type = 'sine'
    oscillator2.frequency.setValueAtTime(1318.51, now + 0.1) // E6

    gainNode2.gain.setValueAtTime(0, now + 0.1)
    gainNode2.gain.linearRampToValueAtTime(0.25, now + 0.12)
    gainNode2.gain.exponentialRampToValueAtTime(0.01, now + 0.5)

    oscillator1.start(now)
    oscillator1.stop(now + 0.25)
    oscillator2.start(now + 0.1)
    oscillator2.stop(now + 0.6)
}

// Expose to window for global access
if (typeof window !== 'undefined') {
    window.HML_SOUNDS_ENABLED = isSoundsEnabled
    window.HML_SET_SOUNDS_ENABLED = setSoundsEnabled
}
