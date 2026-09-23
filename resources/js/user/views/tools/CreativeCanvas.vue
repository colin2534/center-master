<script setup lang="ts">
import { computed, markRaw, nextTick, onMounted, onBeforeUnmount, ref } from 'vue';
import { onBeforeRouteLeave, useRouter } from 'vue-router';
import axios from 'axios';
import { VueFlow, useVueFlow, type Connection, type NodeTypesObject } from '@vue-flow/core';
import { Background } from '@vue-flow/background';
import { Controls } from '@vue-flow/controls';
import { Plus, ArrowLeft, Save, Upload, FolderOpen, Copy, Trash2, Maximize, Download, X, RefreshCw, Play, Image, Type, Video, ScrollText, Music, Clapperboard } from 'lucide-vue-next';
import CreativeCanvasNode from './CreativeCanvasNode.vue';
import CanvasDirectorConsole from './CanvasDirectorConsole.vue';
import { canConnect, generationInput, inputManifest, nodeLabels, serializeGraph, upscaleInput, videoResolutionOptions } from '../../lib/creative-canvas.mjs';
import { materializeStoryPlan, newStoryPlan, validateStoryStage } from '../../lib/canvas-story-pipeline.mjs';
import { materializeDirectorPlan, newDirectorPlan, validateDirectorPlan } from '../../lib/canvas-director.mjs';
import '@vue-flow/core/dist/style.css';
import '@vue-flow/core/dist/theme-default.css';
import '@vue-flow/controls/dist/style.css';
import '@vue-flow/minimap/dist/style.css';

type CanvasNode = { id: string; type: string; position: { x: number; y: number }; data: Record<string, any> };
type CanvasEdge = { id: string; source: string; target: string; sourceHandle?: string | null; targetHandle?: string | null };
const nodes = ref<CanvasNode[]>([]), edges = ref<CanvasEdge[]>([]);
const { fitView, setViewport, viewport, screenToFlowCoordinate } = useVueFlow('whalebay-creative');
const nodeTypes = { creative: markRaw(CreativeCanvasNode) } as unknown as NodeTypesObject;
const projects = ref<any[]>([]), project = ref<any>(null), selectedId = ref('');
const selectedEdgeId = ref('');
function selectEdge({edge, event}: any) {
  selectedEdgeId.value = edge.id; selectedId.value = ''; nextMenu.value = null;
  (event.target as Element)?.closest<HTMLElement>('.creative-workspace')?.focus({preventScroll:true});
}
function disconnectSelectedEdge() {
  if (!selectedEdgeId.value || working.value) return;
  edges.value = edges.value.filter(e => e.id !== selectedEdgeId.value);
  selectedEdgeId.value = '';
  notice.value = '连线已取消，节点与素材保留；请保存画布。';
}
function edgeKeydown(event: KeyboardEvent) {
  const target = event.target as HTMLElement;
  if (target.closest('input,textarea,select,[contenteditable="true"]')) return;
  if (selectedEdgeId.value && ['Delete','Backspace'].includes(event.key)) {
    event.preventDefault(); disconnectSelectedEdge();
  }
}
const loading = ref(false), saving = ref(false), working = ref(false), error = ref(''), notice = ref('');
const materialsOpen = ref(false), materials = ref<any[]>([]), materialQuery = ref(''), materialPage = ref(1), materialLastPage = ref(1);
const models = ref<any[]>([]), defaults = ref({ image: '', video: '' });
const canvasImageModel = 'gpt-image-2-youkou';
const canvasImageModels = [
  {model:'gpt-image-2-youkou',label:'GPT Image 2（官方3）'},
  {model:'gpt-image-2',label:'GPT Image 2（官方2）'},
];
const lastSaved = ref('');
const router = useRouter();
const screen = ref({ width: window.innerWidth, height: window.innerHeight });
const resize = () => { screen.value = { width: window.innerWidth, height: window.innerHeight }; };
const connectingSource = ref('');
const nextMenu = ref<{ source: string; x: number; y: number } | null>(null);
const uploadTarget = ref('');
const storyPlannerOpen = ref(false);
const directorOpen = ref(false);
const storyStage = ref<'shots'|'assets'|'prompts'>('shots');
const storyPlanningStatus = ref('');
const storyNode = computed(() => nodes.value.find(n => n.id === selectedId.value && n.data.kind === 'storyScript'));
const directorNode = computed(() => nodes.value.find(n => n.id === selectedId.value && n.data.kind === 'directorConsole'));
const storyPlan = computed(() => storyNode.value?.data.storyPlan || newStoryPlan());
const reusableImages = computed(() => nodes.value.filter(n => ['image','imageGen'].includes(n.data.kind) && n.data.url));
const inspectorPosition = computed(() => {
  const n = selected.value;
  if (!n || screen.value.width < 760) return {};
  const width = Math.min(680, screen.value.width - 32);
  const x = n.position.x * viewport.value.zoom + viewport.value.x;
  const y = n.position.y * viewport.value.zoom + viewport.value.y + 240 * viewport.value.zoom + 65;
  return { left: `${Math.max(16, Math.min(x - (width - 340 * viewport.value.zoom) / 2, screen.value.width - width - 16))}px`, top: `${Math.max(100, Math.min(y, screen.value.height - 370))}px`, width: `${width}px` };
});
const toolbarPosition = computed(() => {
  const n = selected.value; if (!n) return {};
  const titleRowOffset = 70;
  const nodeTop = n.position.y * viewport.value.zoom + viewport.value.y;
  return { left: `${Math.max(8, Math.min(n.position.x * viewport.value.zoom + viewport.value.x, screen.value.width - 330))}px`, top: `${Math.max(58, nodeTop - titleRowOffset)}px` };
});
function endConnection(e?: MouseEvent | TouchEvent) {
  const source = connectingSource.value; connectingSource.value = '';
  if (!source || !e) return;
  const point = 'changedTouches' in e ? e.changedTouches[0] : e;
  const underPointer = document.elementFromPoint(point.clientX, point.clientY);
  if (!underPointer?.closest('.canvas-stage') || underPointer.closest('.vue-flow__node')) return;
  nextMenu.value = { source, x: Math.max(12, Math.min(point.clientX, screen.value.width - 260)), y: Math.max(60, Math.min(point.clientY, screen.value.height - 330)) };
}
function addConnected(kind: string) {
  const menu = nextMenu.value; if (!menu) return;
  const n = add(kind, {}, screenToFlowCoordinate({ x: menu.x, y: menu.y }));
  connect({ source: menu.source, target: n.id, sourceHandle: null, targetHandle: null }); nextMenu.value = null;
}
const selected = computed(() => nodes.value.find(n => n.id === selectedId.value));
const incoming = computed(() => selected.value ? inputManifest(selected.value.id, nodes.value, edges.value) : []);
function inputReferenceLabel(node: CanvasNode) {
  const sameKind = incoming.value.filter(n => n.data.kind === node.data.kind);
  const index = sameKind.findIndex(n => n.id === node.id) + 1;
  if (node.data.kind === 'image') return `@图片${index}`;
  if (node.data.kind === 'audio') return `@音频${index}`;
  return nodeLabels[node.data.kind];
}
const canvasVideoModels = [
  {model:'minimax-h3-comfy',label:'本地 MiniMax H3 多参考（0.3MP 抽卡）'},
  {model:'seedance2.0特惠版',label:'Seedance 2.0 特惠版'},
  {model:'hailuo-h3-cankaosheng-fast',label:'海螺 H3 参考生 · 快速'},
  {model:'hailuo-h3-cankaosheng-night',label:'海螺 H3 参考生 · 凌晨半价'},
];
const modelOptions = computed(() => selected.value?.data.kind === 'videoGen' ? canvasVideoModels : canvasImageModels);
const selectedVideoResolutions = computed(() => videoResolutionOptions(selected.value?.data.model || ''));
function changeVideoModel(event: Event) {
  if (!selected.value) return;
  selected.value.data.model = (event.target as HTMLSelectElement).value;
  const options = videoResolutionOptions(selected.value.data.model);
  if (options.length && !options.includes(selected.value.data.resolution)) selected.value.data.resolution = options[0];
}
const graph = () => serializeGraph(nodes.value, edges.value, viewport.value);
const fingerprint = () => JSON.stringify({ title: project.value?.title, graph: graph() });
const dirty = () => project.value && fingerprint() !== lastSaved.value;
const describeError = (e: any) => {
  const details = e.response?.data?.errors?.file || [];
  const message = e.response?.data?.message || e.response?.data?.msg || e.message || '操作失败，请重试';
  if (e.code === 'ECONNABORTED') return '脚本分析超过120秒，请稍后重试；草稿未被覆盖，也未提交生图或视频任务。';
  if ([message, ...details].some((v: any) => String(v).includes('validation.uploaded'))) return '上传失败：文件超过服务器上传上限或传输中断，请确认单个文件不超过100MB后重试。';
  return message;
};
const apiData = (r: any) => { if (r.data?.code && r.data.code !== 200) throw new Error(r.data.msg || '操作失败'); return r.data.data; };

async function loadProjects() {
  loading.value = true;
  try { projects.value = apiData(await axios.get('/user/creative-canvases')).items; }
  catch (e) { error.value = describeError(e); }
  finally { loading.value = false; }
}
async function openProject(id: number) {
  if (working.value || saving.value) return;
  if (dirty() && !await save()) return;
  loading.value = true; error.value = ''; selectedId.value = '';
  try {
    project.value = apiData(await axios.get(`/user/creative-canvases/${id}`));
    nodes.value = project.value.graph.nodes; edges.value = project.value.graph.edges;
    nodes.value.forEach(n => { if (n.data.kind === 'imageGen') n.data.model = canvasImageModel; });
    await nextTick(); await setViewport(project.value.graph.viewport);
    lastSaved.value = fingerprint();
  } catch (e) { error.value = describeError(e); }
  finally { loading.value = false; }
}
async function createProject() {
  if (working.value || saving.value) return;
  if (dirty() && !await save()) return;
  try { const p = apiData(await axios.post('/user/creative-canvases', { title: '未命名创作' })); await openProject(p.id); }
  catch (e) { error.value = describeError(e); }
}
async function deleteProject(p: any) {
  if (working.value || saving.value) return;
  if (!window.confirm(`确定删除画布“${p.title}”吗？画布内节点和连线将被删除，素材库与上传原文件不受影响。`)) return;
  error.value = '';
  try {
    await axios.delete(`/user/creative-canvases/${p.id}`);
    projects.value = projects.value.filter(item => item.id !== p.id);
    notice.value = '画布已删除，素材库与上传原文件未删除。';
  } catch (e) { error.value = describeError(e); }
}
async function save() {
  if (!project.value || saving.value) return false;
  saving.value = true; error.value = '';
  const payload = { title: project.value.title, graph: graph(), revision: project.value.revision };
  const snapshot = fingerprint();
  try {
    const p = apiData(await axios.put(`/user/creative-canvases/${project.value.id}`, payload));
    project.value.revision = p.revision; lastSaved.value = snapshot; notice.value = '已保存到当前账号'; return true;
  } catch (e) { error.value = describeError(e); return false; }
  finally { saving.value = false; }
}
async function back() {
  if (working.value || saving.value) return;
  if (dirty() && !await save()) return;
  project.value = null; await loadProjects();
}
function add(kind: string, data: any = {}, position?: { x: number; y: number }) {
  const target = document.querySelector('.canvas-stage')?.getBoundingClientRect();
  const point = position || (target ? screenToFlowCoordinate({ x: target.left + target.width / 2 - 130, y: target.top + 100 }) : { x: 80, y: 80 });
  const n = { id: crypto.randomUUID(), type: 'creative', position: point, data: { kind, title: nodeLabels[kind], text: '', model: kind === 'imageGen' ? canvasImageModel : defaults.value[kind === 'videoGen' ? 'video' : 'image'], duration: 10, ratio: '16:9', resolution: '720p', megapixels: 0.3, ...data } };
  if (kind === 'imageGen') n.data.model = canvasImageModel;
  if (kind === 'storyScript' && !n.data.storyPlan) n.data.storyPlan = newStoryPlan();
  if (kind === 'directorConsole' && !n.data.directorPlan) n.data.directorPlan = newDirectorPlan();
  nodes.value.push(n); selectedId.value = n.id; return n;
}

function openDirector() {
  if (!directorNode.value) return;
  const defaults = newDirectorPlan(), existing = directorNode.value.data.directorPlan || {};
  directorNode.value.data.directorPlan = { ...defaults, ...existing, bibles: { ...defaults.bibles, ...(existing.bibles || {}) }, review: { ...defaults.review, ...(existing.review || {}) }, confirmed: { ...defaults.confirmed, ...(existing.confirmed || {}) } };
  directorOpen.value = true;
}
async function planDirectorStage(stage: string) {
  if (!directorNode.value || working.value) return;
  if (!window.confirm('本步骤将调用文本模型进行一次结构化规划并计费，是否继续？')) return;
  working.value = true; error.value = '';
  const currentPlan = directorNode.value.data.directorPlan;
  try {
    const result = apiData(await axios.post('/user/creative-canvases/director-plan', { stage, plan: currentPlan }, { timeout: stage === 'review' ? 600000 : 120000 }));
    directorNode.value.data.directorPlan = result.plan || currentPlan;
    await save();
  } catch (e) { error.value = describeError(e); }
  finally { working.value = false; }
}
async function materializeDirector() {
  if (!directorNode.value) return;
  try {
    validateDirectorPlan(directorNode.value.data.directorPlan, 'ready');
    const made = materializeDirectorPlan(directorNode.value.data.directorPlan, { x: directorNode.value.position.x + 440, y: directorNode.value.position.y });
    nodes.value.push(...made.nodes); edges.value.push(...made.edges);
    directorOpen.value = false; await save(); await nextTick(); fitView({ padding: .15 });
  } catch (e) { error.value = describeError(e); }
}

function openStoryPlanner() {
  if (!storyNode.value) return;
  storyNode.value.data.storyPlan ||= newStoryPlan();
  storyStage.value = storyNode.value.data.storyPlan.stage || 'shots';
  storyPlannerOpen.value = true;
}
function normalizeShots(items: any[]) {
  return items.map((s:any) => ({
    ...s,
    shotSize:s.shot_size || s.shotSize || '',
    startState:s.start_state || s.startState || '',
    endState:s.end_state || s.endState || '',
    beats:s.beats || [],
    assetIds:s.asset_ids || s.assetIds || [],
    speechLines:Array.isArray(s.speech_lines) ? s.speech_lines : Array.isArray(s.speechLines) ? s.speechLines : (String(s.speech || '').trim() ? [{type:'voiceover',speaker:'待确认',content:String(s.speech)}] : []),
    confirmed:false,
  }));
}
async function planStoryStage(stage: 'shots'|'assets'|'prompts') {
  const owner = storyNode.value || nodes.value.find(n => n.data.kind === 'storyScript');
  if (working.value) return;
  if (!owner) {
    error.value = '未找到脚本节点，请先打开或添加“脚本分析”节点。';
    return;
  }
  const plan = owner.data.storyPlan;
  if (!window.confirm('本步骤将调用文本模型进行一次结构化规划并计费，是否继续？')) return;
  working.value = true; error.value = '';
  storyPlanningStatus.value = stage === 'shots'
    ? '正在建立声音账本、识别视觉拍点并拆分镜头，通常需要约1分钟，最长等待120秒…'
    : stage === 'assets'
      ? '正在扫描角色、场景、道具及连续状态资产，最长等待120秒…'
      : '正在按已选模型结构合成每镜提示词，最长等待120秒…';
  try {
    const submittedShots=(plan.shots || []).map((shot:any)=>({...shot,speech_lines:shot.speechLines || []}));
    const result = apiData(await axios.post('/user/creative-canvases/story-plan', { stage, prompt_target:plan.promptTarget || 'seedance', script:plan.script, style:plan.style || '', asset_candidates:plan.assetCandidates || [], assets:plan.assets || [], shots:submittedShots, confirmed:plan.confirmed }, { timeout: 120000 }));
    if (stage === 'shots') { plan.shots = normalizeShots(result.shots || []); plan.assetCandidates=result.continuity_assets || []; plan.assets=[]; plan.confirmed={shots:false,assets:false,prompts:false}; }
    if (stage === 'assets') {
      plan.assets = (result.assets || []).map((a:any)=>({...a,shotIds:a.shot_ids || a.shotIds || [],url:a.url || ''}));
      const refs = new Map((result.shots || []).map((s:any)=>[s.id,s.asset_ids || []]));
      plan.shots = plan.shots.map((s:any)=>({...s,assetIds:refs.get(s.id) || s.assetIds || [],prompt:'',confirmed:false}));
      plan.confirmed.assets=false; plan.confirmed.prompts=false;
    }
    if (stage === 'prompts') {
      const prompts = new Map((result.shots || []).map((s:any)=>[s.id,s.prompt]));
      plan.shots = plan.shots.map((s:any)=>({...s,prompt:prompts.get(s.id) || s.prompt || '',confirmed:false}));
      plan.confirmed.prompts=false;
    }
    plan.stage=stage; storyStage.value=stage; await save();
  } catch(e) { error.value=describeError(e); }
  finally { working.value=false; storyPlanningStatus.value=''; }
}
async function confirmShots() {
  const plan=storyPlan.value;
  try { validateStoryStage(plan,'assets'); } catch(e) { error.value=describeError(e); return; }
  plan.confirmed.shots=true; await planStoryStage('assets');
}
function addSpeechLine(shot:any) {
  shot.speechLines ||= [];
  shot.speechLines.push({type:'dialogue',speaker:'角色名',content:''});
  invalidateStoryPlan(storyPlan.value,'shots');
}
function removeSpeechLine(shot:any,index:number) {
  shot.speechLines.splice(index,1);
  invalidateStoryPlan(storyPlan.value,'shots');
}
function removeStoryShot(shot:any) {
  if(!window.confirm(`删除镜头“${shot.id}”？`))return;
  storyPlan.value.shots=storyPlan.value.shots.filter((item:any)=>item.id!==shot.id);
  invalidateStoryPlan(storyPlan.value,'shots');
}
async function setAssetImage(asset:any,event:Event) {
  const url=(event.target as HTMLSelectElement).value; if (url) asset.url=url;
}
async function uploadStoryAsset(asset:any,event:Event) {
  const input=event.target as HTMLInputElement, file=input.files?.[0]; if(!file)return;
  working.value=true; error.value='';
  try { const form=new FormData(); form.append('file',file); const saved=apiData(await axios.post('/user/creative-canvases/upload',form)); asset.url=saved.url; await save(); }
  catch(e){error.value=describeError(e);} finally{working.value=false;input.value='';}
}
function addStoryAsset(kind='prop') {
  const roles:any={character:'identity',scene:'environment',prop:'appearance'};
  storyPlan.value.assets.push({id:`a-${crypto.randomUUID().slice(0,8)}`,name:'新资产',kind,role:roles[kind],description:'',prompt:'',shotIds:[],url:'',status:'待准备'});
  storyPlan.value.confirmed.assets=false; storyPlan.value.confirmed.prompts=false;
}
function removeStoryAsset(asset:any) {
  if(!window.confirm(`删除资产“${asset.name}”？镜头中的对应引用也会移除。`))return;
  storyPlan.value.assets=storyPlan.value.assets.filter((item:any)=>item.id!==asset.id);
  storyPlan.value.shots.forEach((shot:any)=>{shot.assetIds=(shot.assetIds||[]).filter((id:string)=>id!==asset.id);shot.prompt='';shot.confirmed=false;});
  storyPlan.value.confirmed.assets=false; storyPlan.value.confirmed.prompts=false;
}
async function submitStoryAsset(asset:any) {
  if(!String(asset.prompt||'').trim())throw new Error(`${asset.name}缺少生图提示词。`);
  asset.requestId=crypto.randomUUID();asset.status='生成中';
  if(!await save())throw new Error('资产生成尚未提交：画布保存失败。');
  const result=apiData(await axios.post('/user/image-studio/generate',{prompt:asset.prompt,model:canvasImageModel,reference_urls:[],reference_mode:'separate',size:'1536x1024',aspect_ratio:'16:9',client_request_id:asset.requestId},{timeout:600000}));
  const url=result.images?.[0]?.url||result.url||'';
  if(url){asset.url=url;asset.status='已完成';}else asset.status=result.status||'处理中';
  await save();
}
async function generateStoryAsset(asset:any) {
  if(working.value||asset.url)return;
  if(!window.confirm(`将调用默认生图模型生成“${asset.name}”并计费，是否继续？`))return;
  working.value=true;error.value='';
  try{await submitStoryAsset(asset);}catch(e){asset.status='生成失败';error.value=describeError(e);await saveAfterError();}finally{working.value=false;}
}
async function generateAllStoryAssets() {
  const pending=storyPlan.value.assets.filter((asset:any)=>!asset.url&&!asset.requestId);
  if(!pending.length){notice.value='没有待生成资产。';return;}
  if(!window.confirm(`将按顺序生成 ${pending.length} 个资产并计费，遇到失败即停止。是否继续？`))return;
  working.value=true;error.value='';
  try{for(const asset of pending)await submitStoryAsset(asset);notice.value=`已提交并保存 ${pending.length} 个资产任务。`;}
  catch(e){error.value=describeError(e);await saveAfterError();}finally{working.value=false;}
}
async function refreshStoryAsset(asset:any) {
  if(working.value||!asset.requestId)return;working.value=true;error.value='';
  try{const result=apiData(await axios.get(`/user/image-studio/results/${asset.requestId}`));const url=result.images?.[0]?.url||result.url||'';if(url){asset.url=url;asset.status='已完成';}else asset.status=result.status||'处理中';await save();}
  catch(e){error.value=describeError(e);}finally{working.value=false;}
}
async function confirmAssets() {
  const plan=storyPlan.value;
  try { validateStoryStage(plan,'prompts'); if(plan.assets.some((a:any)=>!a.url)) throw new Error('请先为全部必要资产上传或复用图片。'); } catch(e){error.value=describeError(e);return;}
  plan.confirmed.assets=true; plan.stage='prompts'; storyStage.value='prompts'; await save();
}
function changeStoryPromptTarget(event: Event) {
  const plan=storyPlan.value, target=(event.target as HTMLSelectElement).value;
  if(plan.promptTarget===target)return;
  plan.promptTarget=target;
  plan.shots.forEach((shot:any)=>{shot.prompt='';shot.confirmed=false;});
  plan.confirmed.prompts=false;
}
async function createStoryNodes() {
  const plan=storyPlan.value;
  plan.shots.forEach((s:any)=>s.confirmed=!!String(s.prompt||'').trim()); plan.confirmed.prompts=plan.shots.every((s:any)=>s.confirmed);
  try {
    const made=materializeStoryPlan(plan,{x:storyNode.value!.position.x+440,y:storyNode.value!.position.y});
    const batchId=crypto.randomUUID(); made.nodes.forEach((n:any)=>{if(n.data.kind==='videoGen')n.data.storyBatchId=batchId;});
    nodes.value.push(...made.nodes); edges.value.push(...made.edges); await save(); storyPlannerOpen.value=false; await nextTick(); fitView({padding:.15});
  } catch(e){error.value=describeError(e);}
}
async function submitStoryBatch() {
  const batchIds=new Set(nodes.value.filter(n=>n.data.kind==='videoGen'&&n.data.storyBatchId).map(n=>n.data.storyBatchId));
  const pending=nodes.value.filter(n=>n.data.kind==='videoGen'&&batchIds.has(n.data.storyBatchId)&&n.data.confirmed&&!n.data.taskId&&!n.data.submissionStarted);
  if(!pending.length){notice.value='没有待提交的已确认镜头。';return;}
  if(!window.confirm(`将按顺序提交 ${pending.length} 个视频任务并计费；遇到失败即停止。是否继续？`))return;
  working.value=true; error.value='';
  try {
    for (const node of pending) {
      const input=generationInput(node,nodes.value,edges.value);
      node.data.submittedPrompt=input.prompt; node.data.submittedModel=node.data.model; node.data.submissionStarted=true; node.data.status='提交中';
      node.data.submittedReferenceImages=input.pictures.map((p:any,index:number)=>({picture:index+1,title:p.title,url:p.url}));
      node.data.submittedReferenceAudios=input.audios.map((a:any,index:number)=>({audio:index+1,title:a.title,url:a.url,voiceId:a.voiceId}));
      if(!await save()) throw new Error('批量提交已停止：当前进度保存失败。');
      const result=apiData(await axios.post('/user/animated-storybook-video/shot-video',{prompt:input.prompt,model:node.data.model,image_url:input.pictures[0].url,duration:Number(node.data.duration),aspect_ratio:node.data.ratio,resolution:node.data.resolution||'720p',audio:false,reference_images:input.pictures.map((p:any)=>p.url),reference_audios:input.audios.map((a:any)=>a.url)},{timeout:600000}));
      node.data.taskId=result.task_id||result.id; node.data.rawTaskId=result.raw_task_id||node.data.taskId; node.data.status='已提交';
      if(!node.data.taskId)throw new Error(`${node.data.title} 未返回任务编号，批量提交已停止。`);
      await save();
    }
    notice.value=`已顺序提交 ${pending.length} 个任务，不会自动轮询。`;
  } catch(e){error.value=describeError(e);await saveAfterError();} finally{working.value=false;}
}
function connect(c: Connection) {
  connectingSource.value = '';
  if (!canConnect(c, edges.value)) { error.value = '不能重复连接、连接自身或形成循环。'; return; }
  edges.value.push({ ...c, id: crypto.randomUUID() } as CanvasEdge);
}
function duplicate() {
  const n = selected.value; if (!n) return;
  const data = JSON.parse(JSON.stringify(n.data));
  delete data.taskId; delete data.rawTaskId; delete data.requestId; delete data.status; delete data.submissionStarted;
  const copy = add(data.kind, { ...data, title: `${data.title} 副本` }, { x: n.position.x + 420, y: n.position.y + 50 });
  for (const e of edges.value.filter(e => e.target === n.id)) connect({ source: e.source, target: copy.id, sourceHandle: null, targetHandle: null });
}
function remove() {
  if (!selected.value || working.value) return;
  const id = selectedId.value;
  nodes.value = nodes.value.filter(n => n.id !== id); edges.value = edges.value.filter(e => e.source !== id && e.target !== id); selectedId.value = '';
}
async function regenerateVideo() {
  const n=selected.value;
  if (working.value || n?.data.kind !== 'videoGen') return;
  n.data.taskHistory ||= [];
  n.data.taskHistory.push({
    taskId:n.data.taskId,
    rawTaskId:n.data.rawTaskId,
    submittedModel:n.data.submittedModel,
    submittedPrompt:n.data.submittedPrompt,
    status:n.data.status,
    megapixels:n.data.submittedMegapixels ?? n.data.megapixels,
    savedAt:new Date().toISOString(),
  });
  delete n.data.taskId; delete n.data.rawTaskId; delete n.data.requestId;
  delete n.data.status; delete n.data.submissionStarted;
  if (!await save()) return;
  await generate();
}
async function regenerateImage() {
  const n = selected.value;
  if (working.value || n?.data.kind !== 'imageGen') return;
  n.data.taskHistory ||= [];
  n.data.taskHistory.push({
    requestId: n.data.requestId,
    submittedModel: n.data.submittedModel,
    submittedPrompt: n.data.submittedPrompt,
    status: n.data.status,
    savedAt: new Date().toISOString(),
  });
  delete n.data.requestId; delete n.data.taskId; delete n.data.rawTaskId;
  delete n.data.status; delete n.data.submissionStarted;
  if (!await save()) return;
  await generate();
}
async function upscaleVideo() {
  const n = selected.value;
  if (working.value || n?.data.kind !== 'upscaleGen') return;
  working.value = true; error.value = '';
  try {
    const input = upscaleInput(n, nodes.value, edges.value);
    n.data.targetResolution = n.data.targetResolution === '2K' ? '2K' : '1K';
    n.data.status = '等待处理'; n.data.sourceVideoUrl = input.url;
    if (!await save()) throw new Error('超分尚未开始：请先解决画布保存问题。');
    const result = apiData(await axios.post('/user/animated-storybook-video/shot-upscale', {
      video_url: input.url,
      target_resolution: n.data.targetResolution,
    }));
    n.data.upscaleTaskId = String(result.task_id || '');
    n.data.status = result.status === 'processing' ? '超分处理中' : '等待处理';
    if (!n.data.upscaleTaskId) throw new Error('超分服务未返回任务编号。');
    await save(); notice.value = '超分任务已提交，可以离开画布；稍后回来刷新结果。';
  } catch (e) { error.value = describeError(e); if (n) n.data.status = '超分失败'; await saveAfterError(); }
  finally { working.value = false; }
}
function addUpscaleResult(n: CanvasNode, url: string) {
  const target = n.data.targetResolution === '2K' ? '2K' : '1K';
  const existing = edges.value.filter(e => e.source === n.id).map(e => nodes.value.find(item => item.id === e.target));
  if (!existing.some(item => item?.data.url === url)) {
    const output = add('video', { title: `${n.data.title} · ${target}结果`, url, role: `${target}超分` }, { x: n.position.x + 420, y: n.position.y });
    connect({ source: n.id, target: output.id, sourceHandle: null, targetHandle: null });
  }
  selectedId.value = n.id;
}
async function refreshUpscaleResult() {
  const n = selected.value;
  if (working.value || n?.data.kind !== 'upscaleGen' || !n.data.upscaleTaskId) return;
  working.value = true; error.value = '';
  try {
    const result = apiData(await axios.get(`/user/animated-storybook-video/shot-upscale/${n.data.upscaleTaskId}`));
    n.data.targetResolution = result.target_resolution === '2K' ? '2K' : '1K';
    if (result.status === 'completed') {
      const url = String(result.url || '');
      if (!url) throw new Error('超分任务已完成，但未返回视频地址。');
      n.data.upscaledUrl = url; n.data.status = `${n.data.targetResolution} 已完成`; addUpscaleResult(n, url);
      notice.value = '本地 Real-ESRGAN 超分已完成。';
    } else if (result.status === 'failed') {
      n.data.status = '超分失败'; throw new Error(result.error_message || '本地超分任务失败。');
    } else {
      n.data.status = result.status === 'processing' ? '超分处理中' : '等待处理';
      notice.value = n.data.status;
    }
    await save();
  } catch (e) { error.value = describeError(e); await saveAfterError(); }
  finally { working.value = false; }
}
async function regenerateUpscale() {
  const n = selected.value;
  if (working.value || n?.data.kind !== 'upscaleGen') return;
  n.data.taskHistory ||= [];
  n.data.taskHistory.push({ taskId: n.data.upscaleTaskId, sourceVideoUrl: n.data.sourceVideoUrl, upscaledUrl: n.data.upscaledUrl, status: n.data.status, savedAt: new Date().toISOString() });
  delete n.data.upscaleTaskId; delete n.data.upscaledUrl; delete n.data.status;
  if (!await save()) return;
  await upscaleVideo();
}
async function upload(event: Event) {
  const input = event.target as HTMLInputElement;
  const files = Array.from(input.files || []); working.value = true; error.value = '';
  try {
    for (const file of files) {
      const kind = file.type.startsWith('image/') ? 'image' : file.type.startsWith('video/') ? 'video' : file.type.startsWith('audio/') ? 'audio' : '';
      if (!kind) throw new Error('请选择图片、视频或音频。');
      if (file.size > 100 * 1024 * 1024) throw new Error('单个文件不能超过100MB。');
      const form = new FormData(); form.append('file', file);
      const asset = apiData(await axios.post('/user/creative-canvases/upload', form));
      const target = nodes.value.find(n => n.id === uploadTarget.value);
      if (target) { target.data = { kind, title: file.name, url: asset.url, role: '参考' }; uploadTarget.value = ''; }
      else add(kind, { title: file.name, url: asset.url });
    }
    await save();
  } catch (e) { error.value = describeError(e); }
  finally { working.value = false; input.value = ''; }
}
async function resolveFishVoiceSample() {
  const n = selected.value;
  if (working.value || n?.data.kind !== 'audio') return;
  const voiceId = String(n.data.voiceId || '').trim();
  if (!voiceId) { error.value = '请先填写 Fish Audio 音色 ID。'; return; }
  working.value = true; error.value = '';
  try {
    const sample = apiData(await axios.post('/user/creative-canvases/fish-voice-sample', { voice_id: voiceId }));
    n.data.voiceId = sample.voice_id; n.data.url = sample.url; n.data.role = '音色参考'; n.data.status = '示例已就绪';
    if (!n.data.title || n.data.title === nodeLabels.audio) n.data.title = sample.name;
    await save();
  } catch (e) { error.value = describeError(e); }
  finally { working.value = false; }
}
async function loadMaterials(page = 1) {
  materialsOpen.value = true; loading.value = true;
  try {
    const data = apiData(await axios.get('/user/content-materials', { params: { status: 'library', q: materialQuery.value, page, per_page: 20 } }));
    materials.value = data.items; materialPage.value = page; materialLastPage.value = data.pagination.last_page;
  } catch (e) { error.value = describeError(e); }
  finally { loading.value = false; }
}
function useMaterial(m: any) {
  if (m.content_type === 'video' && m.media_url) add('video', { title: m.title, url: m.media_url, materialId: m.id });
  else if (m.cover_url || m.media_url) add('image', { title: m.title, url: m.cover_url || m.media_url, materialId: m.id });
  else add('text', { title: m.title, text: m.cleaned_text || m.transcript || m.original_text || '', materialId: m.id });
  materialsOpen.value = false;
}
async function archive() {
  const n = selected.value; if (!n || working.value) return;
  working.value = true;
  try {
    if (n.data.materialId) { notice.value = '该素材已经在素材库中'; return; }
    const data = apiData(await axios.post('/user/content-materials', { source_platform: 'manual', title: n.data.title,
      content_type: n.data.kind === 'video' ? 'video' : n.data.kind === 'image' ? 'image_text' : 'text',
      original_text: n.data.text || '', media_url: n.data.url || null, cover_url: n.data.kind === 'image' ? n.data.url : null }));
    n.data.materialId = data.id;
    await axios.post(`/user/content-materials/${data.id}/review`, { status: 'library' });
    await save(); notice.value = '已收入素材库';
  } catch (e) { error.value = describeError(e); }
  finally { working.value = false; }
}
function addResults(parent: CanvasNode, data: any) {
  const urls = parent.data.kind === 'imageGen' ? (data.images || []).map((i: any) => i.url) : [data.video_url || data.url].filter(Boolean);
  for (const [i, url] of urls.entries()) {
    const existing = edges.value.filter(e => e.source === parent.id).map(e => nodes.value.find(n => n.id === e.target));
    if (existing.some(n => n?.data.url === url)) continue;
    const result = add(parent.data.kind === 'imageGen' ? 'image' : 'video', { title: `${parent.data.title} · 结果`, url, text: parent.data.submittedPrompt, role: parent.data.kind === 'imageGen' ? '首帧' : '' }, { x: parent.position.x + 420, y: parent.position.y + existing.length * 380 + i * 20 });
    connect({ source: parent.id, target: result.id, sourceHandle: null, targetHandle: null });
  }
  selectedId.value = parent.id;
  parent.data.status = urls.length ? '已完成' : (data.status || data.result_status || '处理中');
  if (data.error_message) error.value = data.error_message;
}
async function generate() {
  const n = selected.value; if (!n || working.value) return;
  error.value = '';
  try {
    if (n.data.kind === 'imageGen' && !canvasImageModels.some(m => m.model === n.data.model)) n.data.model = canvasImageModel;
    const input = generationInput(n, nodes.value, edges.value);
    if (!n.data.model) throw new Error('请先选择已配置的模型。');
    if (n.data.requestId || n.data.taskId || n.data.submissionStarted) throw new Error('此节点已有提交记录。请刷新结果；如连接中断且无任务编号，请先核对生成记录。');
    if (!window.confirm(`将调用 ${n.data.model} 生成一次，按现有服务规则计费。是否提交？`)) return;
    working.value = true;
    n.data.submittedPrompt = input.prompt; n.data.submittedModel = n.data.model; n.data.submittedMegapixels = Number(n.data.megapixels ?? 0.3);
    n.data.submittedReferenceImages = input.pictures.map((p: any, index: number) => ({ picture: index + 1, title: p.title, url: p.url }));
    n.data.submittedReferenceAudios = input.audios.map((a: any, index: number) => ({ audio: index + 1, title: a.title, url: a.url, voiceId: a.voiceId }));
    n.data.status = '提交中';
    if (n.data.kind === 'imageGen') n.data.requestId = crypto.randomUUID();
    n.data.submissionStarted = true;
    if (!await save()) { delete n.data.requestId; delete n.data.submissionStarted; throw new Error('任务尚未提交：请先解决画布保存问题。'); }
    let result;
    if (n.data.kind === 'imageGen') {
      result = apiData(await axios.post('/user/image-studio/generate', { prompt: input.prompt, model: n.data.model,
        reference_urls: input.pictures.map((p: any) => p.url), reference_mode: 'separate',
        size: n.data.ratio === '9:16' ? '1024x1536' : n.data.ratio === '1:1' ? '1024x1024' : '1536x1024',
        aspect_ratio: n.data.ratio, client_request_id: n.data.requestId }, { timeout: 600000 }));
    } else {
      result = apiData(await axios.post('/user/animated-storybook-video/shot-video', {
        prompt: input.prompt, model: n.data.model, image_url: input.pictures[0].url, duration: Number(n.data.duration),
        aspect_ratio: n.data.ratio, resolution: videoResolutionOptions(n.data.model).includes(n.data.resolution) ? n.data.resolution : (videoResolutionOptions(n.data.model)[0] || n.data.resolution), audio: false,
        reference_images: input.pictures.map((p:any)=>p.url),
        reference_audios: input.audios.map((a:any)=>a.url),
        ...(n.data.model === 'minimax-h3-comfy' ? {h3_mode:'reference',h3_megapixels:Number(n.data.megapixels ?? 0.3),reference_audios:[],reference_videos:[]} : {}),
      }, { timeout: 600000 }));
      n.data.taskId = result.task_id || result.id;
      n.data.rawTaskId = result.raw_task_id || n.data.taskId;
    }
    addResults(n, result); await save(); notice.value = '任务已提交；需要时点击刷新结果，不会自动轮询。';
  } catch (e) { error.value = describeError(e); if (n) n.data.status = '请检查任务状态'; await saveAfterError(); }
  finally { working.value = false; }
}
async function saveAfterError() { const message = error.value; await save(); error.value = message; }
async function refreshResult() {
  const n = selected.value; if (!n || working.value) return;
  working.value = true; error.value = '';
  try {
    const result = n.data.requestId
      ? apiData(await axios.get(`/user/image-studio/results/${n.data.requestId}`))
      : apiData(await axios.post('/user/animated-storybook-video/shot-video/status', { task_id: n.data.rawTaskId || n.data.taskId, model: n.data.submittedModel || n.data.model }));
    addResults(n, result); await save();
  } catch (e) { error.value = describeError(e); }
  finally { working.value = false; }
}
function exportGraph() {
  const blob = new Blob([JSON.stringify({ title: project.value.title, ...graph() }, null, 2)], { type: 'application/json' });
  const url = URL.createObjectURL(blob); const a = document.createElement('a'); a.href = url; a.download = '鲸贝创作画布.json'; a.click(); URL.revokeObjectURL(url);
}
function beforeUnload(e: BeforeUnloadEvent) { if (dirty() || working.value) { e.preventDefault(); e.returnValue = ''; } }
onBeforeRouteLeave(async () => { if (working.value) { error.value = '任务提交中，请稍后离开。'; return false; } return !dirty() || await save(); });
onBeforeUnmount(() => { window.removeEventListener('beforeunload', beforeUnload); window.removeEventListener('resize', resize); });
onMounted(async () => {
  window.addEventListener('resize', resize);
  window.addEventListener('beforeunload', beforeUnload);
  await loadProjects();
  const requestedProject = Number(router.currentRoute.value.query.project);
  if (Number.isInteger(requestedProject) && requestedProject > 0) await openProject(requestedProject);
  try { const data = apiData(await axios.get('/user/creative-canvases/models')); models.value = data.items; defaults.value = { image: data.default_image || '', video: 'minimax-h3-comfy' }; }
  catch (e) { error.value = describeError(e); }
});
</script>

<template>
  <section class="creative-workspace" tabindex="0" @keydown="edgeKeydown">
    <header class="workspace-header">
      <div class="heading"><button aria-label="返回鲸贝工作台" @click="router.push('/')"><FolderOpen :size="17" /></button><button v-if="project" aria-label="返回项目" :disabled="working" @click="back"><ArrowLeft :size="18" /></button><strong v-if="!project">创作画布</strong><input v-if="project" v-model="project.title" maxlength="120" aria-label="项目名称" /></div>
      <div class="header-actions"><button v-if="project" :disabled="saving" @click="exportGraph"><Download :size="15" />导出</button><button v-if="project" class="primary" :disabled="saving" @click="save"><Save :size="15" />{{ saving ? '保存中' : '保存' }}</button><button v-else class="primary" :disabled="loading" @click="createProject"><Plus :size="16" />新建画布</button></div>
    </header>
    <div v-if="error" role="alert" class="message error">{{ error }}<button aria-label="关闭错误" @click="error = ''"><X :size="14" /></button></div>
    <div v-else-if="notice" role="status" class="message">{{ notice }}</div>
    <div v-if="!project" class="project-list">
      <p>把参考素材、提示词、首帧与视频放在一起。编辑和保存不调用生成模型。</p>
      <p v-if="loading">正在读取项目…</p>
      <div v-else-if="!projects.length" class="empty-state"><FolderOpen :size="32" /><h2>开始你的第一个创作项目</h2><p>上传角色与场景 → 连接首帧生成 → 生成视频 → 比较结果</p><button class="primary" @click="createProject">新建画布</button></div>
      <div v-else class="project-grid"><article v-for="p in projects" :key="p.id" class="project-card"><button class="project-open" @click="openProject(p.id)"><FolderOpen :size="22" /><strong>{{ p.title }}</strong><span>{{ new Date(p.updated_at).toLocaleString() }}</span></button><button class="project-delete" aria-label="删除画布" title="删除画布" @click.stop="deleteProject(p)"><Trash2 :size="15" />删除</button></article></div>
    </div>
    <template v-else>
      <nav class="canvas-tools" aria-label="画布工具">
        <button v-if="selectedEdgeId" :disabled="working" @click="disconnectSelectedEdge"><X :size="15" />取消选中连线</button>
        <button @click="add('directorConsole', { title: '导演台', directorPlan: newDirectorPlan() })"><Clapperboard :size="15" />导演台</button><button @click="add('storyScript', { title: '脚本分析', storyPlan: newStoryPlan() })"><ScrollText :size="15" />脚本分析</button><button @click="add('text')"><Type :size="15" />文本</button><button @click="add('audio')"><Music :size="15" />音频节点</button>
        <label class="upload-button"><Upload :size="15" />上传素材<input type="file" multiple accept="image/png,image/jpeg,image/webp,video/mp4,video/webm,video/quicktime,audio/mpeg,audio/wav,audio/mp4" :disabled="working" @change="upload" /></label>
        <button @click="loadMaterials()"><FolderOpen :size="15" />素材库</button>
        <button @click="add('imageGen')"><Image :size="15" />生图节点</button><button @click="add('videoGen')"><Video :size="15" />视频节点</button><button @click="add('upscaleGen')"><Maximize :size="15" />超分节点</button>
        <button aria-label="适应全部节点" @click="fitView({ padding: 0.2 })"><Maximize :size="15" /></button>
      </nav>
      <div class="canvas-layout">
        <div class="canvas-stage">
          <VueFlow id="whalebay-creative" v-model:nodes="nodes" v-model:edges="edges" :node-types="nodeTypes" :min-zoom="0.1" :max-zoom="4" :delete-key-code="null" @edge-click="selectEdge" @connect="connect" @connect-start="connectingSource = $event.handleType === 'source' ? ($event.nodeId || '') : ''" @connect-end="endConnection" @node-click="selectedId = $event.node.id; selectedEdgeId = ''; nextMenu = null" @pane-click="selectedId = ''; selectedEdgeId = ''">
            <Background :gap="48" variant="lines" pattern-color="#292827" :line-width="1" /><Controls :show-interactive="false" />
          </VueFlow>
          <div v-if="!nodes.length" class="canvas-hint">从底部上传素材或添加节点<br />拖动节点两侧圆点建立引用关系</div>
        </div>
        <aside v-if="selected" class="inspector" :style="inspectorPosition">
          <div class="inspector-title"><strong>{{ nodeLabels[selected.data.kind] }}</strong><button aria-label="关闭编辑面板" @click="selectedId = ''"><X :size="17" /></button></div>
          <template v-if="selected.data.kind === 'directorConsole'">
            <p>脚本、声音账本、资产、分镜与模型提示词统一规划；确认后再加入画布。</p>
            <button class="primary full" @click="openDirector"><Clapperboard :size="15" />打开导演台</button>
          </template>
          <template v-if="selected.data.kind === 'storyScript'">
            <p>通用故事拆镜：确认镜头 → 准备资产 → 合成 Seedance 提示词。</p>
            <button class="primary full" @click="openStoryPlanner">打开三步工作区</button>
            <button v-if="selected.data.storyPlan?.confirmed?.prompts" @click="submitStoryBatch"><Play :size="15" />批量提交待生成镜头</button>
          </template>
          <label v-if="selected.data.kind === 'image'">图片用途<select v-model="selected.data.role"><option value="参考">参考</option><option value="角色">角色</option><option value="场景">场景</option><option value="道具">道具</option><option value="首帧">首帧</option></select></label>
          <template v-if="selected.data.kind === 'audio'">
            <label>Fish Audio 音色 ID<input v-model="selected.data.voiceId" placeholder="填写 reference_id 后获取示例音频" /></label>
            <button class="primary" :disabled="working || !String(selected.data.voiceId || '').trim()" @click="resolveFishVoiceSample"><Music :size="15" />获取音色示例</button>
            <p>也可以直接上传 MP3、WAV 或 M4A。连接视频节点后，音频按连线顺序对应 @音频1、@音频2……</p>
          </template>
          <label v-if="['text', 'imageGen', 'videoGen'].includes(selected.data.kind)">提示词 / 正文<textarea v-model="selected.data.text" rows="7" placeholder="精确描述当前画面或动作；可从左侧连接文本节点。" /></label>
          <template v-if="['imageGen', 'videoGen'].includes(selected.data.kind)">
            <label v-if="selected.data.kind === 'imageGen'">模型<select v-model="selected.data.model"><option v-for="m in canvasImageModels" :key="m.model" :value="m.model">{{ m.label }}</option></select></label>
            <label v-else>模型<select :value="selected.data.model" @change="changeVideoModel"><option value="">请选择模型</option><option v-for="m in modelOptions" :key="m.model" :value="m.model">{{ m.label || m.model }}</option><option v-if="selected.data.model && !modelOptions.some(m => m.model === selected!.data.model)" :value="selected.data.model" disabled>{{ selected.data.model }}（请切换模型）</option></select></label>
            <label>画幅<select v-model="selected.data.ratio"><option>16:9</option><option>9:16</option><option>1:1</option></select></label>
            <template v-if="selected.data.kind === 'videoGen'"><label>时长（秒）<input v-model.number="selected.data.duration" type="number" min="2" max="15" /></label><label v-if="selected.data.model === 'minimax-h3-comfy'">百万像素<select :value="selected.data.megapixels ?? 0.3" @change="selected.data.megapixels = Number(($event.target as HTMLSelectElement).value)"><option :value="0.3">0.3 · 抽卡</option><option :value="0.5">0.5</option><option :value="0.7">0.7 · 正式</option><option :value="1.0">1.0 · 高清</option></select></label><details v-else-if="selectedVideoResolutions.length" class="video-settings"><summary>视频设置</summary><label>清晰度<select v-model="selected.data.resolution"><option v-for="resolution in selectedVideoResolutions" :key="resolution" :value="resolution">{{ resolution }}</option></select></label></details><p>{{ selected.data.model === 'minimax-h3-comfy' ? '百万像素按本地分辨率选择器计算，32倍数对齐；暂不传入音频。' : '云端清晰度按当前模型能力提供。' }}图片按连线顺序对应 @图片1…，音频按连线顺序对应 @音频1…。</p></template>
            <details class="references"><summary>输入引用 · {{ incoming.length }} 项</summary><p v-if="!incoming.length">暂无输入，可连接图片、音频和文本。</p><div v-for="n in incoming" :key="n.id"><span>{{ inputReferenceLabel(n) }} · {{ n.data.title }} · {{ n.data.role || nodeLabels[n.data.kind] }}</span><button aria-label="移除此引用" @click="edges = edges.filter(e => !(e.source === n.id && e.target === selectedId))"><X :size="13" /></button></div></details>
            <p class="help">点击生成会产生模型费用。不会自动执行下游节点；新版本请复制此节点。</p>
            <button v-if="!selected.data.taskId && !selected.data.requestId" class="primary full" :disabled="working || selected.data.submissionStarted" @click="generate"><Play :size="15" />{{ working ? '处理中…' : selected.data.submissionStarted ? '提交记录待核对' : '提交一次生成' }}</button>
            <div v-else class="result-actions"><button class="primary" :disabled="working" @click="refreshResult"><RefreshCw :size="15" />刷新结果</button><button v-if="selected.data.kind === 'imageGen'" :disabled="working" @click="regenerateImage"><Play :size="15" />重新生成</button><button v-if="selected.data.kind === 'videoGen' && selected.data.taskId" :disabled="working" @click="regenerateVideo"><Play :size="15" />重新生成</button></div>
            <small v-if="selected.data.kind === 'videoGen' && selected.data.taskId">重新生成会在当前节点写入新任务ID，旧任务ID保留在历史记录；已有视频结果节点不删除。</small>
          </template>
          <template v-if="selected.data.kind === 'upscaleGen'">
            <label>输出清晰度<select :value="selected.data.targetResolution || '1K'" :disabled="!!selected.data.upscaleTaskId" @change="selected.data.targetResolution = ($event.target as HTMLSelectElement).value"><option value="1K">1K · 默认（更快）</option><option value="2K">2K · 更高清（更慢）</option></select></label>
            <details class="references"><summary>输入引用 · {{ incoming.length }} 项</summary><p v-if="!incoming.length">请连接一个已经生成或上传的视频节点。</p><div v-for="(n, i) in incoming" :key="n.id"><span>{{ i + 1 }}. {{ n.data.title }} · {{ n.data.role || nodeLabels[n.data.kind] }}</span><button aria-label="移除此引用" @click="edges = edges.filter(e => !(e.source === n.id && e.target === selectedId))"><X :size="13" /></button></div></details>
            <button v-if="!selected.data.upscaleTaskId" class="primary full" :disabled="working" @click="upscaleVideo"><Maximize :size="15" />提交超分至 {{ selected.data.targetResolution || '1K' }}</button>
            <div v-else class="result-actions"><button class="primary" :disabled="working" @click="refreshUpscaleResult"><RefreshCw :size="15" />{{ working ? '查询中…' : '刷新超分结果' }}</button><button v-if="['1K 已完成','2K 已完成','超分失败'].includes(selected.data.status)" :disabled="working" @click="regenerateUpscale"><Play :size="15" />重新超分</button></div>
            <small v-if="selected.data.upscaleTaskId">任务ID：{{ selected.data.upscaleTaskId }} · {{ selected.data.status }}</small>
            <small>使用本机 Video2X + Real-ESRGAN；任务在后台运行，退出画布后仍可回来刷新结果。</small>
          </template>
          <a v-if="selected.data.url" :href="selected.data.url" target="_blank" rel="noopener noreferrer">打开 / 下载原文件</a>
        </aside>
        <div v-if="selected" class="node-actions" :style="toolbarPosition"><button :disabled="working" @click="duplicate"><Copy :size="15" />复制</button><button :disabled="working" @click="remove"><Trash2 :size="15" />删除</button><label v-if="['image', 'imageGen'].includes(selected.data.kind) && !selected.data.submissionStarted" class="upload-button"><Upload :size="15" />上传图片<input type="file" accept="image/png,image/jpeg,image/webp" :disabled="working" @change="uploadTarget = selectedId; upload($event)" /></label><label v-if="selected.data.kind === 'audio'" class="upload-button"><Upload :size="15" />上传音频<input type="file" accept="audio/mpeg,audio/wav,audio/mp4" :disabled="working" @change="uploadTarget = selectedId; upload($event)" /></label><button v-if="['image','video','audio','text'].includes(selected.data.kind)" :disabled="working" @click="archive">收入素材库</button></div>
      </div>
      <div class="zoom-label">{{ Math.round(viewport.zoom * 100) }}%</div>
        <div v-if="nextMenu" class="next-node-menu" :style="{left: nextMenu.x + 'px', top: nextMenu.y + 'px'}"><header>引用该节点<button aria-label="关闭节点菜单" @click="nextMenu = null"><X :size="14" /></button></header><button @click="addConnected('imageGen')"><Image :size="22" /><span>图片生成<small>参考图编辑、分镜首帧</small></span></button><button @click="addConnected('videoGen')"><Video :size="22" /><span>视频生成<small>确认首帧，生成动态画面</small></span></button><button @click="addConnected('upscaleGen')"><Maximize :size="22" /><span>本地视频超分<small>1K 默认 / 2K 可选</small></span></button><button @click="addConnected('text')"><Type :size="22" /><span>文本节点<small>记录脚本、说明和提示词</small></span></button></div>
    </template>
    <div v-if="materialsOpen" class="modal-shade" @click.self="materialsOpen = false"><section class="material-dialog"><header><strong>从素材库添加</strong><button aria-label="关闭素材库" @click="materialsOpen = false"><X :size="18" /></button></header><form @submit.prevent="loadMaterials()"><input v-model="materialQuery" placeholder="搜索素材" /><button type="submit">搜索</button></form><p v-if="loading">正在读取…</p><p v-else-if="!materials.length">未找到素材，可先上传本地文件。</p><div class="material-grid"><button v-for="m in materials" :key="m.id" @click="useMaterial(m)"><img v-if="m.cover_url" :src="m.cover_url" alt="" /><span>{{ m.title || '未命名素材' }}</span></button></div><footer><button :disabled="materialPage <= 1 || loading" @click="loadMaterials(materialPage - 1)">上一页</button><span>{{ materialPage }} / {{ materialLastPage }}</span><button :disabled="materialPage >= materialLastPage || loading" @click="loadMaterials(materialPage + 1)">下一页</button></footer></section></div>
    <div v-if="storyPlannerOpen" class="modal-shade story-shade"><section class="story-dialog">
      <header><div><strong>脚本分析 · 多模型三步工作流</strong><small>按剧情、声音时长和视觉焦点自然拆镜，单镜支持4–15秒</small></div><button aria-label="关闭" @click="storyPlannerOpen=false"><X :size="18" /></button></header>
      <nav class="story-steps"><button :class="{active:storyStage==='shots'}" @click="storyStage='shots'">1 确认镜头</button><button :disabled="!storyPlan.confirmed.shots" :class="{active:storyStage==='assets'}" @click="storyStage='assets'">2 准备资产</button><button :disabled="!storyPlan.confirmed.assets" :class="{active:storyStage==='prompts'}" @click="storyStage='prompts'">3 合成提示</button></nav>
      <section v-if="storyStage==='shots'" class="story-body">
        <label>故事脚本<textarea v-model="storyPlan.script" rows="7" placeholder="粘贴完整故事、广告、科普、短剧或其他视频脚本" /></label><label>风格与额外要求<textarea v-model="storyPlan.style" rows="3" placeholder="可选：类型、视觉风格、画幅、节奏、禁用项" /></label>
        <button class="primary" :disabled="working" @click="planStoryStage('shots')">{{ working && storyPlanningStatus ? '正在分析…' : '分析并拆分镜头' }}</button>
        <p v-if="storyPlanningStatus" class="story-planning-status">{{ storyPlanningStatus }}</p>
        <div class="shots-grid" v-if="storyPlan.shots.length"><table><thead><tr><th>镜号</th><th>时长</th><th>画面描述</th><th>景别</th><th>光影氛围</th><th>对白/旁白</th><th>音效</th><th>运镜</th><th>最终提示词</th><th>操作</th></tr></thead><tbody><tr v-for="shot in storyPlan.shots" :key="shot.id"><td><strong>{{ shot.id }}</strong></td><td><input v-model.number="shot.duration" type="number" min="4" max="15" /></td><td><textarea v-model="shot.description" /></td><td><textarea v-model="shot.shotSize" /></td><td><textarea v-model="shot.lighting" /></td><td><div class="speech-lines"><div v-for="(line,index) in shot.speechLines" :key="index" class="speech-line"><select v-model="line.type"><option value="voiceover">旁白</option><option value="dialogue">对白</option></select><input v-model="line.speaker" placeholder="旁白或角色名" /><textarea v-model="line.content" placeholder="保持原文" /><button title="删除此条" @click="removeSpeechLine(shot,index)"><X :size="13" /></button></div><button @click="addSpeechLine(shot)">+ 添加旁白/对白</button></div></td><td><textarea v-model="shot.sound" /></td><td><textarea v-model="shot.camera" /></td><td><span class="prompt-status">{{ shot.prompt ? '已生成' : '待生成提示词' }}</span></td><td><button title="删除镜头" @click="removeStoryShot(shot)"><Trash2 :size="15" /></button></td></tr></tbody></table></div>
        <button v-if="storyPlan.shots.length" class="primary" :disabled="working" @click="confirmShots">确认镜头并准备资产</button>
      </section>
      <section v-else-if="storyStage==='assets'" class="story-body"><div class="asset-toolbar"><p>资产只分角色、场景、道具；开场构图由镜头开始状态和最终提示词负责。</p><div><button @click="addStoryAsset('character')">+ 角色</button><button @click="addStoryAsset('scene')">+ 场景</button><button @click="addStoryAsset('prop')">+ 道具</button><button class="primary" :disabled="working" @click="generateAllStoryAssets">一键生成全部未完成资产</button></div></div><div class="asset-sections"><section v-for="group in [{kind:'character',label:'角色'},{kind:'scene',label:'场景'},{kind:'prop',label:'道具'}]" :key="group.kind"><h3>{{ group.label }}</h3><div class="asset-grid"><article v-for="asset in storyPlan.assets.filter((a:any)=>a.kind===group.kind)" :key="asset.id"><button class="asset-delete" title="删除资产" @click="removeStoryAsset(asset)"><Trash2 :size="15" /></button><input v-model="asset.name" aria-label="资产名称" /><small>{{ asset.status || '待准备' }}</small><textarea v-model="asset.description" rows="2" placeholder="资产用途与不变特征" /><textarea v-model="asset.prompt" rows="4" placeholder="资产生图提示词" /><img v-if="asset.url" :src="asset.url" alt="" /><select :value="asset.url" @change="setAssetImage(asset,$event)"><option value="">复用画布图片…</option><option v-for="img in reusableImages" :key="img.id" :value="img.data.url">{{ img.data.title }}</option></select><div class="dialog-actions"><button v-if="asset.requestId && !asset.url" @click="refreshStoryAsset(asset)"><RefreshCw :size="15" />刷新</button><button v-if="!asset.url" :disabled="working" @click="generateStoryAsset(asset)"><Image :size="15" />直接生成</button><label class="upload-button">上传图片<input type="file" accept="image/png,image/jpeg,image/webp" @change="uploadStoryAsset(asset,$event)" /></label></div></article><button class="asset-add" @click="addStoryAsset(group.kind)">+ 新增{{ group.label }}</button></div></section></div><button class="primary" :disabled="working || !storyPlan.assets.length" @click="confirmAssets">确认资产并选择提示词结构</button></section>
      <section v-else class="story-body"><div class="prompt-target"><label>提示词结构<select :value="storyPlan.promptTarget || 'seedance'" @change="changeStoryPromptTarget"><option value="seedance">Seedance 多参考</option><option value="h3">MiniMax H3 多参考</option></select></label><p>{{ (storyPlan.promptTarget || 'seedance') === 'h3' ? '输出H3六段结构，并生成默认0.3MP的本地H3视频节点。' : '输出@图片引用结构，并生成Seedance云端视频节点。' }}</p></div><article v-for="shot in storyPlan.shots" :key="shot.id" class="prompt-card"><header><strong>{{ shot.id }} · {{ shot.duration }}秒</strong><span>{{ (shot.assetIds||[]).join(' → ') }}</span></header><textarea v-model="shot.prompt" rows="12" :placeholder="(storyPlan.promptTarget || 'seedance') === 'h3' ? 'H3 六段多参考提示词' : 'Seedance 最终提示词'" /></article><div class="dialog-actions"><button type="button" :disabled="working" @click.stop.prevent="planStoryStage('prompts')"><RefreshCw :size="15" />{{ storyPlan.shots.some((shot:any)=>shot.prompt) ? '重新合成' : '生成提示词' }}</button><button type="button" class="primary" :disabled="working || storyPlan.shots.some((shot:any)=>!String(shot.prompt||'').trim())" @click.stop.prevent="createStoryNodes">确认并生成画布节点</button></div></section>
    </section></div>
    <CanvasDirectorConsole v-if="directorOpen && directorNode" :plan="directorNode.data.directorPlan" :working="working" @close="directorOpen=false" @save="save" @plan-stage="planDirectorStage" @materialize="materializeDirector" />
  </section>
</template>

<style scoped>
.creative-workspace{position:fixed;inset:0;z-index:60;height:100dvh;background:#181716;color:#e9e7e4;display:flex;flex-direction:column;overflow:hidden;font-size:13px;color-scheme:dark}
.workspace-header{height:52px;flex-shrink:0;display:flex;justify-content:space-between;align-items:center;padding:0 18px;gap:12px;z-index:3;background:#181716e6;border-bottom:1px solid #ffffff06}
.heading,.header-actions,.node-actions{display:flex;align-items:center;gap:8px;min-width:0}.heading strong{font-size:15px;white-space:nowrap}.heading input{max-width:240px;background:transparent;border-color:transparent;font-weight:600}
button,.upload-button{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:8px 11px;min-height:34px;border:1px solid transparent;border-radius:8px;background:transparent;color:inherit;cursor:pointer;font-size:12px;white-space:nowrap}button:hover,.upload-button:hover{background:#ffffff0c}button:disabled{opacity:.45;cursor:not-allowed}.primary{background:#087f8c;color:#fff;border-color:#1596a4}.primary:hover{background:#0993a1}
input,textarea,select{width:100%;min-width:0;padding:8px 10px;border:1px solid #45413e;border-radius:8px;background:#2a2826;color:#e9e7e4;font-size:13px}input:focus,textarea:focus,select:focus{outline:1px solid #3685ff}textarea{resize:vertical;line-height:1.7}a{color:#80cbd4}
.message{position:absolute;top:58px;left:50%;transform:translateX(-50%);max-width:calc(100% - 24px);z-index:8;border:1px solid #45413e;border-radius:8px;padding:8px 14px;background:#262522;display:flex;gap:10px;align-items:center;font-size:12px;overflow-wrap:anywhere}.error{color:#ffb3a7;background:#3b2522}
.project-list{padding:28px;overflow:auto}.project-list>p{color:#aaa59e;margin-bottom:24px}.empty-state{display:flex;flex-direction:column;align-items:center;gap:20px;padding:90px 10px;text-align:center}.empty-state h2{font-size:20px}.project-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:16px}.project-card{position:relative;border:1px solid #45413e;background:#242220;white-space:normal;overflow-wrap:anywhere}.project-open{display:flex;width:100%;min-height:150px;flex-direction:column;align-items:flex-start;padding:24px;gap:16px;border-radius:0;text-align:left}.project-card span{color:#a39e98}.project-delete{position:absolute;top:10px;right:10px;color:#ff9c91;background:#342522;border-color:#55302b}
.canvas-layout{flex:1;min-height:0}.canvas-stage{height:100%;width:100%}.canvas-tools{position:absolute;bottom:20px;left:50%;transform:translateX(-50%);display:flex;align-items:center;gap:5px;z-index:10;border:1px solid #45413e;border-radius:16px;background:#23211fed;padding:9px 12px;box-shadow:0 6px 30px #0003;max-width:calc(100% - 210px)}
.upload-button input{display:none}.canvas-hint{position:absolute;top:40%;left:15%;right:15%;text-align:center;color:#8f8982;line-height:2;pointer-events:none}
.inspector{position:fixed;z-index:6;background:#24211feb;border:1px solid #45413e;border-radius:18px;padding:16px;display:flex;align-items:center;flex-wrap:wrap;gap:10px;max-height:290px;overflow:auto;box-shadow:0 8px 36px #0002;backdrop-filter:blur(10px)}
.inspector-title{width:100%;display:flex;align-items:center;justify-content:space-between;color:#a9a39c;font-size:12px}.inspector-title strong{font-weight:400}.inspector-title button{min-height:24px;padding:3px}
.inspector>label{display:flex;gap:6px;align-items:center;font-size:11px;color:#a9a39c;max-width:100%;min-width:0}.inspector>label:has(textarea){order:-1;flex:0 0 100%;font-size:0}.inspector textarea{height:125px;min-height:80px;resize:vertical;background:transparent;border:0;padding:4px 6px;color:#e9e7e4;font-size:14px}.inspector select{max-width:195px;border-radius:20px;font-size:12px;padding:6px 10px}.inspector input[type=number]{width:65px}.inspector-title{order:10}.help{display:none}.references{font-size:11px;color:#aaa59e;max-width:100%}.references[open]{flex:0 0 100%}.references summary{cursor:pointer}.references>div{display:flex;justify-content:space-between;align-items:center;gap:8px}.references span{overflow-wrap:anywhere}.full{margin-left:auto;border-radius:24px;padding:8px 18px}.node-actions{order:11;flex-wrap:wrap}.inspector>a{font-size:11px;order:12}
.zoom-label{position:absolute;bottom:30px;left:135px;z-index:5;color:#bbb5ae;font-size:12px}
.next-node-menu{position:fixed;z-index:20;width:245px;padding:12px;background:#24211f;border:1px solid #45413e;border-radius:16px;box-shadow:0 10px 40px #0004}.next-node-menu header{display:flex;justify-content:space-between;align-items:center;color:#bbb5ae;margin-bottom:8px}.next-node-menu>button{display:flex;width:100%;justify-content:flex-start;padding:13px;gap:15px;text-align:left}.next-node-menu span{font-size:14px;font-weight:600}.next-node-menu small{display:block;font-size:11px;font-weight:400;color:#aaa59e;margin-top:4px}
.fixed-model{display:inline-flex;align-items:center;min-height:30px;padding:6px 12px;border:1px solid #45413e;border-radius:20px;color:#e9e7e4}.result-actions{display:flex;gap:8px;margin-left:auto}.result-actions button{border-radius:24px;padding:8px 18px}
.modal-shade{position:fixed;inset:0;background:#0008;z-index:80;display:flex;align-items:center;justify-content:center;padding:16px}.material-dialog{width:640px;max-width:100%;max-height:80vh;overflow:auto;background:#24211f;border:1px solid #45413e;border-radius:14px;padding:18px}.material-dialog header,.material-dialog form,.material-dialog footer{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px}.material-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.material-grid button{flex-direction:column;align-items:stretch;white-space:normal;overflow-wrap:anywhere;border:1px solid #45413e}.material-grid img{height:100px;width:100%;object-fit:cover}.material-dialog footer{margin-top:16px}
.story-dialog{width:min(1500px,96vw);height:92vh;display:flex;flex-direction:column;background:#201e1c;border:1px solid #45413e;border-radius:16px;overflow:hidden}.story-dialog>header{display:flex;justify-content:space-between;align-items:center;padding:16px 20px;border-bottom:1px solid #45413e}.story-dialog>header div{display:flex;flex-direction:column;gap:5px}.story-dialog small{color:#9e9891}.story-steps{display:flex;justify-content:center;gap:22px;padding:12px;border-bottom:1px solid #383532}.story-steps button{border-color:#45413e}.story-steps .active{background:#087f8c;border-color:#1596a4}.story-body{padding:18px;overflow:auto;display:flex;flex-direction:column;gap:14px}.story-body>label{display:flex;flex-direction:column;gap:6px}.shot-table{display:flex;flex-direction:column;gap:14px}.shot-table>article,.prompt-card,.asset-grid>article{border:1px solid #45413e;border-radius:12px;background:#292624;padding:14px}.shot-table article>header,.prompt-card header{display:flex;justify-content:space-between;align-items:center;margin-bottom:10px}.shot-table header label{display:flex;align-items:center;gap:6px}.shot-table header input{width:72px}.field-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px;margin:9px 0}.field-grid label{display:flex;flex-direction:column;gap:4px;color:#aaa59e}.asset-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px}.asset-grid article{display:flex;flex-direction:column;gap:9px}.asset-grid img{width:100%;height:150px;object-fit:contain;background:#181716;border-radius:8px}.prompt-card textarea{margin-top:8px}.dialog-actions{display:flex;justify-content:flex-end;gap:10px}
.story-shade{padding:0;background:#111}.story-dialog{width:100vw;height:100dvh;border:0;border-radius:0}.shots-grid{overflow:auto;border:1px solid #45413e}.shots-grid table{border-collapse:collapse;min-width:2200px;width:100%;table-layout:fixed}.shots-grid th,.shots-grid td{border-right:1px solid #45413e;border-bottom:1px solid #45413e;padding:8px;vertical-align:top}.shots-grid th{position:sticky;top:0;z-index:1;background:#292624;text-align:left;color:#c9c4bd}.shots-grid th:nth-child(1),.shots-grid td:nth-child(1){width:62px}.shots-grid th:nth-child(2),.shots-grid td:nth-child(2){width:74px}.shots-grid th:nth-child(3),.shots-grid td:nth-child(3){width:300px}.shots-grid textarea{min-height:92px;border:0;background:transparent;padding:3px;resize:vertical}.shots-grid input[type=number]{width:58px}.asset-toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px}.asset-toolbar>div{display:flex;gap:8px;flex-wrap:wrap}.asset-sections{display:flex;flex-direction:column;gap:22px}.asset-sections h3{margin-bottom:10px}.asset-grid article{position:relative}.asset-grid img{height:180px}.asset-delete{position:absolute;right:8px;top:8px;z-index:1;color:#ff8e82}.asset-add{min-height:260px;border:1px dashed #55504b}
:deep(.vue-flow){background:#181716}:deep(.vue-flow__edge-path){stroke:#aaa49e;stroke-width:2}:deep(.vue-flow__connection-path){stroke:#dedbd7;stroke-dasharray:5 5}:deep(.vue-flow__controls){bottom:20px;left:16px;display:flex;box-shadow:none;background:#23211f;border:1px solid #45413e;border-radius:12px;padding:6px}:deep(.vue-flow__controls-button){background:transparent;color:#ccc6be;fill:currentColor;border:0;width:30px;height:30px}:deep(.vue-flow__controls-button:hover){background:#ffffff10}
@media(max-width:760px){.workspace-header{padding:0 8px;height:50px}.heading{flex:1}.heading input{width:100%;max-width:140px}.header-actions{gap:0}.header-actions button{padding:7px}.canvas-tools{bottom:12px;max-width:calc(100% - 16px);width:max-content;flex-wrap:wrap;justify-content:center;padding:7px;gap:1px}.canvas-tools button,.upload-button{font-size:11px;padding:6px;gap:4px}.inspector{left:8px;right:8px;bottom:116px;top:auto;width:auto;max-height:45dvh;border-radius:14px;padding:12px}.inspector textarea{height:95px}.inspector select{max-width:160px}.inspector>label{flex-wrap:wrap}.full{margin-left:0}.zoom-label{bottom:89px;left:125px}:deep(.vue-flow__controls){bottom:78px;left:8px}.material-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.message{top:54px;font-size:11px}}
.inspector>label{white-space:nowrap;flex-shrink:0}.node-actions{position:fixed;z-index:7;background:#272522;border:1px solid #45413e;border-radius:14px;padding:5px;box-shadow:0 4px 20px #0003;max-width:calc(100vw - 16px);flex-wrap:wrap}.zoom-label{bottom:42px;left:153px}.inspector{background:#24211f;backdrop-filter:none}
@media(max-width:760px){.node-actions{top:100px!important;left:8px!important}.zoom-label{bottom:103px;left:142px}}
.shots-grid table{min-width:1850px}.shots-grid th:nth-child(6),.shots-grid td:nth-child(6){width:330px}.shots-grid th:nth-child(9),.shots-grid td:nth-child(9){width:110px}.shots-grid th:nth-child(10),.shots-grid td:nth-child(10){width:70px}.speech-lines{display:flex;flex-direction:column;gap:8px}.speech-line{position:relative;display:grid;grid-template-columns:82px 1fr 30px;gap:5px;padding-bottom:7px;border-bottom:1px solid #3c3936}.speech-line textarea{grid-column:1/3;min-height:58px}.speech-line button{grid-column:3;grid-row:1/3;padding:4px;min-height:28px;color:#ff9c91}.prompt-status{display:inline-block;padding:5px 8px;border-radius:12px;background:#33302d;color:#aaa49d;font-size:11px}
</style>


