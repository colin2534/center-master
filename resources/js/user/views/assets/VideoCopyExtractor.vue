<script setup lang="ts">
import axios from 'axios';
import { AlertCircle, CheckCircle2, Clipboard, Download, ExternalLink, FileText, LibraryBig, Link2, LoaderCircle, Play, RotateCcw, Sparkles } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

type Material = {
  id: number;
  source_platform: string;
  source_url?: string;
  title?: string;
  author_name?: string;
  cover_url?: string;
  media_url?: string;
  transcript?: string;
  cleaned_text?: string;
  transcription_status?: string;
  transcription_error?: string;
  status?: string;
  created_at?: string;
  reviewed_at?: string;
};

const shareText = ref('');
const loading = ref(false);
const errorMessage = ref('');
const notice = ref('');
const material = ref<Material | null>(null);
const previewFailed = ref(false);
const saving = ref(false);
const retrying = ref(false);
const historyLoading = ref(false);
const history = ref<Material[]>([]);
const reviewingIds = ref<number[]>([]);
const previewStatus = ref<'missing' | 'processing' | 'ready' | 'failed'>('missing');
const previewUrl = ref('');
const previewMessage = ref('');
let pollTimer: ReturnType<typeof setTimeout> | null = null;
let previewPollTimer: ReturnType<typeof setTimeout> | null = null;

const transcript = computed(() => material.value?.cleaned_text || material.value?.transcript || '');
const isTranscribing = computed(() => ['pending', 'processing'].includes(material.value?.transcription_status || ''));
const platformLabel = computed(() => ({ douyin: '抖音', xiaohongshu: '小红书', kuaishou: '快手', tiktok: 'TikTok', manual: '直接视频' }[material.value?.source_platform || ''] || '视频'));

function platformName(platform: string) {
  return ({ douyin: '抖音', xiaohongshu: '小红书', kuaishou: '快手', tiktok: 'TikTok', manual: '直接视频' } as Record<string, string>)[platform] || '视频';
}

function upsertHistory(item: Material) {
  const index = history.value.findIndex(record => record.id === item.id);
  if (index >= 0) history.value[index] = item;
  else history.value.unshift(item);
}

function safeErrorMessage(error: any, fallback: string) {
  const message = error?.response?.data?.message || error?.message;
  if (typeof message !== 'string') return fallback;

  const normalized = message.trim();
  if (!normalized || normalized.length > 240 || normalized.includes('SQLSTATE') || normalized.startsWith('{') || normalized.startsWith('[')) {
    return fallback;
  }

  return normalized;
}

async function loadHistory() {
  historyLoading.value = true;
  try {
    const response = await axios.get('/user/video-copy-extractor');
    history.value = response.data?.data?.items || [];
  } catch {
    errorMessage.value = '提取记录读取失败，请刷新页面重试。';
  } finally {
    historyLoading.value = false;
  }
}

async function extractVideo() {
  if (!shareText.value.trim() || loading.value) return;
  stopPolling();
  loading.value = true;
  errorMessage.value = '';
  notice.value = '';
  previewFailed.value = false;
  material.value = null;

  try {
    const response = await axios.post('/user/video-copy-extractor', { share_text: shareText.value.trim() });
    if (response.data?.status !== 'success') throw new Error(response.data?.message || '视频解析失败。');
    material.value = response.data?.data?.material || null;
    if (material.value) upsertHistory(material.value);
    void preparePreview();
    notice.value = response.data?.message || '视频已解析。';
    if (isTranscribing.value) schedulePolling(1500);
  } catch (error: any) {
    errorMessage.value = safeErrorMessage(error, '视频解析暂时未完成，请稍后重试；不会重复扣费。');
  } finally {
    loading.value = false;
  }
}

function schedulePreviewPolling(delay = 2000) {
  if (previewPollTimer) clearTimeout(previewPollTimer);
  previewPollTimer = setTimeout(refreshPreview, delay);
}

async function preparePreview() {
  if (!material.value) return;
  previewStatus.value = 'processing';
  previewMessage.value = '视频正在缓存，完成后即可站内播放和下载。';
  try {
    const response = await axios.post(`/user/content-materials/${material.value.id}/preview-cache`);
    const data = response.data?.data || {};
    previewStatus.value = data.status || 'processing';
    previewMessage.value = data.message || previewMessage.value;
    if (previewStatus.value === 'ready') {
      previewUrl.value = `/user/content-materials/${material.value.id}/preview`;
    } else {
      schedulePreviewPolling();
    }
  } catch (error: any) {
    previewStatus.value = 'failed';
    previewMessage.value = error?.response?.data?.message || '视频缓存暂时失败，可以点击重新缓存。';
  }
}

async function refreshPreview() {
  if (!material.value) return;
  try {
    const response = await axios.get(`/user/content-materials/${material.value.id}/preview-status`);
    const data = response.data?.data || {};
    previewStatus.value = data.status || 'missing';
    previewMessage.value = data.message || '';
    if (previewStatus.value === 'ready') {
      previewUrl.value = data.preview_url || `/user/content-materials/${material.value.id}/preview`;
      previewFailed.value = false;
    } else if (previewStatus.value === 'processing') {
      schedulePreviewPolling();
    }
  } catch (error: any) {
    previewStatus.value = 'failed';
    previewMessage.value = error?.response?.data?.message || '视频缓存状态读取失败。';
  }
}

function schedulePolling(delay = 3000) {
  if (pollTimer) clearTimeout(pollTimer);
  pollTimer = setTimeout(refreshTranscription, delay);
}

async function refreshTranscription() {
  if (!material.value) return;
  try {
    const response = await axios.get(`/user/content-materials/${material.value.id}/transcription`);
    if (response.data?.data) material.value = response.data.data;
    if (material.value) upsertHistory(material.value);
    if (isTranscribing.value) schedulePolling();
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '转录状态读取失败，请稍后点击刷新。';
  }
}

async function saveToLibrary() {
  if (!material.value || saving.value) return;
  saving.value = true;
  try {
    const response = await axios.post(`/user/content-materials/${material.value.id}/review`, { status: 'library' });
    material.value = response.data?.data || material.value;
    if (material.value) upsertHistory(material.value);
    notice.value = '视频和转录文案已保存到素材库。';
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '保存素材库失败。';
  } finally {
    saving.value = false;
  }
}

async function reviewHistory(item: Material) {
  if (item.status === 'library' || reviewingIds.value.includes(item.id)) return;
  reviewingIds.value.push(item.id);
  try {
    const response = await axios.post(`/user/content-materials/${item.id}/review`, { status: 'library' });
    const updated = response.data?.data || { ...item, status: 'library' };
    upsertHistory(updated);
    if (material.value?.id === item.id) material.value = updated;
    notice.value = '素材已审核入库。';
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '审核入库失败。';
  } finally {
    reviewingIds.value = reviewingIds.value.filter(id => id !== item.id);
  }
}

function openHistory(item: Material) {
  stopPolling();
  material.value = item;
  previewFailed.value = false;
  previewStatus.value = 'missing';
  previewUrl.value = '';
  void preparePreview();
  if (isTranscribing.value) schedulePolling(800);
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

async function retryTranscription() {
  if (!material.value || retrying.value) return;
  retrying.value = true;
  errorMessage.value = '';
  try {
    const response = await axios.post(`/user/content-materials/${material.value.id}/transcription`);
    if (response.data?.status !== 'success') throw new Error(response.data?.message || '重新提交转录失败。');
    material.value = response.data?.data || material.value;
    if (material.value) upsertHistory(material.value);
    notice.value = response.data?.message || '转录任务已重新提交。';
    if (isTranscribing.value) schedulePolling(1200);
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || error?.message || '重新提交转录失败。';
  } finally {
    retrying.value = false;
  }
}

async function copyTranscript() {
  if (!transcript.value) return;
  await navigator.clipboard.writeText(transcript.value);
  notice.value = '口播文案已复制。';
}

function reset() {
  stopPolling();
  shareText.value = '';
  material.value = null;
  errorMessage.value = '';
  notice.value = '';
  previewFailed.value = false;
  previewStatus.value = 'missing';
  previewUrl.value = '';
  previewMessage.value = '';
}

function stopPolling() {
  if (pollTimer) clearTimeout(pollTimer);
  pollTimer = null;
  if (previewPollTimer) clearTimeout(previewPollTimer);
  previewPollTimer = null;
}

onBeforeUnmount(stopPolling);
onMounted(loadHistory);
</script>

<template>
  <div class="min-h-screen bg-[#f4f7f8] text-slate-950">
    <header class="border-b border-slate-200 bg-white px-4 py-6 sm:px-6 lg:px-8">
      <div class="mx-auto flex max-w-[1600px] flex-col justify-between gap-5 xl:flex-row xl:items-end">
        <div>
          <p class="flex items-center gap-2 text-xs font-black text-cyan-700"><LibraryBig :size="15" /> 素材中心</p>
          <h1 class="mt-2 text-2xl font-black sm:text-3xl">视频文案提取</h1>
          <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">粘贴公开视频分享链接，直接解析视频并提取口播文案。结果会作为待审核素材保存在素材中心。</p>
        </div>
        <div class="flex flex-wrap gap-2 text-xs font-bold text-slate-600">
          <span class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2">解析采集 0.02 元</span>
          <span class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2">成功转录 0.03 元</span>
        </div>
      </div>
    </header>

    <main class="mx-auto grid max-w-[1600px] gap-5 p-4 sm:p-6 lg:grid-cols-[minmax(320px,0.85fr)_minmax(520px,1.5fr)] lg:p-8">
      <section class="self-start border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <div class="flex items-center gap-3">
          <div class="flex h-10 w-10 items-center justify-center rounded-md bg-cyan-50 text-cyan-700"><Link2 :size="20" /></div>
          <div><p class="text-xs font-black text-cyan-700">01 输入链接</p><h2 class="text-lg font-black">粘贴视频分享内容</h2></div>
        </div>

        <textarea
          v-model="shareText"
          rows="8"
          class="mt-5 w-full resize-y border border-slate-200 bg-slate-50 px-4 py-3 text-sm leading-7 outline-none transition focus:border-cyan-500 focus:bg-white"
          placeholder="可粘贴完整分享文案或视频链接，例如抖音、小红书、快手、TikTok链接。"
        />
        <p class="mt-3 text-xs leading-5 text-slate-400">目前支持抖音、小红书、快手、TikTok和直接视频地址。私密、已删除或受地区限制的作品无法解析。</p>

        <button class="mt-5 flex h-11 w-full items-center justify-center gap-2 bg-cyan-700 px-4 text-sm font-black text-white transition hover:bg-cyan-800 disabled:cursor-not-allowed disabled:opacity-50" :disabled="loading || !shareText.trim()" @click="extractVideo">
          <LoaderCircle v-if="loading" class="animate-spin" :size="17" />
          <Sparkles v-else :size="17" />
          {{ loading ? '正在解析视频' : '解析视频并转录' }}
        </button>

        <div class="mt-6 border-t border-slate-100 pt-5">
          <p class="text-xs font-black text-slate-500">处理流程</p>
          <ol class="mt-3 space-y-3 text-sm text-slate-600">
            <li class="flex gap-3"><b class="text-cyan-700">01</b><span>识别平台并取得可播放视频、封面和原始标题。</span></li>
            <li class="flex gap-3"><b class="text-cyan-700">02</b><span>优先读取独立音频，异步识别口播内容。</span></li>
            <li class="flex gap-3"><b class="text-cyan-700">03</b><span>人工检查后复制文案或审核进入素材库。</span></li>
          </ol>
        </div>
      </section>

      <section class="min-h-[620px] border border-slate-200 bg-white shadow-sm">
        <div v-if="!material" class="flex min-h-[620px] flex-col items-center justify-center px-6 text-center">
          <div class="flex h-16 w-16 items-center justify-center rounded-md bg-slate-100 text-slate-400"><FileText :size="30" /></div>
          <h2 class="mt-5 text-xl font-black">解析结果会显示在这里</h2>
          <p class="mt-2 max-w-md text-sm leading-6 text-slate-500">无需等待完整视频缓存。解析成功后可以立即尝试播放，转录在后台完成。</p>
        </div>

        <div v-else>
          <div class="flex flex-col justify-between gap-4 border-b border-slate-200 p-5 sm:flex-row sm:items-start sm:p-6">
            <div class="min-w-0">
              <div class="flex flex-wrap items-center gap-2 text-xs font-bold text-slate-500"><span class="bg-cyan-50 px-2 py-1 text-cyan-700">{{ platformLabel }}</span><span>素材 #{{ material.id }}</span></div>
              <h2 class="mt-2 line-clamp-2 text-xl font-black">{{ material.title || '待整理的视频素材' }}</h2>
              <p class="mt-1 text-xs text-slate-500">{{ material.author_name || '未记录作者' }}</p>
            </div>
            <button class="flex h-9 shrink-0 items-center gap-2 border border-slate-200 px-3 text-xs font-bold text-slate-600 hover:bg-slate-50" @click="reset"><RotateCcw :size="14" />提取新视频</button>
          </div>

          <div class="grid gap-0 xl:grid-cols-[minmax(320px,0.95fr)_minmax(360px,1.05fr)]">
            <div class="border-b border-slate-200 p-5 sm:p-6 xl:border-b-0 xl:border-r">
              <div class="flex items-center justify-between"><h3 class="flex items-center gap-2 text-sm font-black"><Play :size="16" />视频预览</h3><a v-if="material.source_url" :href="material.source_url" target="_blank" class="flex items-center gap-1 text-xs font-bold text-cyan-700">原作品<ExternalLink :size="13" /></a></div>
              <div class="relative mt-3 aspect-video overflow-hidden bg-slate-950">
                <video v-if="previewStatus === 'ready' && previewUrl && !previewFailed" :src="previewUrl" :poster="material.cover_url" controls preload="metadata" class="h-full w-full object-contain" @error="previewFailed = true" />
                <div v-else class="absolute inset-0 grid place-items-center px-6 text-center text-sm font-bold text-white">
                  <div>
                    <LoaderCircle v-if="previewStatus === 'processing'" class="mx-auto mb-2 animate-spin" :size="24" />
                    <AlertCircle v-else class="mx-auto mb-2" :size="24" />
                    <p>{{ previewMessage || '视频正在准备，完成后即可站内播放和下载。' }}</p>
                    <button v-if="previewStatus === 'failed' || previewStatus === 'missing'" class="mt-3 border border-white/40 px-3 py-2 text-xs" @click="preparePreview">重新缓存</button>
                  </div>
                </div>
              </div>
              <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3">
                <a v-if="previewStatus === 'ready'" :href="`/user/content-materials/${material.id}/download`" class="flex h-10 items-center justify-center gap-2 border border-slate-200 text-xs font-black text-slate-700 hover:bg-slate-50"><Download :size="15" />下载视频</a>
                <button v-else class="flex h-10 cursor-wait items-center justify-center gap-2 border border-slate-200 text-xs font-black text-slate-400" disabled><LoaderCircle class="animate-spin" :size="15" />视频缓存中</button>
                <a v-if="previewStatus === 'ready'" :href="`/user/content-materials/${material.id}/download/audio`" class="flex h-10 items-center justify-center gap-2 border border-slate-200 text-xs font-black text-slate-700 hover:bg-slate-50"><Download :size="15" />下载音频</a>
                <button v-else class="flex h-10 cursor-wait items-center justify-center gap-2 border border-slate-200 text-xs font-black text-slate-400" disabled><LoaderCircle class="animate-spin" :size="15" />音频准备中</button>
                <button class="flex h-10 items-center justify-center gap-2 border border-slate-200 text-xs font-black text-slate-700 hover:bg-slate-50" :disabled="material.status === 'library' || saving" @click="saveToLibrary"><LibraryBig :size="15" />{{ material.status === 'library' ? '已在素材库' : '审核入库' }}</button>
              </div>
            </div>

            <div class="p-5 sm:p-6">
              <div class="flex items-center justify-between gap-3"><h3 class="flex items-center gap-2 text-sm font-black"><FileText :size="16" />口播文案</h3><button v-if="transcript" class="flex items-center gap-1 text-xs font-bold text-cyan-700" @click="copyTranscript"><Clipboard :size="14" />复制</button></div>
              <div v-if="isTranscribing" class="mt-3 flex min-h-[310px] flex-col items-center justify-center border border-dashed border-amber-200 bg-amber-50 px-5 text-center">
                <LoaderCircle class="animate-spin text-amber-600" :size="28" /><p class="mt-3 text-sm font-black text-amber-900">正在提取音频并转录</p><p class="mt-1 text-xs leading-5 text-amber-700">可以停留等待，结果会自动刷新；也可以稍后到素材库查看。</p>
              </div>
              <div v-else-if="transcript" class="mt-3 min-h-[310px] whitespace-pre-wrap border border-slate-200 bg-slate-50 p-4 text-sm leading-7 text-slate-700">{{ transcript }}</div>
              <div v-else class="mt-3 flex min-h-[310px] flex-col items-center justify-center border border-dashed border-slate-200 px-5 text-center text-slate-500">
                <AlertCircle :size="24" />
                <p class="mt-3 text-sm font-bold">{{ material.transcription_error || '暂未识别到口播文案。' }}</p>
                <div class="mt-4 flex items-center gap-4">
                  <button class="text-xs font-black text-cyan-700" @click="refreshTranscription">刷新结果</button>
                  <button :disabled="retrying" class="text-xs font-black text-cyan-700 disabled:opacity-50" @click="retryTranscription">{{ retrying ? '正在提交' : '重新转录' }}</button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>
    </main>

    <section class="mx-auto max-w-[1600px] px-4 pb-10 sm:px-6 lg:px-8">
      <div class="border border-slate-200 bg-white shadow-sm">
        <header class="flex items-center justify-between border-b border-slate-200 px-5 py-4 sm:px-6">
          <div>
            <h2 class="text-lg font-black">提取记录</h2>
            <p class="mt-1 text-xs text-slate-500">最近 50 条链接提取记录，审核后会同步进入素材库。</p>
          </div>
          <button class="flex items-center gap-1 text-xs font-black text-cyan-700" :disabled="historyLoading" @click="loadHistory"><RotateCcw :class="historyLoading ? 'animate-spin' : ''" :size="14" />刷新</button>
        </header>

        <div class="overflow-x-auto">
          <table class="w-full min-w-[860px] text-left text-sm">
            <thead class="bg-slate-50 text-xs font-black text-slate-500">
              <tr><th class="px-5 py-3">ID</th><th class="px-5 py-3">视频素材</th><th class="px-5 py-3">转录状态</th><th class="px-5 py-3">提取时间</th><th class="px-5 py-3 text-right">操作</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="item in history" :key="item.id" class="hover:bg-slate-50/70">
                <td class="px-5 py-4 text-xs font-bold text-slate-400">#{{ item.id }}</td>
                <td class="max-w-xl px-5 py-4"><p class="line-clamp-1 font-bold text-slate-800">{{ item.title || '待整理的视频素材' }}</p><p class="mt-1 text-xs text-slate-400">{{ platformName(item.source_platform) }}</p></td>
                <td class="px-5 py-4"><span class="text-xs font-bold" :class="item.transcription_status === 'completed' ? 'text-emerald-700' : item.transcription_status === 'failed' ? 'text-rose-700' : 'text-amber-700'">{{ item.transcription_status === 'completed' ? '已完成' : item.transcription_status === 'failed' ? '失败' : '处理中' }}</span></td>
                <td class="px-5 py-4 text-xs text-slate-500">{{ item.created_at || '-' }}</td>
                <td class="px-5 py-4"><div class="flex justify-end gap-2"><button class="h-8 border border-slate-200 px-3 text-xs font-bold text-slate-600 hover:bg-white" @click="openHistory(item)">查看结果</button><button class="h-8 min-w-[76px] px-3 text-xs font-black" :class="item.status === 'library' ? 'cursor-default bg-emerald-50 text-emerald-700' : 'bg-cyan-700 text-white hover:bg-cyan-800'" :disabled="item.status === 'library' || reviewingIds.includes(item.id)" @click="reviewHistory(item)">{{ item.status === 'library' ? '已审核' : reviewingIds.includes(item.id) ? '审核中' : '审核入库' }}</button></div></td>
              </tr>
              <tr v-if="!historyLoading && !history.length"><td colspan="5" class="px-5 py-12 text-center text-sm text-slate-400">暂无提取记录。</td></tr>
              <tr v-if="historyLoading"><td colspan="5" class="px-5 py-12 text-center text-sm text-slate-400">正在读取提取记录...</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <div v-if="errorMessage || notice" class="fixed bottom-20 right-4 z-50 flex max-w-sm items-start gap-3 border px-4 py-3 text-sm font-bold shadow-lg lg:bottom-5" :class="errorMessage ? 'border-rose-200 bg-rose-50 text-rose-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800'">
      <AlertCircle v-if="errorMessage" class="mt-0.5 shrink-0" :size="17" /><CheckCircle2 v-else class="mt-0.5 shrink-0" :size="17" />
      <span>{{ errorMessage || notice }}</span>
    </div>
  </div>
</template>
