const COPY = {
    en: {
        teeth: 'Brush teeth', dressed: 'Get dressed', bag: 'Pack the school bag together', checkBag: 'Check the school bag against the timetable',
        read10: 'Read for 10 minutes', read15: 'Read for 15 minutes', tidy5: 'Put personal things away for 5 minutes', tidy10: 'Tidy the room for 10 minutes',
        clothes: 'Lay out clothes for tomorrow', homework: 'Start homework at the agreed time', table: 'Set the table', clearTable: 'Clear my place after dinner', bed: 'Make the bed',
        reward: 'Choose a family game',
        presets: [
            { id: 'reading', label: 'Read for 15 minutes', wish: 'I want to read more' },
            { id: 'homework', label: 'Start homework on time', wish: 'I want to start homework on time' },
            { id: 'tidy', label: 'Tidy up for 10 minutes', wish: 'I want to tidy my room' },
        ],
    },
    lt: {
        teeth: 'Išsivalyti dantis', dressed: 'Apsirengti', bag: 'Kartu susidėti kuprinę', checkBag: 'Patikrinti kuprinę pagal tvarkaraštį',
        read10: 'Skaityti 10 minučių', read15: 'Skaityti 15 minučių', tidy5: '5 minutes dėlioti daiktus į vietas', tidy10: '10 minučių tvarkyti kambarį',
        clothes: 'Pasiruošti drabužius rytojui', homework: 'Pradėti namų darbus sutartu laiku', table: 'Padengti stalą', clearTable: 'Po vakarienės nusinešti savo indus', bed: 'Pasikloti lovą',
        reward: 'Pasirinkti šeimos žaidimą',
        presets: [
            { id: 'reading', label: 'Skaityti 15 minučių', wish: 'Noriu daugiau skaityti' },
            { id: 'homework', label: 'Laiku pradėti namų darbus', wish: 'Noriu laiku pradėti namų darbus' },
            { id: 'tidy', label: 'Tvarkytis 10 minučių', wish: 'Noriu susitvarkyti kambarį' },
        ],
    },
    de: {
        teeth: 'Zähne putzen', dressed: 'Anziehen', bag: 'Gemeinsam die Schultasche packen', checkBag: 'Die Schultasche mit dem Stundenplan abgleichen',
        read10: '10 Minuten lesen', read15: '15 Minuten lesen', tidy5: '5 Minuten lang eigene Sachen wegräumen', tidy10: '10 Minuten das Zimmer aufräumen',
        clothes: 'Kleidung für morgen bereitlegen', homework: 'Hausaufgaben zur vereinbarten Zeit beginnen', table: 'Den Tisch decken', clearTable: 'Nach dem Abendessen den eigenen Platz abräumen', bed: 'Das Bett machen',
        reward: 'Ein Familienspiel auswählen',
        presets: [
            { id: 'reading', label: '15 Minuten lesen', wish: 'Ich möchte mehr lesen' },
            { id: 'homework', label: 'Hausaufgaben pünktlich beginnen', wish: 'Ich möchte Hausaufgaben pünktlich beginnen' },
            { id: 'tidy', label: '10 Minuten aufräumen', wish: 'Ich möchte mein Zimmer aufräumen' },
        ],
    },
}

export function smartGoalPresets(locale = 'en') {
    return (COPY[locale] || COPY.en).presets.map(preset => ({ ...preset, timeframe: 'today' }))
}

export function familyStarterRoutine({ locale = 'en', category = 'routines', ageGroup = '7-9', timeOfDay = 'morning' } = {}) {
    const copy = COPY[locale] || COPY.en
    const older = ageGroup === '10-12'
    const evening = timeOfDay === 'evening'
    const bag = older ? 'checkBag' : 'bag'
    const reading = older ? 'read15' : 'read10'
    const chores = ['chores', 'rewards', 'finances'].includes(category)
    const school = ['school', 'motivation', 'independence'].includes(category)
    const steps = chores
        ? (evening ? [older ? 'tidy10' : 'tidy5', 'clearTable', 'clothes'] : ['bed', 'table', bag])
        : school
            ? (evening ? ['homework', bag, reading] : [reading, bag, 'dressed'])
            : (evening ? ['teeth', 'clothes', reading] : ['teeth', 'dressed', bag])

    return {
        goals: steps.map(step => ({ title: copy[step], target_lemo: 5 })),
        reward: { title: copy.reward, price_lemo: 10 },
    }
}
