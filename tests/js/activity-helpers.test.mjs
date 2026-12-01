import test from 'node:test'
import assert from 'node:assert/strict'
import { getActivityIcon, LEMO_ICON } from '../../resources/js/utils/activityHelpers.js'

test('a Lemo gift gets the Lemo mark marker, not the lemon emoji', () => {
    assert.equal(getActivityIcon('lemo_gift'), LEMO_ICON)
    assert.notEqual(LEMO_ICON, '🍋')
})

test('other activity types keep their own icon and unknown types fall back to a dot', () => {
    assert.equal(getActivityIcon('goal_completed'), '✅')
    assert.equal(getActivityIcon('something_new'), '•')
})
