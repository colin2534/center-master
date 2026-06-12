<script setup lang="ts">
import axios from 'axios';
import { Copy, Download, Mic2, PlayCircle, RefreshCw, UploadCloud, WandSparkles } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

type Voice = {
  id: string;
  title: string;
  description?: string;
  state?: string;
  visibility?: string;
  sample_name?: string;
  created_at?: string;
  updated_at?: string;
};

const voices = ref<Voice[]>([]);
const configured = ref(true);
const loadingVoices = ref(false);
const creating = ref(false);
const generating = ref(false);
const notice = ref('');
const error = ref('');

const voiceTitle = ref('');
const voiceDescription = ref('');
const transcript = ref('');
const audioFile = ref<File | null>(null);

const selectedVoiceId = ref('');
const pastedVoiceId = ref('');
const ttsText = ref('');
const audioUrl = ref('');
const audioMeta = ref<any>(null);
const speed = ref(1);
const latency = ref('normal');
const format = ref('mp3');

const activeVoiceId = computed(() => pastedVoiceId.value.trim() || selectedVoiceId.value);
const canCreate = computed(() => Boolean(audioFile.value && voiceTitle.value.trim()) && !creating.value);
const canGenerate = computed(() => Boolean(activeVoiceId.value && ttsText.value.trim()) && !generating.value);

const showNotice = (message: string) => {
  notice.value = message;
  window.setTimeout(() => {
    if (notice.value === message) notice.value = '';
  }, 2200);
};

const apiMessage = (err: any, fallback: string) => err?.response?.data?.msg || err?.response?.data?.message || err?.message || fallback;

const loadVoices = async () => {
  loadingVoices.value = true;
  error.value = '';
  try {
    const res = await axios.get('/user/voice-clone/voices');
    voices.value = res.data?.data?.voices || [];
    configured.value = Boolean(res.data?.data?.configured);
    if (!selectedVoiceId.value && voices.value.length) {
      selectedVoiceId.value = voices.value[0].id;
    }
  } catch (err: any) {
    error.value = apiMessage(err, '音色列表读取失败');
  } finally {
    loadingVoices.value = false;
  }
};

const onFileChange = (event: Event) => {
  const target = event.target as HTMLInputElement;
  audioFile.value = target.files?.[0] || null;
};

const createVoice = async () => {
  if (!audioFile.value) return;
  creating.value = true;
  error.value = '';

  const form = new FormData();
  form.append('title', voiceTitle.value.trim());
  form.append('description', voiceDescription.value.trim());
  form.append('transcript', transcript.value.trim());
  form.append('audio', audioFile.value);

  try {
    const res = await axios.post('/user/voice-clone/voices', form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    const voice = res.data?.data?.voice;
    voices.value = res.data?.data?.voices || voices.value;
    if (voice?.id) {
      selectedVoiceId.value = voice.id;
      pastedVoiceId.value = '';
    }
    showNotice('音色已创建');
  } catch (err: any) {
    error.value = apiMessage(err, '音色创建失败');
  } finally {
    creating.value = false;
  }
};

const generateAudio = async () => {
  generating.value = true;
  error.value = '';
  audioUrl.value = '';
  audioMeta.value = null;

  try {
    const res = await axios.post('/user/voice-clone/tts', {
      voice_id: activeVoiceId.value,
      text: ttsText.value.trim(),
      format: format.value,
      latency: latency.value,
      speed: speed.value,
    });
    audioUrl.value = res.data?.data?.url || '';
    audioMeta.value = res.data?.data || null;
    showNotice('语音已生成');
  } catch (err: any) {
    error.value = apiMessage(err, '语音生成失败');
  } finally {
    generating.value = false;
  }
};

const copyText = async (text: string, message = '已复制') => {
  await navigator.clipboard.writeText(text);
  showNotice(message);
};

const selectVoice = (voice: Voice) => {
  selectedVoiceId.value = voice.id;
  pastedVoiceId.value = '';
};

onMounted(loadVoices);
</script>

<template>
  <div class="mx-auto max-w-7xl p-4 md:p-8">
    <div v-if="notice" class="fixed right-6 top-6 z-50 rounded-xl bg-slate-950 px-4 py-3 text-sm font-bold text-white shadow-xl">
      {{ notice }}
    </div>

    <header class="mb-6 flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div>
        <div class="inline-flex items-center gap-2 rounded-full bg-cyan-50 px-3 py-1 text-xs font-black text-cyan-700">
          <Mic2 :size="14" /> 附加小工具
        </div>
        <h1 class="mt-3 text-2xl font-black text-slate-950 md:text-3xl">音色克隆</h1>
        <p class="mt-2 max-w-3xl text-sm leading-7 text-slate-500">
          先上传一段干净样音创建音色，拿到音色 ID 后，可以反复把脚本转成同一套声音。适合绘本视频、口播旁白、短视频批量栏目。
        </p>
      </div>
      <button class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-bold text-slate-700" @click="loadVoices">
        <RefreshCw :size="17" :class="{ 'animate-spin': loadingVoices }" /> 刷新音色
      </button>
    </header>

    <div v-if="!configured" class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm font-bold leading-7 text-amber-900">
      音色服务还没有配置。请在服务器环境变量里设置 VOICE_CLONE_API_KEY；如果使用自建或中转服务，同时设置 VOICE_CLONE_API_BASE_URL。
    </div>

    <div v-if="error" class="mb-6 rounded-2xl border border-red-100 bg-red-50 p-4 text-sm font-bold text-red-600">
      {{ error }}
    </div>

    <div class="grid gap-6 xl:grid-cols-[0.95fr_1.05fr]">
      <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6">
        <div class="mb-5 flex items-center gap-3">
          <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-cyan-50 text-cyan-600">
            <UploadCloud :size="22" />
          </div>
          <div>
            <h2 class="font-black text-slate-950">创建音色</h2>
            <p class="mt-1 text-xs text-slate-400">建议上传 10-60 秒，无背景音乐、无混响、无多人说话的音频。</p>
          </div>
        </div>

        <div class="space-y-4">
          <label class="block">
            <span class="mb-1 block text-xs font-black text-slate-500">音色名称</span>
            <input v-model="voiceTitle" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-cyan-400" placeholder="例如：Colin 绘本旁白" />
          </label>

          <label class="block">
            <span class="mb-1 block text-xs font-black text-slate-500">音色说明</span>
            <input v-model="voiceDescription" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-cyan-400" placeholder="例如：温和、清晰、适合儿童绘本" />
          </label>

          <label class="block">
            <span class="mb-1 block text-xs font-black text-slate-500">样音文本，可选</span>
            <textarea v-model="transcript" rows="4" class="w-full resize-none rounded-xl border border-slate-200 px-4 py-3 text-sm leading-7 outline-none focus:border-cyan-400" placeholder="如果你知道样音里读了什么，填上可以提高稳定性。"></textarea>
          </label>

          <label class="block rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-5 text-center transition hover:border-cyan-300 hover:bg-cyan-50/40">
            <input class="hidden" type="file" accept=".wav,.mp3,.m4a,.opus,audio/*" @change="onFileChange" />
            <UploadCloud class="mx-auto text-cyan-600" :size="30" />
            <div class="mt-2 text-sm font-black text-slate-700">{{ audioFile?.name || '选择样音文件' }}</div>
            <div class="mt-1 text-xs text-slate-400">支持 wav / mp3 / m4a / opus，建议 50MB 以内。</div>
          </label>

          <button
            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-950 px-4 py-4 text-sm font-black text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:bg-slate-300"
            :disabled="!canCreate"
            @click="createVoice"
          >
            <WandSparkles :size="18" /> {{ creating ? '创建中...' : '上传并创建音色' }}
          </button>
        </div>

        <div class="mt-6 border-t border-slate-100 pt-5">
          <div class="mb-3 text-sm font-black text-slate-900">已创建音色</div>
          <div class="space-y-2">
            <button
              v-for="voice in voices"
              :key="voice.id"
              class="w-full rounded-xl border p-4 text-left transition"
              :class="selectedVoiceId === voice.id && !pastedVoiceId ? 'border-cyan-300 bg-cyan-50' : 'border-slate-200 bg-white hover:bg-slate-50'"
              @click="selectVoice(voice)"
            >
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <div class="truncate text-sm font-black text-slate-900">{{ voice.title || '未命名音色' }}</div>
                  <div class="mt-1 truncate font-mono text-xs text-slate-400">{{ voice.id }}</div>
                </div>
                <span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-black text-slate-500">{{ voice.state || 'created' }}</span>
              </div>
              <div v-if="voice.description" class="mt-2 line-clamp-2 text-xs leading-5 text-slate-500">{{ voice.description }}</div>
              <div class="mt-3 flex flex-wrap gap-2">
                <span class="rounded-full bg-slate-50 px-2 py-1 text-[10px] font-bold text-slate-400">{{ voice.sample_name || '样音已保存' }}</span>
                <button class="rounded-full bg-white px-2 py-1 text-[10px] font-bold text-cyan-600" @click.stop="copyText(voice.id, '音色 ID 已复制')">
                  复制 ID
                </button>
              </div>
            </button>
            <div v-if="!voices.length" class="rounded-xl bg-slate-50 p-5 text-center text-sm text-slate-400">
              暂无音色。先上传一段样音创建。
            </div>
          </div>
        </div>
      </section>

      <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6">
        <div class="mb-5 flex items-center gap-3">
          <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-violet-50 text-violet-600">
            <PlayCircle :size="22" />
          </div>
          <div>
            <h2 class="font-black text-slate-950">使用音色生成语音</h2>
            <p class="mt-1 text-xs text-slate-400">可以选择本地保存的音色，也可以直接粘贴外部音色 ID。</p>
          </div>
        </div>

        <div class="space-y-4">
          <label class="block">
            <span class="mb-1 block text-xs font-black text-slate-500">选择音色</span>
            <select v-model="selectedVoiceId" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-cyan-400">
              <option value="">请选择本地音色</option>
              <option v-for="voice in voices" :key="voice.id" :value="voice.id">{{ voice.title || voice.id }}</option>
            </select>
          </label>

          <label class="block">
            <span class="mb-1 block text-xs font-black text-slate-500">或粘贴音色 ID</span>
            <input v-model="pastedVoiceId" class="w-full rounded-xl border border-slate-200 px-4 py-3 font-mono text-sm outline-none focus:border-cyan-400" placeholder="reference_id / voice model id" />
          </label>

          <label class="block">
            <span class="mb-1 block text-xs font-black text-slate-500">要朗读的文本</span>
            <textarea v-model="ttsText" rows="10" class="w-full resize-none rounded-xl border border-slate-200 px-4 py-3 text-sm leading-7 outline-none focus:border-cyan-400" placeholder="把绘本脚本、口播稿或旁白文案放到这里。"></textarea>
          </label>

          <div class="grid gap-3 md:grid-cols-3">
            <label class="block">
              <span class="mb-1 block text-xs font-black text-slate-500">格式</span>
              <select v-model="format" class="w-full rounded-xl border border-slate-200 px-3 py-3 text-sm outline-none focus:border-cyan-400">
                <option value="mp3">mp3</option>
                <option value="wav">wav</option>
                <option value="opus">opus</option>
              </select>
            </label>
            <label class="block">
              <span class="mb-1 block text-xs font-black text-slate-500">延迟模式</span>
              <select v-model="latency" class="w-full rounded-xl border border-slate-200 px-3 py-3 text-sm outline-none focus:border-cyan-400">
                <option value="normal">normal</option>
                <option value="balanced">balanced</option>
                <option value="low">low</option>
              </select>
            </label>
            <label class="block">
              <span class="mb-1 block text-xs font-black text-slate-500">语速 {{ speed }}</span>
              <input v-model.number="speed" class="w-full accent-cyan-600" type="range" min="0.7" max="1.3" step="0.05" />
            </label>
          </div>

          <button
            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-cyan-600 px-4 py-4 text-sm font-black text-white transition hover:bg-cyan-700 disabled:cursor-not-allowed disabled:bg-slate-300"
            :disabled="!canGenerate"
            @click="generateAudio"
          >
            <PlayCircle :size="18" /> {{ generating ? '生成中...' : '生成语音' }}
          </button>
        </div>

        <div v-if="audioUrl" class="mt-6 rounded-2xl border border-cyan-100 bg-cyan-50 p-5">
          <div class="mb-3 text-sm font-black text-cyan-900">生成结果</div>
          <audio :src="audioUrl" class="w-full" controls></audio>
          <div class="mt-4 flex flex-wrap gap-2">
            <a :href="audioUrl" download class="inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-4 py-2 text-xs font-black text-white">
              <Download :size="15" /> 下载音频
            </a>
            <button class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2 text-xs font-black text-cyan-700" @click="copyText(audioUrl, '音频链接已复制')">
              <Copy :size="15" /> 复制链接
            </button>
          </div>
          <div v-if="audioMeta" class="mt-3 break-all rounded-xl bg-white/70 p-3 font-mono text-xs leading-5 text-slate-500">
            {{ audioMeta.url }}
          </div>
        </div>
      </section>
    </div>
  </div>
</template>
