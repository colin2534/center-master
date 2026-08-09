import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const panel = readFileSync(new URL('../../resources/js/user/views/panel.vue', import.meta.url), 'utf8');
const router = readFileSync(new URL('../../resources/js/user/router/index.ts', import.meta.url), 'utf8');
const page = readFileSync(new URL('../../resources/js/user/views/assets/TopicRadar.vue', import.meta.url), 'utf8');

test('topic radar is a separate material-center page and keeps trend discovery', () => {
  assert.match(panel, /选题雷达/);
  assert.match(panel, /热点发现/);
  assert.match(router, /materials\/topic-radar/);
  assert.match(router, /materials\/trends/);
});

test('topic radar uses the shared dense responsive workspace treatment', () => {
  assert.match(page, /min-h-full w-full bg-slate-50\/70 px-3 py-4/);
  assert.match(page, /xl:grid-cols-\[280px_minmax\(0,1fr\)\]/);
  assert.match(page, /rounded-md/);
  assert.doesNotMatch(page, /rounded-3xl/);
  assert.match(page, /监控主题/);
  assert.match(page, /今日推荐/);
  assert.match(page, /异常作品/);
});

test('candidate evidence and human feedback are visible actions', () => {
  assert.match(page, /relative_ratio/);
  assert.match(page, /growth_rate/);
  assert.match(page, /recommendation_reason/);
  assert.match(page, /值得跟进/);
  assert.match(page, /继续观察/);
  assert.match(page, /已采用/);
});

test('scan results and the three-stage SOP are explicit', () => {
  assert.match(page, /多平台主动发现/);
  assert.match(page, /动态关键词与聚类/);
  assert.match(page, /人工复盘与采用/);
  assert.match(page, /scanSummary/);
  assert.match(page, /本次扫描/);
  assert.match(page, /高级设置/);
});
