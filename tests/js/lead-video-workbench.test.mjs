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

test('lead video uses a production SOP instead of infrastructure menus', () => {
  for (const number of ['01', '02', '03', '04', '05', '06', '07', '08', '09']) {
    assert.match(source, new RegExp(`number: '${number}'`));
  }
  for (const label of ['转化目标', '线索脚本', '导演分镜', '角色与场景资产', '画面参考', '表演与运镜', '多角色配音', '口型同步', '组装输出']) {
    assert.match(source, new RegExp(label));
  }
  assert.match(source, /v-for="item in stageItems"/);
  assert.match(source, /isLeadVideo\.value \?/);
  const leadStages = source.match(/const stageItems[\s\S]*?isLeadVideo\.value\s*\?\s*\[([\s\S]*?)\]\s*:\s*\[/)?.[1] || '';
  assert.doesNotMatch(leadStages, /任务中心/);
  assert.doesNotMatch(leadStages, /模型与提示词/);
});

test('opening the page does not automatically submit an AI planning request', () => {
  const loadDraft = source.slice(source.indexOf('function loadDraft()'), source.indexOf('watch('));
  assert.doesNotMatch(loadDraft, /runBreakdown\(\)/);
});

test('dialogue shots have separate voice and lip-sync state', () => {
  for (const field of ['shotType', 'speaker', 'emotion', 'cameraMovement', 'transitionDesign', 'voiceId', 'voiceText', 'voiceUrl', 'lipSyncRequired', 'lipSyncVideoUrl']) {
    assert.match(source, new RegExp(field));
  }
  assert.match(source, /audio:\s*false/);
  assert.match(source, /\/user\/voice-clone\/tts/);
  assert.match(source, /H3.*无声表演底片/);
});

test('lead video can generate from asset references without a dedicated first frame', () => {
  assert.match(source, /function firstFrameImageForShot/);
  assert.match(source, /videoReferenceImagesForShot\(shot\)\[0\]/);
  assert.match(source, /普通镜头走资产直出/);
  assert.match(source, /请先在 04 确认角色四视图/);
});
