import test from 'node:test';
import assert from 'node:assert/strict';

import { shouldStartStoryPlan } from '../../resources/js/user/lib/story-plan-trigger.mjs';

test('starts story planning only from an explicit button action', () => {
  assert.equal(shouldStartStoryPlan('manual'), true);
  assert.equal(shouldStartStoryPlan('input'), false);
  assert.equal(shouldStartStoryPlan('restore'), false);
  assert.equal(shouldStartStoryPlan('refresh'), false);
});
