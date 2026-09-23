import assert from 'node:assert/strict';
import fs from 'node:fs';
import test from 'node:test';

const source = fs.readFileSync(
  new URL('../../resources/js/user/views/tools/AnimatedStorybookVideo.vue', import.meta.url),
  'utf8',
);

test('local storybook uses shot audio for timing and post-production but never as an H3 reference', () => {
  assert.match(source, /voiceUrl\?: string/);
  assert.match(source, /function audioReferenceForAnimatedShot/);
  assert.match(source, /if \(workbenchProps\.localMode\) return \[\];/);
  assert.match(source, /reference_audios:\s*audioReferences/);
  assert.match(source, /audio:\s*!workbenchProps\.localMode && audioReferences\.length > 0/);
  assert.match(source, /use_existing_audio:\s*workbenchProps\.localMode/);
  assert.match(source, /voice_url:\s*shot\.voiceUrl \|\| ''/);
  assert.match(source, /音频仅用于确定镜头时长，并在最终合成阶段作为后期配音加入/);
  assert.match(source, /本地 H3 不接收旁白音频参考/);
  assert.match(source, /只读取 04 步音频的时长，不上传音频内容/);
});
