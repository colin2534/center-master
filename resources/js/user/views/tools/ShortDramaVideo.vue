<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import axios from 'axios';
import {
  Boxes,
  CheckCircle2,
  ChevronRight,
  Clapperboard,
  Copy,
  Film,
  FolderOpen,
  Image as ImageIcon,
  LayoutDashboard,
  LibraryBig,
  ListChecks,
  Loader2,
  PackageCheck,
  PlayCircle,
  Plus,
  RefreshCw,
  Scissors,
  Settings2,
  Sparkles,
  Trash2,
  Upload,
  Wand2,
} from 'lucide-vue-next';
import CopywritingLibraryImporter, { type CopywritingLibraryItem } from '../../components/CopywritingLibraryImporter.vue';
import {
  GEMINI_OMNI_FLASH_MODEL,
  H3_COMFY_MODEL,
  WAN_FLASH_MODEL,
  buildShotVideoModelConfig,
} from '../../lib/video-model-routing.mjs';

type StageKey = 'project' | 'chapter' | 'prep' | 'assets' | 'studio' | 'tasks' | 'models' | 'editor';
type AssetKind = 'character' | 'scene' | 'prop' | 'costume';
type ShotStatus = 'pending' | 'ready';
type TaskStatus = 'queued' | 'running' | 'success' | 'failed' | 'cancelled';

type StudioProject = {
  name: string;
  description: string;
  visualStyle: string;
  style: string;
  seed: number;
  unifyStyle: boolean;
  defaultVideoRatio: string;
};

type AssetItem = {
  id: string;
  kind: AssetKind;
  name: string;
  description: string;
  visual: string;
  aliases: string;
  imageUrl: string;
  locked: boolean;
};

type ShotItem = {
  id: string;
  index: number;
  title: string;
  scriptExcerpt: string;
  summary: string;
  duration: number;
  actionBeats: string;
  dialogue: string;
  linkedCharacters: string[];
  linkedScenes: string[];
  linkedProps: string[];
  linkedCostumes: string[];
  candidateAssets: string[];
  candidateDialogue: string[];
  ignoredCandidates: string[];
  status: ShotStatus;
  keyframeUrl: string;
  referenceUrls: string[];
  framePrompt: string;
  videoPrompt: string;
  outputVideoUrl: string;
};

type RuntimeTask = {
  id: string;
  kind: string;
  relation: string;
  status: TaskStatus;
  progress: number;
  startedAt: string;
  result: string;
};

const workbenchProps = withDefaults(defineProps<{
  mode?: 'short-drama' | 'lead-video';
}>(), { mode: 'short-drama' });
const isLeadVideo = computed(() => workbenchProps.mode === 'lead-video');
const storageKey = workbenchProps.mode === 'lead-video' ? 'jingbei_lead_video_studio_draft_v1' : 'jingbei_short_drama_studio_draft_v1';

const textModelOptions = [
  { label: 'GPT 5.5锛堥粯璁わ級', value: 'gpt-5.5' },
  { label: 'DeepSeek V4 Fast锛堝揩閫熷閫夛級', value: 'deepseek-v4-fast' },
] as const;

const imageModelOptions = [{ label: 'GPT Image 2', value: 'gpt-image-2' }] as const;

const videoModelOptions = [
  { label: 'Wan 2.6 Flash（5S）', value: WAN_FLASH_MODEL },
  { label: 'Gemini Omni Flash（6S）', value: GEMINI_OMNI_FLASH_MODEL },
  { label: 'MiniMax H3（可按镜头时长）', value: H3_COMFY_MODEL },
] as const;

const project = ref<StudioProject>({
  name: isLeadVideo.value ? '英语外教线索视频' : '英语外教线索短剧',
  description: isLeadVideo.value
    ? '用一条竖屏短视频承接明确需求，完成钩子、痛点、可信证据和行动引导。'
    : '用短剧情节承接家长焦虑、孩子开口难、选课纠结等场景，最终服务于鲸贝英语线索获取。',
  visualStyle: '真人/写实',
  style: '家庭教育轻剧情',
  seed: 2534,
  unifyStyle: true,
  defaultVideoRatio: '9:16',
});

const chapterTitle = ref(isLeadVideo.value ? '孩子不是不会英语，是不敢开口' : '第一集：孩子不是不会英语，是不敢开口');
const rawScript = ref(`妈妈刷到一堆外教课推荐，越看越焦虑。
孩子明明单词会背，可一到真人外教面前就只会笑。
爸爸说：别又报个课，最后还是你盯着。
妈妈沉默了一下：我想找的不是便宜课，是有人管、孩子能稳定开口。
镜头切到孩子在微信里上课，固定外教慢慢引导他说出完整句子。
妈妈看着课后反馈，终于松了一口气。`);
const condensedScript = ref('');
const activeStage = ref<StageKey>('project');
const assetTab = ref<AssetKind>('character');
const selectedShotId = ref('');
const selectedTaskStatus = ref<'all' | TaskStatus>('all');
const notice = ref('');
const copywritingImporterOpen = ref(false);
const importedCopywriting = ref<CopywritingLibraryItem | null>(null);
const breakdownLoading = ref(false);

const characters = ref<AssetItem[]>([]);
const scenes = ref<AssetItem[]>([]);
const props = ref<AssetItem[]>([]);
const costumes = ref<AssetItem[]>([]);

const shots = ref<ShotItem[]>([]);
const tasks = ref<RuntimeTask[]>([]);

const modelSettings = ref({
  textModel: 'gpt-5.5',
  imageModel: 'gpt-image-2',
  videoModel: H3_COMFY_MODEL,
  defaultPrompt:
    '保持角色、场景和服装一致；镜头动作自然，不要过度戏剧化；画面要有真实生活感和短视频前三秒钩子。',
});

const promptTemplates = ref([
  {
    name: '分镜首帧提示词',
    content: '根据镜头摘要、角色资产、场景资产生成首帧图提示词，突出人物情绪和画面钩子。',
  },
  {
    name: '视频提示词',
    content: '根据首帧图和动作节拍生成低幅度自然动作，镜头控制在 3-5 秒，避免夸张变形。',
  },
  {
    name: '一致性检查',
    content: '检查角色年龄、服装、场景、道具、情绪是否跨镜头一致，并输出需要修正的镜头。',
  },
]);

const stageItems = computed(() => ([
  { number: '01', key: 'project', label: '项目总览', icon: LayoutDashboard },
  { number: '02', key: 'chapter', label: isLeadVideo.value ? '单条视频脚本' : '章节脚本', icon: FolderOpen },
  { number: '03', key: 'prep', label: '分镜准备', icon: ListChecks },
  { number: '04', key: 'assets', label: '资产管理', icon: Boxes },
  { number: '05', key: 'studio', label: '分镜工作台', icon: Clapperboard },
  { number: '06', key: 'tasks', label: '任务中心', icon: PackageCheck },
  { number: '07', key: 'models', label: '模型与提示词', icon: Settings2 },
  { number: '08', key: 'editor', label: '后期剪辑', icon: Scissors },
] as const));

const assetTabs = [
  { key: 'character', label: '角色' },
  { key: 'scene', label: '场景' },
  { key: 'prop', label: '道具' },
  { key: 'costume', label: '服装' },
] as const;

const selectedShot = computed(() => shots.value.find((item) => item.id === selectedShotId.value) || shots.value[0] || null);
const preparedCount = computed(() => shots.value.filter((item) => item.status === 'ready').length);
const progress = computed(() => {
  if (shots.value.length === 0) return 0;
  return Math.round((preparedCount.value / shots.value.length) * 100);
});
const currentAssets = computed(() => {
  if (assetTab.value === 'scene') return scenes.value;
  if (assetTab.value === 'prop') return props.value;
  if (assetTab.value === 'costume') return costumes.value;
  return characters.value;
});
const filteredTasks = computed(() =>
  selectedTaskStatus.value === 'all'
    ? tasks.value
    : tasks.value.filter((task) => task.status === selectedTaskStatus.value),
);
const canEnterStudio = computed(() => shots.value.length > 0 && preparedCount.value > 0);

function uid(prefix: string) {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return `${prefix}-${crypto.randomUUID()}`;
  }
  return `${prefix}-${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

function showNotice(message: string) {
  notice.value = message;
  window.setTimeout(() => {
    if (notice.value === message) notice.value = '';
  }, 1800);
}

function buildFramePrompt(line: string, index: number, shot?: ShotItem) {
  return [
    `第 ${index} 镜首帧图。`,
    `剧情：${line}`,
    `项目风格：${project.value.visualStyle}，${project.value.style}。`,
    `角色资产：${shot?.linkedCharacters.join('、') || '本镜头无明确角色'}。`,
    `场景资产：${shot?.linkedScenes.join('、') || '本镜头无明确场景'}。`,
    `道具资产：${shot?.linkedProps.join('、') || '本镜头无明确道具'}。`,
    '画面要求：真实短视频质感，人物情绪明确，构图有前三秒吸引力，不要水印，不要乱码文字。',
  ].join('\n');
}

function buildVideoPrompt(line: string, index: number) {
  const isQuietMoment = line.includes('沉默') || line.includes('停顿') || line.includes('犹豫');
  return [
    `第 ${index} 镜视频提示词。`,
    '保持首帧角色和场景一致，动作自然，时长按镜头设置控制。',
    `动作节拍：${isQuietMoment ? '轻微停顿、低头、眼神变化' : '自然对话、轻微转头、手部小动作'}。`,
    `镜头语言：${index === 1 ? '开场钩子，中近景，快速建立冲突' : '中近景或近景，服务剧情推进'}。`,
  ].join('\n');
}

function mapAssets(items: any, kind: AssetKind): AssetItem[] {
  if (!Array.isArray(items)) return [];
  return items.filter((item) => item && String(item.name || '').trim()).map((item) => ({
    id: uid(kind),
    kind,
    name: String(item.name).trim(),
    description: String(item.description || '').trim(),
    visual: String(item.visual || '').trim(),
    aliases: Array.isArray(item.aliases) ? item.aliases.join(',') : String(item.aliases || ''),
    imageUrl: '',
    locked: false,
  }));
}

async function runBreakdown() {
  if (!rawScript.value.trim()) {
    showNotice(isLeadVideo.value ? '璇峰厛杈撳叆鍗曟潯瑙嗛鑴氭湰' : '璇峰厛杈撳叆绔犺妭姝ｆ枃');
    return;
  }
  breakdownLoading.value = true;
  try {
    const response = await axios.post('/user/video-workbench/plan', {
      mode: workbenchProps.mode,
      title: chapterTitle.value,
      script: rawScript.value,
      visual_style: project.value.visualStyle,
      content_style: project.value.style,
      model: modelSettings.value.textModel,
    });
    const data = response.data?.data || {};
    characters.value = mapAssets(data.assets?.characters, 'character');
    scenes.value = mapAssets(data.assets?.scenes, 'scene');
    props.value = mapAssets(data.assets?.props, 'prop');
    costumes.value = mapAssets(data.assets?.costumes, 'costume');
    condensedScript.value = String(data.condensed_script || '').trim();
    shots.value = (Array.isArray(data.shots) ? data.shots : []).map((shot: any, index: number) => {
      const linkedCharacters = Array.isArray(shot.linked_characters) ? shot.linked_characters : [];
      const linkedScenes = Array.isArray(shot.linked_scenes) ? shot.linked_scenes : [];
      const linkedProps = Array.isArray(shot.linked_props) ? shot.linked_props : [];
      const linkedCostumes = Array.isArray(shot.linked_costumes) ? shot.linked_costumes : [];
      const item: ShotItem = {
        id: uid('shot'), index: index + 1, title: String(shot.title || `镜头 ${index + 1}`),
        scriptExcerpt: String(shot.script_excerpt || ''), summary: String(shot.summary || ''),
        duration: Number(shot.duration || 4), actionBeats: String(shot.action_beats || ''),
        dialogue: String(shot.dialogue || ''), linkedCharacters, linkedScenes, linkedProps, linkedCostumes,
        candidateAssets: [...linkedCharacters, ...linkedScenes, ...linkedProps, ...linkedCostumes],
        candidateDialogue: shot.dialogue ? [String(shot.dialogue)] : [], ignoredCandidates: [], status: 'pending',
        keyframeUrl: '', referenceUrls: [], framePrompt: String(shot.frame_prompt || ''),
        videoPrompt: String(shot.video_prompt || ''), outputVideoUrl: '',
      };
      if (!item.framePrompt) item.framePrompt = buildFramePrompt(item.scriptExcerpt, item.index, item);
      if (!item.videoPrompt) item.videoPrompt = buildVideoPrompt(item.scriptExcerpt, item.index);
      return item;
    });
    if (!shots.value.length) throw new Error('AI 未返回有效分镜');
    selectedShotId.value = shots.value[0]?.id || '';
    activeStage.value = 'prep';
    saveDraft(false);
    showNotice(`已按当前脚本重建 ${shots.value.length} 个分镜和全部资产`);
  } catch (error: any) {
    showNotice(error?.response?.data?.message || error?.message || 'AI 脚本拆解失败，请稍后重试');
  } finally {
    breakdownLoading.value = false;
  }
}

function importCopywriting(item: CopywritingLibraryItem) {
  rawScript.value = item.content.trim();
  chapterTitle.value = item.title || chapterTitle.value;
  importedCopywriting.value = item;
  condensedScript.value = '';
  characters.value = [];
  scenes.value = [];
  props.value = [];
  costumes.value = [];
  shots.value = [];
  tasks.value = [];
  selectedShotId.value = '';
  showNotice(`已从文案库导入“${item.title || '未命名文案'}”，请提取分镜与资产`);
  saveDraft(false);
}

function acceptCandidate(shot: ShotItem, candidate: string) {
  const target =
    characters.value.find((item) => item.name === candidate) ||
    scenes.value.find((item) => item.name === candidate) ||
    props.value.find((item) => item.name === candidate) ||
    costumes.value.find((item) => item.name === candidate);
  if (!target) return;

  const map: Record<AssetKind, keyof Pick<ShotItem, 'linkedCharacters' | 'linkedScenes' | 'linkedProps' | 'linkedCostumes'>> = {
    character: 'linkedCharacters',
    scene: 'linkedScenes',
    prop: 'linkedProps',
    costume: 'linkedCostumes',
  };
  const key = map[target.kind];
  if (!shot[key].includes(candidate)) shot[key].push(candidate);
  shot.ignoredCandidates = shot.ignoredCandidates.filter((item) => item !== candidate);
}

function ignoreCandidate(shot: ShotItem, candidate: string) {
  if (!shot.ignoredCandidates.includes(candidate)) shot.ignoredCandidates.push(candidate);
}

function markShotReady(shot: ShotItem) {
  shot.status = 'ready';
  showNotice(`镜头 ${shot.index} 已准备`);
}

function markAllReady() {
  shots.value.forEach((shot) => {
    shot.status = 'ready';
  });
  showNotice('全部分镜已标记 ready');
}

function addAsset(kind: AssetKind) {
  const defaults: Record<AssetKind, string> = {
    character: '新角色',
    scene: '新场景',
    prop: '新道具',
    costume: '新服装',
  };
  const item: AssetItem = {
    id: uid(kind),
    kind,
    name: `${defaults[kind]} ${currentAssets.value.length + 1}`,
    description: '',
    visual: '',
    aliases: '',
    imageUrl: '',
    locked: false,
  };
  if (kind === 'scene') scenes.value.push(item);
  else if (kind === 'prop') props.value.push(item);
  else if (kind === 'costume') costumes.value.push(item);
  else characters.value.push(item);
}

function deleteAsset(kind: AssetKind, id: string) {
  if (kind === 'scene') scenes.value = scenes.value.filter((item) => item.id !== id);
  else if (kind === 'prop') props.value = props.value.filter((item) => item.id !== id);
  else if (kind === 'costume') costumes.value = costumes.value.filter((item) => item.id !== id);
  else characters.value = characters.value.filter((item) => item.id !== id);
}

function createTask(kind: string, relation: string, result: string) {
  const task: RuntimeTask = {
    id: uid('task'),
    kind,
    relation,
    status: 'running',
    progress: 35,
    startedAt: new Date().toLocaleString(),
    result: '',
  };
  tasks.value.unshift(task);
  window.setTimeout(() => {
    task.status = 'success';
    task.progress = 100;
    task.result = result;
    saveDraft(false);
  }, 900);
  return task;
}

function refreshFramePrompt(shot: ShotItem) {
  shot.framePrompt = buildFramePrompt(shot.scriptExcerpt, shot.index, shot);
  showNotice('首帧提示词已刷新');
}

function refreshVideoPrompt(shot: ShotItem) {
  shot.videoPrompt = buildVideoPrompt(shot.scriptExcerpt, shot.index);
  showNotice('视频提示词已刷新');
}

function simulateImageTask(shot: ShotItem) {
  createTask('image', `镜头 ${shot.index}`, '首帧图任务已完成，等待接入真实图片结果。');
  shot.keyframeUrl = shot.keyframeUrl || 'mock://image-task-result';
  showNotice('已创建首帧图任务');
}

async function pollVideoTask(task: RuntimeTask, shot: ShotItem, rawTaskId: string, modelRoute: ReturnType<typeof buildShotVideoModelConfig>) {
  for (let attempt = 0; attempt < 80; attempt += 1) {
    await new Promise((resolve) => window.setTimeout(resolve, attempt === 0 ? 2500 : 6000));
    const response = await axios.post('/user/animated-storybook-video/shot-video/status', {
      task_id: rawTaskId,
      model: modelRoute.model,
      model_config: modelRoute.config,
    });
    const data = response.data?.data || {};
    task.progress = Number(data.progress || task.progress || 0);
    task.status = String(data.status || '').toLowerCase() === 'failed' ? 'failed' : 'running';
    if (data.video_url || data.url) {
      shot.outputVideoUrl = String(data.video_url || data.url);
      task.status = 'success';
      task.progress = 100;
      task.result = shot.outputVideoUrl;
      saveDraft(false);
      showNotice(`镜头 ${shot.index} 视频已生成`);
      return;
    }
    saveDraft(false);
  }
  task.status = 'failed';
  task.result = withH3Hint('视频任务已提交，但长时间没有返回结果，请稍后刷新或联系开发者查询任务。');
  saveDraft(false);
}

async function simulateVideoTask(shot: ShotItem) {
  const imageUrl = String(shot.keyframeUrl || '').trim();
  if (!imageUrl || imageUrl.startsWith('mock://')) {
    showNotice('请先填入有效的关键帧图片 URL，再创建视频任务');
    return;
  }

  const modelRoute = buildShotVideoModelConfig(modelSettings.value.videoModel, {
    resolution: '720p',
    duration: Math.max(2, Math.min(8, Number(shot.duration || 5))),
  });
  const task: RuntimeTask = {
    id: uid('task'),
    kind: 'video',
    relation: `镜头 ${shot.index}`,
    status: 'running',
    progress: 5,
    startedAt: new Date().toLocaleString(),
    result: `${modelRoute.model} 提交中`,
  };
  tasks.value.unshift(task);
  showNotice(`正在提交镜头 ${shot.index} 视频任务`);

  try {
    const response = await axios.post('/user/animated-storybook-video/shot-video', {
      model: modelRoute.model,
      model_config: modelRoute.config,
      image_url: imageUrl,
      reference_images: shot.referenceUrls,
      prompt: `${shot.videoPrompt}\n\n${modelSettings.value.defaultPrompt}`,
      aspect_ratio: project.value.defaultVideoRatio,
      duration: modelRoute.duration,
      resolution: modelRoute.resolution,
      audio: false,
    });
    const data = response.data?.data || {};
    const directUrl = String(data.video_url || data.url || '');
    if (directUrl) {
      shot.outputVideoUrl = directUrl;
      task.status = 'success';
      task.progress = 100;
      task.result = directUrl;
      saveDraft(false);
      showNotice(`镜头 ${shot.index} 视频已生成`);
      return;
    }
    const rawTaskId = String(data.raw_task_id || data.task_id || data.id || '');
    if (!rawTaskId) throw new Error('视频任务提交成功，但没有返回任务编号');
    task.id = rawTaskId;
    task.result = `${modelRoute.model} 已提交，正在等待结果`;
    saveDraft(false);
    await pollVideoTask(task, shot, rawTaskId, modelRoute);
  } catch (error: any) {
    task.status = 'failed';
    task.progress = 0;
    task.result = withH3Hint(error?.response?.data?.message || error?.message || '视频任务提交失败');
    saveDraft(false);
    showNotice(task.result);
  }
}

function cancelTask(task: RuntimeTask) {
  if (task.status !== 'running' && task.status !== 'queued') return;
  task.status = 'cancelled';
  task.progress = 0;
}

function productionPackage() {
  return [
    `# ${project.value.name}`,
    '',
    `椤圭洰璇存槑锛?{project.value.description}`,
    `瑙嗚椋庢牸锛?{project.value.visualStyle} / ${project.value.style}`,
    `姣斾緥锛?{project.value.defaultVideoRatio}`,
    '',
    isLeadVideo.value ? '## 鍗曟潯瑙嗛鑴氭湰' : '## 绔犺妭鑴氭湰',
    `鏍囬锛?{chapterTitle.value}`,
    rawScript.value,
    '',
    '## 璧勪骇',
    ...[...characters.value, ...scenes.value, ...props.value, ...costumes.value].map(
      (item) => `- [${item.kind}] ${item.name}锛?{item.description || item.visual}`,
    ),
    '',
    '## 鍒嗛暅',
    ...shots.value.map(
      (shot) =>
        `${shot.index}. ${shot.title} / ${shot.status}\n鍙拌瘝锛?{shot.scriptExcerpt}\n鍔ㄤ綔锛?{shot.actionBeats}\n棣栧抚鎻愮ず璇嶏細${shot.framePrompt}\n瑙嗛鎻愮ず璇嶏細${shot.videoPrompt}`,
    ),
  ].join('\n');
}

async function copyPackage() {
  await navigator.clipboard.writeText(productionPackage());
  showNotice('鐢熶骇鍖呭凡澶嶅埗');
}

function saveDraft(withNotice = true) {
  localStorage.setItem(
    storageKey,
    JSON.stringify({
      project: project.value,
      chapterTitle: chapterTitle.value,
      rawScript: rawScript.value,
      condensedScript: condensedScript.value,
      activeStage: activeStage.value,
      assetTab: assetTab.value,
      selectedShotId: selectedShotId.value,
      characters: characters.value,
      scenes: scenes.value,
      props: props.value,
      costumes: costumes.value,
      shots: shots.value,
      tasks: tasks.value,
      modelSettings: modelSettings.value,
      promptTemplates: promptTemplates.value,
      importedCopywriting: importedCopywriting.value,
    }),
  );
  if (withNotice) showNotice('草稿已保存');
}

function normalizeModelSettings(value: any) {
  const settings = {
    ...modelSettings.value,
    ...(value || {}),
  };
  const textValues = textModelOptions.map((item) => item.value);
  const imageValues = imageModelOptions.map((item) => item.value);
const videoValues = videoModelOptions.map((item) => item.value);

  if (settings.textModel === 'deepseek-chat') settings.textModel = 'deepseek-v4-fast';
  if (settings.videoModel === 'wan2.5 / happyhorse 澶囬€?' || settings.videoModel === 'happyhorse-1.0-video-edit') settings.videoModel = H3_COMFY_MODEL;

  return {
    ...settings,
    textModel: textValues.includes(settings.textModel) ? settings.textModel : 'gpt-5.5',
    imageModel: imageValues.includes(settings.imageModel) ? settings.imageModel : 'gpt-image-2',
    videoModel: videoValues.includes(settings.videoModel) ? settings.videoModel : H3_COMFY_MODEL,
  };
}

function h3UnavailableHint() {
  return modelSettings.value.videoModel === H3_COMFY_MODEL ? '；MiniMax H3 依赖云端本地模型服务，如不能使用，请联系管理员开机' : '';
}

function withH3Hint(message: string) {
  const hint = h3UnavailableHint();
  return hint && !message.includes('联系管理员开机') ? `${message}${hint}` : message;
}

function loadDraft() {
  const raw = localStorage.getItem(storageKey);
  if (!raw) {
    activeStage.value = 'project';
    return;
  }
  try {
    const data = JSON.parse(raw);
    project.value = data.project ?? project.value;
    chapterTitle.value = data.chapterTitle ?? chapterTitle.value;
    rawScript.value = data.rawScript ?? rawScript.value;
    condensedScript.value = data.condensedScript ?? condensedScript.value;
    activeStage.value = data.activeStage ?? activeStage.value;
    assetTab.value = data.assetTab ?? assetTab.value;
    selectedShotId.value = data.selectedShotId ?? selectedShotId.value;
    characters.value = Array.isArray(data.characters) ? data.characters : characters.value;
    scenes.value = Array.isArray(data.scenes) ? data.scenes : scenes.value;
    props.value = Array.isArray(data.props) ? data.props : props.value;
    costumes.value = Array.isArray(data.costumes) ? data.costumes : costumes.value;
    shots.value = Array.isArray(data.shots) ? data.shots : shots.value;
    tasks.value = Array.isArray(data.tasks) ? data.tasks : tasks.value;
    modelSettings.value = normalizeModelSettings(data.modelSettings);
    promptTemplates.value = Array.isArray(data.promptTemplates) ? data.promptTemplates : promptTemplates.value;
    importedCopywriting.value = data.importedCopywriting && typeof data.importedCopywriting === 'object' ? data.importedCopywriting : null;
    if (!selectedShotId.value && shots.value[0]) selectedShotId.value = shots.value[0].id;
  } catch {
    activeStage.value = 'project';
  }
}

watch(
  [project, chapterTitle, rawScript, condensedScript, activeStage, assetTab, selectedShotId, characters, scenes, props, costumes, shots, tasks, modelSettings, promptTemplates],
  () => saveDraft(false),
  { deep: true },
);

onMounted(loadDraft);
</script>

<template>
  <div class="min-h-screen bg-slate-50 p-6 text-slate-900 md:p-8">
    <div v-if="notice" class="fixed right-6 top-6 z-50 rounded-2xl bg-slate-950 px-5 py-3 text-sm font-black text-white shadow-xl">
      {{ notice }}
    </div>

    <div class="mx-auto max-w-7xl space-y-5">
      <header class="flex flex-col gap-4 rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm lg:flex-row lg:items-center lg:justify-between">
        <div>
          <div class="inline-flex items-center gap-2 rounded-full bg-violet-50 px-3 py-1 text-xs font-black text-violet-700">
            <Film :size="14" />
            {{ isLeadVideo ? 'AI 线索视频工作台' : 'AI 短剧生产工作台' }}
          </div>
          <h1 class="mt-3 text-3xl font-black tracking-tight">{{ isLeadVideo ? '线索类视频' : '短剧生成' }}</h1>
          <p class="mt-2 max-w-4xl text-sm leading-7 text-slate-500">
            {{ isLeadVideo ? '按完整生产流程组织一条短视频：文案输入、脚本理解、分镜准备、资产一致性、分镜工作台、任务中心和剪辑输出；每个项目只对应一条视频，不拆成多集。' : '按完整短剧生产流程组织：项目与章节、脚本理解、分镜准备、资产一致性、分镜工作台、任务中心、模型提示词和剪辑输出。' }}
          </p>
        </div>
        <div class="flex flex-wrap gap-2">
          <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700" @click="saveDraft(true)">
            <CheckCircle2 :size="16" />
            保存草稿
          </button>
          <button class="inline-flex items-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-black text-white" @click="copyPackage">
            <Copy :size="16" />
            复制生产包
          </button>
        </div>
      </header>

      <div class="grid gap-5 xl:grid-cols-[250px_1fr]">
        <aside class="space-y-4 xl:sticky xl:top-6 xl:self-start">
          <section class="overflow-hidden rounded-[1.5rem] border border-slate-100 bg-white shadow-sm">
            <button
              v-for="item in stageItems"
              :key="item.key"
              class="flex w-full items-center justify-between border-b border-slate-100 px-4 py-3 text-left last:border-b-0"
              :class="activeStage === item.key ? 'bg-cyan-50 text-cyan-700' : 'text-slate-600 hover:bg-slate-50'"
              @click="activeStage = item.key"
            >
              <span class="inline-flex min-w-0 items-center gap-3">
                <span class="w-6 shrink-0 font-mono text-sm font-black" :class="activeStage === item.key ? 'text-cyan-700' : 'text-slate-400'">{{ item.number }}</span>
                <component :is="item.icon" class="shrink-0" :size="16" />
                <span class="truncate text-sm font-black">{{ item.label }}</span>
              </span>
              <ChevronRight v-if="activeStage === item.key" class="shrink-0" :size="15" />
            </button>
          </section>

          <section class="rounded-[1.5rem] border border-slate-100 bg-white p-4 shadow-sm">
            <div class="text-sm font-black text-slate-900">流程状态</div>
            <div class="mt-4 space-y-3 text-xs">
              <div class="flex items-center justify-between">
                <span class="text-slate-500">分镜</span>
                <span class="font-black">{{ shots.length }} 个</span>
              </div>
              <div class="flex items-center justify-between">
                <span class="text-slate-500">Ready</span>
                <span class="font-black">{{ preparedCount }}/{{ shots.length }}</span>
              </div>
              <div class="h-2 overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-cyan-600" :style="{ width: `${progress}%` }"></div>
              </div>
              <div class="flex items-center justify-between">
                <span class="text-slate-500">运行任务</span>
                <span class="font-black">{{ tasks.filter((item) => item.status === 'running').length }}</span>
              </div>
            </div>
          </section>
        </aside>

        <main class="min-w-0 space-y-5">
          <section v-if="activeStage === 'project'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center gap-3">
              <LayoutDashboard class="text-cyan-600" :size="22" />
              <div>
                <h2 class="font-black text-slate-950">项目总览</h2>
                <p class="mt-1 text-xs text-slate-400">先确定项目定位、视觉风格和统一种子，后续分镜与资产围绕这里收拢。</p>
              </div>
            </div>
            <div class="grid gap-4 lg:grid-cols-2">
              <label>
                <span class="text-xs font-black text-slate-400">项目名称</span>
                <input v-model="project.name" class="mt-2 w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" />
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">默认视频比例</span>
                <select v-model="project.defaultVideoRatio" class="mt-2 w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300">
                  <option value="9:16">9:16 竖屏</option>
                  <option value="16:9">16:9 横屏</option>
                  <option value="1:1">1:1 方屏</option>
                </select>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">视觉类型</span>
                <input v-model="project.visualStyle" class="mt-2 w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" />
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">内容风格</span>
                <input v-model="project.style" class="mt-2 w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" />
              </label>
              <label class="lg:col-span-2">
                <span class="text-xs font-black text-slate-400">项目说明</span>
                <textarea v-model="project.description" rows="4" class="mt-2 w-full resize-none rounded-2xl border border-slate-200 p-4 text-sm leading-7 outline-none focus:border-cyan-300"></textarea>
              </label>
            </div>
          </section>

          <section v-if="activeStage === 'chapter'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
              <div class="flex items-center gap-3">
                <FolderOpen class="text-cyan-600" :size="22" />
                <div>
                  <h2 class="font-black text-slate-950">{{ isLeadVideo ? '单条视频脚本' : '章节脚本' }}</h2>
                  <p class="mt-1 text-xs text-slate-400">{{ isLeadVideo ? '一个项目对应一条短视频，输入完整脚本后提取分镜、角色、场景、道具和对白候选。' : '输入章节原文，提取分镜、角色、场景、道具和对白候选。' }}</p>
                </div>
              </div>
              <div class="flex flex-wrap gap-2">
                <button class="inline-flex items-center gap-2 rounded-xl border border-cyan-200 bg-white px-4 py-3 text-sm font-black text-cyan-700" @click="copywritingImporterOpen = true"><LibraryBig :size="16" />从文案库导入</button>
                <button class="inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-4 py-3 text-sm font-black text-white disabled:cursor-not-allowed disabled:opacity-60" :disabled="breakdownLoading" @click="runBreakdown">
                  <Loader2 v-if="breakdownLoading" class="animate-spin" :size="16" />
                  <Wand2 v-else :size="16" />
                  {{ breakdownLoading ? 'AI 正在分析脚本与资产' : '提取分镜与资产' }}
                </button>
              </div>
            </div>
            <label>
              <span class="text-xs font-black text-slate-400">{{ isLeadVideo ? '瑙嗛鏍囬' : '绔犺妭鏍囬' }}</span>
              <input v-model="chapterTitle" class="mt-2 w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" />
            </label>
            <label class="mt-4 block">
              <span class="text-xs font-black text-slate-400">{{ isLeadVideo ? '完整视频脚本' : '章节原文' }}</span>
              <textarea v-model="rawScript" rows="10" class="mt-2 w-full resize-none rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm leading-7 outline-none focus:border-cyan-300 focus:bg-white"></textarea>
            </label>
            <p v-if="importedCopywriting" class="mt-3 inline-flex items-center gap-2 rounded-lg bg-cyan-50 px-3 py-2 text-xs font-bold text-cyan-700"><LibraryBig :size="14" />已引用文案：{{ importedCopywriting.title }}</p>
            <label class="mt-4 block">
              <span class="text-xs font-black text-slate-400">精简稿 / 结构稿</span>
              <textarea v-model="condensedScript" rows="5" class="mt-2 w-full resize-none rounded-2xl border border-slate-200 p-4 text-sm leading-7 outline-none focus:border-cyan-300"></textarea>
            </label>
          </section>

          <section v-if="activeStage === 'prep'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
              <div class="flex items-center gap-3">
                <ListChecks class="text-cyan-600" :size="22" />
                <div>
                  <h2 class="font-black text-slate-950">分镜准备</h2>
                  <p class="mt-1 text-xs text-slate-400">准备阶段只负责提取、确认、修正，不负责生成。</p>
                </div>
              </div>
              <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-black text-white" @click="markAllReady">
                <CheckCircle2 :size="16" />
                全部标记 ready
              </button>
            </div>

            <div v-if="shots.length === 0" class="rounded-2xl border border-dashed border-slate-200 p-8 text-center text-sm font-bold text-slate-400">
              还没有分镜。请先到“{{ isLeadVideo ? '单条视频脚本' : '章节脚本' }}”提取分镜。
            </div>

            <div v-else class="grid gap-4 xl:grid-cols-[330px_1fr]">
              <div class="space-y-2">
                <button
                  v-for="shot in shots"
                  :key="shot.id"
                  class="w-full rounded-2xl border p-4 text-left transition"
                  :class="selectedShotId === shot.id ? 'border-cyan-300 bg-cyan-50' : 'border-slate-100 bg-white hover:bg-slate-50'"
                  @click="selectedShotId = shot.id"
                >
                  <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-black text-slate-400">闀滃ご {{ shot.index }}</span>
                    <span class="rounded-full px-2 py-1 text-[10px] font-black" :class="shot.status === 'ready' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'">
                      {{ shot.status }}
                    </span>
                  </div>
                  <div class="mt-2 text-sm font-black text-slate-950">{{ shot.title }}</div>
                  <div class="mt-1 line-clamp-2 text-xs leading-5 text-slate-500">{{ shot.scriptExcerpt }}</div>
                </button>
              </div>

              <div v-if="selectedShot" class="space-y-4">
                <div class="grid gap-3 md:grid-cols-2">
                  <label>
                    <span class="text-xs font-black text-slate-400">闀滃ご鏍囬</span>
                    <input v-model="selectedShot.title" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm font-bold outline-none focus:border-cyan-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">时长 {{ selectedShot.duration }}s</span>
                    <input v-model.number="selectedShot.duration" type="range" min="2" max="8" step="0.5" class="mt-4 w-full accent-cyan-600" />
                  </label>
                </div>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">原文片段</span>
                  <textarea v-model="selectedShot.scriptExcerpt" rows="3" class="mt-1 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-cyan-300"></textarea>
                </label>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">动作节拍</span>
                  <textarea v-model="selectedShot.actionBeats" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-cyan-300"></textarea>
                </label>
                <div class="rounded-2xl bg-slate-50 p-4">
                  <div class="mb-3 text-sm font-black text-slate-800">候选资产 / 对白</div>
                  <div class="flex flex-wrap gap-2">
                    <span v-for="candidate in selectedShot.candidateAssets" :key="candidate" class="inline-flex items-center gap-2 rounded-full bg-white px-3 py-1 text-xs font-black text-slate-600">
                      {{ candidate }}
                      <button class="text-cyan-700" @click="acceptCandidate(selectedShot, candidate)">采用</button>
                      <button class="text-slate-400" @click="ignoreCandidate(selectedShot, candidate)">忽略</button>
                    </span>
                  </div>
                  <div class="mt-3 grid gap-2 text-xs text-slate-500 md:grid-cols-2">
                    <div>角色：{{ selectedShot.linkedCharacters.join('、') || '未关联' }}</div>
                    <div>场景：{{ selectedShot.linkedScenes.join('、') || '未关联' }}</div>
                    <div>道具：{{ selectedShot.linkedProps.join('、') || '未关联' }}</div>
                    <div>服装：{{ selectedShot.linkedCostumes.join('、') || '未关联' }}</div>
                  </div>
                </div>
                <button class="inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-4 py-3 text-sm font-black text-white" @click="markShotReady(selectedShot)">
                  <CheckCircle2 :size="16" />
                  确认本镜头 ready
                </button>
              </div>
            </div>
          </section>

          <section v-if="activeStage === 'assets'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
              <div class="flex items-center gap-3">
                <Boxes class="text-cyan-600" :size="22" />
                <div>
                  <h2 class="font-black text-slate-950">资产管理</h2>
                  <p class="mt-1 text-xs text-slate-400">角色、场景、道具、服装统一管理，降低跨镜头漂移。</p>
                </div>
              </div>
              <button class="inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-4 py-3 text-sm font-black text-white" @click="addAsset(assetTab)">
                <Plus :size="16" />
                新增{{ assetTabs.find((item) => item.key === assetTab)?.label }}
              </button>
            </div>
            <div class="mb-4 flex flex-wrap gap-2">
              <button v-for="tab in assetTabs" :key="tab.key" class="rounded-xl px-4 py-2 text-sm font-black" :class="assetTab === tab.key ? 'bg-cyan-600 text-white' : 'bg-slate-100 text-slate-500'" @click="assetTab = tab.key">
                {{ tab.label }}
              </button>
            </div>
            <div class="grid gap-4 lg:grid-cols-2">
              <article v-for="asset in currentAssets" :key="asset.id" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <div class="mb-3 flex items-center justify-between gap-3">
                  <input v-model="asset.name" class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-black outline-none focus:border-cyan-300" />
                  <button class="rounded-xl bg-white p-2 text-red-500 disabled:text-slate-300" :disabled="asset.locked" @click="deleteAsset(asset.kind, asset.id)">
                    <Trash2 :size="16" />
                  </button>
                </div>
                <div class="grid gap-3 md:grid-cols-2">
                  <label>
                    <span class="text-xs font-black text-slate-400">鍒悕</span>
                    <input v-model="asset.aliases" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">鍥剧墖 URL</span>
                    <input v-model="asset.imageUrl" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                  </label>
                </div>
                <label class="mt-3 block">
                  <span class="text-xs font-black text-slate-400">描述</span>
                  <textarea v-model="asset.description" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm leading-6 outline-none focus:border-cyan-300"></textarea>
                </label>
                <label class="mt-3 block">
                  <span class="text-xs font-black text-slate-400">视觉设定</span>
                  <textarea v-model="asset.visual" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm leading-6 outline-none focus:border-cyan-300"></textarea>
                </label>
              </article>
            </div>
          </section>

          <section v-if="activeStage === 'studio'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center justify-between gap-3">
              <div class="flex items-center gap-3">
                <Clapperboard class="text-cyan-600" :size="22" />
                <div>
                  <h2 class="font-black text-slate-950">分镜工作台</h2>
                  <p class="mt-1 text-xs text-slate-400">生成区负责关键帧、参考图、视频提示词和任务创建。</p>
                </div>
              </div>
              <span class="rounded-full px-3 py-1 text-xs font-black" :class="canEnterStudio ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'">
                {{ canEnterStudio ? '有 ready 镜头' : '请先准备镜头' }}
              </span>
            </div>

            <div v-if="selectedShot" class="grid gap-5 xl:grid-cols-[330px_1fr]">
              <div class="space-y-2">
                <button v-for="shot in shots" :key="`studio-${shot.id}`" class="w-full rounded-2xl border p-4 text-left" :class="selectedShotId === shot.id ? 'border-cyan-300 bg-cyan-50' : 'border-slate-100 bg-white'" @click="selectedShotId = shot.id">
                  <div class="text-xs font-black text-slate-400">镜头 {{ shot.index }} · {{ shot.status }}</div>
                  <div class="mt-1 text-sm font-black">{{ shot.title }}</div>
                </button>
              </div>
              <div class="space-y-4">
                <div class="grid gap-4 md:grid-cols-2">
                  <label class="block">
                    <span class="text-xs font-black text-slate-400">关键帧 URL</span>
                    <input v-model="selectedShot.keyframeUrl" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                  </label>
                  <label class="block">
                    <span class="text-xs font-black text-slate-400">参考图 URL，逗号分隔</span>
                    <input :value="selectedShot.referenceUrls.join(', ')" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-300" @input="selectedShot.referenceUrls = ($event.target as HTMLInputElement).value.split(/[,，\\s]+/).map((item) => item.trim()).filter(Boolean)" />
                  </label>
                </div>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">首帧提示词</span>
                  <textarea v-model="selectedShot.framePrompt" rows="5" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm leading-6 outline-none focus:border-cyan-300 focus:bg-white"></textarea>
                </label>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">视频提示词</span>
                  <textarea v-model="selectedShot.videoPrompt" rows="5" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm leading-6 outline-none focus:border-cyan-300 focus:bg-white"></textarea>
                </label>
                <div class="flex flex-wrap gap-2">
                  <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700" @click="refreshFramePrompt(selectedShot)">
                    <RefreshCw :size="16" />
                    刷新首帧提示词
                  </button>
                  <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700" @click="refreshVideoPrompt(selectedShot)">
                    <RefreshCw :size="16" />
                    刷新视频提示词
                  </button>
                  <button class="inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-4 py-3 text-sm font-black text-white" :disabled="selectedShot.status !== 'ready'" @click="simulateImageTask(selectedShot)">
                    <ImageIcon :size="16" />
                    创建首帧图任务
                  </button>
                  <button class="inline-flex items-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-black text-white" :disabled="selectedShot.status !== 'ready'" @click="simulateVideoTask(selectedShot)">
                    <PlayCircle :size="16" />
                    创建视频任务
                  </button>
                </div>
              </div>
            </div>
          </section>

          <section v-if="activeStage === 'tasks'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
              <div class="flex items-center gap-3">
                <PackageCheck class="text-cyan-600" :size="22" />
                <div>
                  <h2 class="font-black text-slate-950">任务中心</h2>
                  <p class="mt-1 text-xs text-slate-400">只显示通用任务状态，不承载业务详情。</p>
                </div>
              </div>
              <select v-model="selectedTaskStatus" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-bold outline-none">
                <option value="all">全部状态</option>
                <option value="queued">queued</option>
                <option value="running">running</option>
                <option value="success">success</option>
                <option value="failed">failed</option>
                <option value="cancelled">cancelled</option>
              </select>
            </div>
            <div class="space-y-3">
              <div v-if="filteredTasks.length === 0" class="rounded-2xl border border-dashed border-slate-200 p-8 text-center text-sm font-bold text-slate-400">暂无任务</div>
              <article v-for="task in filteredTasks" :key="task.id" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                  <div>
                    <div class="text-sm font-black">{{ task.kind }} · {{ task.relation }}</div>
                    <div class="mt-1 text-xs text-slate-500">{{ task.startedAt }} · {{ task.id }}</div>
                  </div>
                  <div class="flex items-center gap-2">
                    <span class="rounded-full px-3 py-1 text-xs font-black" :class="task.status === 'success' ? 'bg-emerald-100 text-emerald-700' : task.status === 'running' ? 'bg-cyan-100 text-cyan-700' : 'bg-slate-100 text-slate-500'">{{ task.status }}</span>
                    <button class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-600" @click="cancelTask(task)">取消</button>
                  </div>
                </div>
                <div class="mt-3 h-2 overflow-hidden rounded-full bg-white">
                  <div class="h-full rounded-full bg-cyan-600" :style="{ width: `${task.progress}%` }"></div>
                </div>
                <div v-if="task.result" class="mt-3 text-xs leading-6 text-slate-500">{{ task.result }}</div>
              </article>
            </div>
          </section>

          <section v-if="activeStage === 'models'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center gap-3">
              <Settings2 class="text-cyan-600" :size="22" />
              <div>
                <h2 class="font-black text-slate-950">模型与提示词</h2>
                <p class="mt-1 text-xs text-slate-400">统一维护生产使用的文本、图片、视频模型和提示词模板。</p>
              </div>
            </div>
            <div class="grid gap-4 lg:grid-cols-3">
              <label>
                <span class="text-xs font-black text-slate-400">文本模型</span>
                <select v-model="modelSettings.textModel" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-bold outline-none focus:border-cyan-300">
                  <option v-for="item in textModelOptions" :key="item.value" :value="item.value">{{ item.label }}</option>
                </select>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">图片模型</span>
                <select v-model="modelSettings.imageModel" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-bold outline-none focus:border-cyan-300">
                  <option v-for="item in imageModelOptions" :key="item.value" :value="item.value">{{ item.label }}</option>
                </select>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">视频模型</span>
                <select v-model="modelSettings.videoModel" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-bold outline-none focus:border-cyan-300">
                  <option v-for="item in videoModelOptions" :key="item.value" :value="item.value">{{ item.label }}</option>
                </select>
                <p v-if="modelSettings.videoModel === H3_COMFY_MODEL" class="mt-2 rounded-xl bg-amber-50 px-3 py-2 text-xs font-bold text-amber-700">
                  MiniMax H3 依赖云端本地模型服务，如不能使用请联系管理员开机。
                </p>
              </label>
            </div>
            <label class="mt-4 block">
              <span class="text-xs font-black text-slate-400">默认提示词约束</span>
              <textarea v-model="modelSettings.defaultPrompt" rows="4" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-cyan-300"></textarea>
            </label>
            <div class="mt-5 grid gap-4 lg:grid-cols-3">
              <article v-for="template in promptTemplates" :key="template.name" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <input v-model="template.name" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-black outline-none focus:border-cyan-300" />
                <textarea v-model="template.content" rows="6" class="mt-3 w-full resize-none rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm leading-6 outline-none focus:border-cyan-300"></textarea>
              </article>
            </div>
          </section>

          <section v-if="activeStage === 'editor'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center gap-3">
              <Scissors class="text-cyan-600" :size="22" />
              <div>
                <h2 class="font-black text-slate-950">后期剪辑</h2>
                <p class="mt-1 text-xs text-slate-400">先输出生产包和时间线，后续再接真实合成与剪辑服务。</p>
              </div>
            </div>
            <div class="space-y-3">
              <article v-for="shot in shots" :key="`edit-${shot.id}`" class="grid gap-3 rounded-2xl border border-slate-100 bg-slate-50 p-4 md:grid-cols-[80px_1fr_120px] md:items-center">
                <div class="text-sm font-black text-slate-400">#{{ shot.index }}</div>
                <div>
                  <div class="font-black">{{ shot.title }}</div>
                  <div class="mt-1 text-xs leading-5 text-slate-500">{{ shot.scriptExcerpt }}</div>
                </div>
                <div class="text-sm font-black text-slate-600">{{ shot.duration }}s</div>
              </article>
            </div>
            <button class="mt-5 inline-flex items-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-black text-white" @click="copyPackage">
              <Copy :size="16" />
              澶嶅埗鍓緫鐢熶骇鍖?            </button>
          </section>
        </main>
      </div>
      <CopywritingLibraryImporter :open="copywritingImporterOpen" destructive @close="copywritingImporterOpen = false" @import="importCopywriting" />
    </div>
  </div>
</template>
