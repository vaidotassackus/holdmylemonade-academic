import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import catalogEn from '@/data/goalSuggestions.en.json'
import catalogLt from '@/data/goalSuggestions.lt.json'
import catalogDe from '@/data/goalSuggestions.de.json'

const catalogs = { en: catalogEn, lt: catalogLt, de: catalogDe }

/**
 * Normalize a string for accent-insensitive search.
 * Handles Lithuanian (ąčęėįšųūž) and German (äöüß) characters.
 */
function normalize(str) {
    return str
        .toLowerCase()
        .replace(/ą/g, 'a')
        .replace(/č/g, 'c')
        .replace(/ę/g, 'e')
        .replace(/ė/g, 'e')
        .replace(/į/g, 'i')
        .replace(/š/g, 's')
        .replace(/ų/g, 'u')
        .replace(/ū/g, 'u')
        .replace(/ž/g, 'z')
        .replace(/ä/g, 'a')
        .replace(/ö/g, 'o')
        .replace(/ü/g, 'u')
        .replace(/ß/g, 'ss')
}

export function useGoalSuggestionCatalog() {
    const { locale } = useI18n()

    const categories = computed(() => {
        const catalog = catalogs[locale.value] || catalogs.en
        return catalog.categories || []
    })

    const allSuggestions = computed(() =>
        categories.value.flatMap(cat =>
            cat.suggestions.map(s => ({ ...s, categoryId: cat.id, categoryLabel: cat.label, categoryEmoji: cat.emoji }))
        )
    )

    /**
     * Search suggestions with accent-normalized, multi-word AND matching.
     * @param {string} query - Search query
     * @param {string|null} categoryId - Optional category filter
     * @returns {{ categoryId, categoryLabel, categoryEmoji, suggestions }[]}
     */
    function searchSuggestions(query, categoryId = null) {
        const cats = categoryId
            ? categories.value.filter(c => c.id === categoryId)
            : categories.value

        if (!query || !query.trim()) {
            return cats.map(c => ({
                categoryId: c.id,
                categoryLabel: c.label,
                categoryEmoji: c.emoji,
                suggestions: c.suggestions,
            }))
        }

        const words = normalize(query.trim()).split(/\s+/).filter(Boolean)

        return cats
            .map(c => {
                const matched = c.suggestions.filter(s => {
                    const hay = normalize(`${s.title} ${s.description}`)
                    return words.every(w => hay.includes(w))
                })
                if (!matched.length) return null
                return {
                    categoryId: c.id,
                    categoryLabel: c.label,
                    categoryEmoji: c.emoji,
                    suggestions: matched,
                }
            })
            .filter(Boolean)
    }

    /**
     * Get N random suggestions (shuffled, non-repeating).
     * @param {number} count
     * @returns {Array}
     */
    function randomSuggestions(count = 5) {
        const pool = [...allSuggestions.value]
        for (let i = pool.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [pool[i], pool[j]] = [pool[j], pool[i]]
        }
        return pool.slice(0, count)
    }

    return { categories, allSuggestions, searchSuggestions, randomSuggestions }
}
