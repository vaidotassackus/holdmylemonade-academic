const SUPPORTED_LOCALES = ['en', 'lt', 'de']
const SUPPORTED_TIMEFRAMES = ['today', 'week', 'month']

const localeConfig = {
    lt: {
        prefixes: [
            /^(?:aš\s+)?(?:noriu|norėčiau)\s+/i,
            /^(?:mano\s+)?vaikas\s+(?:nori|turėtų|turi)\s+/i,
            /^(?:reikia|norime)\s+/i,
        ],
        profiles: [
            {
                key: 'reading',
                keywords: ['skaity', 'knyg', 'skyri'],
                titles: {
                    today: 'Šiandien skaityti 15 min.',
                    week: 'Per 7 dienas perskaityti 3 knygos skyrius',
                    month: 'Per 30 dienų perskaityti pasirinktą knygą',
                },
                measure: {
                    today: '15 nepertraukiamų skaitymo minučių',
                    week: '3 perskaityti skyriai',
                    month: '1 perskaityta knyga',
                },
            },
            {
                key: 'homework',
                keywords: ['namų darb', 'mokyt', 'pamok', 'mokykl'],
                titles: {
                    today: 'Šiandien pradėti namų darbus sutartu laiku',
                    week: 'Per 7 dienas 4 kartus pradėti namų darbus sutartu laiku',
                    month: 'Per 30 dienų 16 kartų pradėti namų darbus sutartu laiku',
                },
                measure: {
                    today: '1 savarankiška pradžia sutartu laiku',
                    week: '4 savarankiškos pradžios',
                    month: '16 savarankiškų pradžių',
                },
            },
            {
                key: 'tidy',
                keywords: ['tvark', 'kambar', 'daikt', 'ind', 'lov'],
                titles: {
                    today: 'Šiandien 10 min. susitvarkyti savo daiktus',
                    week: 'Per 7 dienas 5 kartus susitvarkyti savo daiktus',
                    month: 'Per 30 dienų 20 kartų susitvarkyti savo daiktus',
                },
                measure: {
                    today: '10 tvarkymosi minučių',
                    week: '5 užbaigti tvarkymosi kartai',
                    month: '20 užbaigtų tvarkymosi kartų',
                },
            },
            {
                key: 'movement',
                keywords: ['sport', 'jud', 'bėg', 'vaikšč', 'lauke'],
                titles: {
                    today: 'Šiandien aktyviai judėti 20 min.',
                    week: 'Per 7 dienas 4 kartus aktyviai judėti po 20 min.',
                    month: 'Per 30 dienų 16 kartų aktyviai judėti po 20 min.',
                },
                measure: {
                    today: '20 aktyvaus judėjimo minučių',
                    week: '4 aktyvaus judėjimo kartai',
                    month: '16 aktyvaus judėjimo kartų',
                },
            },
            {
                key: 'screen_time',
                keywords: ['ekran', 'telefon', 'planšet', 'žaidim'],
                titles: {
                    today: 'Šiandien laikytis sutarto ekranų laiko',
                    week: 'Per 7 dienas 5 kartus laikytis sutarto ekranų laiko',
                    month: 'Per 30 dienų 20 kartų laikytis sutarto ekranų laiko',
                },
                measure: {
                    today: '1 diena pagal šeimos susitarimą',
                    week: '5 dienos pagal šeimos susitarimą',
                    month: '20 dienų pagal šeimos susitarimą',
                },
            },
        ],
        generalTitles: {
            today: wish => `Šiandien 15 min. skirti tikslui „${wish}“`,
            week: wish => `Per 7 dienas 3 kartus atlikti „${wish}“`,
            month: wish => `Per 30 dienų 12 kartų atlikti „${wish}“`,
        },
        generalMeasure: {
            today: '1 aiškiai užbaigtas 15 min. žingsnis',
            week: '3 pažymėti atlikimai',
            month: '12 pažymėtų atlikimų',
        },
        deadlines: {
            today: 'Užbaigti iki šios dienos pabaigos.',
            week: 'Užbaigti per artimiausias 7 dienas.',
            month: 'Užbaigti per artimiausias 30 dienų.',
        },
        achievable: 'Pradėti nuo mažo žingsnio, kurį galima atlikti be papildomo pasiruošimo.',
        relevant: wish => `Tikslas remiasi vaiko noru: „${wish}“.`,
        steps: [
            'Susitarti dėl konkretaus pradžios laiko.',
            'Atlikus pažymėti rezultatą tą pačią dieną.',
            'Trumpai aptarti, kas padėjo tikslą užbaigti.',
        ],
        reward: {
            title: 'Pasirinkti šeimos veiklą',
            description: 'Nedidelis apdovanojimas už pirmą aiškiai užbaigtą tikslą.',
        },
    },
    en: {
        prefixes: [
            /^(?:i\s+)?(?:want|would like)\s+(?:to\s+)?/i,
            /^(?:my\s+)?child\s+(?:wants|needs|should)\s+(?:to\s+)?/i,
            /^(?:we\s+)?need\s+(?:to\s+)?/i,
        ],
        profiles: [
            {
                key: 'reading',
                keywords: ['read', 'book', 'chapter'],
                titles: {
                    today: 'Read for 15 minutes today',
                    week: 'Read 3 book chapters in 7 days',
                    month: 'Finish one chosen book in 30 days',
                },
                measure: {
                    today: '15 uninterrupted minutes of reading',
                    week: '3 completed chapters',
                    month: '1 completed book',
                },
            },
            {
                key: 'homework',
                keywords: ['homework', 'study', 'school', 'lesson'],
                titles: {
                    today: 'Start homework at the agreed time today',
                    week: 'Start homework at the agreed time 4 times in 7 days',
                    month: 'Start homework at the agreed time 16 times in 30 days',
                },
                measure: {
                    today: '1 independent start at the agreed time',
                    week: '4 independent starts',
                    month: '16 independent starts',
                },
            },
            {
                key: 'tidy',
                keywords: ['tidy', 'clean', 'room', 'bed', 'dish'],
                titles: {
                    today: 'Tidy personal things for 10 minutes today',
                    week: 'Tidy personal things 5 times in 7 days',
                    month: 'Tidy personal things 20 times in 30 days',
                },
                measure: {
                    today: '10 focused minutes of tidying',
                    week: '5 completed tidy-ups',
                    month: '20 completed tidy-ups',
                },
            },
            {
                key: 'movement',
                keywords: ['sport', 'exercise', 'move', 'run', 'outside'],
                titles: {
                    today: 'Move actively for 20 minutes today',
                    week: 'Move actively for 20 minutes 4 times in 7 days',
                    month: 'Move actively for 20 minutes 16 times in 30 days',
                },
                measure: {
                    today: '20 minutes of active movement',
                    week: '4 active movement sessions',
                    month: '16 active movement sessions',
                },
            },
            {
                key: 'screen_time',
                keywords: ['screen', 'phone', 'tablet', 'gaming', 'video game'],
                titles: {
                    today: 'Follow the agreed screen-time limit today',
                    week: 'Follow the agreed screen-time limit 5 times in 7 days',
                    month: 'Follow the agreed screen-time limit 20 times in 30 days',
                },
                measure: {
                    today: '1 day within the family agreement',
                    week: '5 days within the family agreement',
                    month: '20 days within the family agreement',
                },
            },
        ],
        generalTitles: {
            today: wish => `Spend 15 minutes on "${wish}" today`,
            week: wish => `Complete "${wish}" 3 times in 7 days`,
            month: wish => `Complete "${wish}" 12 times in 30 days`,
        },
        generalMeasure: {
            today: '1 clearly completed 15-minute step',
            week: '3 recorded completions',
            month: '12 recorded completions',
        },
        deadlines: {
            today: 'Finish by the end of today.',
            week: 'Finish within the next 7 days.',
            month: 'Finish within the next 30 days.',
        },
        achievable: 'Start with a small step that needs no extra preparation.',
        relevant: wish => `The goal is based on the child's wish: "${wish}".`,
        steps: [
            'Agree on a specific start time.',
            'Record the result on the same day.',
            'Briefly discuss what made the goal easier to finish.',
        ],
        reward: {
            title: 'Choose the family activity',
            description: 'A small reward for completing the first clear goal.',
        },
    },
    de: {
        prefixes: [
            /^(?:ich\s+)?(?:will|möchte)\s+/i,
            /^(?:mein\s+)?kind\s+(?:will|möchte|soll)\s+/i,
            /^(?:wir\s+)?(?:wollen|müssen)\s+/i,
        ],
        profiles: [
            {
                key: 'reading',
                keywords: ['les', 'buch', 'kapitel'],
                titles: {
                    today: 'Heute 15 Minuten lesen',
                    week: 'In 7 Tagen 3 Buchkapitel lesen',
                    month: 'In 30 Tagen ein ausgewähltes Buch lesen',
                },
                measure: {
                    today: '15 ununterbrochene Leseminuten',
                    week: '3 gelesene Kapitel',
                    month: '1 gelesenes Buch',
                },
            },
            {
                key: 'homework',
                keywords: ['hausaufgab', 'lern', 'schule', 'unterricht'],
                titles: {
                    today: 'Heute zur vereinbarten Zeit mit den Hausaufgaben beginnen',
                    week: 'In 7 Tagen 4-mal zur vereinbarten Zeit mit den Hausaufgaben beginnen',
                    month: 'In 30 Tagen 16-mal zur vereinbarten Zeit mit den Hausaufgaben beginnen',
                },
                measure: {
                    today: '1 selbstständiger Start zur vereinbarten Zeit',
                    week: '4 selbstständige Starts',
                    month: '16 selbstständige Starts',
                },
            },
            {
                key: 'tidy',
                keywords: ['aufräum', 'zimmer', 'ordnung', 'bett', 'geschirr'],
                titles: {
                    today: 'Heute 10 Minuten die eigenen Sachen aufräumen',
                    week: 'In 7 Tagen 5-mal die eigenen Sachen aufräumen',
                    month: 'In 30 Tagen 20-mal die eigenen Sachen aufräumen',
                },
                measure: {
                    today: '10 konzentrierte Minuten Aufräumen',
                    week: '5 abgeschlossene Aufräumrunden',
                    month: '20 abgeschlossene Aufräumrunden',
                },
            },
            {
                key: 'movement',
                keywords: ['sport', 'beweg', 'lauf', 'draußen', 'training'],
                titles: {
                    today: 'Heute 20 Minuten aktiv bewegen',
                    week: 'In 7 Tagen 4-mal 20 Minuten aktiv bewegen',
                    month: 'In 30 Tagen 16-mal 20 Minuten aktiv bewegen',
                },
                measure: {
                    today: '20 Minuten aktive Bewegung',
                    week: '4 Bewegungseinheiten',
                    month: '16 Bewegungseinheiten',
                },
            },
            {
                key: 'screen_time',
                keywords: ['bildschirm', 'handy', 'tablet', 'spiel', 'zocken'],
                titles: {
                    today: 'Heute die vereinbarte Bildschirmzeit einhalten',
                    week: 'In 7 Tagen 5-mal die vereinbarte Bildschirmzeit einhalten',
                    month: 'In 30 Tagen 20-mal die vereinbarte Bildschirmzeit einhalten',
                },
                measure: {
                    today: '1 Tag innerhalb der Familienvereinbarung',
                    week: '5 Tage innerhalb der Familienvereinbarung',
                    month: '20 Tage innerhalb der Familienvereinbarung',
                },
            },
        ],
        generalTitles: {
            today: wish => `Heute 15 Minuten für „${wish}“ einplanen`,
            week: wish => `„${wish}“ in 7 Tagen 3-mal erledigen`,
            month: wish => `„${wish}“ in 30 Tagen 12-mal erledigen`,
        },
        generalMeasure: {
            today: '1 klar abgeschlossener 15-Minuten-Schritt',
            week: '3 markierte Erledigungen',
            month: '12 markierte Erledigungen',
        },
        deadlines: {
            today: 'Bis zum Ende des heutigen Tages abschließen.',
            week: 'Innerhalb der nächsten 7 Tage abschließen.',
            month: 'Innerhalb der nächsten 30 Tage abschließen.',
        },
        achievable: 'Mit einem kleinen Schritt beginnen, der keine zusätzliche Vorbereitung braucht.',
        relevant: wish => `Das Ziel basiert auf dem Wunsch des Kindes: „${wish}“.`,
        steps: [
            'Eine konkrete Startzeit vereinbaren.',
            'Das Ergebnis noch am selben Tag markieren.',
            'Kurz besprechen, was beim Abschließen geholfen hat.',
        ],
        reward: {
            title: 'Familienaktivität auswählen',
            description: 'Eine kleine Belohnung für das erste klar abgeschlossene Ziel.',
        },
    },
}

function cleanWish(value, locale) {
    const config = localeConfig[locale]
    let wish = String(value || '')
        .replace(/\s+/g, ' ')
        .trim()
        .replace(/[.!?]+$/g, '')

    for (const prefix of config.prefixes) {
        wish = wish.replace(prefix, '').trim()
    }

    if (!wish) return ''

    return wish.charAt(0).toLocaleLowerCase(locale) + wish.slice(1)
}

function detectProfile(wish, locale) {
    const normalized = wish.toLocaleLowerCase(locale)

    return localeConfig[locale].profiles.find(profile =>
        profile.keywords.some(keyword => normalized.includes(keyword))
    ) || null
}

function limitText(value, maxLength) {
    const normalized = String(value || '').trim()
    if (normalized.length <= maxLength) return normalized

    return `${normalized.slice(0, Math.max(0, maxLength - 1)).trimEnd()}…`
}

export function generateSmartGoal({ wish, timeframe = 'week', locale = 'en' } = {}) {
    const normalizedLocale = SUPPORTED_LOCALES.includes(locale) ? locale : 'en'
    const normalizedTimeframe = SUPPORTED_TIMEFRAMES.includes(timeframe) ? timeframe : 'week'
    const config = localeConfig[normalizedLocale]
    const normalizedWish = limitText(cleanWish(wish, normalizedLocale), 90)

    if (!normalizedWish) return null

    const profile = detectProfile(normalizedWish, normalizedLocale)
    const title = profile
        ? profile.titles[normalizedTimeframe]
        : config.generalTitles[normalizedTimeframe](normalizedWish)
    const measurable = profile
        ? profile.measure[normalizedTimeframe]
        : config.generalMeasure[normalizedTimeframe]
    const deadline = config.deadlines[normalizedTimeframe]
    const measurableSentence = /[.!?]$/.test(measurable) ? measurable : `${measurable}.`
    const description = [
        measurableSentence,
        deadline,
        ...config.steps,
    ].join(' ')
    const targetLemo = normalizedTimeframe === 'today' ? 5 : normalizedTimeframe === 'week' ? 10 : 15

    return {
        title: limitText(title, 160),
        description: limitText(description, 500),
        target_lemo: targetLemo,
        timeframe: normalizedTimeframe,
        profile: profile?.key || 'general',
        wish: normalizedWish,
        smart: {
            specific: limitText(title, 160),
            measurable,
            achievable: config.achievable,
            relevant: config.relevant(normalizedWish),
            time_bound: deadline,
        },
        steps: config.steps,
        reward: {
            ...config.reward,
            price_lemo: targetLemo,
        },
    }
}
