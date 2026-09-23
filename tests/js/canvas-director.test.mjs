import test from 'node:test';
import assert from 'node:assert/strict';
import { newDirectorPlan, invalidateDirectorPlan, validateDirectorPlan, materializeDirectorPlan } from '../../resources/js/user/lib/canvas-director.mjs';

function readyPlan() {
  const plan = newDirectorPlan();
  Object.assign(plan, {
    projectName: '甜蜜魔法', script: '小狐狸发现蔬菜会变成甜食。', style: '手绘水彩绘本', promptTarget: 'seedance',
    audioLedger: [{ id:'l1', content:'One day.', speaker:'旁白', type:'voiceover', duration:2, pauseAfter:0.5, shotId:'s1', voiceId:'', url:'' }],
    assets: [
      {id:'fox',name:'小狐狸',kind:'character',prompt:'静态角色四视图',url:'/fox.png',locked:true},
      {id:'room',name:'餐厅',kind:'scene',prompt:'无人物餐厅',url:'/room.png',locked:true},
    ],
    shots: [{id:'s1',title:'拒绝蔬菜',duration:6,hook:'expression-beat',sceneId:'room',characterIds:['fox'],assetIds:['fox','room'],audioIds:['l1'],description:'小狐狸皱眉看餐盘',camera:'缓慢推近',sound:'叹气',handoffIn:'普通蔬菜',handoffOut:'仍未触碰',prompt:'素材职责：@图片1锁定小狐狸；@图片2锁定餐厅。'}],
    confirmed: {script:true,bible:true,audio:true,shots:true,review:true,assets:true,prompts:true},
  });
  return plan;
}

test('director plan starts with professional review gates and no generated media', () => {
  const plan = newDirectorPlan();
  assert.equal(plan.stage, 'script');
  assert.deepEqual(Object.keys(plan.confirmed), ['script','bible','audio','shots','review','assets','prompts']);
  assert.equal(plan.review.reports.length, 0);
  assert.equal(plan.promptTarget, 'h3');
  assert.deepEqual(plan.confirmed, {script:false,bible:false,audio:false,shots:false,review:false,assets:false,prompts:false});
  assert.deepEqual(plan.audioLedger, []);
});

test('editing audio invalidates downstream stages without deleting drafts', () => {
  const plan = readyPlan();
  invalidateDirectorPlan(plan, 'audio');
  assert.deepEqual(plan.confirmed, {script:true,bible:true,audio:false,shots:false,review:false,assets:false,prompts:false});
  assert.equal(plan.shots.length, 1);
  assert.equal(plan.shots[0].prompt, '');
});

test('materialization preserves ordered picture references and does not submit tasks', () => {
  const graph = materializeDirectorPlan(readyPlan(), {x:100,y:200}, 10);
  const video = graph.nodes.find(node => node.data.kind === 'videoGen');
  const prompt = graph.nodes.find(node => node.data.kind === 'text');
  const refs = graph.edges.filter(edge => edge.target === video.id).map(edge => graph.nodes.find(node => node.id === edge.source)?.data.kind);
  assert.deepEqual(refs, ['text','image','image']);
  assert.equal(video.data.model, 'seedance2.0特惠版');
  assert.equal(video.data.requestId, undefined);
  assert.equal(video.data.taskId, undefined);
  assert.equal(prompt.data.text, readyPlan().shots[0].prompt);
});

test('ready validation rejects incomplete references and prompts', () => {
  const plan = readyPlan();
  plan.shots[0].assetIds = ['missing'];
  assert.throws(() => validateDirectorPlan(plan, 'ready'), /不存在的资产/);
});
