<script setup lang="ts">
import axios from 'axios';
import { Copy, Download, PlayCircle, RefreshCw, UserRound, Volume2 } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

type AvatarItem = {
  id: string;
  name: string;
  provider: string;
  avatar_id: string;
  preview_image_url?: string;
  preview_video_url?: string;
  note?: string;
};
type Voice = { id: string; title: string; description?: string };
type GalleryVoice = { id: number; name: string; voice_id: string; favorite: boolean; category: string; description?: string | null };

const avatarStorageKey = 'digital-human-avatars-v1';
const avatars = ref<AvatarItem[]>([]);
const mineVoices = ref<Voice[]>([]);
const favoriteVoices = ref<GalleryVoice[]>([]);
const selectedAvatarId = ref('');
const manualAvatarId = ref('');
const selectedVoiceId = ref('');
const manualVoiceId = ref('');
const title = ref('数字人口播');
const script = ref('大家好，今天我们用一段简短口播，验证数字人的口型、表情和自然度。');
const resolution = ref('720p');
const aspectRatio = ref('16:9');
const engine = ref('avatar_iv');
const caption = ref(true);
const speed = ref(1);
const audioUrl = ref('');
const videoId = ref('');
const videoStatus = ref('');
const videoUrl = ref('');
const loading = ref(false);
const submitting = ref(false);
const polling = ref(false);
const notice = ref('');
const error = ref('');
let pollTimer: number | undefined;

const activeAvatarId = computed(() => manualAvatarId.value.trim() || selectedAvatarId.value);
const activeVoiceId = computed(() => manualVoiceId.value.trim() || selectedVoiceId.value);
const canSubmit = computed(() => Boolean(activeAvatarId.value && activeVoiceId.value && script.value.trim()) && !submitting.value && !polling.value);

function showNotice(message: string) {
  notice.value = message;
  window.setTimeout(() => {
    if (notice.value === message) notice.value = '';
  }, 2200);
}

function apiMessage(err: any, fallback: string) {
  return err?.response?.data?.msg || err?.response?.data?.message || err?.message || fallback;
}

function loadAvatars() {
  try {
    avatars.value = JSON.parse(localStorage.getItem(avatarStorageKey) || '[]');
    if (!selectedAvatarId.value && avatars.value.length) selectedAvatarId.value = avatars.value[0].avatar_id;
  } catch {
    avatars.value = [];
  }
}

async function loadVoices() {
  const [mine, gallery] = await Promise.all([
    axios.get('/user/voice-clone/voices'),
    axios.get('/user/voice-gallery'),
  ]);
  mineVoices.value = mine.data?.data?.voices || [];
  favoriteVoices.value = (gallery.data?.data?.voices || []).filter((item: GalleryVoice) => item.favorite);
  if (!selectedVoiceId.value) {
    selectedVoiceId.value = mineVoices.value[0]?.id || favoriteVoices.value[0]?.voice_id || '';
  }
}

async function refreshData() {
  loading.value = true;
  error.value = '';
  try {
    loadAvatars();
    await loadVoices();
  } catch (err: any) {
    error.value = apiMessage(err, '数字人合成资产读取失败');
  } finally {
    loading.value = false;
  }
}

function useVoice(id: string) {
  selectedVoiceId.value = id;
  manualVoiceId.value = '';
}

async function createSpeechAudio() {
  const response = await axios.post('/user/voice-clone/tts', {
    voice_id: activeVoiceId.value,
    text: script.value.trim(),
    format: 'mp3',
    speed: speed.value,
    latency: 'normal',
  });
  const url = response.data?.data?.url || '';
  if (!url) throw new Error('语音已生成，但没有返回音频链接');
  audioUrl.value = url;
  return url;
}

async function submitVideo() {
  submitting.value = true;
  error.value = '';
  videoUrl.value = '';
  videoStatus.value = '';
  videoId.value = '';
  try {
    showNotice('正在生成口播音频');
    const generatedAudioUrl = await createSpeechAudio();
    showNotice('音频已生成，正在提交数字人合成');
    const response = await axios.post('/user/digital-human/videos', {
      title: title.value.trim() || '数字人口播',
      avatar_id: activeAvatarId.value,
      voice_id: '',
      audio_url: generatedAudioUrl,
      script: script.value.trim(),
      resolution: resolution.value,
      aspect_ratio: aspectRatio.value,
      engine: engine.value,
      caption: caption.value,
    });
    videoId.value = response.data?.data?.video_id || response.data?.data?.raw?.video_id || '';
    videoStatus.value = response.data?.data?.raw?.status || 'submitted';
    if (!videoId.value) throw new Error('任务已提交，但没有返回视频任务 ID');
    showNotice('数字人任务已提交');
    startPolling();
  } catch (err: any) {
    error.value = apiMessage(err, '数字人合成失败');
  } finally {
    submitting.value = false;
  }
}

function startPolling() {
  stopPolling();
  polling.value = true;
  pollOnce();
  pollTimer = window.setInterval(pollOnce, 8000);
}

function stopPolling() {
  if (pollTimer) window.clearInterval(pollTimer);
  pollTimer = undefined;
  polling.value = false;
}

async function pollOnce() {
  if (!videoId.value) return;
  try {
    const response = await axios.get(`/user/digital-human/videos/${encodeURIComponent(videoId.value)}`);
    const data = response.data?.data || {};
    videoStatus.value = data.status || videoStatus.value || 'processing';
    videoUrl.value = data.video_url || videoUrl.value;
    if (videoUrl.value || ['completed', 'success', 'failed', 'error'].includes(String(videoStatus.value).toLowerCase())) {
      stopPolling();
    }
  } catch (err: any) {
    error.value = apiMessage(err, '数字人任务状态查询失败');
    stopPolling();
  }
}

async function copyText(value: string, message = '已复制') {
  await navigator.clipboard.writeText(value);
  showNotice(message);
}

onMounted(() => {
  refreshData();
  window.addEventListener('digital-human-avatars-updated', loadAvatars);
});
onBeforeUnmount(() => {
  stopPolling();
  window.removeEventListener('digital-human-avatars-updated', loadAvatars);
});
</script>

<template>
  <main class="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
    <div v-if="notice" class="fixed right-6 top-6 z-50 rounded-xl bg-slate-950 px-4 py-3 text-sm font-bold text-white shadow-xl">{{ notice }}</div>

    <header class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div>
        <p class="text-xs font-black text-cyan-700">附加小工具 / 数字人</p>
        <h1 class="mt-2 text-2xl font-black text-slate-950 md:text-3xl">数字人合成</h1>
        <p class="mt-2 max-w-3xl text-sm leading-7 text-slate-500">
          选择数字人形象，调用声音克隆里的音色生成音频，再提交数字人口播视频。当前为 API 验证链路，正式计费和批量生产后续再开放。
        </p>
      </div>
      <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-bold" @click="refreshData">
        <RefreshCw :size="16" :class="{ 'animate-spin': loading }" />刷新资产
      </button>
    </header>

    <p v-if="error" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-700">{{ error }}</p>

    <section class="grid gap-6 xl:grid-cols-[0.85fr_1.15fr]">
      <aside class="space-y-5">
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
          <div class="flex items-center gap-3">
            <span class="grid h-10 w-10 place-items-center rounded-xl bg-cyan-50 text-cyan-600"><UserRound :size="20" /></span>
            <div>
              <h2 class="font-black">数字人形象</h2>
              <p class="mt-1 text-xs text-slate-500">来自“数字人形象”菜单。</p>
            </div>
          </div>
          <div class="mt-4 space-y-2">
            <button
              v-for="avatar in avatars"
              :key="avatar.id"
              class="flex w-full gap-3 rounded-xl border p-3 text-left text-sm"
              :class="selectedAvatarId === avatar.avatar_id && !manualAvatarId ? 'border-cyan-500 bg-cyan-50' : 'border-slate-200'"
              @click="selectedAvatarId = avatar.avatar_id; manualAvatarId = ''"
            >
              <img v-if="avatar.preview_image_url" :src="avatar.preview_image_url" class="h-14 w-20 rounded-lg object-cover" />
              <div class="min-w-0">
                <b class="block truncate">{{ avatar.name }}</b>
                <span class="mt-1 block truncate font-mono text-xs text-slate-400">{{ avatar.avatar_id }}</span>
              </div>
            </button>
            <p v-if="!avatars.length" class="rounded-xl bg-slate-50 p-5 text-center text-sm text-slate-400">还没有保存数字人形象，请先到“数字人形象”添加。</p>
          </div>
          <label class="mt-4 block text-sm font-bold">或粘贴形象 ID<input v-model="manualAvatarId" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 font-mono text-sm font-normal" placeholder="avatar_id" /></label>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
          <div class="flex items-center gap-3">
            <span class="grid h-10 w-10 place-items-center rounded-xl bg-violet-50 text-violet-600"><Volume2 :size="20" /></span>
            <div>
              <h2 class="font-black">声音音色</h2>
              <p class="mt-1 text-xs text-slate-500">调用声音克隆中的我的音色和收藏音色。</p>
            </div>
          </div>
          <div class="mt-4 space-y-4">
            <div>
              <h3 class="text-sm font-black">我的音色</h3>
              <div class="mt-2 space-y-2">
                <button v-for="voice in mineVoices" :key="voice.id" class="w-full rounded-xl border p-3 text-left text-sm" :class="selectedVoiceId === voice.id && !manualVoiceId ? 'border-cyan-500 bg-cyan-50' : 'border-slate-200'" @click="useVoice(voice.id)">
                  <b>{{ voice.title || '未命名音色' }}</b>
                  <span class="mt-1 block truncate font-mono text-xs text-slate-400">{{ voice.id }}</span>
                </button>
                <p v-if="!mineVoices.length" class="text-sm text-slate-400">暂无自建音色。</p>
              </div>
            </div>
            <div>
              <h3 class="text-sm font-black">我的收藏</h3>
              <div class="mt-2 space-y-2">
                <button v-for="voice in favoriteVoices" :key="voice.id" class="w-full rounded-xl border p-3 text-left text-sm" :class="selectedVoiceId === voice.voice_id && !manualVoiceId ? 'border-cyan-500 bg-cyan-50' : 'border-slate-200'" @click="useVoice(voice.voice_id)">
                  <b>{{ voice.name }}</b>
                  <span class="mt-1 block truncate font-mono text-xs text-slate-400">{{ voice.voice_id }}</span>
                </button>
                <p v-if="!favoriteVoices.length" class="text-sm text-slate-400">暂无收藏音色。</p>
              </div>
            </div>
            <label class="block text-sm font-bold">或粘贴音色 ID<input v-model="manualVoiceId" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 font-mono text-sm font-normal" placeholder="reference_id / voice_id" /></label>
          </div>
        </section>
      </aside>

      <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="font-black">合成配置</h2>
        <div class="mt-5 space-y-4">
          <label class="block text-sm font-bold">标题<input v-model="title" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-normal" /></label>
          <label class="block text-sm font-bold">口播文本<textarea v-model="script" rows="9" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-normal leading-7" placeholder="输入数字人口播文案" /></label>
          <div class="grid gap-4 md:grid-cols-2">
            <label class="block text-sm font-bold">清晰度<select v-model="resolution" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-normal"><option value="720p">720p</option><option value="1080p">1080p</option></select></label>
            <label class="block text-sm font-bold">画幅<select v-model="aspectRatio" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-normal"><option value="16:9">16:9</option><option value="9:16">9:16</option><option value="1:1">1:1</option></select></label>
            <label class="block text-sm font-bold">引擎<select v-model="engine" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-normal"><option value="avatar_iv">Avatar IV</option><option value="avatar_iii">Avatar III</option><option value="avatar_v">Avatar V</option></select></label>
            <label class="block text-sm font-bold">语速 {{ speed }}<input v-model.number="speed" class="mt-4 w-full accent-cyan-600" type="range" min="0.7" max="1.3" step="0.05" /></label>
          </div>
          <label class="flex items-center gap-2 text-sm font-bold"><input v-model="caption" type="checkbox" class="h-4 w-4 accent-cyan-600" />生成字幕文件</label>
          <button class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-950 px-4 py-4 text-sm font-black text-white disabled:bg-slate-300" :disabled="!canSubmit" @click="submitVideo">
            <PlayCircle :size="18" />{{ submitting ? '提交中...' : polling ? '生成中...' : '生成数字人口播' }}
          </button>
        </div>

        <div v-if="audioUrl || videoId || videoUrl" class="mt-6 space-y-4 rounded-xl bg-slate-50 p-4">
          <div v-if="audioUrl">
            <div class="mb-2 text-sm font-black">已生成音频</div>
            <audio :src="audioUrl" controls class="w-full"></audio>
          </div>
          <div v-if="videoId" class="flex flex-wrap items-center gap-2 text-sm">
            <span class="font-black">任务 ID：</span>
            <code class="rounded-lg bg-white px-2 py-1 text-xs">{{ videoId }}</code>
            <button class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-bold" @click="copyText(videoId, '任务 ID 已复制')"><Copy :size="14" />复制</button>
            <span class="rounded-full bg-cyan-50 px-3 py-1 text-xs font-black text-cyan-700">{{ videoStatus || 'submitted' }}</span>
          </div>
          <div v-if="videoUrl">
            <video :src="videoUrl" controls class="w-full rounded-xl bg-black"></video>
            <div class="mt-3 flex gap-2">
              <a :href="videoUrl" download class="inline-flex items-center gap-1 rounded-lg bg-cyan-600 px-3 py-2 text-xs font-bold text-white"><Download :size="14" />下载视频</a>
              <button class="inline-flex items-center gap-1 rounded-lg bg-white px-3 py-2 text-xs font-bold text-cyan-700" @click="copyText(videoUrl, '视频链接已复制')"><Copy :size="14" />复制链接</button>
            </div>
          </div>
        </div>
      </section>
    </section>
  </main>
</template>
