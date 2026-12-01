import { computed, inject, provide } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { kidPastel, kidPastelMap } from '@/utils/pixelArt'

// In the v3 look every kid has a pastel of their own, given by their place in
// the family (see utils/pixelArt.js). The page that knows the family provides
// the lookup; any part below it asks for a person's colour. Anyone who is not
// one of the family's kids (a grown-up) is lemon.
const KEY = Symbol('v3-kid-tones')

export function provideKidTones(kids) {
    const byId = computed(() => kidPastelMap(kids.value))
    const byName = computed(() => {
        const names = new Map()
        for (const kid of Array.isArray(kids.value) ? kids.value : []) {
            const name = String(kid?.name ?? '').trim().toLocaleLowerCase()
            const tone = byId.value.get(Number(kid?.id || 0))
            if (name && tone && !names.has(name)) names.set(name, tone)
        }
        return names
    })

    // `person` may carry an id, a name, or both. Some payloads only name the kid.
    function toneOf(person) {
        const id = Number(person?.id || 0)
        if (id > 0 && byId.value.has(id)) return byId.value.get(id)

        const name = String(person?.name ?? '').trim().toLocaleLowerCase()
        return (name && byName.value.get(name)) || 'lemon'
    }

    provide(KEY, toneOf)
    return toneOf
}

export function useKidTone() {
    return inject(KEY, () => 'lemon')
}

// The lookup for a page from the shared props alone: the parents get the
// family's kids there, a kid gets their own place in the family.
export function providePageKidTones() {
    const page = usePage()
    const kids = computed(() => {
        const list = Array.isArray(page.props?.kids) ? page.props.kids : []
        if (list.length) return list

        const user = page.props?.auth?.user
        return user?.role === 'kid' ? [{ id: user.id, name: user.name }] : []
    })
    const toneOf = provideKidTones(kids)
    const place = computed(() => page.props?.auth?.user?.family_place)

    return (person) => {
        const user = page.props?.auth?.user
        if (user?.role === 'kid' && place.value != null) {
            const isSelf = Number(person?.id || 0) === Number(user.id)
                || (!person?.id && String(person?.name ?? '') === String(user.name ?? ''))
            if (isSelf) return kidPastel(place.value)
        }
        return toneOf(person)
    }
}
