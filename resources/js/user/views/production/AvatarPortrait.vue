<script setup lang="ts">
import {ref, onBeforeUnmount} from 'vue';
import {ImagePlus} from 'lucide-vue-next';

import ImageModelSelect from '../ImageModelSelect.vue';
const imageModel=ref('');
const props = defineProps<{busy:boolean; ratio?:string}>();
const emit = defineEmits<{pick:[file: File|null]; ratio:[value:string]}>();
const original = ref<File>(), source = ref(''), result = ref(''), selected = ref<File>();
const working = ref(false), error = ref(''), scene = ref('');
const controller = new AbortController();
function release() {
  for (const url of [source.value,result.value]) if(url) URL.revokeObjectURL(url);
}
onBeforeUnmount(()=>{ controller.abort(); release(); });
function choose(file?:File) {
  selected.value=file;
  emit('pick',file??null);
}
function upload(event:Event) {
  const input=event.target as HTMLInputElement;
  const file=input.files?.[0];
  input.value='';
  if(!file) return;
  if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>10485760) {
    error.value='请选择 10 MB 以内的 JPG、PNG 或 WebP 照片。';
    return;
  }
  release();
  original.value=file;
  source.value=URL.createObjectURL(file);
  result.value=error.value='';
  choose();
}
const storageKey='avatar.portrait.pending';
const pending=ref(sessionStorage.getItem(storageKey)||'');
const checking=ref(false);
function remember(id:string){
  pending.value=id;
  if(id) sessionStorage.setItem(storageKey,id);
  else sessionStorage.removeItem(storageKey);
}
async function refresh(){
  if(!pending.value||working.value) return;
  working.value=checking.value=true;
  error.value='';
  try {
    const response=await fetch('/user/image-studio/results/'+encodeURIComponent(pending.value),{
      signal:controller.signal,headers:{Accept:'application/json'},cache:'no-store'
    });
    await readResult(response);
  } catch(e){
    error.value=e instanceof TypeError?'查询中断，请再刷新结果。':(e as Error).message;
  } finally {working.value=checking.value=false;}
}
async function generate(){
  if(pending.value||!original.value||working.value||props.busy) return;
  working.value=true;
  error.value='';
  const vertical=props.ratio!=='landscape';
  const ratio=vertical?'9:16':'16:9';
  const prompt=JSON.stringify({
    goal:'Edit the supplied reference into one candid smartphone video still just before speaking.',
    identity:'Preserve this exact person, age, face contour, proportions, eyes, nose, lips, ears, hairline, hairstyle, skin tone, distinguishing marks and glasses if worn. Keep the original outfit unless specified.',
    expression:'Look straight into the lens with calm eyes and a subtle 4/10 smile. Lips gently touching, no teeth. Relax jaw and shoulders. Hands entirely below the frame. Clear view of mouth and chin.',
    skin:'Keep authentic pores, fine texture, slight tonal variations and soft under-eye shadows. Preserve age without exaggerating lines.',
    camera:ratio+' eye-level front camera about 60 cm away, centered mid-chest portrait, entire head visible with breathing room.',
    light:'Warm diffuse light from front left with gentle shadow falloff. Natural exposure.',
    setting:scene.value.trim()||'Retain the original surroundings, simplify distractions.',
    avoid:'Beauty filters, face reshaping, waxy skin, smoothing, HDR, harsh overhead light, excessive sharpening, motion blur, phones, microphones, tripods, lettering, branding, subtitles, watermarks or UI.'
  });
  try {
    const reference=await new Promise<string>((resolve,reject)=>{
      const reader=new FileReader();
      reader.onload=()=>resolve(String(reader.result));
      reader.onerror=()=>reject(new Error('照片读取失败，请重新选择。'));
      reader.readAsDataURL(original.value!);
    });
    remember(crypto.randomUUID());
    const response=await fetch('/user/image-studio/generate',{
      method:'POST',signal:controller.signal,headers:{'Content-Type':'application/json',Accept:'application/json'},
      body:JSON.stringify({prompt,reference_urls:[reference],reference_mode:'separate',client_request_id:pending.value,purpose:'avatar_portrait',model:imageModel.value,
        size:vertical?'864x1536':'1536x864',aspect_ratio:ratio,quality:'auto',response_format:'url'})
    });
    await readResult(response);
  } catch(e){
    error.value=e instanceof TypeError?'连接中断，请先查看图片生成记录，避免重复扣费。':(e as Error).message;
  } finally {working.value=false;}
}
async function readResult(response:Response){
    const body=await response.json().catch(()=>({}));
    const status=body.data?.result_status||body.data?.status;
    if(status==='failed'||[401,403,413,419,422,429].includes(response.status)) remember('');
    const image=body.data?.images?.[0];
    if(!response.ok||body.code!==200||!image?.url) throw new Error(body.msg||body.message||'未收到定妆照，请先查看图片生成记录。');
    const download=await fetch(image.path||image.url,{signal:controller.signal});
    const blob=await download.blob();
    if(!download.ok||!['image/jpeg','image/png','image/webp'].includes(blob.type)||blob.size>10485760)
      throw new Error('无法直接使用结果，请到图片生成记录下载后重新上传。');
    const file=new File([blob],'portrait.'+blob.type.split('/')[1],{type:blob.type});
    const preview=new Image();
    preview.src=URL.createObjectURL(file);
    try {await preview.decode();} catch {URL.revokeObjectURL(preview.src);throw new Error('定妆照无法打开，请检查图片生成记录。');}
    if(controller.signal.aborted){URL.revokeObjectURL(preview.src);return;}
    if(result.value) URL.revokeObjectURL(result.value);
    result.value=preview.src;
    choose();
    candidate.value=file;
    remember('');
}
const candidate=ref<File>();
</script>
<template>
  <section class="portrait">
    <div class="photos">
      <label class="photo">
        <input type="file" aria-label="上传正脸照片" accept="image/jpeg,image/png,image/webp" :disabled="working||busy||!!pending" @change="upload">
        <img v-if="source" :src="source" alt="原照"><ImagePlus v-else :size="26"/>
        {{source?'更换原照':'上传正脸照片'}}
      </label>
      <a v-if="result" class="photo" :href="result" download="定妆照"><img :src="result" alt="定妆照">下载定妆照</a>
    </div>
    <div class="settings">
      <h2>1 · 准备定妆照</h2>
      <p>{{result?'对照五官和肤质，确认嘴唇自然闭合、下巴无遮挡。':'选一张清晰的单人正脸照。保留五官和皮肤纹理，用柔光、闭唇浅笑和双手出框的构图准备口播首帧。'}}</p>
      <div class="line">
        <ImageModelSelect v-model="imageModel" :disabled="working||busy" />
        <select aria-label="画面比例" :value="ratio" :disabled="working||busy" @change="emit('ratio',($event.target as HTMLSelectElement).value)">
          <option value="portrait">竖屏 9:16</option><option value="landscape">横屏 16:9</option>
        </select>
        <input v-model="scene" aria-label="场景和服装" maxlength="200" :disabled="working||busy" placeholder="场景和服装（默认沿用原照）">
      </div>
      <div class="line">
        <button v-if="result" class="accent" :disabled="working||busy" @click="choose(candidate)">{{selected===candidate?'已选定妆照':'使用定妆照'}}</button>
        <button :class="{accent:!result}" v-if="!pending" :disabled="!source||working||busy" @click="generate">{{working?'正在生成定妆照…':result?'重新生成':'生成定妆照'}}</button>
        <button v-if="pending" :disabled="working||busy" @click="refresh">{{working?(checking?'正在查询…':'正在生成定妆照…'):'刷新结果'}}</button>
        <button v-if="source" :disabled="working||busy" @click="choose(original)">{{selected===original?'已选原照':'直接用原照'}}</button>
      </div>
      <p v-if="pending&&!working">刷新只查询上次结果，不会再次生成或扣费。<button :disabled="busy" @click="remember('');error=''">结束查询</button></p>
      <small role="status">{{working?'请保留当前页面，完成后可对比选图。':'JPG / PNG / WebP · ≤10 MB · 每次生成按图片服务计费，照片会保存到图片生成记录。'}}</small>
      <p v-if="error" role="alert">{{error}}</p>
    </div>
  </section>
</template>
<style scoped>
.portrait{max-width:900px;margin:0 auto 20px;display:flex;gap:20px;align-items:center;background:white;border:1px solid #e2e3e8;border-radius:8px;padding:18px;font-size:14px}
.photos,.line{display:flex;gap:10px}.line{flex-wrap:wrap;margin:12px 0}.settings{flex:1;min-width:0}
.photo{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;position:relative;width:144px;min-height:188px;padding:8px 0;background:#faf9fb;border:1px dashed #aba7b5;border-radius:6px;color:#ad245f;cursor:pointer}
.photo input{position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer}.photo:focus-within{outline:2px solid #b72c67}
img{width:100%;height:180px;object-fit:contain}
h2{font-size:18px;font-weight:600;margin:0}p,small{color:#635f72;line-height:1.6;margin:6px 0 0}small{font-size:13px}
button,select,.line input{background:white;border:1px solid #dddbe3;border-radius:6px;padding:0 12px;min-height:38px;font:inherit}
.line input{flex:1;min-width:150px}.accent{background:#b72c67;border-color:#b72c67;color:white}
button:enabled:hover{border-color:#b72c67;box-shadow:0 0 0 2px #fce9f1}button:disabled{opacity:.65;cursor:not-allowed}[role=alert]{color:#b93838}
@media(max-width:940px){.portrait{flex-direction:column;align-items:stretch;padding:14px;gap:14px}.photo{flex:1;width:auto;min-width:0;min-height:100px}button,select,.line input{min-height:44px}}
</style>
