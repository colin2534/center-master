<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import {
  Download,
  Film,
  Image as ImageIcon,
  Loader2,
  RefreshCw,
  Sparkles,
  Upload,
  X,
} from 'lucide-vue-next';

type Mode = 'video' | 'image';
type RatioOption = { value: string; label: string; shape: string };
type VideoModelOption = {
  value: string;
  label: string;
  defaultDuration: number;
  durationOptions: number[];
  cost720: number;
  cost1080: number;
  disabled: boolean;
};
type ResultItem = {
  type: Mode;
  url: string;
  prompt: string;
  model: string;
  createdAt: string;
};
type ReferenceItem = {
  id: string;
  name: string;
  dataUrl: string;
};

const mode = ref<Mode>('video');
const prompt = ref('');
const imageModel = ref('gpt-image-2-official');
const imageRatio = ref('1:1');
const imageQuality = ref('medium');
const videoModel = ref('minimax-h3-comfy');
const videoRatio = ref('16:9');
const videoResolution = ref('720p');
const videoDuration = ref(5);
const firstFrame = ref<ReferenceItem | null>(null);
const extraReferences = ref<ReferenceItem[]>([]);
const loading = ref(false);
const refreshing = ref(false);
const error = ref('');
const taskId = ref('');
const rawTaskId = ref('');
const taskStatus = ref('');
const taskProgress = ref(0);
const results = ref<ResultItem[]>([]);
let pollingTimer: number | undefined;

const imageRatios: RatioOption[] = [
  { value: 'auto', label: '自适应', shape: 'auto' },
  { value: '1:1', label: '1:1', shape: 'square' },
  { value: '3:2', label: '3:2', shape: 'landscape' },
  { value: '2:3', label: '2:3', shape: 'portrait' },
  { value: '16:9', label: '16:9', shape: 'landscapeWide' },
  { value: '9:16', label: '9:16', shape: 'portraitTall' },
  { value: '5:4', label: '5:4', shape: 'landscape' },
  { value: '4:5', label: '4:5', shape: 'portrait' },
  { value: '4:3', label: '4:3', shape: 'landscape' },
  { value: '3:4', label: '3:4', shape: 'portrait' },
  { value: '21:9', label: '21:9', shape: 'landscapeWide' },
  { value: '9:21', label: '9:21', shape: 'portraitTall' },
  { value: '2:1', label: '2:1', shape: 'landscapeWide' },
  { value: '1:2', label: '1:2', shape: 'portraitTall' },
];

const videoRatios: RatioOption[] = [
  { value: '16:9', label: '16:9', shape: 'landscapeWide' },
  { value: '9:16', label: '9:16', shape: 'portraitTall' },
  { value: '1:1', label: '1:1', shape: 'square' },
];

const videoModels: VideoModelOption[] = [
  { value: 'wan2.6-flash', label: 'Wan 2.6 Flash', defaultDuration: 5, durationOptions: [5], cost720: 0.8, cost1080: 1.4, disabled: false },
  { value: 'gemini_omni_flash', label: 'Gemini Omni Flash', defaultDuration: 6, durationOptions: [4, 6], cost720: 1, cost1080: 1.6, disabled: false },
  { value: 'minimax-h3-comfy', label: 'MiniMax H3', defaultDuration: 5, durationOptions: [2, 3, 4, 5, 6], cost720: 0.5, cost1080: 0.8, disabled: false },
];

const activeRatios = computed(() => (mode.value === 'image' ? imageRatios : videoRatios));
const activeRatio = computed({
  get: () => (mode.value === 'image' ? imageRatio.value : videoRatio.value),
  set: (value: string) => {
    if (mode.value === 'image') imageRatio.value = value;
    else videoRatio.value = value;
  },
});
const selectedVideoModel = computed(() => videoModels.find((item) => item.value === videoModel.value) || videoModels[0]);
const videoCost = computed(() => (videoResolution.value === '1080p' ? selectedVideoModel.value.cost1080 : selectedVideoModel.value.cost720));
const canGenerate = computed(() => {
  if (loading.value || prompt.value.trim().length < 5) return false;
  return mode.value === 'image' || Boolean(firstFrame.value);
});
const resultForMode = computed(() => results.value.filter((item) => item.type === mode.value));
const allReferenceImages = computed(() => [
  ...(firstFrame.value ? [firstFrame.value.dataUrl] : []),
  ...extraReferences.value.map((item) => item.dataUrl),
]);

watch(selectedVideoModel, (model) => {
  if (!model.durationOptions.includes(videoDuration.value)) {
    videoDuration.value = model.defaultDuration;
  }
}, { immediate: true });

function switchMode(next: Mode) {
  mode.value = next;
  error.value = '';
}

function ratioShapeClass(shape: string) {
  return {
    square: 'h-4 w-4',
    landscape: 'h-3.5 w-5',
    landscapeWide: 'h-2.5 w-5',
    portrait: 'h-5 w-3.5',
    portraitTall: 'h-5 w-2.5',
    auto: 'h-4 w-4 border-dashed',
  }[shape] || 'h-4 w-4';
}

function upstreamImageSize(ratio: string) {
  if (['2:3', '9:16', '4:5', '3:4', '9:21', '1:2'].includes(ratio)) return '1024x1536';
  if (['3:2', '16:9', '5:4', '4:3', '21:9', '2:1'].includes(ratio)) return '1536x1024';
  if (ratio === 'auto') return 'auto';
  return '1024x1024';
}

function videoModelConfig() {
  if (videoModel.value === 'minimax-h3-comfy') {
    return {
      name: selectedVideoModel.value.label,
      provider: 'h3_comfy',
      base_url: '',
      api_key: '',
      auth_type: 'none',
      api_key_header: 'Authorization',
      model: videoModel.value,
      submit_path: '/prompt',
      query_path: '/history/{task_id}',
      image_field: 'image',
      image_transport: 'data_url',
      task_id_path: 'prompt_id',
      status_path: 'status',
      progress_path: 'progress',
      video_url_path: 'video_url',
      error_path: 'error',
      extra_payload_json: '',
      extra_headers_json: '',
    };
  }

  return {
    name: selectedVideoModel.value.label,
    provider: 'toapis',
    base_url: '',
    api_key: '',
    auth_type: 'bearer',
    api_key_header: 'Authorization',
    model: videoModel.value,
    submit_path: '/videos/generations',
    query_path: '/videos/generations/{task_id}',
    image_field: 'image_urls',
    image_transport: 'upload_to_toapis',
    task_id_path: 'id',
    status_path: 'status',
    progress_path: 'progress',
    video_url_path: 'result.data.0.url',
    error_path: 'error.message',
    extra_payload_json: '{"watermark":false}',
    extra_headers_json: '',
  };
}

function h3UnavailableHint() {
  return videoModel.value === 'minimax-h3-comfy' ? '；MiniMax H3 依赖云端本地模型服务，如不能使用，请联系管理员开机' : '';
}

function withH3Hint(message: string) {
  const hint = h3UnavailableHint();
  return hint && !message.includes('联系管理员开机') ? `${message}${hint}` : message;
}

function readImageFile(file: File): Promise<ReferenceItem> {
  return new Promise((resolve, reject) => {
    if (!file.type.startsWith('image/')) {
      reject(new Error('请上传 JPG、PNG 或 WebP 图片'));
      return;
    }
    const reader = new FileReader();
    reader.onload = () => resolve({
      id: `${Date.now()}-${Math.random().toString(16).slice(2)}`,
      name: file.name,
      dataUrl: String(reader.result || ''),
    });
    reader.onerror = () => reject(new Error('图片读取失败，请重新上传'));
    reader.readAsDataURL(file);
  });
}

async function onFirstFrameUpload(event: Event) {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  input.value = '';
  if (!file) return;
  try {
    firstFrame.value = await readImageFile(file);
  } catch (e: any) {
    error.value = e?.message || '首帧图上传失败，请重新选择图片';
  }
}

async function onExtraReferencesUpload(event: Event) {
  const input = event.target as HTMLInputElement;
  const files = Array.from(input.files || []).slice(0, 6);
  input.value = '';
  if (!files.length) return;
  try {
    const loaded = await Promise.all(files.map(readImageFile));
    extraReferences.value = [...extraReferences.value, ...loaded].slice(0, 8);
  } catch (e: any) {
    error.value = e?.message || '参考素材上传失败，请重新选择图片';
  }
}

function removeExtraReference(id: string) {
  extraReferences.value = extraReferences.value.filter((item) => item.id !== id);
}

async function generateImage() {
  const response = await fetch('/user/image-studio/generate', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({
      prompt: prompt.value.trim(),
      model: imageModel.value,
      size: upstreamImageSize(imageRatio.value),
      aspect_ratio: imageRatio.value === 'auto' ? undefined : imageRatio.value,
      quality: imageQuality.value,
      response_format: 'url',
    }),
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok || data.code !== 200) throw new Error(data.msg || '图片生成失败，请稍后重试');
  const generated = (data.data?.images || []).map((item: { url: string }) => ({
    type: 'image' as Mode,
    url: item.url,
    prompt: prompt.value.trim(),
    model: data.data?.model || imageModel.value,
    createdAt: new Date().toISOString(),
  }));
  if (!generated.length) throw new Error('图片生成完成，但没有返回可用结果');
  results.value = [...generated, ...results.value];
}

async function generateVideo() {
  if (!firstFrame.value) throw new Error('请先上传首帧图。当前视频模型都需要首帧图作为画面锁定依据。');

  const response = await fetch('/user/animated-storybook-video/shot-video', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({
      model: videoModel.value,
      model_config: videoModelConfig(),
      image_url: firstFrame.value.dataUrl,
      reference_images: allReferenceImages.value,
      prompt: prompt.value.trim(),
      aspect_ratio: videoRatio.value,
      duration: videoDuration.value,
      resolution: videoResolution.value,
      audio: false,
    }),
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok || data.code !== 200) throw new Error(withH3Hint(data.msg || '视频任务提交失败，请稍后重试'));
  const directUrl = data.data?.video_url || data.data?.url || '';
  if (directUrl) {
    addVideoResult(directUrl, data.data?.model || videoModel.value);
    return;
  }
  taskId.value = String(data.data?.task_id || '');
  rawTaskId.value = String(data.data?.raw_task_id || data.data?.id || taskId.value);
  taskStatus.value = String(data.data?.status || 'queued');
  taskProgress.value = Number(data.data?.progress || 0);
  if (!taskId.value) throw new Error('视频任务提交成功，但没有返回任务编号');
  startPolling();
}

function addVideoResult(url: string, model: string) {
  results.value = [{
    type: 'video',
    url,
    prompt: prompt.value.trim(),
    model,
    createdAt: new Date().toISOString(),
  }, ...results.value];
  taskStatus.value = 'completed';
  taskProgress.value = 100;
  stopPolling();
}

async function refreshVideoResult(showError = true) {
  if (!rawTaskId.value && !taskId.value) return;
  refreshing.value = true;
  try {
    const response = await fetch('/user/animated-storybook-video/shot-video/status', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        task_id: rawTaskId.value || taskId.value,
        model: videoModel.value,
        model_config: videoModelConfig(),
      }),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) throw new Error(withH3Hint(data.msg || '视频任务查询失败'));
    taskStatus.value = String(data.data?.status || taskStatus.value || 'processing');
    taskProgress.value = Number(data.data?.progress || taskProgress.value || 0);
    if (taskStatus.value === 'completed') {
      const url = data.data?.video_url || data.data?.url || '';
      if (!url) throw new Error('任务已完成，但没有返回视频地址');
      addVideoResult(url, data.data?.model || videoModel.value);
    } else if (taskStatus.value === 'failed') {
      stopPolling();
      throw new Error(withH3Hint(data.data?.error || '视频生成失败'));
    }
  } catch (e: any) {
    if (showError) error.value = withH3Hint(e?.message || '生成失败，请稍后重试');
  } finally {
    refreshing.value = false;
  }
}

function startPolling() {
  stopPolling();
  pollingTimer = window.setInterval(() => refreshVideoResult(false), 6000);
}

function stopPolling() {
  if (pollingTimer) window.clearInterval(pollingTimer);
  pollingTimer = undefined;
}

async function generate() {
  if (!canGenerate.value) return;
  loading.value = true;
  error.value = '';
  try {
    if (mode.value === 'image') await generateImage();
    else await generateVideo();
  } catch (e: any) {
    error.value = withH3Hint(e?.message || '生成失败，请稍后重试');
  } finally {
    loading.value = false;
  }
}

function downloadResult(item: ResultItem) {
  const link = document.createElement('a');
  link.href = item.url;
  link.download = `jingbei-${item.type}-${Date.now()}.${item.type === 'video' ? 'mp4' : 'png'}`;
  link.target = '_blank';
  link.rel = 'noopener';
  link.click();
}

onBeforeUnmount(stopPolling);
</script>

<template>
  <div class="min-h-screen overflow-x-hidden bg-[#f3f8f9] px-4 py-6 text-[#102a31] md:px-8 md:py-8">
    <div class="mx-auto w-full max-w-[1480px]">
      <header class="mb-6 text-center">
        <div class="text-xs font-bold text-[#087f8c]">AI+新媒体</div>
        <h1 class="mt-2 text-[28px] font-black">图片视频生成</h1>
        <p class="mt-2 text-sm text-[#60767b]">适合单张图片或单片段视频快速试做；完整 SOP 仍从视频工作台进入。</p>
      </header>

      <div class="mx-auto mb-4 flex w-fit rounded-md border border-[#102a31]/10 bg-white p-1 shadow-sm">
        <button
          class="flex min-w-28 items-center justify-center gap-2 rounded px-5 py-2 text-sm font-bold transition"
          :class="mode === 'video' ? 'bg-[#102a31] text-white' : 'text-[#60767b]'"
          @click="switchMode('video')"
        >
          <Film :size="16" />视频生成
        </button>
        <button
          class="flex min-w-28 items-center justify-center gap-2 rounded px-5 py-2 text-sm font-bold transition"
          :class="mode === 'image' ? 'bg-[#102a31] text-white' : 'text-[#60767b]'"
          @click="switchMode('image')"
        >
          <ImageIcon :size="16" />图片生成
        </button>
      </div>

      <section class="border border-[#102a31]/10 bg-white shadow-sm">
        <div class="grid min-h-[250px] lg:grid-cols-[300px_1fr]">
          <aside class="border-b border-[#102a31]/10 p-5 lg:border-b-0 lg:border-r">
            <div class="text-xs font-black text-[#60767b]">上传内容</div>

            <template v-if="mode === 'video'">
              <label class="mt-3 flex h-36 cursor-pointer items-center justify-center overflow-hidden border border-dashed border-[#087f8c]/40 bg-[#eaf2f3] transition hover:border-[#087f8c]">
                <input class="hidden" type="file" accept="image/png,image/jpeg,image/webp" @change="onFirstFrameUpload" />
                <img v-if="firstFrame" :src="firstFrame.dataUrl" alt="首帧图" class="h-full w-full object-cover" />
                <div v-else class="px-3 text-center">
                  <Upload :size="24" class="mx-auto text-[#087f8c]" />
                  <div class="mt-2 text-sm font-black">上传首帧图</div>
                  <div class="mt-1 text-xs leading-5 text-[#60767b]">当前视频模型必填，用来锁定画面起点。</div>
                </div>
              </label>
              <div v-if="firstFrame" class="mt-2 flex items-center justify-between gap-2 text-xs text-[#60767b]">
                <span class="truncate">首帧：{{ firstFrame.name }}</span>
                <button class="flex h-7 w-7 shrink-0 items-center justify-center rounded border border-[#102a31]/10 bg-white" title="移除首帧" @click="firstFrame = null">
                  <X :size="14" />
                </button>
              </div>

              <label class="mt-3 flex h-20 cursor-pointer items-center justify-center border border-dashed border-[#102a31]/15 bg-white transition hover:border-[#087f8c]/50">
                <input class="hidden" type="file" multiple accept="image/png,image/jpeg,image/webp" @change="onExtraReferencesUpload" />
                <div class="text-center">
                  <Upload :size="18" class="mx-auto text-[#087f8c]" />
                  <div class="mt-1 text-xs font-bold text-[#60767b]">添加参考图 / 角色图 / 风格图</div>
                </div>
              </label>
              <div v-if="extraReferences.length" class="mt-3 grid grid-cols-4 gap-2">
                <div v-for="item in extraReferences" :key="item.id" class="group relative aspect-square overflow-hidden border border-[#102a31]/10">
                  <img :src="item.dataUrl" :alt="item.name" class="h-full w-full object-cover" />
                  <button class="absolute right-1 top-1 hidden h-6 w-6 items-center justify-center rounded bg-white/90 text-[#102a31] group-hover:flex" @click="removeExtraReference(item.id)">
                    <X :size="13" />
                  </button>
                </div>
              </div>
            </template>

            <div v-else class="mt-3 flex h-36 items-center justify-center border border-[#102a31]/10 bg-[#eaf2f3] px-4 text-center">
              <div>
                <ImageIcon :size="24" class="mx-auto text-[#087f8c]" />
                <div class="mt-2 text-sm font-black">提示词生成图片</div>
                <div class="mt-1 text-xs leading-5 text-[#60767b]">先保留文生图入口，后续再扩展参考图编辑。</div>
              </div>
            </div>
          </aside>

          <div class="flex min-w-0 flex-col p-5">
            <textarea
              v-model="prompt"
              class="min-h-36 flex-1 resize-none border-0 bg-transparent text-base leading-7 outline-none placeholder:text-[#60767b]/55"
              :placeholder="mode === 'video' ? '描述视频画面内容和动态过程。例：小狐狸缓慢转身抬头，表情从紧张变得温柔开心，镜头轻微跟随。' : '描述你想生成的主体、场景、构图、光线和风格。'"
              maxlength="8000"
            ></textarea>

            <div class="mt-4 flex flex-col gap-3 border-t border-[#102a31]/10 pt-4 xl:flex-row xl:items-center xl:justify-between">
              <div class="flex flex-wrap items-center gap-2">
                <select v-if="mode === 'video'" v-model="videoModel" class="h-10 rounded border border-[#102a31]/10 bg-[#eaf2f3] px-3 text-sm font-bold outline-none">
                  <option v-for="item in videoModels" :key="item.value" :value="item.value" :disabled="item.disabled">
                    {{ item.label }}
                  </option>
                </select>
                <select v-else v-model="imageModel" class="h-10 rounded border border-[#102a31]/10 bg-[#eaf2f3] px-3 text-sm font-bold outline-none">
                  <option value="gpt-image-2-official">GPT Image 2</option>
                  <option value="gpt-image-2">GPT Image 2 备用</option>
                </select>
                <select v-if="mode === 'video'" v-model="videoResolution" class="h-10 rounded border border-[#102a31]/10 bg-[#eaf2f3] px-3 text-sm font-bold outline-none">
                  <option value="720p">720P</option>
                  <option value="1080p">1080P</option>
                </select>
                <select v-if="mode === 'video'" v-model.number="videoDuration" class="h-10 rounded border border-[#102a31]/10 bg-[#eaf2f3] px-3 text-sm font-bold outline-none">
                  <option v-for="duration in selectedVideoModel.durationOptions" :key="duration" :value="duration">
                    {{ duration }} 秒
                  </option>
                </select>
                <span v-if="mode === 'video' && videoModel === 'minimax-h3-comfy'" class="rounded bg-amber-50 px-3 py-2 text-xs font-bold text-amber-700">
                  MiniMax H3 依赖云端本地模型服务，如不能使用请联系管理员开机。
                </span>
                <select v-if="mode !== 'video'" v-model="imageQuality" class="h-10 rounded border border-[#102a31]/10 bg-[#eaf2f3] px-3 text-sm font-bold outline-none">
                  <option value="high">高质量</option>
                  <option value="medium">中等质量</option>
                  <option value="low">低消耗</option>
                </select>
              </div>

              <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between xl:justify-end">
                <div class="flex items-center justify-between gap-4 sm:justify-start">
                  <span class="text-xs text-[#60767b]">{{ prompt.length }}/8000</span>
                  <span v-if="mode === 'video'" class="text-xs font-bold text-[#60767b]">
                    {{ videoDuration }} 秒 · 预计 {{ videoCost.toFixed(2) }} 元
                  </span>
                </div>
                <button
                  class="inline-flex h-10 w-full items-center justify-center gap-2 rounded bg-[#087f8c] px-5 text-sm font-black text-white transition hover:bg-[#066c77] disabled:cursor-not-allowed disabled:bg-[#60767b]/30 sm:w-auto"
                  :disabled="!canGenerate"
                  @click="generate"
                >
                  <Loader2 v-if="loading" :size="17" class="animate-spin" />
                  <Sparkles v-else :size="17" />
                  {{ loading ? '正在提交' : mode === 'video' ? '生成视频' : '生成图片' }}
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="border-t border-[#102a31]/10 bg-[#fbfdfd] p-5">
          <div class="mb-3 text-xs font-black text-[#60767b]">画面比例</div>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="ratio in activeRatios"
              :key="ratio.value"
              class="flex h-14 min-w-[70px] flex-col items-center justify-center gap-1 rounded border px-3 text-xs font-bold transition"
              :class="activeRatio === ratio.value ? 'border-[#087f8c] bg-[#d9f0f2] text-[#087f8c]' : 'border-[#102a31]/10 bg-white text-[#60767b] hover:border-[#087f8c]/45'"
              @click="activeRatio = ratio.value"
            >
              <span class="block border border-current" :class="ratioShapeClass(ratio.shape)"></span>
              {{ ratio.label }}
            </button>
          </div>
        </div>
      </section>

      <div v-if="error" class="mt-4 border border-red-200 bg-red-50 px-4 py-3 text-sm font-bold text-red-700">{{ error }}</div>

      <section v-if="mode === 'video' && taskId && taskStatus !== 'completed'" class="mt-5 flex flex-col gap-3 border border-[#102a31]/10 bg-white p-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <div class="text-sm font-black">视频任务 {{ taskStatus || '已提交' }}</div>
          <div class="mt-1 text-xs text-[#60767b]">任务号：{{ rawTaskId || taskId }} · 进度 {{ taskProgress }}%</div>
        </div>
        <button class="inline-flex h-9 items-center justify-center gap-2 rounded border border-[#102a31]/10 px-4 text-sm font-bold" :disabled="refreshing" @click="refreshVideoResult(true)">
          <RefreshCw :size="15" :class="refreshing ? 'animate-spin' : ''" />刷新结果
        </button>
      </section>

      <section v-if="resultForMode.length" class="mt-7">
        <div class="mb-3 flex items-center justify-between">
          <h2 class="text-lg font-black">生成结果</h2>
          <span class="text-xs text-[#60767b]">当前模式 {{ resultForMode.length }} 条</span>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <article v-for="item in resultForMode" :key="item.createdAt + item.url" class="overflow-hidden border border-[#102a31]/10 bg-white">
            <video v-if="item.type === 'video'" :src="item.url" controls playsinline class="aspect-video w-full bg-black object-contain"></video>
            <img v-else :src="item.url" alt="生成结果" class="aspect-square w-full bg-[#eaf2f3] object-contain" />
            <div class="flex items-center justify-between gap-3 p-3">
              <div class="min-w-0">
                <div class="truncate text-xs font-black">{{ item.model }}</div>
                <div class="mt-1 truncate text-xs text-[#60767b]">{{ item.prompt }}</div>
              </div>
              <button class="flex h-9 w-9 shrink-0 items-center justify-center rounded border border-[#102a31]/10" title="下载" @click="downloadResult(item)">
                <Download :size="16" />
              </button>
            </div>
          </article>
        </div>
      </section>
    </div>
  </div>
</template>


