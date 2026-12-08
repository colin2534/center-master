<script setup lang="ts">
import { computed, onMounted, ref, onBeforeUnmount } from 'vue';
import { onBeforeRouteLeave, useRouter } from 'vue-router';
import axios from 'axios';
import { Bot, Save, Download, Upload, ArrowRight, ArrowLeft, Check } from 'lucide-vue-next';
import { agentGraph, generatePendingPrompts, invalidate, readyForPrompts } from '../../lib/storybook-agent.mjs';
const router=useRouter();
const d=ref<any>({script:'',style:'温暖的手绘儿童绘本，细腻水彩纸感，柔和自然光。',assets:[],audio_ledger:[],shots:[],confirmed:{assets:false,shots:false}});
const revision=ref(0), busy=ref(false), loading=ref(true), error=ref(''), notice=ref(''), step=ref(0), saved=ref('');
const canvases=ref<any[]>([]), target=ref(''), imported=ref('');
const labels=['脚本与风格','资产确认','旁白与时长','H3多参考提示词'];
const dirty=computed(()=>JSON.stringify(d.value)!==saved.value);
const complete=computed(()=>readyForPrompts(d.value)&&d.value.shots.every((s:any)=>s.h3_prompt));
const unwrap=(r:any)=>{if(r.data.code && r.data.code!==200)throw Error(r.data.msg||'操作失败');return r.data.data;};
const describe=(e:any)=>e.response?.data?.message||e.response?.data?.msg||e.message||'操作失败';
async function save(){try{const r=unwrap(await axios.put('/user/storybook-agent/draft',{revision:revision.value,draft:d.value}));revision.value=r.revision;saved.value=JSON.stringify(d.value);notice.value='草稿已保存到当前账号';return true;}catch(e){error.value=describe(e);return false;}}
function changed(stage:string){invalidate(d.value,stage);imported.value='';}
async function plan(stage:string, replacePrompts=false){
 if(busy.value)return;
 const promptCount=replacePrompts?d.value.shots.length:d.value.shots.filter((s:any)=>!s.h3_prompt?.trim()).length;
 const promptNotice=replacePrompts?`将按新版规则逐镜重新生成并覆盖 ${promptCount} 个提示词。旧提示词会保留到对应新结果成功返回后才被替换；每镜一次文本请求并计费，失败即停止。继续？`:`将逐镜生成 ${promptCount} 个未完成镜头，每镜一次文本请求并计费；成功即保存，失败即停止，不自动重试。继续？`;
 if(!window.confirm(stage==='prompts'?promptNotice:'本次只调用一次阶段规划（文本模型，按现有规则计费），不生成图片或视频。继续？'))return;
 busy.value=true;error.value='';notice.value='';
 try{
  if(stage==='prompts'){
   await generatePendingPrompts(d.value,async(payload:any)=>{try{return unwrap(await axios.post('/user/storybook-agent/plan',payload,{timeout:260000}));}catch(e){throw Error(describe(e));}},save,(message:string)=>notice.value=message,replacePrompts);
   step.value=3;return;
  }
  const r=unwrap(await axios.post('/user/storybook-agent/plan',{...d.value,stage},{timeout:260000}));
  if(stage==='assets'){d.value.assets=r.assets;d.value.style=r.style;d.value.shots=[];changed('assets');step.value=1;}
  if(stage==='audio'){d.value.audio_ledger=r.audio_ledger;d.value.shots=[];d.value.confirmed.shots=false;step.value=2;}
  if(stage==='shots'){d.value.shots=r.shots;changed('shots');step.value=2;}
  await save();
 }catch(e){error.value=describe(e);}finally{busy.value=false;}
}
function changedAudio(a:any){a.duration_estimate=Math.max(.1,Number(a.duration_estimate)||0);a.pause_after=Math.max(0,Number(a.pause_after)||0);a.total_seconds=Number((a.duration_estimate+a.pause_after).toFixed(2));d.value.shots=[];invalidate(d.value,'shots');}
async function uploadAsset(a:any,e:Event){const file=(e.target as HTMLInputElement).files?.[0];if(!file)return;busy.value=true;error.value='';try{const body=new FormData();body.append('file',file);a.url=unwrap(await axios.post('/user/creative-canvases/upload',body)).url;imported.value='';notice.value='资产图片已更新，已有分镜和提示词保持不变；再次加入画布时会使用新图片。';await save();}catch(err){error.value=describe(err);}finally{busy.value=false;}}
async function measure(s:any,e:Event){
 const file=(e.target as HTMLInputElement).files?.[0];if(!file)return;
 const url=URL.createObjectURL(file),audio=new Audio();audio.preload='metadata';
 try{const seconds:number=await new Promise((resolve,reject)=>{const timer=setTimeout(()=>reject(Error('无法读取音频时长')),10000);audio.onloadedmetadata=()=>{clearTimeout(timer);resolve(audio.duration);};audio.onerror=()=>{clearTimeout(timer);reject(Error('音频格式无法读取'));};audio.src=url;});
  if(!Number.isFinite(seconds)||seconds<=0)throw Error('音频时长无效');
  changed('shots');s.audio_seconds=Number(seconds.toFixed(2));s.audio_name=file.name;s.duration=Math.max(5,Math.ceil(seconds));s.duration_source='measured';
  if(s.duration>15)error.value='此段音频超过15秒，请按语义边界拆分旁白并重新规划，不能截断或压缩旁白。';
  await save();
 }catch(err){error.value=describe(err);}finally{audio.removeAttribute('src');audio.load();URL.revokeObjectURL(url);}
}
async function confirmAssets(){if(!d.value.assets.length||d.value.assets.some((a:any)=>!a.name.trim()||!a.prompt.trim())){error.value='请完善资产名称和生图提示词';return;}d.value.confirmed.assets=true;await save();step.value=2;}
async function confirmShots(){
 if(!d.value.shots.length||d.value.shots.some((s:any)=>!s.narration.trim()||s.duration<5||s.duration>15||!s.refs.length)){error.value='请完善旁白、5至15秒时长与引用资产';return;}
 if(d.value.shots.some((s:any)=>s.duration_source!=='measured')&&!window.confirm('部分镜头仍为预估时长。按预估生成提示词，之后更换音频需重新校准。继续？'))return;
 d.value.confirmed.shots=true;await save();step.value=3;
}
async function preparePrompts(){
 if(!d.value.confirmed.shots){
  if(!d.value.shots.length||d.value.shots.some((s:any)=>!s.narration?.trim()||s.duration<5||s.duration>15||!s.refs?.length)){error.value='现有分镜不完整，请返回第三步检查旁白、时长和引用资产';return;}
  if(!window.confirm(`资产图片上传没有改变现有分镜内容。确认继续沿用这 ${d.value.shots.length} 条分镜，并按新版规则生成提示词？`))return;
  d.value.confirmed.shots=true;if(!await save())return;
 }
 await plan('prompts',complete.value);
}
function download(){const blob=new Blob([JSON.stringify(d.value,null,2)],{type:'application/json'});const url=URL.createObjectURL(blob);const a=document.createElement('a');a.href=url;a.download='旁白绘本制作计划.json';a.click();URL.revokeObjectURL(url);}
async function addToCanvas(){
 busy.value=true;error.value='';try{
  const g=agentGraph(d.value);
  let p=target.value?unwrap(await axios.get(`/user/creative-canvases/${target.value}`)):unwrap(await axios.post('/user/creative-canvases',{title:'旁白绘本 · 智能体'}));
  const prefix=`agent-${Date.now()}-`,offset=p.graph.nodes.length?Math.max(...p.graph.nodes.map((n:any)=>n.position.x))+500:0;
  g.nodes.forEach((n:any)=>{n.id=prefix+n.id;n.position.x+=offset;});g.edges.forEach((e:any)=>{e.id=prefix+e.id;e.source=prefix+e.source;e.target=prefix+e.target;});
  const graph={nodes:[...p.graph.nodes,...g.nodes],edges:[...p.graph.edges,...g.edges],viewport:p.graph.nodes.length?p.graph.viewport:g.viewport};
  await axios.put(`/user/creative-canvases/${p.id}`,{title:p.title,revision:p.revision,graph});
  imported.value=String(p.id);notice.value='已加入画布：仅创建素材占位与提示词节点，没有调用生图或视频。';await save();
 }catch(e){error.value=describe(e);}finally{busy.value=false;}
}
const leave=(e:BeforeUnloadEvent)=>{if(dirty.value){e.preventDefault();e.returnValue='';}};
onBeforeRouteLeave(()=>!dirty.value||window.confirm('草稿有未保存修改，仍要离开？'));
onBeforeUnmount(()=>window.removeEventListener('beforeunload',leave));
onMounted(async()=>{window.addEventListener('beforeunload',leave);try{const r=unwrap(await axios.get('/user/storybook-agent/draft'));revision.value=r.revision;if(r.draft)d.value=r.draft;d.value.audio_ledger ||= [];saved.value=JSON.stringify(d.value);canvases.value=unwrap(await axios.get('/user/creative-canvases')).items;}catch(e){error.value=describe(e);}finally{loading.value=false;}});
</script>

<template>
 <main class="agent-page">
  <router-link class="back-link" to="/ai/agents"><ArrowLeft :size="16"/>返回智能体列表</router-link>
  <header><div><h1><Bot :size="25"/> 旁白绘本智能体</h1><p>旁白绘本制作 · 已上架 · H3多参考生视频</p></div><div class="actions"><button :disabled="busy||loading" @click="save"><Save :size="16"/>保存草稿</button><button @click="download"><Download :size="16"/>导出计划</button></div></header>
  <p class="intro">输入脚本，逐步确认风格资产、旁白时长和镜头动作，再把结果送入画布。文本规划按现有模型计费；不自动生成图片、音频或视频。</p>
  <p v-if="error" role="alert" class="error">{{error}}</p><p v-if="notice" role="status">{{notice}}</p><p v-if="loading">正在读取账号草稿…</p>
  <nav aria-label="制作阶段"><button v-for="(label,i) in labels" :key="label" :class="{active:step===i}" :disabled="busy||loading" @click="step=i">{{i+1}} {{label}}</button></nav>
  <fieldset :disabled="busy||loading">
  <section v-if="step===0">
   <h2>脚本与统一风格</h2><label>原始脚本<textarea v-model="d.script" rows="12" placeholder="粘贴完整故事，保留原语言旁白" @input="changed('assets')"/></label>
   <label>统一画风文字说明<textarea v-model="d.style" rows="3" placeholder="描述整体画风、色彩、光线、线条和质感" @input="changed('assets')"/></label>
   <p>本步骤只规划脚本与统一风格，不上传图片。角色、场景和关键道具图片统一在第2步上传，并作为后续H3多参考素材。</p>
   <button class="primary" :disabled="d.script.trim().length<5" @click="plan('assets')">{{busy?'正在规划…':'规划风格与资产'}} <ArrowRight :size="16"/></button>
  </section>
  <section v-if="step===1">
   <h2>确认资产后再拆分镜</h2><p>关键角色、场景和重复道具优先；场景内普通细节不要求单独生图。未上传的资产会作为画布占位。</p>
   <p v-if="!d.assets.length">请先在第1步规划资产。</p>
   <article v-for="a in d.assets" :key="a.id"><div class="asset-head"><strong>{{a.id}} · {{a.kind}}</strong><label class="upload"><Upload :size="16"/>上传参考图<input type="file" accept="image/png,image/jpeg,image/webp" @change="uploadAsset(a,$event)"/></label></div>
    <img v-if="a.url" :src="a.url" :alt="a.name"/>
    <label>资产名称<input v-model="a.name" @input="changed('assets')"/></label><label>不变特征<textarea v-model="a.visual" rows="2" @input="changed('assets')"/></label><label>资产生图提示词<textarea v-model="a.prompt" rows="4" @input="changed('assets')"/></label>
   </article>
   <button class="primary" :disabled="!d.assets.length" @click="confirmAssets"><Check :size="16"/>确认资产并继续</button>
  </section>
  <section v-if="step===2">
   <h2>旁白/对白音频账本与分镜</h2>
   <div class="actions"><button :disabled="!d.confirmed.assets" @click="plan('audio')">{{d.audio_ledger?.length?'重新建立音频账本':'建立音频账本'}}</button><button :disabled="!d.confirmed.assets||!d.audio_ledger?.length" @click="plan('shots')">{{d.shots.length?'重新拆分（替换分镜）':'按音频账本拆分分镜'}}</button></div>
   <p>先按原文建立音频账本，时长包含朗读和标点/情绪停顿；再按视觉拍点组合分镜。生成片段默认10至15秒，内部拍点通常3至5秒；低于10秒仅用于必要换场、无法合并动作或重要剪辑。实际音频仍可在分镜中上传校准。</p>
   <div v-if="d.audio_ledger?.length" class="ledger"><h3>音频账本</h3><article v-for="a in d.audio_ledger" :key="a.line_id">
    <strong>{{a.line_id}} · {{a.type}}</strong>
    <div class="ledger-grid"><label>说话人<input v-model="a.speaker" @input="changedAudio(a)"/></label><label>朗读秒数<input type="number" min="0.1" step="0.1" v-model.number="a.duration_estimate" @input="changedAudio(a)"/></label><label>句后停顿<input type="number" min="0" step="0.1" v-model.number="a.pause_after" @input="changedAudio(a)"/></label><label>合计<input :value="a.total_seconds" readonly/></label></div>
    <label>原文<textarea v-model="a.content" rows="2" @input="changedAudio(a)"/></label><label>节奏/情绪说明<input v-model="a.notes" @input="changedAudio(a)"/></label>
   </article></div>
   <article v-for="s in d.shots" :key="s.id"><h3>{{s.id}}</h3><label>旁白原文<textarea v-model="s.narration" rows="3" @input="changed('shots');s.duration_source='estimated';s.audio_name=''"/></label>
    <p v-if="s.audio_ids?.length">音频账本：{{s.audio_ids.join('、')}}<span v-if="s.duration<10"> · 短片段原因：{{s.split_reason}}</span></p>
    <div class="actions"><label>视频秒数<input type="number" min="5" max="15" step="1" v-model.number="s.duration" @input="changed('shots');s.duration_source='estimated'"/></label><label class="upload">读取旁白音频<input type="file" accept="audio/*" @change="measure(s,$event)"/></label><span>{{s.duration_source==='measured'?'已实测 '+s.audio_seconds+'秒':'预估时长'}} {{s.audio_name}}</span></div>
    <label>开始状态<textarea v-model="s.start_state" rows="2" @input="changed('shots')"/></label><label>本镜动作<textarea v-model="s.action" rows="2" @input="changed('shots')"/></label><label>结束状态<textarea v-model="s.end_state" rows="2" @input="changed('shots')"/></label>
    <label>有序参考列表（多选）<select multiple v-model="s.refs" @change="changed('shots')"><option v-for="a in d.assets" :value="a.id" :key="a.id">{{a.id}} · {{a.name}}</option></select></label><p>{{s.refs.map((id:string,i:number)=>`Picture ${i+1} = ${d.assets.find((a:any)=>a.id===id)?.name}`).join('；')}}</p>
   </article><button class="primary" :disabled="!d.confirmed.assets||!d.shots.length" @click="confirmShots">确认旁白与时长</button>
  </section>
  <section v-if="step===3">
   <h2>H3多参考生视频提示词</h2><p>角色为主体，中景和中近景为主，每镜有轻微运镜。全程旁白后期添加。确认资产及分镜后才可生成。</p>
    <p>逐镜生成并保存，失败立即停止。已有结果时可按新版规则重新生成；每个旧提示词会在对应新结果成功后才被覆盖。</p>
    <button class="primary" :disabled="!d.confirmed.assets||!d.shots.length" @click="preparePrompts">{{!d.confirmed.shots?'重新确认现有分镜并生成':complete?'重新生成全部提示词':'生成H3动作时间线与提示词'}}</button>
   <article v-for="s in d.shots" :key="s.id"><h3>{{s.id}} · {{s.duration}}秒 · {{s.duration_source==='measured'?'音频已校准':'预估'}}</h3><label>可编辑的完整提示词<textarea v-model="s.h3_prompt" rows="14" @input="imported=''"/></label></article>
   <div class="actions"><label>加入目标画布<select v-model="target"><option value="">新建绘本画布</option><option v-for="c in canvases" :key="c.id" :value="String(c.id)">{{c.title}}</option></select></label><button class="primary" :disabled="!complete||!!imported" @click="addToCanvas">将资产与提示词加入画布</button><button v-if="imported" @click="router.push(`/ai/canvas?project=${imported}`)">打开结果画布</button></div>
   <p>现有画布视频按钮是单首帧模式。本智能体导入的是多参考文本节点，请按节点列出的顺序在H3参考工作流中上传图片并复制提示词，不会误触发单首帧生成。</p>
  </section>
  </fieldset>
 </main>
</template>

<style scoped>
.agent-page{max-width:1100px;margin:auto;padding:24px;color:#102a31;font-size:14px}.agent-page header,.actions,.asset-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.back-link{display:inline-flex;align-items:center;gap:6px;margin-bottom:16px;color:#25F4EE;text-decoration:none;font-weight:600}h1{font-size:28px;display:flex;align-items:center;gap:10px;margin:0}h2{font-size:18px}h3{font-size:16px}p{color:#60767b;line-height:1.7}nav{display:flex;gap:8px;flex-wrap:wrap;margin:24px 0}button,.upload{display:inline-flex;align-items:center;justify-content:center;gap:7px;border:1px solid #c8dbde;border-radius:6px;background:#fbfdfd;padding:10px 14px;cursor:pointer;color:#102a31}button.primary,nav .active{background:#087f8c;color:white;border-color:#25F4EE}button:disabled{opacity:.5;cursor:not-allowed}fieldset{border:0;padding:0;min-width:0}section{border:1px solid #d2e1e3;background:#fbfdfd;padding:20px;border-radius:8px}article{border-top:1px solid #d2e1e3;margin:20px 0;padding-top:18px}label{display:block;margin:12px 0;color:#102a31}textarea,input:not([type=file]),select{display:block;width:100%;box-sizing:border-box;border:1px solid #c8dbde;border-radius:6px;padding:10px;margin-top:6px;background:white;color:#102a31;font:inherit}textarea{resize:vertical;line-height:1.65}img{max-width:240px;max-height:160px;object-fit:contain;display:block;margin-top:12px}.upload input{max-width:200px}.error{color:#b93838}.intro{background:#eaf2f3;padding:12px;border-radius:6px}select[multiple]{min-height:90px}.actions{justify-content:flex-start}.ledger{margin:18px 0;padding:14px;border-radius:8px;background:#f1f7f7}.ledger-grid{display:grid;grid-template-columns:2fr 1fr 1fr 1fr;gap:10px}.ledger-grid label{margin-bottom:0}header .actions{margin-left:auto}@media(max-width:760px){.agent-page{padding:12px}section{padding:12px}header .actions{margin-left:0}nav button{flex:1 1 40%}.upload{flex-wrap:wrap}.actions>label{width:100%}.ledger-grid{grid-template-columns:1fr 1fr}textarea{max-width:100%}}
</style>
<style scoped>
@media(max-width:760px){.agent-page{padding-top:84px;padding-bottom:100px}}
</style>
