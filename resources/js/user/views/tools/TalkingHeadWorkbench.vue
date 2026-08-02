<script setup lang="ts">
import axios from 'axios';
import {
  Check, ChevronRight, Clock3, Copy, Download, FileAudio, FileText, FolderOpen,
  LoaderCircle, Mic2, MonitorPlay, Plus, RefreshCw, Save, Sparkles, Trash2, Upload, Video,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

type Segment = { text: string; start: number; end: number };
type MotionCard = {
  start: number; end: number; type: string; eyebrow?: string; title: string; body?: string;
  position?: 'left' | 'right' | 'center'; accent?: string;
};
type Payload = {
  source_type?: string; source_material_id?: number | null; source_text: string; goal?: string;
  target_duration?: number; final_script: string; voice_id?: string; audio_url: string;
  audio_duration?: number; presenter_video_url: string; presenter_provider?: string;
  transcript: string; transcript_segments: Segment[]; motion_cards: MotionCard[];
};
type Project = {
  id: number; title: string; status: string; current_step: number; payload: Payload;
  script_confirmed_at?: string | null; audio_confirmed_at?: string | null; updated_at?: string;
};
type Summary = Omit<Project, 'payload'>;
type Voice = { id: string; title: string };
type GalleryVoice = { id: number; name: string; voice_id: string; favorite: boolean };
type Material = { id: number; title: string };

const newPayload = (): Payload => ({
  source_type: 'manual', source_material_id: null, source_text: '',
  goal: '提炼有价值的观点，生成自然、有节奏的短视频口播', target_duration: 60,
  final_script: '', voice_id: '', audio_url: '', presenter_video_url: '',
  presenter_provider: 'deferred', transcript: '', transcript_segments: [], motion_cards: [],
});
const steps = [
  { id: 1, label: '内容输入', icon: FileText },
  { id: 2, label: '口播脚本', icon: Sparkles },
  { id: 3, label: '声音与时间轴', icon: FileAudio },
  { id: 4, label: '网页动画', icon: MonitorPlay },
  { id: 5, label: '合成输出', icon: Video },
];
const cardTypes = [
  ['keyword', '关键词'], ['number', '数字强调'], ['quote', '金句'],
  ['steps', '步骤'], ['comparison', '对比'], ['cta', '行动提示'],
];

const projects = ref<Summary[]>([]);
const project = ref<Project | null>(null);
const activeStep = ref(1);
const loading = ref(false);
const saving = ref(false);
const running = ref('');
const error = ref('');
const notice = ref('');
const voices = ref<Voice[]>([]);
const favorites = ref<GalleryVoice[]>([]);
const materials = ref<Material[]>([]);
const selectedMaterialId = ref<number | null>(null);
const playhead = ref(0);
const audioInput = ref<HTMLInputElement | null>(null);
const videoInput = ref<HTMLInputElement | null>(null);
let saveTimer = 0;

const payload = computed(() => project.value?.payload || newPayload());
const duration = computed(() => Math.max(
  Number(payload.value.audio_duration || 0),
  ...payload.value.transcript_segments.map((item) => Number(item.end || 0)),
));
const activeCards = computed(() => payload.value.motion_cards.filter(
  (item) => playhead.value >= Number(item.start) && playhead.value <= Number(item.end),
));
const complete = computed(() => Boolean(
  project.value?.script_confirmed_at && project.value?.audio_confirmed_at
  && payload.value.transcript_segments.length && payload.value.motion_cards.length,
));

function message(err: any, fallback: string) {
  return err?.response?.data?.msg || err?.response?.data?.message || err?.message || fallback;
}
function toast(text: string) {
  notice.value = text;
  window.setTimeout(() => { if (notice.value === text) notice.value = ''; }, 2400);
}
function normalize(data: any): Project {
  return { ...data, payload: { ...newPayload(), ...(data?.payload || {}) } };
}
function time(value: number) {
  const minutes = Math.floor(Number(value || 0) / 60);
  const seconds = Math.floor(Number(value || 0) % 60);
  return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
}
async function loadProjects() {
  const response = await axios.get('/user/talking-head-projects');
  projects.value = response.data?.data?.items || [];
}
async function loadOptions() {
  const results = await Promise.allSettled([
    axios.get('/user/voice-clone/voices'),
    axios.get('/user/voice-gallery'),
    axios.get('/user/content-materials', { params: { status: 'library', per_page: 100 } }),
  ]);
  if (results[0].status === 'fulfilled') voices.value = results[0].value.data?.data?.voices || [];
  if (results[1].status === 'fulfilled') favorites.value = (results[1].value.data?.data?.voices || []).filter((item: GalleryVoice) => item.favorite);
  if (results[2].status === 'fulfilled') materials.value = results[2].value.data?.data?.items || [];
}
async function createProject() {
  loading.value = true; error.value = '';
  try {
    const response = await axios.post('/user/talking-head-projects', { title: '未命名口播项目' });
    project.value = normalize(response.data.data);
    activeStep.value = 1;
    await loadProjects();
    toast('新项目已创建');
  } catch (err) { error.value = message(err, '项目创建失败'); }
  finally { loading.value = false; }
}
async function openProject(id: number) {
  loading.value = true; error.value = '';
  try {
    const response = await axios.get(`/user/talking-head-projects/${id}`);
    project.value = normalize(response.data.data);
    activeStep.value = project.value.current_step || 1;
    selectedMaterialId.value = project.value.payload.source_material_id || null;
  } catch (err) { error.value = message(err, '项目读取失败'); }
  finally { loading.value = false; }
}
async function saveProject(show = false, flags: Record<string, boolean> = {}) {
  if (!project.value) return;
  saving.value = true;
  try {
    const response = await axios.put(`/user/talking-head-projects/${project.value.id}`, {
      title: project.value.title, status: project.value.status, current_step: activeStep.value,
      payload: project.value.payload, ...flags,
    });
    project.value = normalize(response.data.data);
    await loadProjects();
    if (show) toast('草稿已保存');
  } catch (err) { error.value = message(err, '草稿保存失败'); }
  finally { saving.value = false; }
}
function queueSave() {
  window.clearTimeout(saveTimer);
  saveTimer = window.setTimeout(() => saveProject(), 800);
}
async function removeProject(item: Summary) {
  if (!window.confirm(`确定删除“${item.title}”吗？`)) return;
  await axios.delete(`/user/talking-head-projects/${item.id}`);
  if (project.value?.id === item.id) project.value = null;
  await loadProjects();
}
async function importMaterial() {
  if (!project.value || !selectedMaterialId.value) return;
  const response = await axios.get(`/user/content-materials/${selectedMaterialId.value}`);
  const data = response.data?.data || {};
  project.value.payload.source_type = 'material';
  project.value.payload.source_material_id = selectedMaterialId.value;
  project.value.payload.source_text = data.cleaned_text || data.transcript || data.original_text || data.description || '';
  if (project.value.title === '未命名口播项目') project.value.title = data.title || project.value.title;
  await saveProject(true);
}
async function rewrite() {
  if (!project.value || !payload.value.source_text.trim()) return;
  running.value = 'rewrite'; error.value = '';
  try {
    const response = await axios.post(`/user/talking-head-projects/${project.value.id}/rewrite`, {
      source_text: payload.value.source_text, goal: payload.value.goal,
      duration: payload.value.target_duration,
    });
    project.value = normalize(response.data.data.project);
    activeStep.value = 2;
    toast('口播稿已生成，请人工审阅');
  } catch (err) { error.value = message(err, '口播稿生成失败'); }
  finally { running.value = ''; }
}
async function confirmScript() {
  if (!project.value || !payload.value.final_script.trim()) return;
  activeStep.value = 3;
  await saveProject(true, { script_confirmed: true });
}
async function synthesize() {
  if (!project.value || !payload.value.voice_id || !payload.value.final_script.trim()) return;
  running.value = 'tts'; error.value = '';
  try {
    const response = await axios.post('/user/voice-clone/tts', {
      voice_id: payload.value.voice_id, text: payload.value.final_script,
      format: 'mp3', speed: 1, latency: 'normal',
    });
    project.value.payload.audio_url = response.data?.data?.url || '';
    project.value.payload.transcript = '';
    project.value.payload.transcript_segments = [];
    await saveProject(false, { audio_confirmed: false });
    toast('语音已生成，请试听');
  } catch (err) { error.value = message(err, '语音生成失败'); }
  finally { running.value = ''; }
}
async function upload(kind: 'audio' | 'presenter_video', event: Event) {
  if (!project.value) return;
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  if (!file) return;
  running.value = kind; error.value = '';
  try {
    const form = new FormData();
    form.append('kind', kind); form.append('file', file);
    const response = await axios.post(`/user/talking-head-projects/${project.value.id}/upload`, form);
    project.value = normalize(response.data.data.project);
    toast(kind === 'audio' ? '最终音频已上传' : '人物口播视频已上传');
  } catch (err) { error.value = message(err, '上传失败'); }
  finally { running.value = ''; input.value = ''; }
}
function readDuration(event: Event) {
  const audio = event.target as HTMLAudioElement;
  if (project.value && Number.isFinite(audio.duration)) {
    project.value.payload.audio_duration = Number(audio.duration.toFixed(2));
    queueSave();
  }
}
async function transcribe(confirm = false) {
  if (!project.value) return;
  running.value = 'transcribe'; error.value = '';
  try {
    if (confirm) await saveProject(false, { audio_confirmed: true });
    const response = await axios.post(`/user/talking-head-projects/${project.value.id}/transcribe`);
    project.value = normalize(response.data.data);
    toast('真实音频时间轴已生成');
  } catch (err) { error.value = message(err, '音频转录失败'); }
  finally { running.value = ''; }
}
async function planMotion() {
  if (!project.value) return;
  running.value = 'motion'; error.value = '';
  try {
    const response = await axios.post(`/user/talking-head-projects/${project.value.id}/motion-plan`);
    project.value = normalize(response.data.data.project);
    toast('网页动画方案已生成');
  } catch (err) { error.value = message(err, '网页动画规划失败'); }
  finally { running.value = ''; }
}
function addCard() {
  if (!project.value) return;
  project.value.payload.motion_cards.push({
    start: Number(playhead.value.toFixed(1)),
    end: Number(Math.min(duration.value || playhead.value + 3, playhead.value + 3).toFixed(1)),
    type: 'keyword', title: '新的信息卡片', body: '', position: 'right', accent: 'cyan',
  });
  queueSave();
}
function removeCard(index: number) {
  project.value?.payload.motion_cards.splice(index, 1);
  queueSave();
}
function exportProject() {
  if (!project.value) return;
  const blob = new Blob([JSON.stringify(project.value, null, 2)], { type: 'application/json' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = `${project.value.title.replace(/[\\/:*?"<>|]/g, '-')}-口播工程.json`;
  link.click();
  URL.revokeObjectURL(url);
}
async function copyScript() {
  await navigator.clipboard.writeText(payload.value.final_script);
  toast('口播稿已复制');
}

watch(activeStep, () => { if (project.value) queueSave(); });
onMounted(async () => {
  loading.value = true;
  try {
    await Promise.all([loadProjects(), loadOptions()]);
    if (projects.value.length) await openProject(projects.value[0].id);
  } catch (err) { error.value = message(err, '口播工作台读取失败'); }
  finally { loading.value = false; }
});
onBeforeUnmount(() => window.clearTimeout(saveTimer));
</script>

<template>
  <main class="min-h-full bg-slate-50 p-4 text-slate-900 lg:p-6">
    <div v-if="notice" class="fixed right-6 top-5 z-50 bg-slate-950 px-4 py-3 text-sm font-bold text-white shadow-xl">{{ notice }}</div>
    <header class="mb-5 flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-xs font-black text-cyan-700">数字人 · 供应商无关生产线</p>
        <h1 class="mt-1 text-2xl font-black">口播工作台</h1>
        <p class="mt-1 text-sm text-slate-500">从素材与脚本开始，以最终音频为时间轴，完成口播稿、字幕和网页信息动画。</p>
      </div>
      <div class="flex gap-2">
        <button class="inline-flex items-center gap-2 border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold disabled:opacity-40" :disabled="!project || saving" @click="saveProject(true)">
          <LoaderCircle v-if="saving" :size="16" class="animate-spin" /><Save v-else :size="16" />保存草稿
        </button>
        <button class="inline-flex items-center gap-2 bg-slate-950 px-4 py-2.5 text-sm font-bold text-white" @click="createProject"><Plus :size="16" />新建项目</button>
      </div>
    </header>
    <p v-if="error" class="mb-4 border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700">{{ error }}</p>

    <div class="grid min-h-[720px] border border-slate-200 bg-white lg:grid-cols-[230px_minmax(0,1fr)]">
      <aside class="border-b border-slate-200 bg-slate-50 lg:border-b-0 lg:border-r">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
          <span class="text-xs font-black text-slate-500">我的口播项目</span>
          <button title="刷新" class="p-1.5 hover:bg-white" @click="loadProjects"><RefreshCw :size="15" /></button>
        </div>
        <div class="max-h-60 overflow-y-auto">
          <button v-for="item in projects" :key="item.id" class="group flex w-full gap-2 border-b border-slate-200 px-4 py-3 text-left" :class="project?.id === item.id ? 'bg-white' : 'hover:bg-white/70'" @click="openProject(item.id)">
            <FolderOpen :size="16" class="mt-0.5 shrink-0 text-cyan-700" />
            <span class="min-w-0 flex-1"><b class="block truncate text-sm">{{ item.title }}</b><small class="mt-1 block text-xs text-slate-400">{{ item.updated_at || '刚刚更新' }}</small></span>
            <span title="删除项目" class="p-1 text-slate-300 hover:text-rose-600" @click.stop="removeProject(item)"><Trash2 :size="14" /></span>
          </button>
          <p v-if="!projects.length" class="px-4 py-8 text-center text-sm text-slate-400">还没有口播项目</p>
        </div>
        <nav v-if="project" class="border-t border-slate-200 p-2">
          <button v-for="step in steps" :key="step.id" class="flex w-full items-center gap-3 px-3 py-3 text-left text-sm font-bold" :class="activeStep === step.id ? 'bg-slate-950 text-white' : 'text-slate-600 hover:bg-white'" @click="activeStep = step.id">
            <span class="w-5 text-xs">{{ String(step.id).padStart(2, '0') }}</span><component :is="step.icon" :size="16" /><span class="flex-1">{{ step.label }}</span>
            <Check v-if="step.id === 2 && project.script_confirmed_at" :size="15" class="text-emerald-400" />
            <Check v-if="step.id === 3 && project.audio_confirmed_at && payload.transcript_segments.length" :size="15" class="text-emerald-400" />
          </button>
        </nav>
      </aside>

      <section v-if="!project" class="grid place-items-center p-10 text-center">
        <div><Mic2 :size="38" class="mx-auto text-cyan-700" /><h2 class="mt-4 text-xl font-black">创建第一个口播项目</h2><p class="mt-2 text-sm text-slate-500">草稿保存在账号中，关机或换电脑后仍可继续。</p><button class="mt-5 bg-slate-950 px-5 py-3 text-sm font-black text-white" @click="createProject"><Plus :size="16" class="mr-2 inline" />新建项目</button></div>
      </section>

      <section v-else class="min-w-0">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
          <input v-model="project.title" class="min-w-0 flex-1 bg-transparent text-lg font-black outline-none" @input="queueSave" />
          <span class="inline-flex items-center gap-1 text-xs font-bold text-slate-400"><Clock3 :size="14" />{{ saving ? '保存中' : '自动保存已开启' }}</span>
        </div>

        <div v-if="activeStep === 1" class="p-5 lg:p-7">
          <h2 class="text-lg font-black">01 内容输入</h2>
          <p class="mt-1 text-sm text-slate-500">从已审核素材导入，或粘贴文章、观点和原始脚本。</p>
          <div class="mt-5 grid gap-5 xl:grid-cols-[minmax(0,1fr)_320px]">
            <textarea v-model="project.payload.source_text" rows="20" class="w-full border border-slate-200 p-4 text-sm leading-7 outline-none focus:border-cyan-500" placeholder="粘贴需要改写的原始内容" @input="queueSave" />
            <div class="space-y-5">
              <div class="border border-slate-200 p-4">
                <h3 class="text-sm font-black">从素材库导入</h3>
                <select v-model="selectedMaterialId" class="mt-3 w-full border border-slate-200 px-3 py-2.5 text-sm"><option :value="null">选择已入库素材</option><option v-for="item in materials" :key="item.id" :value="item.id">{{ item.title }}</option></select>
                <button class="mt-3 inline-flex w-full items-center justify-center gap-2 border border-slate-300 px-3 py-2.5 text-sm font-bold disabled:opacity-40" :disabled="!selectedMaterialId" @click="importMaterial"><Download :size="15" />导入素材</button>
              </div>
              <label class="block text-sm font-black">创作目标<textarea v-model="project.payload.goal" rows="4" class="mt-2 w-full border border-slate-200 p-3 text-sm font-normal leading-6" @input="queueSave" /></label>
              <label class="block text-sm font-black">目标时长：{{ project.payload.target_duration }} 秒<input v-model.number="project.payload.target_duration" type="range" min="15" max="300" step="5" class="mt-3 w-full accent-cyan-600" @change="queueSave" /></label>
              <button class="inline-flex w-full items-center justify-center gap-2 bg-cyan-600 px-4 py-3.5 text-sm font-black text-white disabled:bg-slate-300" :disabled="!project.payload.source_text.trim() || running === 'rewrite'" @click="rewrite"><LoaderCircle v-if="running === 'rewrite'" :size="18" class="animate-spin" /><Sparkles v-else :size="18" />AI 生成口播稿</button>
            </div>
          </div>
        </div>

        <div v-else-if="activeStep === 2" class="p-5 lg:p-7">
          <div class="flex flex-wrap items-start justify-between gap-3"><div><h2 class="text-lg font-black">02 口播脚本</h2><p class="mt-1 text-sm text-slate-500">请人工修改并确认，后续环节不再覆盖确认稿。</p></div><button class="inline-flex items-center gap-2 border border-slate-200 px-3 py-2 text-sm font-bold" @click="copyScript"><Copy :size="15" />复制口播稿</button></div>
          <textarea v-model="project.payload.final_script" rows="22" class="mt-5 w-full border border-slate-200 p-5 text-base leading-8 outline-none focus:border-cyan-500" placeholder="最终朗读稿" @input="project.script_confirmed_at = null; queueSave()" />
          <div class="mt-4 flex justify-between gap-3"><button class="inline-flex items-center gap-2 border border-slate-200 px-4 py-3 text-sm font-bold" @click="rewrite"><RefreshCw :size="16" />重新生成</button><button class="inline-flex items-center gap-2 bg-slate-950 px-5 py-3 text-sm font-black text-white disabled:bg-slate-300" :disabled="!project.payload.final_script.trim()" @click="confirmScript"><Check :size="17" />确认脚本并进入声音</button></div>
        </div>

        <div v-else-if="activeStep === 3" class="p-5 lg:p-7">
          <h2 class="text-lg font-black">03 声音与真实时间轴</h2>
          <p class="mt-1 text-sm text-slate-500">调用已有声音或上传剪辑后的最终音频；字幕时间只从最终音频获取。</p>
          <div class="mt-5 grid gap-6 xl:grid-cols-[360px_minmax(0,1fr)]">
            <div class="space-y-4">
              <div class="border border-slate-200 p-4"><h3 class="text-sm font-black">生成声音</h3>
                <select v-model="project.payload.voice_id" class="mt-3 w-full border border-slate-200 px-3 py-2.5 text-sm" @change="queueSave"><option value="">选择我的或收藏声音</option><optgroup label="我的声音"><option v-for="voice in voices" :key="voice.id" :value="voice.id">{{ voice.title }}</option></optgroup><optgroup label="我的收藏"><option v-for="voice in favorites" :key="voice.id" :value="voice.voice_id">{{ voice.name }}</option></optgroup></select>
                <button class="mt-3 inline-flex w-full items-center justify-center gap-2 bg-cyan-600 px-4 py-3 text-sm font-black text-white disabled:bg-slate-300" :disabled="!project.payload.voice_id || !project.payload.final_script || running === 'tts'" @click="synthesize"><LoaderCircle v-if="running === 'tts'" :size="17" class="animate-spin" /><Mic2 v-else :size="17" />生成最终语音</button>
              </div>
              <div class="border border-dashed border-slate-300 p-4"><h3 class="text-sm font-black">或上传最终音频</h3><p class="mt-1 text-xs text-slate-500">MP3/WAV/M4A/AAC/OGG/OPUS，最大 200MB。</p><button class="mt-3 inline-flex w-full items-center justify-center gap-2 border border-slate-300 px-3 py-2.5 text-sm font-bold" @click="audioInput?.click()"><Upload :size="16" />选择音频</button><input ref="audioInput" class="hidden" type="file" accept="audio/*,.m4a,.opus" @change="upload('audio', $event)" /></div>
              <div class="border border-dashed border-slate-300 p-4"><h3 class="text-sm font-black">人物口播视频（可选）</h3><p class="mt-1 text-xs leading-5 text-slate-500">供应商暂缓接入，可上传真人拍摄或外部数字人视频。</p><button class="mt-3 inline-flex w-full items-center justify-center gap-2 border border-slate-300 px-3 py-2.5 text-sm font-bold" @click="videoInput?.click()"><Upload :size="16" />选择视频</button><input ref="videoInput" class="hidden" type="file" accept="video/*" @change="upload('presenter_video', $event)" /></div>
            </div>
            <div class="space-y-4">
              <div class="border border-slate-200 bg-slate-50 p-4"><div class="flex justify-between"><h3 class="text-sm font-black">最终音频</h3><span class="text-xs text-slate-400">{{ duration ? time(duration) : '未读取时长' }}</span></div><audio v-if="project.payload.audio_url" :src="project.payload.audio_url" controls class="mt-3 w-full" @loadedmetadata="readDuration" /><p v-else class="py-8 text-center text-sm text-slate-400">尚未生成或上传音频</p><button class="mt-3 inline-flex w-full items-center justify-center gap-2 bg-slate-950 px-4 py-3 text-sm font-black text-white disabled:bg-slate-300" :disabled="!project.payload.audio_url || running === 'transcribe'" @click="transcribe(true)"><LoaderCircle v-if="running === 'transcribe'" :size="17" class="animate-spin" /><Check v-else :size="17" />确认音频并生成时间轴</button></div>
              <div class="border border-slate-200"><div class="flex justify-between border-b border-slate-200 px-4 py-3"><h3 class="text-sm font-black">字幕时间轴</h3><button class="inline-flex items-center gap-1 text-xs font-bold text-cyan-700" :disabled="!project.payload.audio_url" @click="transcribe()"><RefreshCw :size="13" />重新转录</button></div><div class="max-h-80 overflow-y-auto"><div v-for="(segment, index) in project.payload.transcript_segments" :key="index" class="grid grid-cols-[92px_1fr] gap-3 border-b border-slate-100 px-4 py-3 text-sm"><span class="font-mono text-xs text-slate-400">{{ time(segment.start) }} - {{ time(segment.end) }}</span><span>{{ segment.text }}</span></div><p v-if="!project.payload.transcript_segments.length" class="py-10 text-center text-sm text-slate-400">确认最终音频后生成真实时间轴</p></div></div>
            </div>
          </div>
          <div class="mt-5 flex justify-end"><button class="inline-flex items-center gap-2 bg-cyan-600 px-5 py-3 text-sm font-black text-white disabled:bg-slate-300" :disabled="!project.payload.transcript_segments.length" @click="activeStep = 4">进入网页动画<ChevronRight :size="17" /></button></div>
        </div>

        <div v-else-if="activeStep === 4" class="p-5 lg:p-7">
          <div class="flex flex-wrap items-start justify-between gap-3"><div><h2 class="text-lg font-black">04 网页动画</h2><p class="mt-1 text-sm text-slate-500">动画只辅助理解，人物口播保持为主画面。</p></div><div class="flex gap-2"><button class="inline-flex items-center gap-2 border border-slate-200 px-3 py-2 text-sm font-bold" @click="addCard"><Plus :size="15" />添加卡片</button><button class="inline-flex items-center gap-2 bg-cyan-600 px-4 py-2 text-sm font-black text-white disabled:bg-slate-300" :disabled="!project.payload.transcript_segments.length || running === 'motion'" @click="planMotion"><LoaderCircle v-if="running === 'motion'" :size="16" class="animate-spin" /><Sparkles v-else :size="16" />AI 规划动画</button></div></div>
          <div class="mt-5 grid gap-5 2xl:grid-cols-[minmax(0,1fr)_460px]">
            <div class="space-y-3">
              <div v-for="(card, index) in project.payload.motion_cards" :key="index" class="grid gap-3 border border-slate-200 p-4 lg:grid-cols-[150px_minmax(0,1fr)_38px]">
                <div class="space-y-2"><select v-model="card.type" class="w-full border border-slate-200 px-2 py-2 text-xs font-bold" @change="queueSave"><option v-for="type in cardTypes" :key="type[0]" :value="type[0]">{{ type[1] }}</option></select><div class="grid grid-cols-2 gap-1"><input v-model.number="card.start" type="number" min="0" step="0.1" class="w-full border border-slate-200 px-2 py-2 text-xs" @input="queueSave" /><input v-model.number="card.end" type="number" min="0" step="0.1" class="w-full border border-slate-200 px-2 py-2 text-xs" @input="queueSave" /></div><select v-model="card.position" class="w-full border border-slate-200 px-2 py-2 text-xs" @change="queueSave"><option value="left">左侧</option><option value="right">右侧</option><option value="center">居中</option></select></div>
                <div class="space-y-2"><input v-model="card.eyebrow" class="w-full border border-slate-200 px-3 py-2 text-xs" placeholder="小标签（可选）" @input="queueSave" /><input v-model="card.title" class="w-full border border-slate-200 px-3 py-2 text-sm font-black" placeholder="主标题" @input="queueSave" /><textarea v-model="card.body" rows="2" class="w-full border border-slate-200 px-3 py-2 text-xs leading-5" placeholder="补充说明" @input="queueSave" /></div>
                <button title="删除" class="grid h-9 place-items-center text-slate-300 hover:bg-rose-50 hover:text-rose-600" @click="removeCard(index)"><Trash2 :size="16" /></button>
              </div>
              <p v-if="!project.payload.motion_cards.length" class="border border-dashed border-slate-300 py-16 text-center text-sm text-slate-400">还没有动画卡片</p>
            </div>
            <div class="sticky top-5 self-start">
              <div class="relative aspect-video overflow-hidden bg-[#101114] text-white"><video v-if="project.payload.presenter_video_url" :src="project.payload.presenter_video_url" muted class="h-full w-full object-cover" /><div v-else class="grid h-full place-items-center bg-gradient-to-br from-slate-900 to-slate-700"><div class="text-center"><Video :size="34" class="mx-auto text-slate-500" /><p class="mt-3 text-sm text-slate-400">人物口播画面预览区</p></div></div><div v-for="(card, index) in activeCards" :key="index" class="absolute top-1/2 w-[42%] -translate-y-1/2 border-l-4 border-cyan-400 bg-white/95 p-4 text-slate-950 shadow-2xl" :class="card.position === 'left' ? 'left-5' : card.position === 'center' ? 'left-1/2 -translate-x-1/2' : 'right-5'"><p v-if="card.eyebrow" class="text-[10px] font-black text-cyan-700">{{ card.eyebrow }}</p><p class="mt-1 text-lg font-black leading-tight">{{ card.title }}</p><p v-if="card.body" class="mt-2 text-xs leading-5 text-slate-600">{{ card.body }}</p></div></div>
              <input v-model.number="playhead" type="range" min="0" :max="Math.max(duration, 1)" step="0.1" class="mt-4 w-full accent-cyan-600" /><div class="flex justify-between font-mono text-xs text-slate-400"><span>{{ time(playhead) }}</span><span>{{ time(duration) }}</span></div>
              <p class="mt-3 text-xs leading-5 text-slate-500">当前预览用于校验层级和时机。供应商与成片渲染方案确定后，再接入最终渲染器。</p>
            </div>
          </div>
          <div class="mt-5 flex justify-end"><button class="inline-flex items-center gap-2 bg-slate-950 px-5 py-3 text-sm font-black text-white disabled:bg-slate-300" :disabled="!project.payload.motion_cards.length" @click="activeStep = 5">进入合成输出<ChevronRight :size="17" /></button></div>
        </div>

        <div v-else class="p-5 lg:p-7">
          <h2 class="text-lg font-black">05 合成输出</h2><p class="mt-1 text-sm text-slate-500">先输出可复用工程包；原“数字人合成”页面继续保留。</p>
          <div class="mt-5 grid gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
            <div class="divide-y divide-slate-100 border border-slate-200">
              <div class="flex items-center gap-3 px-5 py-4"><Check :class="project.script_confirmed_at ? 'text-emerald-600' : 'text-slate-300'" :size="18" /><span class="flex-1 text-sm font-bold">最终口播稿已确认</span></div>
              <div class="flex items-center gap-3 px-5 py-4"><Check :class="project.audio_confirmed_at ? 'text-emerald-600' : 'text-slate-300'" :size="18" /><span class="flex-1 text-sm font-bold">最终音频已确认</span><a v-if="project.payload.audio_url" :href="project.payload.audio_url" download class="text-xs font-bold text-cyan-700">下载音频</a></div>
              <div class="flex items-center gap-3 px-5 py-4"><Check :class="project.payload.transcript_segments.length ? 'text-emerald-600' : 'text-slate-300'" :size="18" /><span class="flex-1 text-sm font-bold">真实字幕时间轴</span><span class="text-xs text-slate-400">{{ project.payload.transcript_segments.length }} 段</span></div>
              <div class="flex items-center gap-3 px-5 py-4"><Check :class="project.payload.motion_cards.length ? 'text-emerald-600' : 'text-slate-300'" :size="18" /><span class="flex-1 text-sm font-bold">网页动画卡片</span><span class="text-xs text-slate-400">{{ project.payload.motion_cards.length }} 张</span></div>
              <div class="flex items-center gap-3 px-5 py-4"><Check :class="project.payload.presenter_video_url ? 'text-emerald-600' : 'text-slate-300'" :size="18" /><span class="flex-1 text-sm font-bold">人物口播视频（可选）</span><a v-if="project.payload.presenter_video_url" :href="project.payload.presenter_video_url" download class="text-xs font-bold text-cyan-700">下载视频</a></div>
            </div>
            <aside class="border border-slate-200 bg-slate-50 p-5"><h3 class="font-black">口播工程包</h3><p class="mt-2 text-sm leading-6 text-slate-500">包含脚本、音频、逐句时间戳、动画卡片和人物视频引用。</p><button class="mt-5 inline-flex w-full items-center justify-center gap-2 bg-slate-950 px-4 py-3.5 text-sm font-black text-white" @click="exportProject"><Download :size="17" />下载工程包</button><router-link to="/tools/digital-human/synthesis" class="mt-3 inline-flex w-full items-center justify-center gap-2 border border-slate-300 bg-white px-4 py-3.5 text-sm font-black"><Video :size="17" />打开数字人合成</router-link><p class="mt-4 text-xs" :class="complete ? 'text-emerald-700' : 'text-amber-700'">{{ complete ? '核心生产资料已经齐全。' : '仍有步骤未确认，建议补齐后再进入成片。' }}</p></aside>
          </div>
        </div>
      </section>
    </div>
  </main>
</template>
