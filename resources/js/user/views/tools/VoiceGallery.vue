<script setup lang="ts">
import axios from 'axios';
import { Copy, Heart, Mic2, PlayCircle, RefreshCw, Search } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

type VoiceItem = {
  id: number;
  name: string;
  voice_id: string;
  provider: string;
  category: string;
  description?: string | null;
  tags?: string[];
  sample_url?: string | null;
  favorite: boolean;
};

const voices = ref<VoiceItem[]>([]);
const loading = ref(false);
const error = ref('');
const notice = ref('');
const keyword = ref('');
const activeCategory = ref('全部');
const previewUrls = ref<Record<number, string>>({});

const categories = computed(() => ['全部', ...Array.from(new Set(voices.value.map((item) => item.category || '通用')))]);
const filteredVoices = computed(() => {
  const key = keyword.value.trim().toLowerCase();
  return voices.value.filter((item) => {
    const categoryOk = activeCategory.value === '全部' || item.category === activeCategory.value;
    if (!categoryOk) return false;
    if (!key) return true;
    return [item.name, item.voice_id, item.category, item.description, ...(item.tags || [])]
      .join(' ')
      .toLowerCase()
      .includes(key);
  });
});

function showNotice(text: string) {
  notice.value = text;
  window.setTimeout(() => {
    if (notice.value === text) notice.value = '';
  }, 2200);
}

async function loadVoices() {
  loading.value = true;
  error.value = '';
  try {
    const res = await axios.get('/user/voice-gallery');
    voices.value = res.data?.data?.voices || [];
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '声音广场加载失败';
  } finally {
    loading.value = false;
  }
}

async function copyId(voice: VoiceItem) {
  await navigator.clipboard.writeText(voice.voice_id);
  showNotice('音色 ID 已复制');
}

async function toggleFavorite(voice: VoiceItem) {
  try {
    const res = voice.favorite
      ? await axios.delete(`/user/voice-gallery/${voice.id}/favorite`)
      : await axios.post(`/user/voice-gallery/${voice.id}/favorite`);
    voice.favorite = Boolean(res.data?.data?.favorite);
    showNotice(voice.favorite ? '已收藏' : '已取消收藏');
    voices.value = [...voices.value].sort((a, b) => Number(b.favorite) - Number(a.favorite));
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '收藏失败';
  }
}

async function previewVoice(voice: VoiceItem) {
  if (previewUrls.value[voice.id]) return;
  if (!voice.sample_url) return;
  previewUrls.value = { ...previewUrls.value, [voice.id]: voice.sample_url };
  window.setTimeout(() => document.querySelector<HTMLAudioElement>(`#voice-preview-${voice.id}`)?.play(), 0);
}

onMounted(loadVoices);
</script>

<template>
  <div class="mx-auto max-w-7xl p-4 md:p-8">
    <div v-if="notice" class="fixed right-6 top-6 z-50 rounded-xl bg-slate-950 px-4 py-3 text-sm font-bold text-white shadow-xl">
      {{ notice }}
    </div>

    <header class="mb-6 flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div>
        <div class="inline-flex items-center gap-2 rounded-full bg-violet-50 px-3 py-1 text-xs font-black text-violet-700">
          <Mic2 :size="14" /> 附加小工具
        </div>
        <h1 class="mt-3 text-2xl font-black text-slate-950 md:text-3xl">声音广场</h1>
        <p class="mt-2 max-w-3xl text-sm leading-7 text-slate-500">
          维护常用 Fish Audio 音色 ID。复制后可在音色克隆、绘本生成、宣传片生成等需要朗读音色的位置使用。
        </p>
      </div>
      <button class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-bold text-slate-700" @click="loadVoices">
        <RefreshCw :size="17" :class="{ 'animate-spin': loading }" /> 刷新
      </button>
    </header>

    <div v-if="error" class="mb-6 rounded-2xl border border-red-100 bg-red-50 p-4 text-sm font-bold text-red-600">
      {{ error }}
    </div>

    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
      <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex flex-wrap gap-2">
          <button
            v-for="category in categories"
            :key="category"
            class="rounded-full px-4 py-2 text-sm font-black transition"
            :class="activeCategory === category ? 'bg-slate-950 text-white' : 'bg-slate-50 text-slate-500 hover:bg-slate-100'"
            @click="activeCategory = category"
          >
            {{ category }}
          </button>
        </div>
        <label class="relative block w-full lg:w-80">
          <Search :size="16" class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
          <input v-model="keyword" class="w-full rounded-xl border border-slate-200 bg-white py-3 pl-9 pr-3 text-sm outline-none focus:border-violet-300" placeholder="搜索名称、标签、ID" />
        </label>
      </div>
    </section>

    <section v-if="loading" class="rounded-2xl border border-slate-200 bg-white p-10 text-center text-sm font-bold text-slate-400">
      加载中...
    </section>

    <section v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <article v-for="voice in filteredVoices" :key="voice.id" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0">
            <div class="flex items-center gap-2">
              <h2 class="truncate text-base font-black text-slate-950">{{ voice.name }}</h2>
              <span class="rounded-full bg-violet-50 px-2 py-1 text-[11px] font-black text-violet-700">{{ voice.category }}</span>
            </div>
            <p class="mt-2 line-clamp-3 text-sm leading-6 text-slate-500">{{ voice.description || '暂无说明' }}</p>
          </div>
          <button class="shrink-0 rounded-full p-2 transition" :class="voice.favorite ? 'bg-rose-50 text-rose-600' : 'bg-slate-50 text-slate-400'" @click="toggleFavorite(voice)">
            <Heart :size="18" :fill="voice.favorite ? 'currentColor' : 'none'" />
          </button>
        </div>

        <div class="mt-4 flex flex-wrap gap-2">
          <span v-for="tag in voice.tags || []" :key="tag" class="rounded-full bg-slate-50 px-2 py-1 text-xs font-bold text-slate-500">{{ tag }}</span>
        </div>

        <div class="mt-4 rounded-xl bg-slate-50 p-3 font-mono text-xs leading-5 text-slate-500 break-all">
          {{ voice.voice_id }}
        </div>

        <div class="mt-4 flex flex-wrap gap-2">
          <button class="inline-flex items-center gap-2 rounded-xl bg-slate-950 px-4 py-2 text-xs font-black text-white" @click="copyId(voice)">
            <Copy :size="14" /> 复制 ID
          </button>
          <button v-if="voice.sample_url && !previewUrls[voice.id]" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 px-4 py-2 text-xs font-black text-slate-600" @click="previewVoice(voice)">
            <PlayCircle :size="14" />试听
          </button>
          <audio v-if="previewUrls[voice.id]" :id="`voice-preview-${voice.id}`" :src="previewUrls[voice.id]" controls class="w-full"></audio>
          <span v-if="!voice.sample_url" class="inline-flex items-center rounded-xl bg-slate-100 px-3 py-2 text-xs font-bold text-slate-400">试听准备中</span>
        </div>
      </article>

      <div v-if="!filteredVoices.length" class="col-span-full rounded-2xl border border-slate-200 bg-white p-10 text-center text-sm font-bold text-slate-400">
        暂无匹配音色
      </div>
    </section>
  </div>
</template>
