import assert from 'node:assert/strict';
import test from 'node:test';
import fs from 'node:fs';

import {
  localStorybookStages,
  storybookVoiceText,
  videoDurationForAudio,
} from '../../resources/js/user/lib/local-storybook-workflow.mjs';

test('local storybook orders audio before video and upscale after video', () => {
  assert.deepEqual(
    localStorybookStages.map((stage) => stage.key),
    ['script', 'assets', 'shots', 'audio', 'animation', 'upscale', 'output', 'publish'],
  );
});

test('local storybook prepares editable Fish Audio emotion text per shot', () => {
  assert.equal(storybookVoiceText('Yummy!', '惊喜、开心'), '[excited] Yummy!');
  assert.equal(storybookVoiceText('Too sweet.', '难过、失望'), '[sad] Too sweet.');
  assert.equal(storybookVoiceText('(sighs) I thought... we missed it.', '失落'), '[sad] [sighing] I thought [pause] we missed it.');
  assert.equal(storybookVoiceText('[whispering] Wait.', '紧张'), '[whispering] Wait.');
});

test('local storybook derives a practical H3 duration from real audio length', () => {
  assert.equal(videoDurationForAudio(2.2), 4);
  assert.equal(videoDurationForAudio(4.1), 5);
  assert.equal(videoDurationForAudio(8.2), 9);
  assert.equal(videoDurationForAudio(15.8), 15);
});

test('video hub exposes the local storybook as a workbench card', () => {
  const hub = fs.readFileSync(new URL('../../resources/js/user/views/tools/VideoHub.vue', import.meta.url), 'utf8');
  const router = fs.readFileSync(new URL('../../resources/js/user/router/index.ts', import.meta.url), 'utf8');
  assert.match(hub, /本地绘本工作台/);
  assert.match(hub, /\/tools\/local-storybook-video/);
  assert.match(router, /LocalStorybookVideoTool/);
  assert.match(router, /localMode:\s*true/);
});

test('local H3 uses the confirmed storyboard frame while reserving narration for post-production', () => {
  const source = fs.readFileSync(new URL('../../resources/js/user/views/tools/AnimatedStorybookVideo.vue', import.meta.url), 'utf8');
  assert.match(source, /h3_mode: workbenchProps\.localMode \? 'first_last'/);
  assert.match(source, /const characterReferences: string\[\] = \[\]/);
  assert.match(source, /@图片1 是本镜头首帧和构图依据/);
  assert.match(source, /导演时间轴（总时长/);
  assert.match(source, /shot\.animationPrompt = buildAnimationPrompt\(shot\)/);
  assert.match(source, /prepareLocalDirectorPlan\(shot, true\)/);
  assert.match(source, /动作拆解（待音频确认）/);
  assert.match(source, /if \(workbenchProps\.localMode\) return \[\];/);
  assert.match(source, /本地 H3 不接收旁白音频参考/);
  assert.match(source, /audio:\s*!workbenchProps\.localMode && audioReferences\.length > 0/);
  assert.match(source, /小鸟始终站在小狐狸身旁/);
});
