import test from 'node:test';
import assert from 'node:assert/strict';
import {
  newStoryPlan,
  invalidateStoryPlan,
  validateStoryStage,
  materializeStoryPlan,
} from '../../resources/js/user/lib/canvas-story-pipeline.mjs';

const completePlan = () => ({
  ...newStoryPlan(),
  script: 'A fox touches a carrot and it becomes a lollipop.',
  style: 'storybook watercolor',
  assets: [
    { id: 'scene', name: 'Dining room', kind: 'scene', role: 'environment', url: '/scene.png', confirmed: true },
    { id: 'fox', name: 'Little fox', kind: 'character', role: 'identity', url: '/fox.png', confirmed: true },
    { id: 'candy', name: 'Lollipop', kind: 'prop', role: 'appearance', url: '/candy.png', confirmed: true },
  ],
  shots: [{
    id: 's1', duration: 12, description: 'The fox tastes cake, then transforms a carrot.',
    shotSize: 'medium close-up', lighting: 'warm side light',
    speechLines: [{ type: 'dialogue', speaker: 'Little Fox', content: 'Yummy!' }],
    sound: 'soft magic chime',
    camera: 'gentle push-in', assetIds: ['scene', 'fox', 'candy'], startState: 'The carrot is unchanged.',
    endState: 'The fox holds the lollipop.', confirmed: true,
    prompt: '@图片1作为首帧。@图片2仅锁定小狐狸身份。@图片3仅锁定棒棒糖外观。\n0–12秒：完成连续动作。',
  }],
  confirmed: { shots: true, assets: true, prompts: true },
});

test('new story plan is genre neutral and starts at shot confirmation', () => {
  const plan = newStoryPlan();
  assert.equal(plan.stage, 'shots');
  assert.equal(plan.style, '');
  assert.equal(plan.promptTarget, 'seedance');
  assert.deepEqual(plan.confirmed, { shots: false, assets: false, prompts: false });
});

test('materialization creates local H3 nodes when H3 prompt output is selected', () => {
  const plan = completePlan();
  plan.promptTarget = 'h3';
  plan.shots[0].prompt = 'subject_definitions:\n<Subject 1> 是<Picture 1>中的场景参考。\n\nsummary:\n[reference generation] 12秒。';
  const graph = materializeStoryPlan(plan);
  const video = graph.nodes.find(node => node.data.kind === 'videoGen');
  assert.equal(video.data.model, 'minimax-h3-comfy');
  assert.equal(video.data.megapixels, 0.3);
  assert.match(video.data.title, /H3/);
});

test('changing shots invalidates assets and prompts while retaining editable content', () => {
  const plan = completePlan();
  invalidateStoryPlan(plan, 'shots');
  assert.deepEqual(plan.confirmed, { shots: false, assets: false, prompts: false });
  assert.equal(plan.assets.length, 3);
  assert.equal(plan.shots[0].prompt, '');
});

test('stage validation accepts naturally paced short shots without a split reason', () => {
  const plan = completePlan();
  plan.shots[0].duration = 8;
  assert.equal(validateStoryStage(plan, 'assets'), true);
});

test('materialization preserves ordered references and creates ready Seedance nodes', () => {
  const graph = materializeStoryPlan(completePlan(), { x: 100, y: 200 });
  const video = graph.nodes.find(node => node.data.kind === 'videoGen');
  const refs = graph.edges.filter(edge => edge.target === video.id).map(edge => graph.nodes.find(node => node.id === edge.source).data.title);
  assert.deepEqual(refs, ['Dining room', 'Little fox', 'Lollipop']);
  assert.equal(video.data.model, 'seedance2.0特惠版');
  assert.equal(video.data.duration, 12);
  assert.equal(video.data.confirmed, true);
  assert.match(video.data.text, /@图片1/);
});

test('a Seedance shot rejects more than nine image references', () => {
  const plan = newStoryPlan();
  plan.script = '足够长的通用测试脚本';
  plan.shots = [{ id:'s1', duration:12, description:'连续动作', assetIds:Array.from({length:10},(_,i)=>`a${i}`), prompt:'完整 Seedance 提示词', confirmed:true }];
  plan.assets = plan.shots[0].assetIds.map(id=>({id,name:id,url:`/${id}.png`}));
  assert.throws(() => validateStoryStage(plan, 'ready'), /最多引用9张/);
});
