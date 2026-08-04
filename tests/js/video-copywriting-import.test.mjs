import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('video workbenches import scripts from the copywriting library', () => {
  for (const file of ['resources/js/user/views/tools/AnimatedStorybookVideo.vue', 'resources/js/user/views/tools/TalkingHeadWorkbench.vue', 'resources/js/user/views/tools/ShortDramaVideo.vue', 'resources/js/user/views/tools/PromotionVideo.vue']) {
    const source = read(file);
    assert.match(source, /CopywritingLibraryImporter/);
    assert.doesNotMatch(source, /\/user\/content-materials/);
  }
});

test('lead video uses the shared production workflow in single-video mode', () => {
  const leadVideo = read('resources/js/user/views/tools/LeadVideo.vue');
  const workflow = read('resources/js/user/views/tools/ShortDramaVideo.vue');
  const router = read('resources/js/user/router/index.ts');
  const hub = read('resources/js/user/views/tools/VideoHub.vue');

  assert.match(leadVideo, /ShortDramaVideo mode="lead-video"/);
  assert.match(workflow, /mode\?: 'short-drama' \| 'lead-video'/);
  assert.match(workflow, /单条视频脚本/);
  assert.match(router, /tools\/lead-video/);
  assert.match(hub, /route: '\/tools\/lead-video'/);
});
