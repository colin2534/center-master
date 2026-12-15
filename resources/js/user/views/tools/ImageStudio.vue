<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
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
type H3Mode = 'reference' | 'first_last' | 'text';
type ReferenceKind = 'image' | 'video' | 'audio';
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
  requestId?: string;
  status?: string;
  referenceImages?: string[];
};
type ReferenceItem = {
  id: string;
  kind: ReferenceKind;
  name: string;
  mime: string;
  size: number;
  dataUrl: string;
};

const mode = ref<Mode>('video');
const prompt = ref('');
const imageModel = ref('');
const imageReference = ref<ReferenceItem | null>(null);
const selectedWork = ref<ResultItem | null>(null);
const imageRatio = ref('1:1');
const imageResolution = ref('1k');
const videoModel = ref('minimax-h3-comfy');
const h3Mode = ref<H3Mode>('reference');
const videoRatio = ref('16:9');
const videoResolution = ref('1080p');
const videoDuration = ref(5);
const references = ref<ReferenceItem[]>([]);
const loading = ref(false);
const refreshing = ref(false);
const error = ref('');
const taskId = ref('');
const rawTaskId = ref('');
const taskStatus = ref('');
const taskProgress = ref(0);
const results = ref<ResultItem[]>([]);
const promptTextarea = ref<HTMLTextAreaElement | null>(null);
const promptScrollTop = ref(0);
const referencePicker = ref({ open: false, start: 0, query: '' });
let pollingTimer: number | undefined;
const historyStorageKey = 'jingbei_image_video_studio_recent_v1';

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
  { value: 'minimax-h3-comfy', label: 'MiniMax H3', defaultDuration: 5, durationOptions: [4, 5, 6, 8, 10, 12, 15], cost720: 0.5, cost1080: 0.8, disabled: false },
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
  if (mode.value === 'image') return true;
  if (videoModel.value !== 'minimax-h3-comfy') return imageReferences.value.length > 0;
  if (h3Mode.value === 'text') return true;
  if (h3Mode.value === 'reference') return references.value.length > 0;
  return imageReferences.value.length > 0;
});
const resultForMode = computed(() => results.value.filter((item) => item.type === mode.value));
const recentWorks = computed(() => {
  const cutoff = Date.now() - 7 * 24 * 60 * 60 * 1000;
  return results.value
    .filter((item) => {
      const time = new Date(item.createdAt).getTime();
      return item.type === mode.value && Number.isFinite(time) && time >= cutoff;
    })
    .sort((a, b) => new Date(b.createdAt).getTime() - new Date(a.createdAt).getTime());
});
const imageReferences = computed(() => references.value.filter((item) => item.kind === 'image'));
const videoReferences = computed(() => references.value.filter((item) => item.kind === 'video'));
const audioReferences = computed(() => references.value.filter((item) => item.kind === 'audio'));
const firstFrame = computed(() => imageReferences.value[0] || null);
const referenceCounts = computed(() => ({
  total: references.value.length,
  image: imageReferences.value.length,
  video: videoReferences.value.length,
  audio: audioReferences.value.length,
}));
const allReferenceImages = computed(() => imageReferences.value.map((item) => item.dataUrl));
const allReferenceVideos = computed(() => videoReferences.value.map((item) => item.dataUrl));
const allReferenceAudios = computed(() => audioReferences.value.map((item) => item.dataUrl));
const h3Modes: Array<{ value: H3Mode; label: string; desc: string }> = [
  { value: 'reference', label: '全能参考', desc: '最多 12 个素材，支持图片、视频、音频混合参考' },
  { value: 'first_last', label: '首尾帧', desc: '当前先使用首张图片作为启动帧' },
  { value: 'text', label: '文生视频', desc: '只用提示词生成视频' },
];
const promptTags = computed(() => {
  const normalized = normalizeH3ReferencePrompt(prompt.value);
  const matches = normalized.match(/<(?:Picture|Video|Audio)\s+\d+>/gi) || [];
  return [...new Set(matches.map((item) => item.replace(/\s+/g, ' ')))];
});
const referenceOptions = computed(() => references.value.map((item) => {
  const token = referenceToken(item);
  const label = `${token} · ${referenceLabel(item.kind)} ${referenceOrdinal(item)}`;
  return {
    item,
    token,
    label,
    search: `${token} ${label} ${item.name} ${referenceLabel(item.kind)}`.toLowerCase(),
  };
}));
const filteredReferenceOptions = computed(() => {
  const query = referencePicker.value.query.trim().toLowerCase();
  const options = query
    ? referenceOptions.value.filter((item) => item.search.includes(query))
    : referenceOptions.value;
  return options.slice(0, 8);
});
const highlightedPrompt = computed(() => {
  const escaped = escapeHtml(prompt.value || '');
  const withTags = escaped.replace(/&lt;(Picture|Video|Audio)\s+(\d+)&gt;/gi, (_match, kind, index) => {
    return `<span class="rounded bg-[#d9f0f2] px-1 font-mono font-black text-[#087f8c]">&lt;${kind} ${index}&gt;</span>`;
  });
  return withTags || '<span class="text-[#60767b]/55"> </span>';
});

watch(selectedVideoModel, (model) => {
  if (!model.durationOptions.includes(videoDuration.value)) {
    videoDuration.value = model.defaultDuration;
  }
}, { immediate: true });

function switchMode(next: Mode) {
  mode.value = next;
  error.value = '';
}

function clientRequestId() {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') return crypto.randomUUID();
  return '10000000-1000-4000-8000-'.concat(Math.random().toString(16).slice(2, 14).padEnd(12, '0'));
}

function pruneRecent(items: ResultItem[]) {
  const cutoff = Date.now() - 7 * 24 * 60 * 60 * 1000;
  const seen = new Set<string>();
  return items
    .filter((item) => {
      const time = new Date(item.createdAt).getTime();
      if (!Number.isFinite(time) || time < cutoff || !item.url) return false;
      const key = `${item.type}:${item.url}`;
      if (seen.has(key)) return false;
      seen.add(key);
      return true;
    })
    .slice(0, 80);
}

function persistResults() {
  const cacheable = pruneRecent(results.value).filter(item => item.url.length < 8192 && !item.url.includes('data:image/'));
  try {
    localStorage.setItem(historyStorageKey, JSON.stringify(cacheable));
  } catch {
    // 作品仍保留在当前页面；图片历史由服务器提供。
  }
}

function loadLocalResults() {
  try {
    const items = JSON.parse(localStorage.getItem(historyStorageKey) || '[]');
    if (Array.isArray(items)) results.value = pruneRecent(items);
  } catch {
    results.value = [];
  }
}

async function loadServerImageHistory() {
  try {
    const response = await fetch('/user/image-studio/history', { headers: { Accept: 'application/json' } });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) return;
    const items: ResultItem[] = [];
    for (const task of data.data || []) {
      for (const image of task.images || []) {
        if (!image?.url) continue;
        items.push({
          type: 'image',
          url: image.url,
          prompt: task.prompt || results.value.find(item => item.url === image.url)?.prompt || '',
          model: task.model || imageModel.value,
          createdAt: task.created_at || task.updated_at || new Date().toISOString(),
          requestId: task.client_request_id,
          status: task.status,
          referenceImages: task.reference_images || [],
        });
      }
    }
    const serverTasks = new Set((data.data || []).map((task: { client_request_id?: string }) => task.client_request_id).filter(Boolean));
    results.value = pruneRecent([...items, ...results.value.filter(item => item.type !== 'image' || !item.requestId || !serverTasks.has(item.requestId))]);
    persistResults();
  } catch {
    // 历史记录加载失败不影响生成主流程。
  }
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
  if (ratio === 'auto') return 'auto';
  const [widthRatio, heightRatio] = ratio.split(':').map(Number);
  const longEdge = imageResolution.value === '2k' ? 2048 : (widthRatio === heightRatio ? 1024 : 1536);
  const scale = longEdge / Math.max(widthRatio, heightRatio);
  const width = Math.round(widthRatio * scale / 16) * 16;
  const height = Math.round(heightRatio * scale / 16) * 16;
  return `${width}x${height}`;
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

function referenceKind(file: File): ReferenceKind | null {
  if (file.type.startsWith('image/')) return 'image';
  if (file.type.startsWith('video/')) return 'video';
  if (file.type.startsWith('audio/')) return 'audio';
  return null;
}

function assertReferenceLimit(kind: ReferenceKind, current: ReferenceItem[]) {
  const total = current.length;
  const sameKind = current.filter((item) => item.kind === kind).length;
  if (total >= 12) throw new Error('全能参考最多上传 12 个素材');
  if (kind === 'image' && sameKind >= 9) throw new Error('图片参考最多上传 9 张');
  if (kind === 'video' && sameKind >= 3) throw new Error('视频参考最多上传 3 个');
  if (kind === 'audio' && sameKind >= 3) throw new Error('音频参考最多上传 3 个');
}

function assertReferenceSize(file: File, kind: ReferenceKind) {
  const mb = file.size / 1024 / 1024;
  if (kind === 'image' && mb > 30) throw new Error('单张图片不能超过 30MB');
  if (kind === 'video' && mb > 50) throw new Error('单个视频不能超过 50MB');
  if (kind === 'audio' && mb > 15) throw new Error('单个音频不能超过 15MB');
}

function readReferenceFile(file: File): Promise<ReferenceItem> {
  return new Promise((resolve, reject) => {
    const kind = referenceKind(file);
    if (!kind) {
      reject(new Error('请上传图片、视频或音频参考素材'));
      return;
    }
    try {
      assertReferenceSize(file, kind);
    } catch (e) {
      reject(e);
      return;
    }
    const reader = new FileReader();
    reader.onload = () => resolve({
      id: `${Date.now()}-${Math.random().toString(16).slice(2)}`,
      kind,
      name: file.name,
      mime: file.type,
      size: file.size,
      dataUrl: String(reader.result || ''),
    });
    reader.onerror = () => reject(new Error('参考素材读取失败，请重新上传'));
    reader.readAsDataURL(file);
  });
}

async function onReferencesUpload(event: Event) {
  const input = event.target as HTMLInputElement;
  const files = Array.from(input.files || []);
  input.value = '';
  if (!files.length) return;
  try {
    const next = [...references.value];
    const loaded: ReferenceItem[] = [];
    for (const file of files) {
      const kind = referenceKind(file);
      if (!kind) throw new Error('请上传图片、视频或音频参考素材');
      assertReferenceLimit(kind, [...next, ...loaded]);
      loaded.push(await readReferenceFile(file));
    }
    references.value = [...next, ...loaded];
  } catch (e: any) {
    error.value = e?.message || '参考素材上传失败，请重新选择图片';
  }
}

async function onImageReferenceUpload(event: Event) {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  input.value = '';
  if (!file) return;
  error.value = '';
  try {
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) throw new Error('请上传 PNG、JPEG 或 WebP 图片');
    if (file.size > 4 * 1024 * 1024) throw new Error('参考图片不能超过 4MB');
    imageReference.value = await readReferenceFile(file);
  } catch (e: any) {
    error.value = e?.message || '图片上传失败，请重新选择';
  }
}

function removeReference(id: string) {
  references.value = references.value.filter((item) => item.id !== id);
}

function referenceLabel(kind: ReferenceKind) {
  return kind === 'image' ? '图片' : kind === 'video' ? '视频' : '音频';
}

function referenceOrdinal(item: ReferenceItem) {
  const source = item.kind === 'image' ? imageReferences.value : item.kind === 'video' ? videoReferences.value : audioReferences.value;
  return Math.max(1, source.findIndex((ref) => ref.id === item.id) + 1);
}

function referenceToken(item: ReferenceItem) {
  const prefix = item.kind === 'image' ? 'Picture' : item.kind === 'video' ? 'Video' : 'Audio';
  return `<${prefix} ${referenceOrdinal(item)}>`;
}

function escapeHtml(input: string) {
  return input
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

function promptPlaceholder() {
  return mode.value === 'video'
    ? '输入 @ 可选择已上传素材；例如选择 Picture 1 作为角色参考，Audio 1 作为对白音频。'
    : '描述你想生成的主体、场景、构图、光线和风格。';
}

function syncPromptScroll(event: Event) {
  promptScrollTop.value = (event.target as HTMLTextAreaElement).scrollTop || 0;
}

function updateReferencePicker() {
  const textarea = promptTextarea.value;
  if (!textarea || mode.value !== 'video' || videoModel.value !== 'minimax-h3-comfy' || h3Mode.value !== 'reference' || !references.value.length) {
    referencePicker.value = { open: false, start: 0, query: '' };
    return;
  }
  const cursor = textarea.selectionStart ?? prompt.value.length;
  const beforeCursor = prompt.value.slice(0, cursor);
  const match = beforeCursor.match(/@([^\s<>{}]*)$/);
  if (!match) {
    referencePicker.value = { open: false, start: cursor, query: '' };
    return;
  }
  referencePicker.value = {
    open: true,
    start: cursor - match[0].length,
    query: match[1] || '',
  };
}

function onPromptInput(event: Event) {
  prompt.value = (event.target as HTMLTextAreaElement).value;
  syncPromptScroll(event);
  updateReferencePicker();
}

function onPromptCursorChange() {
  updateReferencePicker();
}

async function insertReference(item: ReferenceItem) {
  const textarea = promptTextarea.value;
  const token = referenceToken(item);
  const cursor = textarea?.selectionStart ?? prompt.value.length;
  const start = referencePicker.value.open ? referencePicker.value.start : cursor;
  const before = prompt.value.slice(0, start);
  const after = prompt.value.slice(cursor);
  const needsSpace = after.length > 0 && !/^\s/.test(after);
  prompt.value = `${before}${token}${needsSpace ? ' ' : ''}${after}`;
  referencePicker.value = { open: false, start: 0, query: '' };
  await nextTick();
  const nextCursor = before.length + token.length + (needsSpace ? 1 : 0);
  promptTextarea.value?.focus();
  promptTextarea.value?.setSelectionRange(nextCursor, nextCursor);
}

function onPromptKeydown(event: KeyboardEvent) {
  if (!referencePicker.value.open) return;
  if ((event.key === 'Enter' || event.key === 'Tab') && filteredReferenceOptions.value.length > 0) {
    event.preventDefault();
    insertReference(filteredReferenceOptions.value[0].item);
  } else if (event.key === 'Escape') {
    referencePicker.value = { open: false, start: 0, query: '' };
  }
}

function normalizeH3ReferencePrompt(input: string) {
  if (videoModel.value !== 'minimax-h3-comfy') return input.trim();
  return input
    .replace(/@(?:图片|图像|照片|图)\s*#?\s*(\d+)/gi, '<Picture $1>')
    .replace(/@(?:视频|影片)\s*#?\s*(\d+)/gi, '<Video $1>')
    .replace(/@(?:音频|声音|配音|音色)\s*#?\s*(\d+)/gi, '<Audio $1>')
    .replace(/\[Image\s*#\s*(\d+)\]/gi, '<Picture $1>')
    .replace(/\[Audio\s*#\s*(\d+)\]/gi, '<Audio $1>')
    .replace(/\[Video\s*#\s*(\d+)\]/gi, '<Video $1>')
    .trim();
}

function h3PromptReferenceErrors(input: string) {
  if (videoModel.value !== 'minimax-h3-comfy' || h3Mode.value !== 'reference') return [];
  const errors: string[] = [];
  const normalized = normalizeH3ReferencePrompt(input);
  const limits = { Picture: imageReferences.value.length, Video: videoReferences.value.length, Audio: audioReferences.value.length };
  (['Picture', 'Video', 'Audio'] as const).forEach((kind) => {
    const matches = Array.from(normalized.matchAll(new RegExp(`<${kind}\\s+(\\d+)>`, 'gi')));
    matches.forEach((match) => {
      const index = Number(match[1] || 0);
      if (!Number.isFinite(index) || index < 1 || index > limits[kind]) {
        const label = kind === 'Picture' ? '图片' : kind === 'Video' ? '视频' : '音频';
        errors.push(`${match[0]} 没有对应的第 ${index} 个${label}素材`);
      }
    });
  });
  if (audioReferences.value.length > 0 && !/<Audio\s+\d+>/i.test(normalized)) {
    errors.push('已上传音频素材，但提示词没有写 <Audio 1> 等音频引用');
  }
  if (imageReferences.value.length > 0 && !/<Picture\s+\d+>/i.test(normalized)) {
    errors.push('已上传图片素材，但提示词没有写 <Picture 1> 等图片引用');
  }
  return [...new Set(errors)];
}

function formatFileSize(size: number) {
  if (size >= 1024 * 1024) return `${(size / 1024 / 1024).toFixed(1)}MB`;
  return `${Math.max(1, Math.round(size / 1024))}KB`;
}

async function generateImage() {
  const requestId = clientRequestId();
  const response = await fetch('/user/image-studio/generate', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({
      prompt: prompt.value.trim(),
      model: imageModel.value,
      size: upstreamImageSize(imageRatio.value),
      aspect_ratio: imageRatio.value === 'auto' ? undefined : imageRatio.value,
      quality: 'auto',
      response_format: 'url',
      client_request_id: requestId,
      ...(imageReference.value ? { reference_urls: [imageReference.value.dataUrl], reference_mode: 'separate' } : {}),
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
    requestId: data.data?.client_request_id || requestId,
    status: data.data?.result_status || 'completed',
    referenceImages: data.data?.reference_images || [],
  }));
  if (!generated.length) throw new Error('图片生成完成，但没有返回可用结果');
  results.value = [...generated, ...results.value];
  persistResults();
}

async function generateVideo() {
  if (videoModel.value !== 'minimax-h3-comfy' && !firstFrame.value) throw new Error('请先上传首帧图。当前视频模型需要首帧图作为画面锁定依据。');
  if (videoModel.value === 'minimax-h3-comfy' && h3Mode.value === 'first_last' && !firstFrame.value) throw new Error('首尾帧模式请至少上传首帧图。');
  if (videoModel.value === 'minimax-h3-comfy' && h3Mode.value === 'reference' && !references.value.length) throw new Error('全能参考模式请至少上传一个图片、视频或音频素材。');
  const normalizedPrompt = normalizeH3ReferencePrompt(prompt.value);
  if (normalizedPrompt !== prompt.value.trim()) prompt.value = normalizedPrompt;
  const referenceErrors = h3PromptReferenceErrors(normalizedPrompt);
  if (referenceErrors.length > 0) throw new Error(referenceErrors.join('；'));

  const response = await fetch('/user/animated-storybook-video/shot-video', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({
      model: videoModel.value,
      model_config: videoModelConfig(),
      h3_mode: videoModel.value === 'minimax-h3-comfy' ? h3Mode.value : undefined,
      image_url: firstFrame.value?.dataUrl || '',
      reference_images: allReferenceImages.value,
      reference_videos: allReferenceVideos.value,
      reference_audios: allReferenceAudios.value,
      prompt: normalizedPrompt,
      aspect_ratio: videoRatio.value,
      duration: videoDuration.value,
      resolution: videoResolution.value,
      audio: allReferenceAudios.value.length > 0,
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
    requestId: rawTaskId.value || taskId.value,
    status: 'completed',
  }, ...results.value];
  persistResults();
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
    const message = e?.message || '生成失败，请稍后重试';
    error.value = mode.value === 'video' ? withH3Hint(message) : message;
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
onMounted(() => {
  loadLocalResults();
  loadServerImageHistory();
});
watch(results, persistResults, { deep: true });
</script>

<template>
  <div class="image-studio min-h-screen overflow-x-hidden px-4 py-6 text-[#29273e] md:px-8 md:py-8">
    <div class="studio-layout mx-auto w-full max-w-[1480px]">
      <header class="studio-header mb-6">
        <h1 class="mt-2 text-[23px] font-bold">图片视频生成</h1>
      </header>

      <div class="studio-tabs mb-4 flex w-fit rounded-md border border-[#102a31]/10 bg-white p-1">
        <button
          class="flex min-w-28 items-center justify-center gap-2 rounded px-5 py-2 text-sm font-bold transition"
          :class="mode === 'video' ? 'bg-[#d43278] text-white' : 'text-[#60767b]'"
          :aria-pressed="mode === 'video'"
          @click="switchMode('video')"
        >
          <Film :size="16" />视频生成
        </button>
        <button
          class="flex min-w-28 items-center justify-center gap-2 rounded px-5 py-2 text-sm font-bold transition"
          :class="mode === 'image' ? 'bg-[#d43278] text-white' : 'text-[#60767b]'"
          :aria-pressed="mode === 'image'"
          @click="switchMode('image')"
        >
          <ImageIcon :size="16" />图片生成
        </button>
      </div>

      <section class="studio-editor border border-[#102a31]/10 bg-white">
        <div class="grid min-h-[250px] lg:grid-cols-[300px_1fr]">
          <aside class="border-b border-[#102a31]/10 p-5 lg:border-b-0 lg:border-r">
            <div class="text-xs font-black text-[#60767b]">上传内容</div>

            <template v-if="mode === 'video'">
              <div v-if="videoModel === 'minimax-h3-comfy'" class="mt-3 grid grid-cols-3 gap-2">
                <button
                  v-for="item in h3Modes"
                  :key="item.value"
                  class="rounded border px-2 py-2 text-center text-xs font-black transition"
                  :class="h3Mode === item.value ? 'border-[#d43278] bg-[#fce9f1] text-[#29273e]' : 'border-[#102a31]/10 bg-white text-[#60767b]'"
                  @click="h3Mode = item.value"
                >
                  {{ item.label }}
                </button>
              </div>
              <div v-if="videoModel === 'minimax-h3-comfy'" class="mt-2 text-xs leading-5 text-[#60767b]">
                {{ h3Modes.find((item) => item.value === h3Mode)?.desc }}
              </div>

              <label
                v-if="h3Mode !== 'text' || videoModel !== 'minimax-h3-comfy'"
                class="mt-3 flex min-h-40 cursor-pointer flex-col justify-center overflow-hidden rounded-lg border border-dashed border-[#087f8c]/40 bg-[#eaf2f3] p-3 transition hover:border-[#087f8c]"
              >
                <input
                  class="hidden"
                  type="file"
                  multiple
                  accept="image/png,image/jpeg,image/webp,video/mp4,video/quicktime,audio/mpeg,audio/mp3,audio/wav,audio/x-wav"
                  @change="onReferencesUpload"
                />
                <div class="grid grid-cols-3 gap-2 text-center text-xs font-black text-[#60767b]">
                  <div class="rounded bg-white/80 py-2">图片 {{ referenceCounts.image }}/9</div>
                  <div class="rounded bg-white/80 py-2">视频 {{ referenceCounts.video }}/3</div>
                  <div class="rounded bg-white/80 py-2">音频 {{ referenceCounts.audio }}/3</div>
                </div>
                <div v-if="!references.length" class="px-3 py-7 text-center">
                  <Upload :size="24" class="mx-auto text-[#087f8c]" />
                  <div class="mt-2 text-sm font-black">{{ h3Mode === 'first_last' ? '上传首帧 / 尾帧' : '上传参考素材' }}</div>
                  <div class="mt-1 text-xs leading-5 text-[#60767b]">最多 12 个素材；全能参考支持图片、视频、音频。</div>
                </div>
                <div v-else class="mt-3 grid grid-cols-3 gap-2">
                  <div v-for="item in references" :key="item.id" class="group relative aspect-square overflow-hidden rounded border border-[#102a31]/10 bg-white">
                    <img v-if="item.kind === 'image'" :src="item.dataUrl" :alt="item.name" class="h-full w-full object-cover" />
                    <div v-else class="flex h-full flex-col items-center justify-center px-2 text-center text-xs font-bold text-[#60767b]">
                      <Film :size="18" class="mb-1 text-[#087f8c]" />
                      <span>{{ referenceToken(item) }}</span>
                      <span class="mt-1 max-w-full truncate">{{ formatFileSize(item.size) }}</span>
                    </div>
                    <div class="absolute bottom-1 left-1 rounded bg-white/90 px-1.5 py-0.5 text-[10px] font-black text-[#087f8c]">
                      {{ referenceToken(item) }}
                    </div>
                    <button class="absolute right-1 top-1 hidden h-6 w-6 items-center justify-center rounded bg-white/90 text-[#102a31] group-hover:flex" @click.prevent="removeReference(item.id)">
                      <X :size="13" />
                    </button>
                  </div>
                </div>
              </label>
              <div v-if="videoModel === 'minimax-h3-comfy'" class="mt-3 rounded bg-amber-50 px-3 py-2 text-xs font-bold leading-5 text-amber-700">
                默认使用 MiniMax H3 全能参考，云端生成后自动超分为 2K；如不能使用请联系管理员开机。
              </div>
            </template>

            <div v-else class="mt-3">
              <label class="flex min-h-36 cursor-pointer flex-col items-center justify-center rounded-md border border-dashed border-[#a6afbd] bg-[#f2fafa] p-3 text-center">
                <input class="sr-only" type="file" accept="image/png,image/jpeg,image/webp" aria-label="上传参考图片" @change="onImageReferenceUpload" />
                <img v-if="imageReference" :src="imageReference.dataUrl" :alt="imageReference.name" class="max-h-32 w-full rounded object-contain" />
                <Upload v-else :size="24" class="text-[#374151]" />
                <span class="mt-2 text-sm font-bold">{{ imageReference ? '更换图片' : '上传参考图片' }}</span>
                <span class="mt-1 text-xs leading-5 text-[#60767b]">不上传是文生图，上传是图生图。</span>
                <span class="mt-1 text-xs text-[#60767b]">支持 PNG、JPEG、WebP，最大 4MB</span>
              </label>
              <button v-if="imageReference" type="button" class="mt-2 text-sm text-[#374151] underline" @click="imageReference = null">移除图片</button>
            </div>
          </aside>

          <div class="flex min-w-0 flex-col p-5">
            <div class="relative min-h-36 flex-1 overflow-visible">
              <div
                class="pointer-events-none absolute inset-0 overflow-hidden whitespace-pre-wrap break-words border-0 bg-transparent text-base leading-7 text-[#102a31]"
                aria-hidden="true"
              >
                <div class="min-h-36" :style="{ transform: `translateY(-${promptScrollTop}px)` }" v-html="highlightedPrompt"></div>
              </div>
              <textarea
                aria-label="生成提示词"
                ref="promptTextarea"
                :value="prompt"
                class="relative z-10 min-h-36 w-full resize-none border-0 bg-transparent text-base leading-7 text-transparent caret-[#d43278] outline-none placeholder:text-[#60767b]/55"
                :placeholder="promptPlaceholder()"
                maxlength="8000"
                spellcheck="false"
                @input="onPromptInput"
                @scroll="syncPromptScroll"
                @click="onPromptCursorChange"
                @keyup="onPromptCursorChange"
                @keydown="onPromptKeydown"
              ></textarea>
              <div
                v-if="referencePicker.open"
                class="absolute left-0 top-10 z-30 w-full max-w-xl rounded-lg border border-[#087f8c]/20 bg-white p-2 shadow-xl"
              >
                <div class="mb-2 flex items-center justify-between px-2 text-[11px] font-black text-[#60767b]">
                  <span>选择引用素材</span>
                  <span>Enter 插入</span>
                </div>
                <button
                  v-for="option in filteredReferenceOptions"
                  :key="option.item.id"
                  class="flex w-full items-center gap-3 rounded px-2 py-2 text-left transition hover:bg-[#eaf2f3]"
                  type="button"
                  @mousedown.prevent="insertReference(option.item)"
                >
                  <img v-if="option.item.kind === 'image'" :src="option.item.dataUrl" alt="" class="h-10 w-10 rounded object-cover" />
                  <div v-else class="flex h-10 w-10 items-center justify-center rounded bg-[#eaf2f3] text-[#087f8c]">
                    <Film :size="17" />
                  </div>
                  <div class="min-w-0">
                    <div class="font-mono text-xs font-black text-[#087f8c]">{{ option.token }}</div>
                    <div class="mt-0.5 truncate text-xs font-bold text-[#60767b]">{{ option.item.name }}</div>
                  </div>
                </button>
                <div v-if="!filteredReferenceOptions.length" class="px-3 py-4 text-center text-xs font-bold text-[#60767b]">
                  没有匹配的素材
                </div>
              </div>
            </div>
            <div v-if="mode === 'video' && promptTags.length" class="mt-3 flex flex-wrap items-center gap-2">
              <span class="text-xs font-black text-[#60767b]">识别到的引用</span>
              <span v-for="tag in promptTags" :key="tag" class="rounded bg-[#d9f0f2] px-2 py-1 font-mono text-xs font-black text-[#087f8c]">
                {{ tag }}
              </span>
            </div>

            <div class="mt-4 flex flex-col gap-3 border-t border-[#102a31]/10 pt-4 xl:flex-row xl:items-center xl:justify-between">
              <div class="flex flex-wrap items-center gap-2">
                <select aria-label="视频模型" v-if="mode === 'video'" v-model="videoModel" class="h-10 rounded border border-[#102a31]/10 bg-[#eaf2f3] px-3 text-sm font-bold outline-none">
                  <option v-for="item in videoModels" :key="item.value" :value="item.value" :disabled="item.disabled">
                    {{ item.label }}
                  </option>
                </select>
                <select aria-label="图片模型" v-else v-model="imageModel" class="h-10 rounded border border-[#102a31]/10 bg-[#eaf2f3] px-3 text-sm font-bold outline-none">
                  <option value="">使用后台默认模型</option>
                  <option value="gpt-image-2.5-flare">GPT Image 2.5 Flare（速度型）</option>
                  <option value="gpt-image-2.5-sunburst">GPT Image 2.5 Sunburst（精度型）</option>
                </select>
                <select aria-label="视频分辨率" v-if="mode === 'video'" v-model="videoResolution" class="h-10 rounded border border-[#102a31]/10 bg-[#eaf2f3] px-3 text-sm font-bold outline-none">
                  <option value="1080p">2K 高清输出</option>
                </select>
                <select aria-label="视频时长" v-if="mode === 'video'" v-model.number="videoDuration" class="h-10 rounded border border-[#102a31]/10 bg-[#eaf2f3] px-3 text-sm font-bold outline-none">
                  <option v-for="duration in selectedVideoModel.durationOptions" :key="duration" :value="duration">
                    {{ duration }} 秒
                  </option>
                </select>
                <span v-if="mode === 'video' && videoModel === 'minimax-h3-comfy'" class="rounded bg-amber-50 px-3 py-2 text-xs font-bold text-amber-700">
                  MiniMax H3 依赖云端本地模型服务，如不能使用请联系管理员开机。
                </span>
                <select aria-label="图片分辨率" v-if="mode !== 'video'" v-model="imageResolution" class="h-10 rounded border border-[#102a31]/10 bg-[#eaf2f3] px-3 text-sm font-bold outline-none">
                  <option value="1k">1K</option>
                  <option value="2k" :disabled="imageRatio === 'auto'">2K</option>
                </select>
                <span v-if="mode === 'image' && imageRatio === 'auto'" class="text-xs text-[#60767b]">选择具体画面比例后可使用 2K</span>
              </div>

              <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between xl:justify-end">
                <div class="flex items-center justify-between gap-4 sm:justify-start">
                  <span class="text-xs text-[#60767b]">{{ prompt.length }}/8000</span>
                  <span v-if="mode === 'video'" class="whitespace-nowrap text-xs font-bold text-[#60767b]">
                    {{ videoDuration }} 秒 · 预计 {{ videoCost.toFixed(2) }} 元
                  </span>
                </div>
                <button
                  class="inline-flex h-10 w-full items-center justify-center gap-2 rounded bg-[#d43278] px-5 text-sm font-bold text-white transition hover:bg-[#b72c67] disabled:cursor-not-allowed disabled:bg-[#60767b]/30 sm:w-auto"
                  :disabled="!canGenerate"
                  @click="generate"
                >
                  <Loader2 v-if="loading" :size="17" class="animate-spin" />
                  <Sparkles v-else :size="17" />
                  {{ loading ? '生成中' : mode === 'video' ? '生成视频' : '生成图片' }}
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
              :class="activeRatio === ratio.value ? 'border-[#d43278] bg-[#fce9f1] text-[#29273e]' : 'border-[#102a31]/10 bg-white text-[#60767b] hover:border-[#087f8c]/45'"
              :disabled="mode === 'image' && ratio.value === 'auto' && imageResolution === '2k'"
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

      <section v-if="recentWorks.length" class="mt-7">
        <div class="mb-3 flex items-center justify-between">
          <h2 class="text-lg font-black">我的作品</h2>
          <span class="text-xs text-[#60767b]">最近 7 天 {{ recentWorks.length }} 条</span>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <article v-for="item in recentWorks" :key="item.createdAt + item.url" class="overflow-hidden border border-[#102a31]/10 bg-white">
            <button class="block w-full" type="button" :aria-label="'查看' + (item.type === 'video' ? '视频' : '图片') + '任务详情'" @click="selectedWork = item">
              <video v-if="item.type === 'video'" :src="item.url" muted playsinline class="aspect-video w-full bg-black object-contain"></video>
              <img v-else :src="item.url" alt="生成结果" class="aspect-square w-full bg-[#eaf2f3] object-contain" />
            </button>
            <div class="flex items-center justify-between gap-3 p-3">
              <div class="min-w-0">
                <div class="truncate text-xs font-black">{{ item.type === 'video' ? '视频' : '图片' }} · {{ item.model }}</div>
                <button class="mt-1 block w-full truncate text-left text-xs text-[#60767b]" @click="selectedWork = item">{{ item.prompt || '查看任务详情' }}</button>
                <div v-if="item.requestId" class="mt-1 truncate font-mono text-[10px] text-[#60767b]">{{ item.requestId }}</div>
              </div>
              <button class="flex h-9 w-9 shrink-0 items-center justify-center rounded border border-[#102a31]/10" title="下载" aria-label="下载作品" @click="downloadResult(item)">
                <Download :size="16" />
              </button>
            </div>
          </article>
        </div>
      </section>
      <div v-if="selectedWork" class="studio-modal" @click.self="selectedWork = null" @keydown.esc="selectedWork = null">
        <section role="dialog" aria-modal="true" aria-label="任务详情" class="studio-dialog">
          <div class="studio-dialog-header"><h2>任务详情</h2><button type="button" aria-label="关闭详情" @click="selectedWork = null"><X :size="20" /></button></div>
          <div v-if="selectedWork.referenceImages?.length" class="studio-detail"><h3>参考图</h3><div class="studio-reference-list"><img v-for="url in selectedWork.referenceImages" :key="url" :src="url" alt="参考图" /></div></div>
          <div class="studio-detail"><h3>提示词</h3><p>{{ selectedWork.prompt || '该记录未保存提示词' }}</p></div>
          <div class="studio-detail"><h3>结果</h3><video v-if="selectedWork.type === 'video'" :src="selectedWork.url" controls playsinline></video><img v-else :src="selectedWork.url" alt="生成结果" /></div>
        </section>
      </div>
    </div>
  </div>
</template>



<style scoped>
.image-studio { background:#f7f7fa; padding:24px 28px; }
.studio-layout { max-width:none; }
.studio-header { margin-bottom:18px; text-align:center; }
.studio-header h1 { margin-top:5px; line-height:1.3; }
.studio-header p { margin-top:5px; color:#777387; }
.studio-tabs { margin-left:auto; margin-right:auto; border-color:#e5e4ea; box-shadow:none; }
.studio-tabs button { min-width:112px; border-radius:5px; }
.studio-editor { border-color:#e5e4ea; border-radius:8px; overflow:hidden; }
.studio-editor aside { border-color:#ecebf0; }
.studio-editor select { background:#f8f7fa; border-color:#dedde4; color:#29273e; font-weight:500; max-width:100%; }
.studio-editor button[class*="bg-[#d43278]"] { flex-shrink:0; white-space:nowrap; }
.studio-editor button:focus-visible,.studio-editor select:focus-visible,.studio-tabs button:focus-visible { outline:2px solid #d43278; outline-offset:2px; }
.studio-editor label:focus-within { outline:2px solid #d43278; outline-offset:2px; }
.studio-editor [class*="bg-[#eaf2f3]"] { background-color:#f2fafa; }
.studio-editor [class*="bg-[#d9f0f2]"] { background-color:#e9fffe; }
.image-studio [class*="text-[#087f8c]"] { color:#374151; }
.image-studio article { border-radius:8px; border-color:#e5e4ea; }
.studio-modal { position:fixed; inset:0; z-index:100; display:flex; align-items:center; justify-content:center; padding:16px; background:rgba(20,20,30,.48); }
.studio-dialog { width:min(680px,100%); max-height:90vh; overflow-y:auto; background:#fff; border-radius:8px; padding:20px; }
.studio-dialog-header { display:flex; justify-content:space-between; align-items:center; gap:16px; font-size:18px; font-weight:700; }
.studio-dialog-header button { padding:6px; }
.studio-detail { margin-top:18px; }
.studio-detail h3 { margin-bottom:8px; font-size:14px; font-weight:700; }
.studio-detail p { white-space:pre-wrap; overflow-wrap:anywhere; font-size:14px; line-height:1.7; }
.studio-detail img,.studio-detail video { max-width:100%; max-height:55vh; border-radius:6px; object-fit:contain; }
.studio-reference-list { display:flex; flex-wrap:wrap; gap:8px; }
.studio-reference-list img { max-height:120px; max-width:160px; }
@media (max-width: 760px) {
  .image-studio { padding:16px 12px; }
  .studio-tabs { width:100%; }
  .studio-tabs button { flex:1; min-width:0; }
  .studio-editor aside,.studio-editor .flex.min-w-0 { padding:16px; }
  .studio-editor select { flex:1 1 130px; min-width:0; }
}
@media (prefers-reduced-motion: reduce) { .image-studio * { transition-duration:0.01ms !important; animation-duration:0.01ms !important; } }
</style>
