import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';

const catalogPath = new URL('../resources/js/user/views/tools/AgentsIndex.vue', import.meta.url);
assert.ok(existsSync(catalogPath), '智能体列表页必须存在');

const catalog = readFileSync(catalogPath, 'utf8');
const router = readFileSync(new URL('../resources/js/user/router/index.ts', import.meta.url), 'utf8');
const detail = readFileSync(new URL('../resources/js/user/views/tools/StorybookAgent.vue', import.meta.url), 'utf8');
const controller = readFileSync(new URL('../app/Http/Controllers/User/StorybookVideoController.php', import.meta.url), 'utf8');
const skill = readFileSync(new URL('../resources/agents/narrated-storybook/SKILL.md', import.meta.url), 'utf8');

assert.match(catalog, /旁白绘本智能体/);
assert.match(catalog, /\/ai\/agents\/narrated-storybook/);
assert.match(router, /path: 'ai\/agents'.*AgentsIndex\.vue/s);
assert.match(router, /path: 'ai\/agents\/narrated-storybook'.*StorybookAgent\.vue/s);
assert.match(detail, /返回智能体列表/);
assert.match(detail, /角色、场景和关键道具图片统一在第2步上传/);
assert.doesNotMatch(detail, /第1步上传参考图/);
assert.match(detail, /默认10至15秒/);
assert.match(detail, /建立音频账本/);
assert.match(detail, /按音频账本拆分分镜/);
assert.match(detail, /重新生成全部提示词/);
assert.doesNotMatch(detail, /:disabled="!readyForPrompts\(d\)\|\|complete"/);
assert.doesNotMatch(detail, /a\.url=unwrap\([^\n]+changed\('assets'\)/);
assert.match(detail, /资产图片已更新，已有分镜和提示词保持不变/);
assert.match(detail, /重新确认现有分镜并生成/);
assert.match(controller, /stage.*audio/s);
assert.match(controller, /pause_after/);
assert.match(controller, /音频总时长是生成片段时长的硬下限/);
assert.match(controller, /同一场景、同一人物关系、同一动作目的/);
assert.match(controller, /允许一个生成片段包含多个连续拍点/);
assert.match(controller, /storybook_plan_proxy/);
assert.match(controller, /CURLOPT_HTTP_VERSION\s*=>\s*CURL_HTTP_VERSION_1_1/);
assert.match(controller, /不要复述参考图中已经可见的外貌、陈设、颜色或材质细节/);
assert.match(controller, /retention_analysis保持一项一行且每项只写保留级别与变化边界/);
const storybookSkill = readFileSync(new URL('../resources/agents/narrated-storybook/SKILL.md', import.meta.url), 'utf8');
assert.equal((storybookSkill.match(/### 提示词生成契约/g) || []).length, 1);
assert.match(storybookSkill, /图片负责外观，文字负责用途、时序和变化边界/);
assert.match(skill, /生成片段与内部拍点/);
assert.match(skill, /桌面.*椅子.*地板/s);

console.log('agent catalog MVP invariants passed');
