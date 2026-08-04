<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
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
  { label: 'GPT 5.5（默认）', value: 'gpt-5.5' },
  { label: 'DeepSeek V4 Fast（快速备选）', value: 'deepseek-v4-fast' },
] as const;

const imageModelOptions = [{ label: 'GPT Image 2', value: 'gpt-image-2' }] as const;

const videoModelOptions = [{ label: 'HappyHorse 1.0（实验中）', value: 'happyhorse-1.0-video-edit' }] as const;

const project = ref<StudioProject>({
  name: isLeadVideo.value ? '英语外教线索视频' : '英语外教线索短剧',
  description: isLeadVideo.value ? '用一条竖屏短视频承接明确需求，完成钩子、痛点、可信证据和行动引导。' : '用短剧情节承接家长焦虑、孩子开口难、选课纠结等场景，最终服务于鲸贝英语线索获取。',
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

const characters = ref<AssetItem[]>([
  {
    id: 'char-mom',
    kind: 'character',
    name: '妈妈',
    description: '30-40 岁，高认知家长，重视孩子英语能力，也害怕试错浪费时间。',
    visual: '居家或通勤状态，干净自然，不要夸张表演感。',
    aliases: '家长,宝妈',
    imageUrl: '',
    locked: true,
  },
  {
    id: 'char-child',
    kind: 'character',
    name: '孩子',
    description: '小学生，课内英语能跟上，但面对真人交流会紧张。',
    visual: '自然童真，书桌、平板、英语课件场景。',
    aliases: '小学生,学员',
    imageUrl: '',
    locked: true,
  },
]);

const scenes = ref<AssetItem[]>([
  {
    id: 'scene-home',
    kind: 'scene',
    name: '家里学习角',
    description: '晚上饭后，孩子在书桌前用平板或电脑上外教课。',
    visual: '温暖室内光，书桌、台灯、平板、英文课件，真实家庭感。',
    aliases: '书桌,家庭学习',
    imageUrl: '',
    locked: true,
  },
]);

const props = ref<AssetItem[]>([
  {
    id: 'prop-tablet',
    kind: 'prop',
    name: '上课平板',
    description: '展示在线一对一外教课的关键道具。',
    visual: '屏幕里有外教视频窗口和英文互动课件，但不要出现真实品牌。',
    aliases: '电脑,微信上课',
    imageUrl: '',
    locked: true,
  },
]);

const costumes = ref<AssetItem[]>([
  {
    id: 'costume-daily',
    kind: 'costume',
    name: '日常居家服',
    description: '适合家庭教育场景，降低广告感。',
    visual: '柔和、干净、真实，不要精致摆拍。',
    aliases: '日常穿搭',
    imageUrl: '',
    locked: true,
  },
]);

const shots = ref<ShotItem[]>([]);
const tasks = ref<RuntimeTask[]>([]);

const modelSettings = ref({
  textModel: 'gpt-5.5',
  imageModel: 'gpt-image-2',
  videoModel: 'happyhorse-1.0-video-edit',
  defaultPrompt:
    '保持角色、场景和服装一致；镜头动作自然，不要过度戏剧化；画面要有真实生活感和短视频前三秒钩子。',
});

const promptTemplates = ref([
  {
    name: '分镜帧提示词',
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
  { key: 'project', label: '项目总览', icon: LayoutDashboard },
  { key: 'chapter', label: isLeadVideo.value ? '单条视频脚本' : '章节脚本', icon: FolderOpen },
  { key: 'prep', label: '分镜准备', icon: ListChecks },
  { key: 'assets', label: '资产管理', icon: Boxes },
  { key: 'studio', label: '分镜工作室', icon: Clapperboard },
  { key: 'tasks', label: '任务中心', icon: PackageCheck },
  { key: 'models', label: '模型与提示词', icon: Settings2 },
  { key: 'editor', label: '后期剪辑', icon: Scissors },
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

function splitScript(text: string) {
  return text
    .split(/\r?\n|(?<=[。！？.!?])\s+/)
    .map((item) => item.trim())
    .filter(Boolean);
}

function assetNames(list: AssetItem[]) {
  return list.map((item) => item.name);
}

function extractCandidates(line: string) {
  const candidates = new Set<string>();
  [...characters.value, ...scenes.value, ...props.value, ...costumes.value].forEach((asset) => {
    const names = [asset.name, ...asset.aliases.split(/[,，、\s]+/)].filter(Boolean);
    if (names.some((name) => line.includes(name))) candidates.add(asset.name);
  });
  if (line.includes('妈妈') || line.includes('家长')) candidates.add('妈妈');
  if (line.includes('孩子') || line.includes('学生')) candidates.add('孩子');
  if (line.includes('微信') || line.includes('平板') || line.includes('电脑')) candidates.add('上课平板');
  if (line.includes('家') || line.includes('书桌')) candidates.add('家里学习角');
  return Array.from(candidates);
}

function buildFramePrompt(line: string, index: number) {
  return [
    `短剧第 ${index} 镜首帧图。`,
    `剧情：${line}`,
    `项目风格：${project.value.visualStyle}，${project.value.style}。`,
    `角色资产：${assetNames(characters.value).join('、') || '待补充'}。`,
    `场景资产：${assetNames(scenes.value).join('、') || '待补充'}。`,
    '画面要求：真实短视频质感，人物情绪明确，构图有前三秒吸引力，不要水印，不要乱码文字。',
  ].join('\n');
}

function buildVideoPrompt(line: string, index: number) {
  return [
    `短剧第 ${index} 镜视频提示词。`,
    `保持首帧角色和场景一致，动作自然，3-5 秒。`,
    `动作节拍：${line.includes('沉默') ? '轻微停顿、低头、眼神变化' : '自然对话、轻微转头、手部小动作'}。`,
    `镜头语言：${index === 1 ? '开场钩子，中近景，快速建立冲突' : '中近景或近景，服务剧情推进'}。`,
  ].join('\n');
}

function runBreakdown() {
  const lines = splitScript(rawScript.value);
  if (lines.length === 0) {
    showNotice(isLeadVideo.value ? '请先输入单条视频脚本' : '请先输入章节正文');
    return;
  }

  condensedScript.value = lines.slice(0, 6).join('\n');
  shots.value = lines.map((line, index) => {
    const id = uid('shot');
    const candidates = extractCandidates(line);
    return {
      id,
      index: index + 1,
      title: index === 0 ? '开场冲突' : `剧情推进 ${index + 1}`,
      scriptExcerpt: line,
      summary: line.length > 32 ? `${line.slice(0, 32)}...` : line,
      duration: index === 0 ? 3.5 : 4,
      actionBeats: line.includes('沉默') ? '停顿、低头、眼神犹豫' : '自然对话、轻微动作、情绪递进',
      dialogue: line.includes('：') ? line : '',
      linkedCharacters: candidates.filter((name) => assetNames(characters.value).includes(name)),
      linkedScenes: candidates.filter((name) => assetNames(scenes.value).includes(name)),
      linkedProps: candidates.filter((name) => assetNames(props.value).includes(name)),
      linkedCostumes: candidates.filter((name) => assetNames(costumes.value).includes(name)),
      candidateAssets: candidates,
      candidateDialogue: line.includes('：') ? [line] : [],
      ignoredCandidates: [],
      status: 'pending',
      keyframeUrl: '',
      referenceUrls: [],
      framePrompt: buildFramePrompt(line, index + 1),
      videoPrompt: buildVideoPrompt(line, index + 1),
      outputVideoUrl: '',
    };
  });
  selectedShotId.value = shots.value[0]?.id || '';
  activeStage.value = 'prep';
  saveDraft(false);
  showNotice(`已提取 ${shots.value.length} 个分镜`);
}

function importCopywriting(item: CopywritingLibraryItem) {
  rawScript.value = item.content.trim();
  chapterTitle.value = item.title || chapterTitle.value;
  importedCopywriting.value = item;
  condensedScript.value = '';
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
  shot.framePrompt = buildFramePrompt(shot.scriptExcerpt, shot.index);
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

function simulateVideoTask(shot: ShotItem) {
  createTask('video', `镜头 ${shot.index}`, '视频任务已完成，等待接入真实视频结果。');
  shot.outputVideoUrl = shot.outputVideoUrl || 'mock://video-task-result';
  showNotice('已创建视频任务');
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
    `项目说明：${project.value.description}`,
    `视觉风格：${project.value.visualStyle} / ${project.value.style}`,
    `比例：${project.value.defaultVideoRatio}`,
    '',
    isLeadVideo.value ? '## 单条视频脚本' : '## 章节脚本',
    `标题：${chapterTitle.value}`,
    rawScript.value,
    '',
    '## 资产',
    ...[...characters.value, ...scenes.value, ...props.value, ...costumes.value].map(
      (item) => `- [${item.kind}] ${item.name}：${item.description || item.visual}`,
    ),
    '',
    '## 分镜',
    ...shots.value.map(
      (shot) =>
        `${shot.index}. ${shot.title} / ${shot.status}\n台词：${shot.scriptExcerpt}\n动作：${shot.actionBeats}\n首帧提示词：${shot.framePrompt}\n视频提示词：${shot.videoPrompt}`,
    ),
  ].join('\n');
}

async function copyPackage() {
  await navigator.clipboard.writeText(productionPackage());
  showNotice('生产包已复制');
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
  if (settings.videoModel === 'wan2.5 / happyhorse 备选') settings.videoModel = 'happyhorse-1.0-video-edit';

  return {
    ...settings,
    textModel: textValues.includes(settings.textModel) ? settings.textModel : 'gpt-5.5',
    imageModel: imageValues.includes(settings.imageModel) ? settings.imageModel : 'gpt-image-2',
    videoModel: videoValues.includes(settings.videoModel) ? settings.videoModel : 'happyhorse-1.0-video-edit',
  };
}

function loadDraft() {
  const raw = localStorage.getItem(storageKey);
  if (!raw) {
    runBreakdown();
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
    runBreakdown();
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
            {{ isLeadVideo ? '按完整生产流程组织一条短视频：文案输入、脚本理解、分镜准备、资产一致性、分镜工作室、任务中心和剪辑输出；每个项目只对应一条视频，不拆成多集。' : '按完整短剧生产流程组织：项目与章节、脚本理解、分镜准备、资产一致性、分镜工作室、任务中心、模型提示词和剪辑输出。' }}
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
              class="flex w-full items-center justify-between border-b border-slate-100 px-4 py-3 text-left text-sm font-black last:border-b-0"
              :class="activeStage === item.key ? 'bg-cyan-50 text-cyan-700' : 'text-slate-600 hover:bg-slate-50'"
              @click="activeStage = item.key"
            >
              <span class="inline-flex items-center gap-2">
                <component :is="item.icon" :size="17" />
                {{ item.label }}
              </span>
              <ChevronRight v-if="activeStage === item.key" :size="16" />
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
                <p class="mt-1 text-xs text-slate-400">先确定项目定位、视觉风格和统一种子，后续分镜与资产围绕这里收束。</p>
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
                  <p class="mt-1 text-xs text-slate-400">{{ isLeadVideo ? '一条项目对应一条短视频，输入完整脚本后提取分镜、角色、场景、道具和对白候选。' : '输入章节原文，提取分镜、角色、场景、道具和对白候选。' }}</p>
                </div>
              </div>
              <div class="flex flex-wrap gap-2">
                <button class="inline-flex items-center gap-2 rounded-xl border border-cyan-200 bg-white px-4 py-3 text-sm font-black text-cyan-700" @click="copywritingImporterOpen = true"><LibraryBig :size="16" />从文案库导入</button>
                <button class="inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-4 py-3 text-sm font-black text-white" @click="runBreakdown"><Wand2 :size="16" />提取分镜与资产</button>
              </div>
            </div>
            <label>
              <span class="text-xs font-black text-slate-400">{{ isLeadVideo ? '视频标题' : '章节标题' }}</span>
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
                    <span class="text-xs font-black text-slate-400">镜头 {{ shot.index }}</span>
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
                    <span class="text-xs font-black text-slate-400">镜头标题</span>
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
                    <span class="text-xs font-black text-slate-400">别名</span>
                    <input v-model="asset.aliases" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">图片 URL</span>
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
                  <h2 class="font-black text-slate-950">分镜工作室</h2>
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
                    <input :value="selectedShot.referenceUrls.join(', ')" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-300" @input="selectedShot.referenceUrls = ($event.target as HTMLInputElement).value.split(/[,，]/).map((item) => item.trim()).filter(Boolean)" />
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
                <p class="mt-1 text-xs text-slate-400">统一维护短剧生产使用的文本、图片、视频模型和提示词模板。</p>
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
                <p class="mt-1 text-xs text-slate-400">先输出生产包和时间线，后续再接真实合成/剪辑服务。</p>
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
              复制剪辑生产包
            </button>
          </section>
        </main>
      </div>
      <CopywritingLibraryImporter :open="copywritingImporterOpen" destructive @close="copywritingImporterOpen = false" @import="importCopywriting" />
    </div>
  </div>
</template>
