<script setup lang="ts">
import axios from 'axios';
import { Copy, Heart, Mic2, RefreshCw, UploadCloud, WandSparkles } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

type Voice = { id: string; title: string; description?: string; state?: string; sample_name?: string };
type GalleryVoice = { id: number; name: string; voice_id: string; description?: string | null; category: string; favorite: boolean };

const voices = ref<Voice[]>([]);
const favorites = ref<GalleryVoice[]>([]);
const configured = ref(true);
const loading = ref(false);
const creating = ref(false);
const notice = ref('');
const error = ref('');
const voiceTitle = ref('');
const voiceDescription = ref('');
const transcript = ref('');
const audioFile = ref<File | null>(null);
const canCreate = computed(() => Boolean(audioFile.value && voiceTitle.value.trim()) && !creating.value);

function showNotice(message: string) {
  notice.value = message;
  window.setTimeout(() => { if (notice.value === message) notice.value = ''; }, 2200);
}
function apiMessage(err: any, fallback: string) { return err?.response?.data?.msg || err?.response?.data?.message || err?.message || fallback; }
async function copyText(value: string) { await navigator.clipboard.writeText(value); showNotice('音色 ID 已复制'); }
async function loadData() {
  loading.value = true; error.value = '';
  try {
    const [mine, gallery] = await Promise.all([axios.get('/user/voice-clone/voices'), axios.get('/user/voice-gallery')]);
    voices.value = mine.data?.data?.voices || [];
    configured.value = Boolean(mine.data?.data?.configured);
    favorites.value = (gallery.data?.data?.voices || []).filter((item: GalleryVoice) => item.favorite);
  } catch (err: any) { error.value = apiMessage(err, '音色列表读取失败'); }
  finally { loading.value = false; }
}
function onFileChange(event: Event) { audioFile.value = (event.target as HTMLInputElement).files?.[0] || null; }
async function createVoice() {
  if (!audioFile.value) return;
  creating.value = true; error.value = '';
  const form = new FormData();
  form.append('title', voiceTitle.value.trim()); form.append('description', voiceDescription.value.trim()); form.append('transcript', transcript.value.trim()); form.append('audio', audioFile.value);
  try {
    await axios.post('/user/voice-clone/voices', form, { headers: { 'Content-Type': 'multipart/form-data' } });
    voiceTitle.value = ''; voiceDescription.value = ''; transcript.value = ''; audioFile.value = null;
    await loadData(); showNotice('音色已创建');
  } catch (err: any) { error.value = apiMessage(err, '音色创建失败'); }
  finally { creating.value = false; }
}
onMounted(loadData);
</script>

<template>
  <main class="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
    <div v-if="notice" class="fixed right-6 top-6 z-50 rounded-xl bg-slate-950 px-4 py-3 text-sm font-bold text-white shadow-xl">{{ notice }}</div>
    <header class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div><div class="inline-flex items-center gap-2 rounded-full bg-cyan-50 px-3 py-1 text-xs font-black text-cyan-700"><Mic2 :size="14" /> 附加小工具</div><h1 class="mt-3 text-2xl font-black text-slate-950 md:text-3xl">音色克隆</h1><p class="mt-2 text-sm leading-7 text-slate-500">创建和管理自己的专属音色。语音合成与声音广场已拆分到独立页面。</p></div>
      <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-bold" @click="loadData"><RefreshCw :size="16" :class="{ 'animate-spin': loading }" />刷新</button>
    </header>
    <p v-if="!configured" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm font-bold text-amber-800">音色服务暂不可用，请联系开发者处理。</p><p v-if="error" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-700">{{ error }}</p>
    <section class="grid gap-6 xl:grid-cols-[0.9fr_1.1fr]">
      <form class="border border-slate-200 bg-white p-5 shadow-sm md:p-6" @submit.prevent="createVoice"><div class="mb-5 flex items-center gap-3"><span class="grid h-11 w-11 place-items-center rounded-xl bg-cyan-50 text-cyan-600"><UploadCloud :size="22" /></span><div><h2 class="font-black">创建音色</h2><p class="mt-1 text-xs text-slate-500">建议上传 10-60 秒、干净且单人说话的样音。</p></div></div><div class="space-y-4"><label class="block text-sm font-bold">音色名称<input v-model="voiceTitle" required class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-normal" placeholder="例如：Colin 绘本旁白" /></label><label class="block text-sm font-bold">音色说明<input v-model="voiceDescription" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-normal" placeholder="例如：温和、清晰，适合儿童绘本" /></label><label class="block text-sm font-bold">样音文本（可选）<textarea v-model="transcript" rows="3" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-normal" placeholder="填写样音里说的内容，可提升稳定性。" /></label><label class="block cursor-pointer rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5 text-center"><input class="hidden" type="file" accept=".wav,.mp3,.m4a,.opus,audio/*" @change="onFileChange" /><UploadCloud class="mx-auto text-cyan-600" :size="28" /><p class="mt-2 text-sm font-black">{{ audioFile?.name || '选择样音文件' }}</p><p class="mt-1 text-xs text-slate-400">wav / mp3 / m4a / opus，建议 50MB 内</p></label><button class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-950 px-4 py-3.5 text-sm font-black text-white disabled:bg-slate-300" :disabled="!canCreate"><WandSparkles :size="17" />{{ creating ? '创建中...' : '上传并创建音色' }}</button></div></form>
      <div class="space-y-6"><section class="border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-black">我的创建</h2><p class="mt-1 text-sm text-slate-500">你创建的私有音色，可直接前往语音合成使用。</p><div v-if="voices.length" class="mt-4 grid gap-3 md:grid-cols-2"><article v-for="voice in voices" :key="voice.id" class="border border-slate-200 p-4"><div class="flex justify-between gap-3"><div class="min-w-0"><h3 class="truncate font-black">{{ voice.title || '未命名音色' }}</h3><p class="mt-1 truncate font-mono text-xs text-slate-400">{{ voice.id }}</p></div><button class="text-cyan-700" title="复制 ID" @click="copyText(voice.id)"><Copy :size="16" /></button></div><p v-if="voice.description" class="mt-3 text-sm text-slate-500">{{ voice.description }}</p><p class="mt-3 text-xs text-slate-400">{{ voice.sample_name || '样音已保存' }} · {{ voice.state || 'created' }}</p></article></div><p v-else class="mt-4 rounded-xl bg-slate-50 p-6 text-center text-sm text-slate-400">还没有创建音色。</p></section>
        <section class="border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-black">我的收藏</h2><p class="mt-1 text-sm text-slate-500">从声音广场收藏的常用音色，会在语音合成里同步出现。</p><div v-if="favorites.length" class="mt-4 grid gap-3 md:grid-cols-2"><article v-for="voice in favorites" :key="voice.id" class="border border-slate-200 p-4"><div class="flex justify-between gap-3"><div class="min-w-0"><h3 class="truncate font-black">{{ voice.name }}</h3><p class="mt-1 truncate font-mono text-xs text-slate-400">{{ voice.voice_id }}</p></div><Heart class="text-rose-500" :size="17" fill="currentColor" /></div><p class="mt-3 text-sm text-slate-500">{{ voice.description || voice.category }}</p></article></div><p v-else class="mt-4 rounded-xl bg-slate-50 p-6 text-center text-sm text-slate-400">暂未收藏声音广场的音色。</p></section></div>
    </section>
  </main>
</template>
