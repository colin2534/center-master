<script setup lang="ts">
import axios from 'axios';
import { onBeforeUnmount, onMounted, ref } from 'vue';
type Voice={id:number;name:string};
type Task={id:number;status:string;text:string;error?:string;external_task_id?:string;has_audio:boolean;created_at:string};
const voices=ref<Voice[]>([]), tasks=ref<Task[]>([]), configured=ref(false), loading=ref(false), error=ref(''), notice=ref('');
const form=ref({voice_id:'',text:'',ratio:'portrait',rate:1,volume:50,instruction:''});
const picture=ref<File|null>(null); let timer:ReturnType<typeof setTimeout>|undefined;
async function refresh(){
  try {const [v,t]=await Promise.all([axios.get('/user/production/voices'),axios.get('/user/production/avatars')]);
    voices.value=v.data.data.items;configured.value=v.data.data.configured && v.data.data.avatar_configured;tasks.value=t.data.data.items;
    if(!form.value.voice_id&&voices.value.length)form.value.voice_id=String(voices.value[0].id);
    clearTimeout(timer);if(tasks.value.some(t=>['queued','speech','submitting','video'].includes(t.status)))timer=setTimeout(refresh,5000);
  }catch(e:any){error.value=e?.response?.data?.message||'记录读取失败，请刷新重试。';}
}
function selectPicture(e:Event){picture.value=(e.target as HTMLInputElement).files?.[0]||null;}
async function submit(){
  if(loading.value||!picture.value)return;loading.value=true;error.value='';notice.value='';
  const data=new FormData();for(const [key,value] of Object.entries(form.value))data.append(key,String(value));data.append('image',picture.value);data.append('request_key',crypto.randomUUID());
  try{const r=await axios.post('/user/production/avatars',data);if(r.data.status!=='success')throw new Error(r.data.message);notice.value='任务已提交，可在右侧查看进度。';await refresh();}
  catch(e:any){error.value=e?.response?.data?.message||e?.message||'提交失败，请先检查记录，避免重复生成。';}finally{loading.value=false;}
}
async function retry(task:Task){try{await axios.post(`/user/production/avatars/${task.id}/refresh`);await refresh();}catch(e:any){error.value=e?.response?.data?.message||'结果查询失败。';}}
const labels:Record<string,string>={queued:'排队中',speech:'生成配音',submitting:'提交视频',video:'生成视频',completed:'已完成',failed:'失败'};
onMounted(refresh);onBeforeUnmount(()=>clearTimeout(timer));
</script>
<template>
  <main class="page"><header><h1>数字人</h1><p>上传人物图片，选择音色并输入台词，生成口播视频。</p></header>
    <p v-if="!configured" class="alert">请先在管理后台配置百炼语音合成与 RunningHub 数字人服务。</p><p v-if="error" class="alert error" role="alert">{{ error }}</p><p v-if="notice" class="alert success" role="status">{{ notice }}</p>
    <div class="columns"><section class="surface"><h2>创建视频</h2><form @submit.prevent="submit">
      <label>人物图片<input type="file" accept="image/jpeg,image/png,image/webp" required @change="selectPicture"><small>JPG、PNG 或 WebP，最大 10 MB；人物居中、面部清晰效果更好。</small></label>
      <label>视频比例<select v-model="form.ratio"><option value="portrait">竖屏 9:16</option><option value="landscape">横屏 16:9</option></select></label>
      <label>配音音色<select v-model="form.voice_id" required><option value="" disabled>请先在音色管理中添加音色</option><option v-for="v in voices" :key="v.id" :value="String(v.id)">{{ v.name }}</option></select></label>
      <label>口播台词<textarea v-model.trim="form.text" required maxlength="600" rows="7" placeholder="输入需要人物说出的文字"></textarea><small>{{ form.text.length }} / 600，配音时长不超过 60 秒。</small></label>
      <div class="fields"><label>语速（0.5–2）<input v-model.number="form.rate" type="number" min="0.5" max="2" step="0.1"></label><label>音量（0–100）<input v-model.number="form.volume" type="number" min="0" max="100"></label></div>
      <label>语音指令（选填）<input v-model.trim="form.instruction" maxlength="100" placeholder="例如：语气轻快"></label>
      <p class="hint">直接使用已配置的服务商，不扣除工作台余额。</p><button class="primary" :disabled="loading||!configured||!voices.length||!picture">{{ loading?'提交中…':'生成视频' }}</button>
    </form></section><section class="surface"><h2>生成记录</h2><p v-if="!tasks.length" class="hint">暂无生成记录。</p>
      <div v-for="task in tasks" :key="task.id" class="task"><div class="task-head"><strong>{{ labels[task.status]||task.status }}</strong><small>{{ task.created_at?.replace('T',' ').slice(0,19) }}</small></div>
        <p class="script">{{ task.text }}</p><p v-if="task.error" class="error-text">{{ task.error }}</p><p v-if="task.external_task_id" class="hint">服务商任务 ID：{{ task.external_task_id }}</p>
        <audio v-if="task.has_audio" controls preload="none" :src="`/user/production/avatars/${task.id}/audio`"></audio>
        <video v-if="task.status==='completed'" controls preload="metadata" :src="`/user/production/avatars/${task.id}/video`"></video>
        <a v-if="task.status==='completed'" :href="`/user/production/avatars/${task.id}/video`" download>下载视频</a><button v-if="task.status==='failed'&&task.external_task_id" class="quiet" @click="retry(task)">重新查询结果</button>
      </div>
    </section></div>
  </main>
</template>
<style scoped>
.page{max-width:1400px;margin:auto;padding:28px;color:#29273e}header{margin-bottom:22px}h1{font-size:24px;margin:0 0 8px}header p,.hint,small{color:#686d7b;font-size:14px}.columns{display:grid;grid-template-columns:minmax(320px,.9fr) minmax(360px,1.1fr);gap:18px;align-items:start}.surface{background:white;border:1px solid #e5e7eb;border-radius:8px;padding:20px;min-width:0}h2{font-size:17px;margin:0 0 18px}form{display:grid;gap:15px}label{display:grid;gap:7px;font-size:14px;font-weight:600}input,select,textarea{box-sizing:border-box;width:100%;border:1px solid #d9dce3;border-radius:6px;padding:10px;font:inherit;font-weight:400;background:white}textarea{resize:vertical;min-height:120px}input:focus,select:focus,textarea:focus,button:focus-visible{outline:2px solid #d43278;outline-offset:1px}.fields{display:grid;grid-template-columns:1fr 1fr;gap:12px}.primary{background:#d43278;color:white;border:0;border-radius:6px;padding:10px 18px;font-weight:600;cursor:pointer;justify-self:start}.primary:disabled{opacity:.5;cursor:not-allowed}.alert{padding:10px 14px;background:#fff8e8;color:#795300;border-radius:6px;font-size:14px}.error{background:#fff1f1;color:#a02424}.success{background:#edf9f1;color:#22683a}.task{border-top:1px solid #eceef1;padding:16px 0}.task-head{display:flex;justify-content:space-between;gap:10px}.script{font-size:14px;white-space:pre-wrap;overflow-wrap:anywhere}.error-text{font-size:14px;color:#a02424}.task audio{display:block;max-width:100%;height:36px;margin:10px 0}.task video{display:block;max-width:100%;max-height:420px;background:#111;margin:10px 0}.task a{color:#b72c67}.quiet{background:white;border:1px solid #d9dce3;border-radius:6px;padding:8px 12px;cursor:pointer}@media(max-width:900px){.columns{grid-template-columns:1fr}}@media(max-width:480px){.page{padding:16px}.surface{padding:16px}.fields{grid-template-columns:1fr}.task-head{flex-direction:column}}
</style>
