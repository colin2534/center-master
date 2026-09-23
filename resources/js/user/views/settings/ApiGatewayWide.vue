<script setup lang="ts">
import axios from 'axios';
import { Activity, AudioLines, CheckCircle2, Copy, Image as ImageIcon, KeyRound, MessageSquareText, Plus, Power, RefreshCw, Star, Trash2, Video, Wallet } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

type ApiKey = { id:number; name:string; key_prefix:string; plain_key?:string|null; is_default:boolean; status:string; last_used_at?:string };
type GatewayModel = { model:string; label?:string; type:string; description?:string; default?:boolean; experimental?:boolean; request_price?:number; image_price?:number };
const keys=ref<ApiKey[]>([]), models=ref<GatewayModel[]>([]), logs=ref<any[]>([]), limit=ref<any>({}), summary=ref<any>({});
const loading=ref(false), newKeyName=ref('插件 API Key'), oneTimeKey=ref(''), notice=ref('');
const baseUrl=computed(()=>`${location.origin}/v1`);
const groups=computed(()=>[
  {type:'chat',label:'Chat / 文本',icon:MessageSquareText,description:'文案、分析、脚本与智能体',items:models.value.filter(i=>i.type==='chat')},
  {type:'image',label:'图片',icon:ImageIcon,description:'文生图、图片编辑与视觉创作',items:models.value.filter(i=>i.type==='image')},
  {type:'video',label:'视频',icon:Video,description:'文生视频、图生视频与多模态生成',items:models.value.filter(i=>i.type==='video')},
  {type:'audio',label:'音频',icon:AudioLines,description:'语音合成、克隆、转录与声音处理',items:models.value.filter(i=>i.type==='audio')},
]);
const showNotice=(text:string)=>{notice.value=text;window.setTimeout(()=>{if(notice.value===text)notice.value=''},2200)};
const loadData=async()=>{loading.value=true;try{const [a,b]=await Promise.all([axios.get('/user/api-keys'),axios.get('/user/api-usage')]);keys.value=a.data.data.keys||[];models.value=a.data.data.models||[];limit.value=a.data.data.limit||{};logs.value=b.data.data.logs||[];summary.value=b.data.data.summary||{}}finally{loading.value=false}};
const createKey=async()=>{const r=await axios.post('/user/api-keys',{name:newKeyName.value||'API Key'});oneTimeKey.value=r.data.data.plain_key;await loadData();showNotice('API Key 已生成')};
const copyText=async(text:string,message='已复制')=>{await navigator.clipboard.writeText(text);showNotice(message)};
const copyKey=async(key:ApiKey)=>{if(!key.plain_key){alert('旧 Key 无法读取完整内容，请重置后再复制。');return}await copyText(key.plain_key,'完整 API Key 已复制')};
const toggleKey=async(key:ApiKey)=>{await axios.patch(`/user/api-keys/${key.id}/${key.status==='active'?'disable':'enable'}`);await loadData()};
const setDefaultKey=async(key:ApiKey)=>{if(key.is_default)return;await axios.patch(`/user/api-keys/${key.id}/default`);await loadData();showNotice('默认 API Key 已更新')};
const resetKey=async(key:ApiKey)=>{if(!confirm('重置后旧 Key 会立即失效，继续吗？'))return;const r=await axios.post(`/user/api-keys/${key.id}/reset`);oneTimeKey.value=r.data.data.plain_key;await loadData()};
const deleteKey=async(key:ApiKey)=>{if(key.is_default){alert('默认 API Key 不能删除。');return}if(!confirm('确认删除这个 API Key？'))return;await axios.delete(`/user/api-keys/${key.id}`);await loadData()};
const formatTime=(v?:string)=>v?new Date(v).toLocaleString():'暂无';
onMounted(loadData);
</script>

<template>
  <div class="min-h-full bg-[#f7f8fa] text-slate-950">
    <div v-if="notice" class="fixed right-6 top-6 z-50 rounded-lg bg-slate-950 px-4 py-3 text-sm font-bold text-white shadow-xl">{{ notice }}</div>

    <section class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex w-full max-w-[1480px] flex-col gap-6 px-5 py-9 lg:flex-row lg:items-end lg:justify-between lg:px-10">
        <div>
          <div class="flex items-center gap-2 text-sm font-black text-cyan-700"><Activity :size="17"/> AI 服务统一入口</div>
          <h1 class="mt-3 text-3xl font-black tracking-normal md:text-4xl">模型中转</h1>
          <p class="mt-3 max-w-3xl text-sm leading-7 text-slate-500 md:text-base">一个平台地址调用文本、图片、视频和音频模型。模型供应线路由平台统一管理，前端只呈现当前可用服务。</p>
        </div>
        <div class="flex flex-col gap-2 sm:flex-row">
          <input v-model="newKeyName" class="min-w-[240px] rounded-lg border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-cyan-500" placeholder="新 Key 名称"/>
          <button class="inline-flex items-center justify-center gap-2 rounded-lg bg-slate-950 px-5 py-3 text-sm font-black text-white" @click="createKey"><Plus :size="18"/>生成 Key</button>
        </div>
      </div>
    </section>

    <section class="border-b border-slate-200 bg-[#f0fbfc]">
      <div class="mx-auto grid w-full max-w-[1480px] gap-px overflow-hidden border-x border-slate-200 bg-slate-200 sm:grid-cols-2 lg:grid-cols-4">
        <div class="bg-white p-5 lg:p-6"><div class="flex items-center gap-2 text-xs font-black text-slate-400"><Wallet :size="15"/>账户余额</div><div class="mt-2 text-2xl font-black">¥{{ Number(limit.balance||0).toFixed(2) }}</div></div>
        <div class="bg-white p-5 lg:p-6"><div class="text-xs font-black text-slate-400">累计请求</div><div class="mt-2 text-2xl font-black">{{ summary.request_count||0 }}</div></div>
        <div class="bg-white p-5 lg:p-6"><div class="text-xs font-black text-slate-400">图片请求</div><div class="mt-2 text-2xl font-black">{{ summary.image_count||0 }}</div></div>
        <div class="bg-white p-5 lg:p-6"><div class="text-xs font-black text-slate-400">累计消费</div><div class="mt-2 text-2xl font-black">¥{{ Number(summary.billed_amount||0).toFixed(4) }}</div></div>
      </div>
    </section>

    <main class="mx-auto w-full max-w-[1480px] px-5 py-10 lg:px-10">
      <section class="grid gap-8 xl:grid-cols-[0.85fr_1.15fr]">
        <div>
          <div class="text-sm font-black text-cyan-700">接入配置</div>
          <h2 class="mt-2 text-2xl font-black">复制一次，即可调用全部开放模型</h2>
          <p class="mt-2 text-sm leading-6 text-slate-500">适用于本地插件、OpenClaw、Hermes 及兼容 OpenAI 接口的工具。</p>
          <div class="mt-6 border-y border-slate-200">
            <div class="flex flex-col gap-3 py-5 sm:flex-row sm:items-center">
              <div class="min-w-0 flex-1"><div class="text-xs font-black text-slate-400">BASE URL</div><div class="mt-1 break-all font-mono text-sm">{{ baseUrl }}</div></div>
              <button class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-bold" @click="copyText(baseUrl,'Base URL 已复制')"><Copy :size="16"/>复制地址</button>
            </div>
          </div>
          <div v-if="oneTimeKey" class="mt-4 border border-amber-200 bg-amber-50 p-4"><div class="flex items-center gap-2 text-sm font-black text-amber-900"><CheckCircle2 :size="17"/>新 Key 仅完整展示一次</div><div class="mt-3 flex flex-col gap-3 sm:flex-row"><code class="min-w-0 flex-1 break-all bg-white p-3 text-xs">{{ oneTimeKey }}</code><button class="rounded-lg bg-amber-500 px-4 py-2 text-sm font-black text-white" @click="copyText(oneTimeKey,'新 Key 已复制')">复制</button></div></div>
        </div>

        <div class="border border-slate-200 bg-white">
          <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4"><div><div class="font-black">API Key</div><div class="mt-1 text-xs text-slate-400">{{ keys.length }} 个接入凭证</div></div><KeyRound :size="21" class="text-cyan-700"/></div>
          <div class="max-h-[390px] divide-y divide-slate-100 overflow-y-auto">
            <div v-for="key in keys" :key="key.id" class="flex flex-col gap-4 p-5 md:flex-row md:items-center md:justify-between">
              <div class="min-w-0"><div class="flex flex-wrap items-center gap-2 font-black">{{ key.name }}<span v-if="key.is_default" class="bg-cyan-50 px-2 py-0.5 text-xs text-cyan-700">默认</span><span class="px-2 py-0.5 text-xs" :class="key.status==='active'?'bg-emerald-50 text-emerald-700':'bg-slate-100 text-slate-500'">{{ key.status==='active'?'启用':'停用' }}</span></div><div class="mt-1 font-mono text-xs text-slate-400">{{ key.plain_key||key.key_prefix }}</div><div class="mt-1 text-xs text-slate-400">最后使用：{{ formatTime(key.last_used_at) }}</div></div>
              <div class="flex flex-wrap gap-2">
                <button class="border border-slate-200 p-2" title="复制" @click="copyKey(key)"><Copy :size="15"/></button>
                <button class="border border-slate-200 p-2 disabled:opacity-30" title="设为默认" :disabled="key.is_default" @click="setDefaultKey(key)"><Star :size="15"/></button>
                <button class="border border-slate-200 p-2" :title="key.status==='active'?'停用':'启用'" @click="toggleKey(key)"><Power :size="15"/></button>
                <button class="border border-slate-200 p-2" title="重置" @click="resetKey(key)"><RefreshCw :size="15"/></button>
                <button class="border border-red-100 p-2 text-red-600" title="删除" @click="deleteKey(key)"><Trash2 :size="15"/></button>
              </div>
            </div>
            <div v-if="!keys.length&&!loading" class="p-8 text-center text-sm text-slate-400">暂无 API Key</div>
          </div>
        </div>
      </section>

      <section class="mt-12 border-y border-slate-200 py-10">
        <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
          <div><div class="text-sm font-black text-cyan-700">可用能力</div><h2 class="mt-2 text-2xl font-black">按任务选择模型</h2><p class="mt-2 text-sm text-slate-500">这里只显示后台已经开放的模型，不展示底层供应线路。</p></div>
        </div>
        <div class="mt-8 divide-y divide-slate-200 border-t border-slate-200">
          <div v-for="group in groups" :key="group.type" class="grid gap-6 py-9 lg:grid-cols-[240px_1fr]">
            <div>
              <div class="flex items-center gap-3"><component :is="group.icon" :size="25" class="text-cyan-700"/><h3 class="text-xl font-black">{{ group.label }}</h3><span class="bg-slate-100 px-2 py-1 text-xs font-black text-slate-500">{{ group.items.length }}</span></div>
              <p class="mt-3 text-sm leading-6 text-slate-500">{{ group.description }}</p>
            </div>
            <div v-if="group.items.length" class="grid gap-px overflow-hidden border border-slate-200 bg-slate-200 sm:grid-cols-2 xl:grid-cols-3">
              <div v-for="item in group.items" :key="item.model" class="min-h-[92px] bg-white p-5"><div class="font-black">{{ item.label||item.model }}</div><div class="mt-2 break-all font-mono text-xs text-slate-400">{{ item.model }}</div></div>
            </div>
            <div v-else class="border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-400">该分类暂未开放模型</div>
          </div>
        </div>
      </section>

      <section class="mt-12">
        <div class="mb-5 flex items-end justify-between"><div><div class="text-sm font-black text-cyan-700">调用记录</div><h2 class="mt-2 text-2xl font-black">最近使用情况</h2></div><button class="inline-flex items-center gap-2 border border-slate-300 px-4 py-2.5 text-sm font-bold" @click="loadData"><RefreshCw :size="16" :class="{'animate-spin':loading}"/>刷新</button></div>
        <div class="overflow-x-auto border border-slate-200 bg-white"><table class="w-full min-w-[760px] text-left text-sm"><thead class="border-b border-slate-200 bg-slate-50 text-xs text-slate-500"><tr><th class="px-5 py-3">时间</th><th class="px-5 py-3">模型</th><th class="px-5 py-3">类型</th><th class="px-5 py-3">状态</th><th class="px-5 py-3">扣费</th><th class="px-5 py-3">耗时</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="log in logs" :key="log.id"><td class="px-5 py-3 text-slate-500">{{ formatTime(log.created_at) }}</td><td class="px-5 py-3 font-mono">{{ log.model }}</td><td class="px-5 py-3">{{ log.request_type }}</td><td class="px-5 py-3">{{ log.status }}</td><td class="px-5 py-3">{{ log.billed_amount }}</td><td class="px-5 py-3">{{ log.latency_ms||0 }}ms</td></tr><tr v-if="!logs.length"><td colspan="6" class="px-5 py-10 text-center text-slate-400">暂无调用记录</td></tr></tbody></table></div>
      </section>
    </main>
  </div>
</template>
