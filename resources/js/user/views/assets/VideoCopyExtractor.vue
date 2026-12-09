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
  transcription_progress?: string;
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
const videoAddress = computed(() => previewStatus.value === 'ready' && previewUrl.value ? new URL(previewUrl.value, window.location.origin).href : '');
let pollTimer: ReturnType<typeof setTimeout> | null = null;
let previewPollTimer: ReturnType<typeof setTimeout> | null = null;

const transcript = computed(() => material.value?.cleaned_text || material.value?.transcript || '');
const isTranscribing = computed(() => ['pending', 'processing'].includes(material.value?.transcription_status || ''));
const platformLabel = computed(() => ({ douyin: '抖音', xiaohongshu: '小红书', kuaishou: '快手', tiktok: 'TikTok', bilibili: 'B站', youtube: 'YouTube', instagram: 'Instagram', twitter: 'X', manual: '直接视频' }[material.value?.source_platform || ''] || '视频'));

function platformName(platform: string) {
  return ({ douyin: '抖音', xiaohongshu: '小红书', kuaishou: '快手', tiktok: 'TikTok', bilibili: 'B站', youtube: 'YouTube', instagram: 'Instagram', twitter: 'X', manual: '直接视频' } as Record<string, string>)[platform] || '视频';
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
  previewFailed.value = false;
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

async function copyText(text: string, success: string) {
  if (!text) return;
  errorMessage.value = '';
  notice.value = '';
  try {
    if (navigator.clipboard?.writeText) {
      try { await navigator.clipboard.writeText(text); notice.value = success; return; } catch { /* fall back to selection */ }
    }
    const input = document.createElement('textarea');
    input.value = text;
    input.setAttribute('readonly', '');
    input.style.cssText = 'position:fixed;left:-9999px;top:0';
    document.body.appendChild(input);
    input.select();
    const copied = document.execCommand('copy');
    input.remove();
    if (!copied) throw new Error('copy failed');
    notice.value = success;
  } catch {
    errorMessage.value = '复制失败，请选中文字手动复制。';
  }
}

async function copyTranscript() { await copyText(transcript.value, '口播文案已复制。'); }
async function copyVideoUrl() { await copyText(videoAddress.value, '视频地址已复制。'); }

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
  <div class="extractor">
    <header class="page-header"><p>素材中心</p><h1>视频文案提取</h1></header>
    <main class="extractor-grid">
      <section class="panel input-panel">
        <h2>视频分享链接</h2>
        <textarea v-model="shareText" aria-label="视频分享链接" rows="5" maxlength="3000" placeholder="粘贴视频链接或完整分享文字" />
        <p class="hint">支持抖音、TikTok、小红书、快手、B站、YouTube、Instagram、X。</p>
        <button class="primary" :disabled="loading || !shareText.trim()" @click="extractVideo"><LoaderCircle v-if="loading" class="animate-spin" :size="16" />{{ loading ? '正在解析' : '获取视频并提取文案' }}</button>
      </section>
      <section class="panel result-panel">
        <div v-if="!material" class="empty"><FileText :size="26" /><p>提取结果显示在这里</p></div>
        <div v-else>
          <div class="result-header"><div><span class="platform">{{ platformLabel }}</span><h2>{{ material.title || '视频素材' }}</h2><p v-if="material.author_name" class="hint">{{ material.author_name }}</p></div><button class="secondary" @click="reset">提取新视频</button></div>
          <div class="result-grid">
            <div><h3>视频</h3><div class="video-preview"><video v-if="previewStatus === 'ready' && previewUrl && !previewFailed" :src="previewUrl" :poster="material.cover_url" controls preload="metadata" @error="previewFailed = true" /><div v-else class="preview-status"><LoaderCircle v-if="previewStatus === 'processing'" class="animate-spin" :size="22" /><p>{{ previewMessage || '视频正在准备' }}</p><button v-if="previewStatus === 'failed' || previewStatus === 'missing' || previewFailed" @click="preparePreview">重新缓存</button></div></div>
              <label v-if="videoAddress" class="url-label">视频地址<textarea :value="videoAddress" readonly rows="2" aria-label="视频地址" /></label>
              <div class="actions"><button v-if="videoAddress" class="secondary" @click="copyVideoUrl">复制视频地址</button><a v-if="videoAddress" :href="videoAddress" target="_blank" rel="noopener noreferrer">打开视频</a><a v-if="videoAddress" :href="`/user/content-materials/${material.id}/download`">下载视频</a><a v-if="videoAddress" :href="`/user/content-materials/${material.id}/download/audio`">下载音频</a></div>
            </div>
            <div><h3>口播文案</h3>
              <div v-if="isTranscribing" class="transcript empty"><LoaderCircle class="animate-spin" :size="22" /><p>{{ material.transcription_progress || '正在提取音频并转录' }}</p></div>
              <div v-else-if="transcript" class="transcript transcript-text">{{ transcript }}</div>
              <div v-else class="transcript empty"><p>{{ material.transcription_error || '暂无文案' }}</p><button class="text-button" :disabled="retrying" @click="retryTranscription">{{ retrying ? '正在提交' : '重新转录' }}</button></div>
              <div class="actions"><button class="secondary" :disabled="!transcript" @click="copyTranscript">复制文案</button><button class="secondary" :disabled="material.status === 'library' || saving" @click="saveToLibrary">{{ material.status === 'library' ? '已在素材库' : '审核入库' }}</button></div>
            </div>
          </div>
        </div>
      </section>
    </main>
    <section class="panel history-panel"><div class="row"><h2>提取记录</h2><button class="text-button" :disabled="historyLoading" @click="loadHistory">刷新</button></div>
      <p v-if="historyLoading" class="hint">正在读取记录</p><p v-else-if="!history.length" class="hint">暂无提取记录</p>
      <div v-for="item in history" :key="item.id" class="history-item"><div class="history-copy"><strong>{{ item.title || '视频素材' }}</strong><p class="hint">{{ platformName(item.source_platform) }} · {{ item.created_at || '' }} · {{ item.transcription_status === 'completed' ? '已完成' : item.transcription_status === 'failed' ? '转录失败' : '处理中' }}</p></div><div class="actions"><button class="secondary" @click="openHistory(item)">查看结果</button><button class="secondary" :disabled="item.status === 'library' || reviewingIds.includes(item.id)" @click="reviewHistory(item)">{{ item.status === 'library' ? '已入库' : '审核入库' }}</button></div></div>
    </section>
    <div v-if="errorMessage || notice" class="feedback" :class="{ 'is-error': errorMessage }" role="status">{{ errorMessage || notice }}<button aria-label="关闭提示" @click="errorMessage = ''; notice = ''">×</button></div>
  </div>
</template>

<style scoped>
.extractor{min-height:100%;background:#f7f7fa;color:#29273e;padding:24px 28px}.page-header{margin-bottom:18px}.page-header p{font-size:12px;color:#777387}.page-header h1{margin:5px 0 0;font-size:23px;font-weight:700}.extractor-grid{display:grid;grid-template-columns:minmax(270px,360px) minmax(0,1fr);gap:16px}.panel{min-width:0;border:1px solid #e5e4ea;background:#fff;border-radius:8px;padding:18px}.panel h2{font-size:16px;font-weight:700}.panel h3{font-size:14px;font-weight:700}.input-panel{align-self:start}.input-panel textarea,.url-label textarea{display:block;width:100%;box-sizing:border-box;resize:vertical;border:1px solid #dedde4;border-radius:6px;padding:10px 12px;font-size:14px;line-height:1.6}.input-panel textarea{margin-top:12px}.input-panel textarea:focus,.url-label textarea:focus{outline:2px solid #d43278;outline-offset:1px}.hint{font-size:12px;line-height:1.6;color:#777387;margin-top:8px}.primary,.secondary{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:36px;border-radius:6px;padding:7px 12px;font-size:13px;font-weight:600}.primary{margin-top:14px;width:100%;background:#d43278;color:#fff}.primary:hover{background:#b72c67}.secondary{border:1px solid #dedde4;background:#fff;color:#374151}.primary:disabled,.secondary:disabled{opacity:.5;cursor:not-allowed}.empty{display:flex;min-height:200px;align-items:center;justify-content:center;flex-direction:column;gap:10px;color:#777387;font-size:14px}.result-header,.row{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}.result-header h2{margin-top:8px;overflow-wrap:anywhere}.platform{display:inline-block;background:#e9fffe;color:#374151;padding:3px 7px;border-radius:4px;font-size:12px}.result-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:20px;margin-top:18px}.video-preview{position:relative;aspect-ratio:16/9;background:#1f2937;border-radius:6px;overflow:hidden;margin-top:8px}.video-preview video{width:100%;height:100%;object-fit:contain}.preview-status{display:flex;height:100%;align-items:center;justify-content:center;flex-direction:column;gap:8px;color:#fff;text-align:center;font-size:13px}.preview-status button{text-decoration:underline}.url-label{display:block;font-size:12px;font-weight:600;margin-top:12px}.url-label textarea{margin-top:6px;font-weight:400}.actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:10px;font-size:13px}.actions a,.text-button{color:#9d245b;font-size:13px;font-weight:600}.transcript{margin-top:8px;min-height:160px;border:1px solid #ecebf0;background:#faf9fb;border-radius:6px;padding:12px}.transcript-text{white-space:pre-wrap;overflow-wrap:anywhere;font-size:14px;line-height:1.7}.save-button{margin-top:12px}.history-panel{margin-top:16px}.history-item{display:flex;align-items:center;justify-content:space-between;gap:12px;border-top:1px solid #ecebf0;padding:14px 0}.history-item:first-of-type{margin-top:12px}.history-copy{min-width:0;overflow-wrap:anywhere}.history-copy strong{font-size:14px}.history-copy .hint{margin-top:3px}.history-item .actions{margin-top:0}.feedback{position:fixed;right:20px;bottom:20px;z-index:50;display:flex;gap:12px;max-width:360px;padding:12px 14px;border:1px solid #a7e4ce;border-radius:6px;background:#effaf5;color:#16684c;font-size:13px}.feedback.is-error{border-color:#f5c5c5;background:#fff1f1;color:#a53232}.feedback button{margin-left:auto}@media(max-width:1100px){.extractor-grid{grid-template-columns:1fr}.result-grid{grid-template-columns:1fr 1fr}}@media(max-width:760px){.extractor{padding:16px 12px}.result-grid{grid-template-columns:1fr}.history-item{align-items:flex-start;flex-direction:column}.result-header{flex-wrap:wrap}}
</style>
