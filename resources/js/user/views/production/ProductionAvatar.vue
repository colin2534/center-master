<script setup lang="ts">
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import {
  AudioLines,
  CircleAlert,
  CircleCheck,
  Clapperboard,
  Clock3,
  Download,
  History,
  LoaderCircle,
  Ratio,
  RefreshCw,
  RotateCcw,
  Send,
  Sparkles,
} from 'lucide-vue-next';
import SpeechComposer from './SpeechComposer.vue';

type Voice = { id: number; name: string; model: string; kind: string; has_preview?: boolean };
type Task = {
  id: number;
  status: string;
  text: string;
  error?: string;
  external_task_id?: string;
  has_audio: boolean;
  created_at: string;
  ratio?: string;
};

const voices = ref<Voice[]>([]);
const tasks = ref<Task[]>([]);
const configured = ref(false);
const loaded = ref(false);
const loading = ref(false);
const refreshing = ref(false);
const loadError = ref('');
const actionError = ref('');
const notice = ref('');
const picture = ref<File | null>(null);
const retrying = ref<number | null>(null);
const form = ref({
  voice_id: '',
  text: '',
  ratio: 'portrait',
  rate: 1,
  volume: 50,
  instruction: '',
});
let timer: ReturnType<typeof setTimeout> | undefined;

const activeStatuses = ['queued', 'speech', 'submitting', 'video'];
const activeCount = computed(() => tasks.value.filter((task) => activeStatuses.includes(task.status)).length);
const completedCount = computed(() => tasks.value.filter((task) => task.status === 'completed').length);
const serviceLabel = computed(() => {
  if (!loaded.value) return '检查中';
  if (loadError.value) return '暂不可用';
  return configured.value ? '已就绪' : '待配置';
});
const serviceReady = computed(() => loaded.value && !loadError.value && configured.value);

const statusMap: Record<string, { label: string; tone: string; icon: any; spin?: boolean }> = {
  queued: { label: '排队中', tone: 'waiting', icon: Clock3 },
  speech: { label: '生成配音', tone: 'active', icon: AudioLines, spin: true },
  submitting: { label: '提交视频', tone: 'active', icon: Send, spin: true },
  video: { label: '生成视频', tone: 'active', icon: LoaderCircle, spin: true },
  completed: { label: '已完成', tone: 'done', icon: CircleCheck },
  failed: { label: '失败', tone: 'failed', icon: CircleAlert },
};
function statusInfo(status: string) {
  return statusMap[status] || { label: status || '未知状态', tone: 'waiting', icon: Clock3 };
}
function formatTime(value: string) {
  if (!value) return '时间未知';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value.replace('T', ' ').slice(0, 19);
  return new Intl.DateTimeFormat('zh-CN', {
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  }).format(date);
}
function clearTimer() {
  if (timer) clearTimeout(timer);
  timer = undefined;
}
function scheduleRefresh() {
  clearTimer();
  if (tasks.value.some((task) => activeStatuses.includes(task.status))) {
    timer = setTimeout(() => refresh(), 5000);
  }
}
async function refresh(manual = false) {
  if (manual) refreshing.value = true;
  try {
    const [voiceResponse, taskResponse] = await Promise.all([
      axios.get('/user/production/voices'),
      axios.get('/user/production/avatars'),
    ]);
    voices.value = voiceResponse.data.data.items || [];
    configured.value = Boolean(voiceResponse.data.data.configured && voiceResponse.data.data.avatar_configured);
    tasks.value = taskResponse.data.data.items || [];
    if (!form.value.voice_id && voices.value.length) form.value.voice_id = String(voices.value[0].id);
    loaded.value = true;
    loadError.value = '';
    scheduleRefresh();
  } catch (e: any) {
    loaded.value = true;
    loadError.value = e?.response?.data?.message || '生成记录读取失败，请稍后重试。';
    scheduleRefresh();
  } finally {
    if (manual) refreshing.value = false;
  }
}
function selectPicture(file: File | null) {
  picture.value = file;
}
async function submit() {
  if (loading.value || !picture.value) return;
  loading.value = true;
  actionError.value = '';
  notice.value = '';
  const data = new FormData();
  for (const [key, value] of Object.entries(form.value)) data.append(key, String(value));
  data.append('image', picture.value);
  data.append('request_key', crypto.randomUUID());
  try {
    const response = await axios.post('/user/production/avatars', data);
    if (response.data.status !== 'success') throw new Error(response.data.message || '任务提交失败。');
    notice.value = '任务已提交，可在下方查看生成进度。';
    await refresh();
  } catch (e: any) {
    actionError.value = e?.response?.data?.message || e?.message || '提交失败，请先检查生成记录，避免重复生成。';
  } finally {
    loading.value = false;
  }
}
async function retry(task: Task) {
  if (retrying.value !== null) return;
  retrying.value = task.id;
  actionError.value = '';
  try {
    const response = await axios.post(`/user/production/avatars/${task.id}/refresh`);
    if (response.data.status !== 'success') throw new Error(response.data.message || '结果查询失败。');
    notice.value = '已重新查询该任务，进度将在下方更新。';
    await refresh();
  } catch (e: any) {
    actionError.value = e?.response?.data?.message || e?.message || '结果查询失败，请稍后重试。';
  } finally {
    retrying.value = null;
  }
}
onMounted(() => refresh());
onBeforeUnmount(clearTimer);
</script>

<template>
  <div class="dh-page">
    <section class="dh-top">
      <div class="intro">
        <svg class="wave" viewBox="0 0 600 240" preserveAspectRatio="none" aria-hidden="true">
          <defs>
            <linearGradient id="dhWave">
              <stop stop-color="#ff76ab" stop-opacity="0" />
              <stop offset=".4" stop-color="#ef478b" />
              <stop offset=".82" stop-color="#7560d5" />
              <stop offset="1" stop-color="#a193ff" />
            </linearGradient>
          </defs>
          <path
            v-for="i in 40"
            :key="i"
            :d="`M0 ${190 + 50 * (i - 1) / 39} C160 ${265 - 180 * (i - 1) / 39} 206 ${10 + 340 * (i - 1) / 39} 352 ${126 + 61 * (i - 1) / 39} S495 ${-50 + 285 * (i - 1) / 39} 640 ${87 - 60 * (i - 1) / 39}`"
            fill="none"
            stroke="url(#dhWave)"
            stroke-width=".95"
            opacity=".56"
          />
        </svg>
        <div class="intro-copy">
          <span class="eyebrow"><Sparkles /> AI+ 新媒体 · 数字人</span>
          <h1>数字人口播</h1>
          <p>准备一张正脸照，搭配口播文案与喜欢的音色，生成你的数字人视频。</p>
          <div class="feature-tags">
            <span><Ratio /> 支持 9:16 与 16:9</span>
            <span><AudioLines /> 配音最长 180 秒</span>
          </div>
        </div>
      </div>

      <div class="overview" aria-label="数字人概况">
        <article class="summary">
          <div class="summary-main">
            <span class="summary-icon indigo"><Clapperboard /></span>
            <div>
              <span class="summary-label">最近任务</span>
              <strong>{{ loaded ? tasks.length : '—' }}<small> 条</small></strong>
            </div>
          </div>
          <span class="summary-meta">{{ loaded ? `${completedCount} 条已完成` : '正在同步记录' }}<template v-if="activeCount"> · {{ activeCount }} 条进行中</template></span>
        </article>
        <article class="summary">
          <div class="summary-main">
            <span class="summary-icon" :class="serviceReady ? 'green' : 'rose'"><CircleCheck v-if="serviceReady" /><CircleAlert v-else /></span>
            <div>
              <span class="summary-label">生成服务</span>
              <strong class="service-label">{{ serviceLabel }}</strong>
            </div>
          </div>
          <span class="summary-meta">{{ serviceReady ? '文案、配音与视频服务可用' : loaded ? '请检查服务配置后再生成' : '正在检查服务状态' }}</span>
        </article>
      </div>
    </section>

    <div v-if="configured === false && loaded && !loadError" class="notice warning" role="status">
      <CircleAlert />
      <span>数字人生成服务暂未就绪，请稍后再试或联系管理员完成服务配置。</span>
    </div>
    <div v-if="loadError || actionError" class="notice error" role="alert">
      <CircleAlert />
      <span>{{ actionError || loadError }}</span>
      <button v-if="loadError" type="button" :disabled="refreshing" @click="refresh(true)">重新加载</button>
    </div>
    <div v-if="notice" class="notice success" role="status">
      <CircleCheck />
      <span>{{ notice }}</span>
    </div>

    <SpeechComposer
      avatar
      class="studio-wrap"
      :voices="voices"
      :form="form"
      :busy="loading"
      :configured="configured"
      @image="selectPicture"
      @submit="submit"
    />

    <section class="records" aria-labelledby="records-title">
      <header class="records-head">
        <div>
          <span class="section-eyebrow"><History /> 生成记录</span>
          <h2 id="records-title">最近生成</h2>
          <p>查看配音、生成进度和完成的视频。</p>
        </div>
        <button class="refresh-button" type="button" :disabled="refreshing" @click="refresh(true)">
          <RefreshCw :class="{ spin: refreshing }" />
          {{ refreshing ? '正在刷新' : '刷新状态' }}
        </button>
      </header>

      <div v-if="!loaded && !tasks.length" class="empty-state">
        <LoaderCircle class="spin" />
        <strong>正在读取生成记录…</strong>
        <span>稍等片刻，你的数字人口播任务会显示在这里。</span>
      </div>
      <div v-else-if="!tasks.length" class="empty-state">
        <span class="empty-icon"><Clapperboard /></span>
        <strong>还没有生成记录</strong>
        <span>完成上方定妆照与文案配音后，生成第一条数字人口播视频。</span>
      </div>
      <div v-else class="task-grid">
        <article v-for="task in tasks" :key="task.id" class="task-card">
          <header class="task-head">
            <div class="task-title">
              <span class="task-icon"><Clapperboard /></span>
              <div>
                <strong>{{ task.ratio === 'landscape' ? '横屏数字人口播' : '竖屏数字人口播' }}</strong>
                <small>任务 #{{ task.id }} · {{ formatTime(task.created_at) }}</small>
              </div>
            </div>
            <span class="task-status" :class="statusInfo(task.status).tone">
              <component :is="statusInfo(task.status).icon" :class="{ spin: statusInfo(task.status).spin }" />
              {{ statusInfo(task.status).label }}
            </span>
          </header>

          <p class="task-text">{{ task.text }}</p>
          <div v-if="task.error" class="task-error" role="alert"><CircleAlert /> <span>{{ task.error }}</span></div>

          <video
            v-if="task.status === 'completed'"
            class="task-video"
            :class="{ landscape: task.ratio === 'landscape' }"
            controls
            preload="metadata"
            :src="`/user/production/avatars/${task.id}/video`"
          />

          <div v-if="task.has_audio" class="audio-box">
            <span><AudioLines /> 配音音轨</span>
            <audio controls preload="none" :src="`/user/production/avatars/${task.id}/audio`" />
          </div>

          <footer class="task-actions">
            <a v-if="task.status === 'completed'" class="action primary-link" :href="`/user/production/avatars/${task.id}/video`" download>
              <Download /> 下载视频
            </a>
            <a v-if="task.has_audio" class="action" :href="`/user/production/avatars/${task.id}/audio`" download>
              <Download /> 下载配音
            </a>
            <button
              v-if="task.status === 'failed' && task.external_task_id"
              type="button"
              class="action"
              :disabled="retrying !== null"
              @click="retry(task)"
            >
              <LoaderCircle v-if="retrying === task.id" class="spin" /><RotateCcw v-else />
              {{ retrying === task.id ? '查询中…' : '重新查询已有视频' }}
            </button>
            <span v-if="task.external_task_id" class="task-id" :title="task.external_task_id">任务编号 {{ task.external_task_id }}</span>
          </footer>
        </article>
      </div>
    </section>
  </div>
</template>

<style scoped>
.dh-page,
.dh-page * {
  box-sizing: border-box;
}
.dh-page {
  --p: #d43278;
  --p-dark: #b72c67;
  --s: #6556bb;
  --ink: #29273e;
  --muted: #777387;
  --line: #e5e4ec;
  width: 100%;
  min-height: 100vh;
  padding: 28px 32px 64px;
  margin: 0 auto;
  overflow-x: hidden;
  color: var(--ink);
  font: 14px Inter, "Microsoft YaHei", sans-serif;
  background: #f7f7fa;
}
.dh-top {
  display: grid;
  grid-template-columns: minmax(0, 1.9fr) minmax(260px, 1fr);
  gap: 16px;
  width: 100%;
  max-width: 1380px;
  margin: 0 auto;
}
.intro {
  position: relative;
  display: flex;
  align-items: center;
  min-width: 0;
  min-height: 192px;
  padding: 26px 30px;
  overflow: hidden;
  background: linear-gradient(112deg, #fff 8%, #fff5f9 56%, #efedff);
  border: 1px solid var(--line);
  border-radius: 8px;
  box-shadow: 0 2px 6px rgb(41 39 62 / 3%);
}
.intro .wave {
  position: absolute;
  top: 0;
  right: 0;
  width: 58%;
  height: 100%;
  pointer-events: none;
}
.intro-copy {
  position: relative;
  z-index: 1;
  max-width: 62%;
}
.eyebrow,
.section-eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: var(--p-dark);
  font-size: 12px;
  font-weight: 700;
  letter-spacing: .04em;
}
.eyebrow svg,
.section-eyebrow svg {
  width: 15px;
  height: 15px;
}
.intro h1 {
  margin: 9px 0 7px;
  font-size: 26px;
  font-weight: 650;
  line-height: 1.3;
  letter-spacing: -.01em;
}
.intro p {
  max-width: 500px;
  margin: 0;
  color: #686478;
  font-size: 14px;
  line-height: 1.7;
}
.feature-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 15px;
}
.feature-tags span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 5px 8px;
  color: #59556e;
  font-size: 11px;
  font-weight: 600;
  background: rgb(255 255 255 / 72%);
  border: 1px solid rgb(101 86 187 / 12%);
  border-radius: 5px;
}
.feature-tags svg {
  width: 13px;
  height: 13px;
  color: var(--s);
}
.overview {
  display: grid;
  grid-template-rows: repeat(2, minmax(0, 1fr));
  gap: 14px;
  min-width: 0;
}
.summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  min-width: 0;
  padding: 15px 18px;
  margin: 0;
  background: #fff;
  border: 1px solid var(--line);
  border-radius: 8px;
  box-shadow: 0 2px 6px rgb(41 39 62 / 3%);
}
.summary-main {
  display: flex;
  align-items: center;
  gap: 11px;
  min-width: 0;
}
.summary-icon {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  width: 38px;
  height: 38px;
  color: var(--s);
  background: #eeeafb;
  border-radius: 8px;
}
.summary-icon.green {
  color: #16805f;
  background: #e7f6ef;
}
.summary-icon.rose {
  color: var(--p-dark);
  background: #fce9f1;
}
.summary-icon svg {
  width: 19px;
  height: 19px;
}
.summary-label {
  display: block;
  margin-bottom: 2px;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.3;
}
.summary strong {
  display: block;
  color: var(--ink);
  font: 650 23px/1.25 Inter, "Microsoft YaHei", sans-serif;
  font-variant-numeric: tabular-nums;
}
.summary strong small {
  color: var(--muted);
  font: 500 12px Inter, "Microsoft YaHei", sans-serif;
}
.summary strong.service-label {
  font-size: 19px;
}
.summary-meta {
  color: #888498;
  font-size: 11px;
  line-height: 1.5;
  text-align: right;
}
.notice {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  width: 100%;
  max-width: 1380px;
  padding: 10px 12px;
  margin: 14px auto 0;
  color: #6f4d19;
  font-size: 13px;
  line-height: 1.55;
  background: #fff8e8;
  border: 1px solid #f5e5be;
  border-radius: 7px;
}
.notice.error {
  color: #9b2940;
  background: #fff1f3;
  border-color: #f5d3da;
}
.notice.success {
  color: #176c53;
  background: #edf9f3;
  border-color: #ccebdc;
}
.notice > svg {
  flex: none;
  width: 16px;
  height: 16px;
  margin-top: 2px;
}
.notice button {
  flex: none;
  padding: 2px 5px;
  margin-left: auto;
  color: inherit;
  font: 650 12px Inter, "Microsoft YaHei", sans-serif;
  background: rgb(255 255 255 / 65%);
  border: 1px solid currentColor;
  border-radius: 4px;
  cursor: pointer;
}
.studio-wrap {
  max-width: 1380px;
  margin: 18px auto 0;
}
.records {
  width: 100%;
  max-width: 1380px;
  padding-top: 25px;
  margin: 25px auto 0;
  border-top: 1px solid var(--line);
}
.records-head {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 14px;
}
.section-eyebrow {
  color: var(--s);
  font-size: 11px;
}
.records h2 {
  margin: 5px 0 3px;
  font-size: 19px;
  font-weight: 650;
  line-height: 1.35;
}
.records-head p {
  margin: 0;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.55;
}
.refresh-button {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 6px;
  min-height: 36px;
  padding: 7px 11px;
  color: #514d65;
  font: 600 12px Inter, "Microsoft YaHei", sans-serif;
  background: #fff;
  border: 1px solid #dfdde7;
  border-radius: 6px;
  cursor: pointer;
  transition: color .16s, border-color .16s, background .16s;
}
.refresh-button:hover:not(:disabled) {
  color: var(--s);
  background: #f9f7fe;
  border-color: #c7bfe3;
}
.refresh-button:disabled {
  cursor: wait;
  opacity: .65;
}
.refresh-button:focus-visible,
.task-actions .action:focus-visible,
.notice button:focus-visible {
  outline: 2px solid var(--s);
  outline-offset: 2px;
}
.refresh-button svg {
  width: 15px;
  height: 15px;
}
.empty-state {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 190px;
  padding: 28px;
  color: var(--muted);
  text-align: center;
  background: #fff;
  border: 1px dashed #d8d4e4;
  border-radius: 8px;
}
.empty-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 48px;
  height: 48px;
  margin-bottom: 5px;
  color: var(--s);
  background: #eeeafb;
  border-radius: 10px;
}
.empty-icon svg {
  width: 23px;
  height: 23px;
}
.empty-state > .spin {
  width: 24px;
  height: 24px;
  margin-bottom: 4px;
  color: var(--s);
}
.empty-state strong {
  color: #454157;
  font-size: 14px;
  font-weight: 650;
}
.empty-state span {
  max-width: 360px;
  font-size: 12px;
  line-height: 1.6;
}
.task-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 15px;
  align-items: start;
}
.task-card {
  min-width: 0;
  padding: 18px;
  background: #fff;
  border: 1px solid var(--line);
  border-radius: 8px;
  box-shadow: 0 2px 6px rgb(41 39 62 / 3%);
}
.task-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}
.task-title {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}
.task-icon {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  color: var(--s);
  background: #eeeafb;
  border-radius: 8px;
}
.task-icon svg {
  width: 18px;
  height: 18px;
}
.task-title > div {
  min-width: 0;
}
.task-title strong {
  display: block;
  overflow: hidden;
  font-size: 14px;
  font-weight: 650;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.task-title small {
  display: block;
  margin-top: 2px;
  overflow: hidden;
  color: var(--muted);
  font-size: 11px;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.task-status {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 5px;
  padding: 5px 8px;
  color: #696476;
  font-size: 11px;
  font-weight: 650;
  line-height: 1;
  background: #f3f2f7;
  border-radius: 999px;
}
.task-status svg {
  width: 13px;
  height: 13px;
}
.task-status.active {
  color: #5546a7;
  background: #efecfb;
}
.task-status.done {
  color: #146b52;
  background: #e8f6ef;
}
.task-status.failed {
  color: #a32f3f;
  background: #fff0f2;
}
.task-text {
  padding: 12px 13px;
  margin: 14px 0 0;
  color: #514d62;
  font-size: 13px;
  line-height: 1.75;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  background: #faf9fc;
  border: 1px solid #f0eef4;
  border-radius: 6px;
}
.task-error {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  padding: 9px 10px;
  margin-top: 10px;
  color: #9b2940;
  font-size: 12px;
  line-height: 1.55;
  background: #fff1f3;
  border-radius: 6px;
}
.task-error svg {
  flex: none;
  width: 15px;
  height: 15px;
  margin-top: 2px;
}
.task-video {
  display: block;
  width: auto;
  max-width: 100%;
  max-height: 420px;
  margin: 13px auto 0;
  background: #1f1d2c;
  border-radius: 6px;
}
.task-video.landscape {
  width: 100%;
}
.audio-box {
  display: grid;
  gap: 7px;
  padding: 10px 11px;
  margin-top: 12px;
  background: #f8f7fb;
  border: 1px solid #eeecf3;
  border-radius: 6px;
}
.audio-box > span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  color: #615d73;
  font-size: 11px;
  font-weight: 600;
}
.audio-box > span svg {
  width: 14px;
  height: 14px;
  color: var(--s);
}
.audio-box audio {
  display: block;
  width: 100%;
  height: 34px;
}
.task-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding-top: 13px;
  margin-top: 13px;
  border-top: 1px solid #f0eef4;
}
.action {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  min-height: 32px;
  padding: 6px 10px;
  color: #514d65;
  font: 600 12px Inter, "Microsoft YaHei", sans-serif;
  text-decoration: none;
  background: #fff;
  border: 1px solid #dfdde7;
  border-radius: 6px;
  cursor: pointer;
  transition: color .16s, border-color .16s, background .16s;
}
.action:hover:not(:disabled) {
  color: var(--s);
  background: #f8f6fe;
  border-color: #c7bfe3;
}
.action.primary-link {
  color: #fff;
  background: var(--p);
  border-color: var(--p);
}
.action.primary-link:hover {
  color: #fff;
  background: var(--p-dark);
  border-color: var(--p-dark);
}
.action:disabled {
  cursor: wait;
  opacity: .6;
}
.action svg {
  width: 14px;
  height: 14px;
}
.task-id {
  margin-left: auto;
  overflow: hidden;
  color: #9995a8;
  font-size: 10px;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.spin {
  animation: spin .9s linear infinite;
}
@keyframes spin {
  to { transform: rotate(360deg); }
}
@media (max-width: 1280px) {
  .dh-page {
    padding-right: 24px;
    padding-left: 24px;
  }
  .intro {
    padding: 24px;
  }
  .summary {
    padding: 13px 14px;
  }
  .summary-meta {
    max-width: 165px;
  }
}
@media (max-width: 1180px) {
  .dh-top {
    grid-template-columns: 1fr;
  }
  .overview {
    grid-template-rows: auto;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .task-grid {
    grid-template-columns: 1fr;
  }
}
@media (max-width: 700px) {
  .dh-page {
    padding: 18px 16px 46px;
  }
  .intro {
    min-height: 182px;
    padding: 22px 19px;
  }
  .intro .wave {
    right: -36%;
    width: 92%;
    opacity: .7;
  }
  .intro-copy {
    max-width: 100%;
  }
  .intro h1 {
    font-size: 23px;
  }
  .intro p {
    max-width: 310px;
    font-size: 13px;
  }
  .overview {
    gap: 10px;
  }
  .summary {
    flex-wrap: wrap;
    align-content: center;
    gap: 7px;
    padding: 13px 12px;
  }
  .summary-main {
    gap: 8px;
  }
  .summary-icon {
    width: 32px;
    height: 32px;
  }
  .summary-icon svg {
    width: 17px;
    height: 17px;
  }
  .summary strong {
    font-size: 20px;
  }
  .summary strong.service-label {
    font-size: 16px;
  }
  .summary-label {
    font-size: 11px;
  }
  .summary-meta {
    flex-basis: 100%;
    max-width: none;
    font-size: 11px;
    text-align: left;
  }
  .records {
    padding-top: 20px;
    margin-top: 20px;
  }
  .records-head {
    align-items: center;
  }
  .records-head p {
    display: none;
  }
  .task-card {
    padding: 15px;
  }
  .task-title small {
    max-width: 180px;
  }
}
@media (max-width: 380px) {
  .summary-icon {
    width: 29px;
    height: 29px;
  }
  .summary {
    padding: 11px 9px;
  }
  .task-head {
    align-items: flex-start;
  }
  .task-id {
    flex-basis: 100%;
    margin-left: 0;
  }
}
@media (prefers-reduced-motion: reduce) {
  .refresh-button,
  .action {
    transition: none;
  }
  .spin {
    animation: none;
  }
}
</style>
