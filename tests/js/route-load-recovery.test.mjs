import test from 'node:test';
import assert from 'node:assert/strict';

import { isRecoverableRouteLoadError } from '../../resources/js/user/lib/route-load-recovery.mjs';

test('recognizes stale lazy-loaded frontend files', () => {
  assert.equal(isRecoverableRouteLoadError(new Error('Failed to fetch dynamically imported module')), true);
  assert.equal(isRecoverableRouteLoadError(new Error('Importing a module script failed')), true);
  assert.equal(isRecoverableRouteLoadError(new Error('Load failed')), true);
});

test('does not reload for ordinary application errors', () => {
  assert.equal(isRecoverableRouteLoadError(new Error('AI story planning failed')), false);
});
