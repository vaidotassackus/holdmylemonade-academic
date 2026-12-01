export const ARTICLE_ROUTINE_DRAFT_KEY = 'hml_article_routine_draft_v1'
const ARTICLE_ROUTINE_DRAFT_TTL_MS = 24 * 60 * 60 * 1000
const ALLOWED_SOURCES = ['article_routine', 'smart_goal_generator']

function cleanText(value, maxLength = 160) {
    return typeof value === 'string' ? value.trim().slice(0, maxLength) : ''
}

function normalizeGoal(goal) {
    const title = cleanText(goal?.title)
    if (!title) return null

    return {
        title,
        description: cleanText(goal?.description, 500),
        target_lemo: Math.max(1, Math.min(1000, Number(goal?.target_lemo) || 5)),
    }
}

function normalizeDraft(draft) {
    const goals = (Array.isArray(draft?.goals) ? draft.goals : [])
        .map(normalizeGoal)
        .filter(Boolean)
        .slice(0, 5)
    const rewardTitle = cleanText(draft?.reward?.title)

    if (!goals.length || !rewardTitle) return null

    const createdAt = Number(draft?.created_at) || Date.now()
    if (createdAt > Date.now() + 5 * 60 * 1000 || Date.now() - createdAt > ARTICLE_ROUTINE_DRAFT_TTL_MS) {
        return null
    }

    return {
        version: 1,
        created_at: createdAt,
        source: ALLOWED_SOURCES.includes(draft?.source) ? draft.source : 'article_routine',
        origin: cleanText(draft?.origin, 120),
        category: cleanText(draft?.category, 40) || 'default',
        locale: ['en', 'lt', 'de'].includes(draft?.locale) ? draft.locale : 'en',
        goals,
        reward: {
            title: rewardTitle,
            description: cleanText(draft?.reward?.description, 500),
            price_lemo: Math.max(1, Math.min(1000, Number(draft?.reward?.price_lemo) || 10)),
        },
    }
}

export function readArticleRoutineDraft() {
    if (typeof window === 'undefined') return null

    let raw = null
    try {
        raw = window.localStorage?.getItem(ARTICLE_ROUTINE_DRAFT_KEY) || null
    } catch {}

    if (!raw) {
        try {
            raw = window.sessionStorage?.getItem(ARTICLE_ROUTINE_DRAFT_KEY) || null
        } catch {}
    }

    try {
        const draft = raw ? normalizeDraft(JSON.parse(raw)) : null
        if (!draft) {
            clearArticleRoutineDraft()
            return null
        }

        let migrated = false
        try {
            window.localStorage?.setItem(ARTICLE_ROUTINE_DRAFT_KEY, JSON.stringify(draft))
            migrated = true
        } catch {}

        if (migrated) {
            try {
                window.sessionStorage?.removeItem(ARTICLE_ROUTINE_DRAFT_KEY)
            } catch {}
        }

        return draft
    } catch {
        clearArticleRoutineDraft()
        return null
    }
}

export function writeArticleRoutineDraft(draft) {
    if (typeof window === 'undefined') return null

    const normalized = normalizeDraft(draft)
    if (!normalized) return null

    try {
        window.localStorage?.setItem(ARTICLE_ROUTINE_DRAFT_KEY, JSON.stringify(normalized))
        return normalized
    } catch {}

    try {
        window.sessionStorage?.setItem(ARTICLE_ROUTINE_DRAFT_KEY, JSON.stringify(normalized))
        return normalized
    } catch {
        return null
    }
}

export function clearArticleRoutineDraft() {
    if (typeof window === 'undefined') return

    try {
        window.localStorage?.removeItem(ARTICLE_ROUTINE_DRAFT_KEY)
    } catch {}

    try {
        window.sessionStorage?.removeItem(ARTICLE_ROUTINE_DRAFT_KEY)
    } catch {}
}
