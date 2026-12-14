<script setup lang="ts">
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
const props = withDefaults(defineProps<{ longcat?: boolean }>(), { longcat: false });
const taskEndpoint = computed(() => props.longcat ? '/user/production/avatars-longcat' : '/user/production/avatars');
import SpeechComposer from './SpeechComposer.vue';
type Voice={id:number;name:string;model:string;kind:string;has_preview?:boolean};
type Task={id:number;status:string;text:string;error?:string;external_task_id?:string;has_audio:boolean;created_at:string};
const voices=ref<Voice[]>([]), tasks=ref<Task[]>([]), configured=ref(false), loading=ref(false), error=ref(''), notice=ref('');
const form=ref({voice_id:'',text:'',ratio:'portrait',rate:1,volume:50,instruction:''});
const picture=ref<File|null>(null); let timer:ReturnType<typeof setTimeout>|undefined;
async function refresh(){
  try {const [v,t]=await Promise.all([axios.get('/user/production/voices'),axios.get(taskEndpoint.value)]);
    voices.value=v.data.data.items;configured.value=v.data.data.configured && v.data.data.avatar_configured;tasks.value=t.data.data.items;
    if(!form.value.voice_id&&voices.value.length)form.value.voice_id=String(voices.value[0].id);
    clearTimeout(timer);if(tasks.value.some(t=>['queued','speech','submitting','video'].includes(t.status)))timer=setTimeout(refresh,5000);
  }catch(e:any){error.value=e?.response?.data?.message||'记录读取失败，请刷新重试。';}
}
function selectPicture(file:File|null){picture.value=file;}
async function submit(){
  if(loading.value||!picture.value)return;loading.value=true;error.value='';notice.value='';
  const data=new FormData();for(const [key,value] of Object.entries(form.value))data.append(key,String(value));data.append('image',picture.value);data.append('request_key',crypto.randomUUID());
  try{const r=await axios.post(taskEndpoint.value,data);if(r.data.status!=='success')throw new Error(r.data.message);notice.value='任务已提交，可在下方查看进度。';await refresh();}
  catch(e:any){error.value=e?.response?.data?.message||e?.message||'提交失败，请先检查记录，避免重复生成。';}finally{loading.value=false;}
}
async function retry(task:Task){try{await axios.post(`/user/production/avatars/${task.id}/refresh`);await refresh();}catch(e:any){error.value=e?.response?.data?.message||'结果查询失败。';}}
const labels:Record<string,string>={queued:'排队中',speech:'生成配音',submitting:'提交视频',video:'生成视频',completed:'已完成',failed:'失败'};
watch(() => props.longcat, () => { tasks.value = []; refresh(); });
onMounted(refresh);onBeforeUnmount(()=>clearTimeout(timer));
</script>
<template>
  <main class="production">
    <p v-if="!configured" class="notice">请先在管理后台配置百炼语音合成与 RunningHub 数字人服务。</p><p v-if="error" class="notice error" role="alert">{{ error }}</p><p v-if="notice" class="notice success" role="status">{{ notice }}</p>
    <SpeechComposer avatar :voices="voices" :form="form" :busy="loading" :configured="configured" @image="selectPicture" @submit="submit" />
    <div class="row"><h2>最近生成记录</h2><button @click="refresh">刷新状态</button></div><p v-if="!tasks.length" class="muted">暂无生成记录。</p>
    <article v-for="task in tasks" :key="task.id" class="task"><div class="row"><strong>任务 #{{ task.id }}</strong><span class="status">{{ labels[task.status]||task.status }}</span></div><small>{{ task.created_at?.replace('T',' ').slice(0,19) }}</small><p>{{ task.text }}</p><p v-if="task.external_task_id" class="muted">RunningHub 任务 ID：{{ task.external_task_id }}</p><p v-if="task.error" class="error-text">{{ task.error }}</p><button v-if="task.status==='failed'&&task.external_task_id" @click="retry(task)">重新获取已有视频</button><audio v-if="task.has_audio" controls preload="none" :src="`/user/production/avatars/${task.id}/audio`"></audio><a v-if="task.has_audio" :href="`/user/production/avatars/${task.id}/audio`" download>下载配音</a><video v-if="task.status==='completed'" controls preload="metadata" :src="`/user/production/avatars/${task.id}/video`"></video><a v-if="task.status==='completed'" :href="`/user/production/avatars/${task.id}/video`" download>下载视频</a></article>
  </main>
</template>

<style scoped>
.production{max-width:1100px;margin:auto;padding:32px 28px 70px;color:#29273e}h1{font-size:24px;margin:4px 0 18px}h2{font-size:18px;margin:0 0 16px}p{line-height:1.6;overflow-wrap:anywhere}.muted,small{color:#777387;font-size:13px}.surface,.task{padding:22px;border:1px solid #e5e7eb;border-radius:8px;background:#fff;margin:18px 0}.voice-form{display:grid;gap:16px;max-width:750px}.voice-form label{display:grid;gap:7px;font-size:14px;font-weight:600}input:not([type=checkbox]),select,textarea{box-sizing:border-box;width:100%;padding:10px;border:1px solid #d9dce3;border-radius:6px;font:inherit;background:white}textarea{resize:vertical}.check{display:flex!important;align-items:center;font-weight:400!important}.row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.actions{display:flex;gap:8px;flex-wrap:wrap}button{padding:9px 14px;border:1px solid #d9dce3;border-radius:6px;background:#fff;cursor:pointer;color:#343541}button:disabled{opacity:.5;cursor:not-allowed}.primary{background:#d43278;color:white;border:0}.notice{padding:10px 14px;background:#fff8e8;color:#795300;border-radius:6px;font-size:14px}.error{background:#fff1f1;color:#a02424}.success{background:#edf9f1;color:#22683a}.task p{white-space:pre-wrap}.task audio,.surface audio,.task video{display:block;max-width:100%;margin:12px 0}.task video{width:480px;max-height:480px;background:#111}.task a,.surface a{color:#b72c67}.status{padding:4px 9px;background:#f4f4f7;border-radius:4px;font-size:13px}.error-text{color:#a02424}input:focus,textarea:focus,select:focus,button:focus-visible{outline:2px solid #d43278;outline-offset:1px}@media(max-width:650px){.production{padding:24px 16px}.surface,.task{padding:16px}}
</style>
