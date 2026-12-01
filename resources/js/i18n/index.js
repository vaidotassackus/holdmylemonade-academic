import { createI18n } from 'vue-i18n'

function lithuanianPluralRule(choice, choicesLength) {
    const count = Math.abs(Number(choice) || 0)

    if (choicesLength === 2) {
        return count === 1 ? 0 : 1
    }

    const lastDigit = count % 10
    const lastTwoDigits = count % 100

    if (lastDigit === 1 && lastTwoDigits !== 11) {
        return 0
    }

    if (lastDigit >= 2 && lastDigit <= 9 && (lastTwoDigits < 11 || lastTwoDigits > 19)) {
        return 1
    }

    return 2
}

// Sukuriam VIENĄ i18n instancą (globalInjection leidžia naudoti $t be importo)
const i18n = createI18n({
    legacy: false,
    locale: 'en',
    fallbackLocale: 'en',
    messages: {},
    pluralRules: {
        lt: lithuanianPluralRule,
    },
    globalInjection: true,
})

export default i18n

const loaders = {
    en: () => import('./en.json'),
    lt: () => import('./lt.json'),
    de: () => import('./de.json'),
}
const pending = new Map()

export function loadLocale(locale) {
    const language = Object.hasOwn(loaders, locale) ? locale : 'en'
    if (!pending.has(language)) {
        pending.set(language, loaders[language]().then(module => {
            i18n.global.setLocaleMessage(language, module.default)
        }).catch(error => {
            pending.delete(language)
            throw error
        }))
    }
    return pending.get(language)
}

let localeRequest = 0
export async function setLocale(locale) {
    const request = ++localeRequest
    const language = Object.hasOwn(loaders, locale) ? locale : 'en'
    await Promise.all([loadLocale('en'), loadLocale(language)])
    if (request === localeRequest) i18n.global.locale.value = language
}
