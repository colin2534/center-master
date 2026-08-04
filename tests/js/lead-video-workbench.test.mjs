import assert from 'node:assert/strict';
import fs from 'node:fs';
import test from 'node:test';

const source = fs.readFileSync(
  new URL('../../resources/js/user/views/tools/ShortDramaVideo.vue', import.meta.url),
  'utf8',
);

test('lead video planning uses the server AI result instead of fixed local assets', () => {
  assert.match(source, /axios\.post\('\/user\/video-workbench\/plan'/);
  assert.match(source, /characters\.value = mapAssets\(data\.assets\?\.characters/);
  assert.doesNotMatch(source, /name: '妈妈'/);
  assert.doesNotMatch(source, /function extractCandidates/);
});

test('the workbench keeps all original stages and numbers them in order', () => {
  for (const number of ['01', '02', '03', '04', '05', '06', '07', '08']) {
    assert.match(source, new RegExp(`number: '${number}'`));
  }
  assert.match(source, /v-for="item in stageItems"/);
  assert.doesNotMatch(source, /stageGroups/);
});

test('opening the page does not automatically submit an AI planning request', () => {
  const loadDraft = source.slice(source.indexOf('function loadDraft()'), source.indexOf('watch('));
  assert.doesNotMatch(loadDraft, /runBreakdown\(\)/);
});
