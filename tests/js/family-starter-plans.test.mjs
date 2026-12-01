import assert from 'node:assert/strict'
import { afterEach, test } from 'node:test'
import { readFileSync } from 'node:fs'
import { familyStarterRoutine, smartGoalPresets } from '../../resources/js/utils/familyStarterPlans.js'
import { generateSmartGoal } from '../../resources/js/utils/smartGoalGenerator.js'
import { readArticleRoutineDraft, writeArticleRoutineDraft } from '../../resources/js/utils/articleRoutineDraft.js'

const originalWindow = globalThis.window
afterEach(() => { globalThis.window = originalWindow })

function storage() {
    const values = new Map()
    return {
        getItem: key => values.get(key) ?? null,
        setItem: (key, value) => values.set(key, value),
        removeItem: key => values.delete(key),
    }
}

for (const locale of ['en', 'lt', 'de']) {
    test(`${locale}: concrete presets generate their matching SMART goal for today`, () => {
        const presets = smartGoalPresets(locale)
        assert.deepEqual(presets.map(preset => preset.id), ['reading', 'homework', 'tidy'])
        for (const preset of presets) {
            const goal = generateSmartGoal({ ...preset, locale })
            assert.equal(goal.profile, preset.id)
            assert.equal(goal.timeframe, 'today')
            assert.ok(goal.title.length > 10)
            assert.ok(goal.reward.title)
        }
    })

    test(`${locale}: both age groups and times produce editable three-step routines`, () => {
        for (const category of ['routines', 'chores', 'school', 'habits', 'screen-time', 'rewards']) {
            for (const ageGroup of ['7-9', '10-12']) {
                const morning = familyStarterRoutine({ locale, category, ageGroup, timeOfDay: 'morning' })
                const evening = familyStarterRoutine({ locale, category, ageGroup, timeOfDay: 'evening' })
                assert.notDeepEqual(morning.goals, evening.goals)
                for (const routine of [morning, evening]) {
                    assert.equal(routine.goals.length, 3)
                    assert.equal(new Set(routine.goals.map(goal => goal.title)).size, 3)
                    assert.ok(routine.goals.every(goal => goal.title && goal.target_lemo === 5))
                    assert.equal(routine.reward.price_lemo, 10)
                    assert.ok(routine.reward.title)
                }
            }
        }
        const younger = familyStarterRoutine({ locale, timeOfDay: 'evening', ageGroup: '7-9' })
        const older = familyStarterRoutine({ locale, timeOfDay: 'evening', ageGroup: '10-12' })
        assert.match(younger.goals[2].title, /10/)
        assert.match(older.goals[2].title, /15/)
    })

    test(`${locale}: selected routine and generated goal survive signup in a new tab`, () => {
        const localStorage = storage()
        globalThis.window = { localStorage, sessionStorage: storage() }
        const plan = familyStarterRoutine({ locale, ageGroup: '10-12', timeOfDay: 'evening' })
        const draft = writeArticleRoutineDraft({ ...plan, goals: [plan.goals[1]], source: 'article_routine', locale, origin: 'article-example' })
        assert.ok(draft)
        globalThis.window = { localStorage, sessionStorage: storage() }
        assert.deepEqual(readArticleRoutineDraft(), draft)
        assert.equal(readArticleRoutineDraft().goals[0].title, plan.goals[1].title)

        const generated = generateSmartGoal({ ...smartGoalPresets(locale)[0], locale })
        const goalDraft = writeArticleRoutineDraft({ goals: [generated], reward: generated.reward, source: 'smart_goal_generator', locale })
        globalThis.window = { localStorage, sessionStorage: storage() }
        assert.deepEqual(readArticleRoutineDraft(), goalDraft)
        assert.equal(readArticleRoutineDraft().goals[0].description, generated.description)
    })
}

test('unsupported settings fall back safely and presets cannot mutate the shared examples', () => {
    assert.deepEqual(familyStarterRoutine({ locale: 'unknown', ageGroup: 'unknown', timeOfDay: 'unknown' }), familyStarterRoutine())
    smartGoalPresets('en')[0].wish = 'changed'
    assert.equal(smartGoalPresets('unknown')[0].wish, 'I want to read more')
})

test('the new entry UI has the same nonempty translations in every supported language', () => {
    const dictionaries = ['en', 'lt', 'de'].map(locale => JSON.parse(readFileSync(new URL(`../../resources/js/i18n/${locale}.json`, import.meta.url), 'utf8')))
    const expectedKeys = Object.keys(dictionaries[0]).filter(key => key.startsWith('growthEntry.')).sort()
    assert.ok(expectedKeys.length > 20)
    for (const dictionary of dictionaries) {
        assert.deepEqual(Object.keys(dictionary).filter(key => key.startsWith('growthEntry.')).sort(), expectedKeys)
        assert.ok(expectedKeys.every(key => typeof dictionary[key] === 'string' && dictionary[key].length > 0))
    }
})
