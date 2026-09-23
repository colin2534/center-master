import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { canConnect, generationInput, serializeGraph, upscaleInput, videoResolutionOptions } from '../../resources/js/user/lib/creative-canvas.mjs';
const node = (id, kind, extra = {}) => ({ id, type: 'creative', position: { x: 0, y: 0 }, data: { kind, ...extra } });
test('reference order follows explicit connection order and cloud video accepts narration', () => {
  const nodes = [node('a','image',{url:'a',role:'角色'}),node('b','image',{url:'b',role:'场景'}),node('t','text',{text:'镜头开始时小狐狸面对餐盘'}),node('g','imageGen')];
  const edges = [{source:'b',target:'g'},{source:'a',target:'g'},{source:'t',target:'g'}];
  const result = generationInput(nodes[3],nodes,edges);
  assert.deepEqual(result.pictures.map(p => p.url), ['b','a']);
  assert.equal(result.prompt, nodes[2].data.text);
  nodes[3].data.kind = 'videoGen';
  assert.throws(() => generationInput(nodes[3],nodes,edges), /仅连接/);
  nodes[3].data.model='minimax-h3-comfy';
  assert.deepEqual(generationInput(nodes[3],nodes,edges).pictures.map(p=>p.url),['b','a']);
  nodes[3].data.model='hailuo-h3-cankaosheng-fast';
  assert.deepEqual(generationInput(nodes[3],nodes,edges).pictures.map(p=>p.url),['b','a']);
  nodes.push(node('audio','audio',{url:'narration.mp3'}));
  assert.deepEqual(generationInput(nodes[3],nodes,[...edges,{source:'audio',target:'g'}]).audios.map(a=>a.url), ['narration.mp3']);
});
test('rejects cycles and duplicate references', () => {
  const edges = [{source:'a',target:'b'}, {source:'b',target:'c'}];
  assert.equal(canConnect({source:'c',target:'a'},edges), false);
  assert.equal(canConnect({source:'a',target:'b'},edges), false);
  assert.equal(canConnect({source:'a',target:'d'},edges), true);
});
test('serialized graph excludes transient Vue Flow state and preserves task identifiers', () => {
  const n = {...node('a','imageGen',{requestId:'task-1'}), selected:true, dimensions:{width:260}};
  const result = serializeGraph([n],[],{x:10,y:20,zoom:0.5});
  assert.equal(result.nodes[0].selected,undefined);
  assert.equal(result.nodes[0].data.requestId,'task-1');
  assert.equal(result.viewport.zoom,0.5);
});
test('canvas exposes in-place node rename and a readable PHP upload-limit error', () => {
  const view = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvas.vue', import.meta.url), 'utf8');
  const nodeView = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvasNode.vue', import.meta.url), 'utf8');
  assert.match(nodeView, /@dblclick\.stop="beginTitleEdit"/);
  assert.match(view, /服务器上传上限/);
  assert.doesNotMatch(view, /class="node-name-field"/);
  assert.doesNotMatch(view, /\.inspector>label:first-of-type\{display:none\}/);
  assert.match(view, /@click\.stop="deleteProject\(p\)"/);
});

test('canvas image generation defaults to Youkou official 3 and keeps ToAPIs official 2 selectable', () => {
  const view = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvas.vue', import.meta.url), 'utf8');
  assert.match(view, /const canvasImageModel = 'gpt-image-2-youkou'/);
  assert.match(view, /GPT Image 2（官方2）/);
  assert.match(view, /GPT Image 2（官方3）/);
  assert.match(view, /canvasImageModels/);
});

test('canvas image generation can be resubmitted beside refresh', () => {
  const view = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvas.vue', import.meta.url), 'utf8');
  assert.match(view, /async function regenerateImage\(\)/);
  assert.match(view, /selected\.data\.kind === 'imageGen'.*@click="regenerateImage"/);
  assert.match(view, /刷新结果[\s\S]{0,300}重新生成/);
});

test('upscale nodes accept exactly one completed video input', () => {
  const nodes = [node('video','video',{url:'http://localhost/source.mp4'}), node('upscale','upscaleGen')];
  assert.equal(upscaleInput(nodes[1], nodes, [{source:'video',target:'upscale'}]).url, 'http://localhost/source.mp4');
  assert.throws(() => upscaleInput(nodes[1], nodes, []), /连接一个已完成的视频/);
  nodes.push(node('video2','video',{url:'http://localhost/second.mp4'}));
  assert.throws(() => upscaleInput(nodes[1], nodes, [{source:'video',target:'upscale'},{source:'video2',target:'upscale'}]), /只能连接一个视频/);
});

test('canvas exposes selectable local 1K or 2K upscale and regeneration action', () => {
  const view = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvas.vue', import.meta.url), 'utf8');
  assert.match(view, /add\('upscaleGen'\)/);
  assert.match(view, /1K · 默认/);
  assert.match(view, /2K · 更高清/);
  assert.match(view, /target_resolution: n\.data\.targetResolution/);
  assert.match(view, /async function upscaleVideo\(/);
  assert.match(view, /async function regenerateUpscale\(/);
  assert.match(view, /n\.data\.upscaleTaskId/);
  assert.match(view, /shot-upscale\/\$\{n\.data\.upscaleTaskId\}/);
  assert.match(view, /刷新超分结果/);
});

test('canvas offers only the approved local and Youkou video models', () => {
  const view = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvas.vue', import.meta.url), 'utf8');
  assert.match(view, /minimax-h3-comfy/);
  assert.match(view, /seedance2\.0特惠版/);
  assert.match(view, /hailuo-h3-cankaosheng-fast/);
  assert.match(view, /hailuo-h3-cankaosheng-night/);
  assert.match(view, /reference_images: input\.pictures\.map/);
  assert.match(view, /submittedReferenceImages = input\.pictures\.map/);
});

test('cloud video nodes accept ordered audio references while image and local H3 generation reject them', () => {
  const nodes = [
    node('image','image',{url:'https://example.test/fox.png'}),
    node('audio1','audio',{url:'https://example.test/narrator.mp3'}),
    node('audio2','audio',{url:'https://example.test/fox-voice.mp3'}),
    node('cloud','videoGen',{model:'seedance2.0特惠版',text:'生成十二秒绘本动画'}),
  ];
  const input = generationInput(nodes[3], nodes, [
    {source:'image',target:'cloud'},
    {source:'audio1',target:'cloud'},
    {source:'audio2',target:'cloud'},
  ]);
  assert.deepEqual(input.audios.map(a => a.url), [
    'https://example.test/narrator.mp3',
    'https://example.test/fox-voice.mp3',
  ]);

  nodes.push(node('local','videoGen',{model:'minimax-h3-comfy',text:'生成十二秒绘本动画'}));
  assert.throws(() => generationInput(nodes[4], nodes, [
    {source:'image',target:'local'},
    {source:'audio1',target:'local'},
  ]), /本地 H3 暂不传入音频/);
});

test('canvas exposes upload and Fish Audio voice ID audio nodes and submits ordered audios', () => {
  const view = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvas.vue', import.meta.url), 'utf8');
  assert.match(view, /add\('audio'/);
  assert.match(view, /Fish Audio 音色 ID/);
  assert.match(view, /resolveFishVoiceSample/);
  assert.match(view, /reference_audios: input\.audios\.map/);
  assert.match(view, /submittedReferenceAudios = input\.audios\.map/);
  assert.match(view, /audio\/mpeg,audio\/wav,audio\/mp4/);
});

test('canvas edits node titles in place and keeps actions above the title row', () => {
  const view = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvas.vue', import.meta.url), 'utf8');
  const nodeView = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvasNode.vue', import.meta.url), 'utf8');
  assert.doesNotMatch(view, /class="node-name-field"/);
  assert.match(nodeView, /@dblclick\.stop="beginTitleEdit"/);
  assert.match(nodeView, /@keydown\.enter/);
  assert.match(nodeView, /@keydown\.esc/);
  assert.match(view, /titleRowOffset/);
});

test('video resolution settings follow the selected provider model', () => {
  assert.deepEqual(videoResolutionOptions('seedance2.0特惠版'), ['720p']);
  assert.deepEqual(videoResolutionOptions('hailuo-h3-cankaosheng-fast'), ['768P', '1080P', '2K', '4K']);
  assert.deepEqual(videoResolutionOptions('hailuo-h3-cankaosheng-night'), ['768P', '1080P', '2K', '4K']);
  assert.deepEqual(videoResolutionOptions('minimax-h3-comfy'), []);
  const view = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvas.vue', import.meta.url), 'utf8');
  assert.match(view, /selected\.data\.model === 'minimax-h3-comfy'/);
  assert.match(view, /视频设置/);
});

test('canvas exposes a general Seedance story script pipeline and explicit batch submission', () => {
  const view = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvas.vue', import.meta.url), 'utf8');
  const nodeView = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvasNode.vue', import.meta.url), 'utf8');
  assert.match(view, /add\('storyScript'/);
  assert.match(view, /确认镜头/);
  assert.match(view, /准备资产/);
  assert.match(view, /合成提示/);
  assert.match(view, /creative-canvases\/story-plan/);
  assert.match(view, /materializeStoryPlan/);
  assert.match(view, /async function generateStoryAsset/);
  assert.match(view, /async function generateAllStoryAssets/);
  assert.match(view, /function addStoryAsset/);
  assert.match(view, /function removeStoryAsset/);
  assert.match(view, /class="shots-grid"/);
  assert.match(view, /一键生成全部未完成资产/);
  assert.doesNotMatch(view, /queueAssetGeneration/);
  assert.match(view, /async function submitStoryBatch/);
  assert.match(view, /for \(const node of pending\)/);
  assert.match(view, /await save\(\)/);
  assert.match(nodeView, /storyScript/);
});

test('story prompt stage switches between Seedance and H3 output structures', () => {
  const view = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvas.vue', import.meta.url), 'utf8');
  assert.match(view, /prompt_target:plan\.promptTarget/);
  assert.match(view, /Seedance 多参考/);
  assert.match(view, /MiniMax H3 多参考/);
  assert.match(view, /changeStoryPromptTarget/);
  assert.match(view, /H3 六段多参考提示词/);
});

test('story shot table separates narration and dialogue roles while hiding continuity internals', () => {
  const view = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvas.vue', import.meta.url), 'utf8');
  assert.match(view, /对白\/旁白/);
  assert.match(view, /shot\.speechLines/);
  assert.match(view, /voiceover/);
  assert.match(view, /dialogue/);
  assert.match(view, /音效/);
  assert.match(view, /最终提示词/);
  assert.doesNotMatch(view, /<th>开始状态<\/th>/);
  assert.doesNotMatch(view, /<th>结束状态<\/th>/);
});

test('canvas exposes a full-screen director console that materializes without auto generation', () => {
  const view = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvas.vue', import.meta.url), 'utf8');
  const nodeView = readFileSync(new URL('../../resources/js/user/views/tools/CreativeCanvasNode.vue', import.meta.url), 'utf8');
  const director = readFileSync(new URL('../../resources/js/user/views/tools/CanvasDirectorConsole.vue', import.meta.url), 'utf8');
  assert.match(view, /add\('directorConsole'/);
  assert.match(view, /CanvasDirectorConsole/);
  assert.match(view, /materializeDirectorPlan/);
  assert.match(nodeView, /directorConsole/);
  assert.match(director, /故事与脚本/);
  assert.match(director, /音频账本/);
  assert.match(director, /素材准备/);
  assert.match(director, /分镜表/);
  assert.match(director, /模型提示词/);
  assert.match(director, /角色与场景规范/);
  assert.match(director, /专业复核/);
  assert.match(director, /景别审核/);
  assert.match(director, /总导演结论/);
  assert.match(director, /加入当前画布/);
});
