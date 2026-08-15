<script setup lang="ts">
import axios from 'axios';
import {
  AudioLines,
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
  Move3d,
  PackageCheck,
  PlayCircle,
  Plus,
  RefreshCw,
  ScanFace,
  Scissors,
  Settings2,
  Trash2,
  Volume2,
  Wand2,
} from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';
import CopywritingLibraryImporter from '../../components/CopywritingLibraryImporter.vue';
import type { CopywritingLibraryItem } from '../../components/CopywritingLibraryImporter.vue';
import { compileFishAudioTags } from '../../lib/fish-audio-tags.mjs';
import {
  GEMINI_OMNI_FLASH_MODEL,
  H3_COMFY_MODEL,
  WAN_FLASH_MODEL,
  buildShotVideoModelConfig,
} from '../../lib/video-model-routing.mjs';

type StageKey = 'project' | 'chapter' | 'prep' | 'assets' | 'studio' | 'performance' | 'voice' | 'lipsync' | 'tasks' | 'models' | 'editor';
type AssetKind = 'character' | 'scene' | 'prop' | 'costume';
type ShotStatus = 'pending' | 'ready';
type TaskStatus = 'queued' | 'running' | 'success' | 'failed' | 'cancelled';
type ShotType = 'dialogue' | 'narration' | 'performance' | 'transition';
type LipSyncStatus = 'pending' | 'ready' | 'not_required';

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
  identitySheetUrl?: string;
  identitySheetApproved?: boolean;
  identitySheetLoading?: boolean;
  identitySheetError?: string;
  identitySheetTaskId?: string;
  identitySheetTaskStatus?: string;
  identitySheetRefreshing?: boolean;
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
  shotType: ShotType;
  speaker: string;
  emotion: string;
  cameraMovement: string;
  transitionDesign: string;
  voiceId: string;
  voiceText: string;
  voiceUrl: string;
  voiceLoading?: boolean;
  lipSyncRequired: boolean;
  lipSyncStatus: LipSyncStatus;
  lipSyncVideoUrl: string;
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

type VoiceOption = { id: string; title: string };
type GalleryVoiceOption = { id: number; name: string; voice_id: string; favorite: boolean };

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
const voices = ref<VoiceOption[]>([]);
const favoriteVoices = ref<GalleryVoiceOption[]>([]);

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
    name: '画面参考提示词',
    content: '根据镜头摘要、角色资产、场景资产生成可选首帧或参考图提示词；关键镜头突出人物情绪和画面钩子，普通镜头可直接使用资产参考。',
  },
  {
    name: '视频提示词',
    content: '根据角色四视图、场景参考、可选首帧和动作节拍生成自然表演，镜头控制在 3-6 秒，避免夸张变形。',
  },
  {
    name: '一致性检查',
    content: '检查角色年龄、服装、场景、道具、情绪是否跨镜头一致，并输出需要修正的镜头。',
  },
]);

const stageItems = computed(() => (isLeadVideo.value
  ? [
      { number: '01', key: 'project', label: '转化目标', icon: LayoutDashboard },
      { number: '02', key: 'chapter', label: '线索脚本', icon: FolderOpen },
      { number: '03', key: 'prep', label: '导演分镜', icon: ListChecks },
      { number: '04', key: 'assets', label: '角色与场景资产', icon: Boxes },
      { number: '05', key: 'studio', label: '画面参考', icon: ImageIcon },
      { number: '06', key: 'performance', label: '表演与运镜', icon: Move3d },
      { number: '07', key: 'voice', label: '多角色配音', icon: AudioLines },
      { number: '08', key: 'lipsync', label: '口型同步', icon: ScanFace },
      { number: '09', key: 'editor', label: '组装输出', icon: Scissors },
    ]
  : [
      { number: '01', key: 'project', label: '项目总览', icon: LayoutDashboard },
      { number: '02', key: 'chapter', label: '章节脚本', icon: FolderOpen },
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

function clientRequestId() {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  return '10000000-1000-4000-8000-'.concat(Math.random().toString(16).slice(2, 14).padEnd(12, '0'));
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

function buildVideoPrompt(line: string, index: number, shot?: Partial<ShotItem>) {
  const isQuietMoment = line.includes('沉默') || line.includes('停顿') || line.includes('犹豫');
  const dialogueMode = shot?.shotType === 'dialogue' || Boolean(shot?.dialogue);
  return [
    `第 ${index} 镜视频提示词。`,
    isLeadVideo.value
      ? '保持角色四视图、场景参考和可选首帧一致；如果没有首帧，以参考资产中的角色身份、服装和场景设定为准，动作自然，时长按镜头设置控制。'
      : '保持首帧角色和场景一致，动作自然，时长按镜头设置控制。',
    `动作节拍：${shot?.actionBeats || (isQuietMoment ? '轻微停顿、低头、眼神变化' : '自然表演、轻微转头、手部小动作')}。`,
    `镜头语言：${shot?.cameraMovement || (index === 1 ? '开场钩子，中近景缓慢推进，快速建立冲突' : '中近景或近景，稳定跟随主体，服务剧情推进')}。`,
    `转场设计：${shot?.transitionDesign || '动作匹配或视线匹配，保持方向连续，不使用花哨模板转场'}。`,
    dialogueMode
      ? '本镜头是人物对白镜头：H3 只生成无声表演底片，人物保持正脸或四分之三侧脸，嘴部只做轻微自然待机，不尝试随机说话口型，保留清楚稳定的面部供后续音频驱动口型同步。'
      : '本镜头不需要精确口型，重点表现姿态、眼神、情绪和镜头运动。',
  ].join('\n');
}

function inferShotType(shot: any): ShotType {
  if (String(shot?.dialogue || '').trim()) return 'dialogue';
  const text = `${shot?.script_excerpt || ''} ${shot?.summary || ''}`;
  if (/旁白|画外音|解说|narration/i.test(text)) return 'narration';
  if (/转场|切到|镜头切换|transition/i.test(text)) return 'transition';
  return 'performance';
}

function normalizeShotFields(shot: any): ShotItem {
  const shotType = (['dialogue', 'narration', 'performance', 'transition'] as ShotType[]).includes(shot?.shotType)
    ? shot.shotType
    : inferShotType(shot);
  const lipSyncRequired = typeof shot?.lipSyncRequired === 'boolean' ? shot.lipSyncRequired : shotType === 'dialogue';
  return {
    ...shot,
    shotType,
    speaker: String(shot?.speaker || shot?.linkedCharacters?.[0] || ''),
    emotion: String(shot?.emotion || '自然'),
    cameraMovement: String(shot?.cameraMovement || (Number(shot?.index || 1) === 1
      ? '中近景缓慢推进，第一秒建立钩子'
      : '稳定中近景，按角色动作轻微跟随')),
    transitionDesign: String(shot?.transitionDesign || '动作匹配或视线匹配，保持空间方向连续'),
    voiceId: String(shot?.voiceId || ''),
    voiceText: String(shot?.voiceText || shot?.dialogue || (shotType === 'narration' ? shot?.scriptExcerpt : '')),
    voiceUrl: String(shot?.voiceUrl || ''),
    voiceLoading: false,
    lipSyncRequired,
    lipSyncStatus: shot?.lipSyncStatus || (lipSyncRequired ? 'pending' : 'not_required'),
    lipSyncVideoUrl: String(shot?.lipSyncVideoUrl || ''),
  } as ShotItem;
}

function normalizeAssetFields(item: any, kind: AssetKind): AssetItem {
  return {
    id: String(item?.id || uid(kind)),
    kind,
    name: String(item?.name || '').trim(),
    description: String(item?.description || '').trim(),
    visual: String(item?.visual || '').trim(),
    aliases: Array.isArray(item?.aliases) ? item.aliases.join(',') : String(item?.aliases || ''),
    imageUrl: String(item?.imageUrl || item?.image_url || '').trim(),
    locked: Boolean(item?.locked),
    identitySheetUrl: String(item?.identitySheetUrl || ''),
    identitySheetApproved: Boolean(item?.identitySheetApproved),
    identitySheetLoading: false,
    identitySheetError: '',
    identitySheetTaskId: String(item?.identitySheetTaskId || ''),
    identitySheetTaskStatus: String(item?.identitySheetTaskStatus || ''),
    identitySheetRefreshing: false,
  };
}

function mapAssets(items: any, kind: AssetKind): AssetItem[] {
  if (!Array.isArray(items)) return [];
  return items
    .filter((item) => item && String(item.name || '').trim())
    .map((item) => normalizeAssetFields(item, kind));
}

async function runBreakdown() {
  if (!rawScript.value.trim()) {
    showNotice(isLeadVideo.value ? '请先输入单条视频脚本' : '请先输入章节正文');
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
      const item = normalizeShotFields({
        id: uid('shot'), index: index + 1, title: String(shot.title || `镜头 ${index + 1}`),
        scriptExcerpt: String(shot.script_excerpt || ''), summary: String(shot.summary || ''),
        duration: Number(shot.duration || 4), actionBeats: String(shot.action_beats || ''),
        dialogue: String(shot.dialogue || ''), linkedCharacters, linkedScenes, linkedProps, linkedCostumes,
        candidateAssets: [...linkedCharacters, ...linkedScenes, ...linkedProps, ...linkedCostumes],
        candidateDialogue: shot.dialogue ? [String(shot.dialogue)] : [], ignoredCandidates: [], status: 'pending',
        keyframeUrl: '', referenceUrls: [], framePrompt: String(shot.frame_prompt || ''),
        videoPrompt: String(shot.video_prompt || ''), outputVideoUrl: '',
        shotType: shot.shot_type,
        speaker: shot.speaker,
        emotion: shot.emotion,
        cameraMovement: shot.camera_movement,
        transitionDesign: shot.transition_design,
        voiceText: shot.voice_text,
        lipSyncRequired: shot.lip_sync_required,
      });
      if (!item.framePrompt) item.framePrompt = buildFramePrompt(item.scriptExcerpt, item.index, item);
      if (!item.videoPrompt) item.videoPrompt = buildVideoPrompt(item.scriptExcerpt, item.index, item);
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
  const item: AssetItem = normalizeAssetFields({
    name: `${defaults[kind]} ${currentAssets.value.length + 1}`,
    description: '',
    visual: '',
    aliases: '',
    imageUrl: '',
    locked: false,
  }, kind);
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
  shot.videoPrompt = buildVideoPrompt(shot.scriptExcerpt, shot.index, shot);
  showNotice('视频提示词已刷新');
}

function markCharacterIdentityEdited(asset: AssetItem) {
  if (asset.kind !== 'character') return;
  asset.identitySheetApproved = false;
}

function characterIdentityPrompt(asset: AssetItem) {
  return [
    '生成一张短视频角色四视图身份设定表，横向四栏排布，四栏必须是完全同一个角色。',
    '从左到右依次为：正脸头肩特写、全身正面、全身侧面、全身背面。',
    '四个视图必须严格保持相同的年龄、体型胖瘦、脸型、五官间距、肤色或发色、发型、服装款式、服装颜色、鞋子和配饰。',
    '角色保持自然站姿和中性友好表情，不做剧情动作；背景使用干净的浅灰白纯色，不放场景、道具、文字、标注、边框、logo 或水印。',
    `角色名称：${asset.name}`,
    asset.description ? `角色说明：${asset.description}` : '',
    asset.visual ? `固定外观：${asset.visual}` : '',
    asset.aliases ? `别名：${asset.aliases}` : '',
    `统一视觉风格：${project.value.visualStyle}，${project.value.style}`,
    '这张图是后续所有分镜的角色身份锁定依据，优先保证角色可辨识度和跨视图一致性，不要生成四个不同角色。',
  ].filter(Boolean).join('\n');
}

async function generateCharacterIdentitySheet(asset: AssetItem) {
  if (asset.identitySheetLoading) return;
  if (asset.identitySheetTaskStatus === 'uncertain' && !asset.identitySheetUrl) {
    const confirmed = window.confirm('上一条四视图请求的返回连接已中断，重新生成可能再次产生费用。请先点击“刷新结果”；确认仍要重新生成吗？');
    if (!confirmed) return;
  }
  asset.identitySheetLoading = true;
  asset.identitySheetError = '';
  asset.identitySheetApproved = false;
  const requestId = clientRequestId();
  asset.identitySheetTaskId = requestId;
  asset.identitySheetTaskStatus = 'processing';
  saveDraft(false);

  try {
    const response = await fetch('/user/image-studio/generate', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        prompt: characterIdentityPrompt(asset),
        model: modelSettings.value.imageModel,
        size: '1536x1024',
        quality: 'medium',
        response_format: 'url',
        client_request_id: requestId,
        aspect_ratio: '16:9',
      }),
    });
    const data = await response.json().catch(() => ({}));
    asset.identitySheetTaskId = data.data?.client_request_id || requestId;
    asset.identitySheetTaskStatus = data.data?.result_status || (response.ok ? 'completed' : 'uncertain');
    if (!response.ok || data.code !== 200) throw new Error(data.msg || '角色四视图生成失败');
    const image = data.data?.images?.[0];
    if (!image?.url) throw new Error('角色四视图结果为空');
    asset.identitySheetUrl = image.url;
    asset.imageUrl = asset.imageUrl || image.url;
    asset.identitySheetTaskStatus = 'completed';
    showNotice(`${asset.name} 四视图已生成，请确认`);
  } catch (error: any) {
    asset.identitySheetError = error?.message || '角色四视图生成失败，请稍后重试';
    if (!asset.identitySheetTaskStatus || asset.identitySheetTaskStatus === 'processing') asset.identitySheetTaskStatus = 'uncertain';
  } finally {
    asset.identitySheetLoading = false;
    saveDraft(false);
  }
}

async function refreshCharacterIdentitySheet(asset: AssetItem) {
  if (!asset.identitySheetTaskId || asset.identitySheetRefreshing) return;
  asset.identitySheetRefreshing = true;
  try {
    const response = await fetch(`/user/image-studio/results/${encodeURIComponent(asset.identitySheetTaskId)}`, {
      headers: { Accept: 'application/json' },
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) throw new Error(data.msg || '四视图任务查询失败');
    asset.identitySheetTaskStatus = data.data?.status || asset.identitySheetTaskStatus;
    const image = data.data?.images?.[0];
    if (image?.url) {
      asset.identitySheetUrl = image.url;
      asset.imageUrl = asset.imageUrl || image.url;
      asset.identitySheetError = '';
      asset.identitySheetTaskStatus = 'completed';
      showNotice(`${asset.name} 四视图结果已恢复`);
    } else {
      asset.identitySheetError = data.msg || '网站暂未保存到可用图片，请不要立即重复生成';
    }
  } catch (error: any) {
    asset.identitySheetError = error?.message || '四视图任务查询失败';
  } finally {
    asset.identitySheetRefreshing = false;
    saveDraft(false);
  }
}

async function generateMissingCharacterIdentitySheets() {
  const pending = characters.value.filter((item) => !item.identitySheetUrl && !item.identitySheetLoading);
  for (const item of pending) await generateCharacterIdentitySheet(item);
}

function approveCharacterIdentitySheet(asset: AssetItem) {
  if (!asset.identitySheetUrl) return;
  asset.identitySheetApproved = true;
  asset.imageUrl = asset.imageUrl || asset.identitySheetUrl;
  saveDraft(false);
  showNotice(`${asset.name} 四视图已确认`);
}

function approvedCharacterReferencesForShot(shot: ShotItem) {
  const names = new Set(shot.linkedCharacters.map((item) => item.trim()).filter(Boolean));
  return characters.value
    .filter((asset) => names.has(asset.name))
    .flatMap((asset) => [
      asset.identitySheetApproved && asset.identitySheetUrl ? asset.identitySheetUrl : '',
      asset.imageUrl,
    ])
    .map((url) => String(url || '').trim())
    .filter(Boolean);
}

function imageAssetReferencesForShot(shot: ShotItem) {
  const linkedNames = new Set([
    ...shot.linkedScenes,
    ...shot.linkedProps,
    ...shot.linkedCostumes,
  ].map((item) => item.trim()).filter(Boolean));
  return [...scenes.value, ...props.value, ...costumes.value]
    .filter((asset) => linkedNames.has(asset.name))
    .map((asset) => String(asset.imageUrl || '').trim())
    .filter(Boolean);
}

function videoReferenceImagesForShot(shot: ShotItem) {
  return [...new Set([
    ...shot.referenceUrls,
    ...approvedCharacterReferencesForShot(shot),
    ...imageAssetReferencesForShot(shot),
  ])];
}

function firstFrameImageForShot(shot: ShotItem) {
  const keyframe = String(shot.keyframeUrl || '').trim();
  if (keyframe && !keyframe.startsWith('mock://')) return keyframe;
  return videoReferenceImagesForShot(shot)[0] || '';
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
  const imageUrl = isLeadVideo.value ? firstFrameImageForShot(shot) : String(shot.keyframeUrl || '').trim();
  if (!imageUrl || imageUrl.startsWith('mock://')) {
    showNotice(isLeadVideo.value
      ? '请先在 04 确认角色四视图，或在 05 上传关键帧/参考图，再生成视频'
      : '请先填入有效的关键帧图片 URL，再创建视频任务');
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
      reference_images: videoReferenceImagesForShot(shot),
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
    `项目说明：${project.value.description}`,
    `视觉风格：${project.value.visualStyle} / ${project.value.style}`,
    `画面比例：${project.value.defaultVideoRatio}`,
    '',
    isLeadVideo.value ? '## 单条视频脚本' : '## 章节脚本',
    `标题：${chapterTitle.value}`,
    rawScript.value,
    '',
    '## 资产',
    ...[...characters.value, ...scenes.value, ...props.value, ...costumes.value].map(
      (item) => `- [${item.kind}] ${item.name}：${item.description || item.visual}${item.identitySheetApproved && item.identitySheetUrl ? `\n  四视图：${item.identitySheetUrl}` : ''}`,
    ),
    '',
    '## 分镜',
    ...shots.value.map(
      (shot) =>
        `${shot.index}. ${shot.title} / ${shot.status}\n台词/脚本：${shot.scriptExcerpt}\n动作：${shot.actionBeats}\n运镜：${shot.cameraMovement}\n转场：${shot.transitionDesign}\n首帧提示词：${shot.framePrompt}\n视频提示词：${shot.videoPrompt}`,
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
  if (settings.videoModel === 'wan2.5 / happyhorse 备选' || settings.videoModel === 'happyhorse-1.0-video-edit') settings.videoModel = H3_COMFY_MODEL;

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

async function loadVoiceOptions() {
  if (!isLeadVideo.value) return;
  try {
    const [mineResponse, galleryResponse] = await Promise.all([
      axios.get('/user/voice-clone/voices'),
      axios.get('/user/voice-gallery'),
    ]);
    voices.value = mineResponse.data?.data?.voices || [];
    favoriteVoices.value = (galleryResponse.data?.data?.voices || []).filter(
      (item: GalleryVoiceOption) => item.favorite,
    );
  } catch {
    voices.value = [];
    favoriteVoices.value = [];
  }
}

function emotionTag(emotion: string) {
  const value = String(emotion || '').toLowerCase();
  if (/生气|愤怒|angry/.test(value)) return '[生气]';
  if (/难过|悲伤|失落|sad/.test(value)) return '[悲伤]';
  if (/兴奋|激动|惊喜|开心|excited/.test(value)) return '[兴奋]';
  if (/轻柔|温柔|安慰|soft/.test(value)) return '[轻柔]';
  if (/耳语|小声|whisper/.test(value)) return '[耳语]';
  return '';
}

async function generateShotVoice(shot: ShotItem) {
  if (!shot.voiceId) {
    showNotice(`请先为镜头 ${shot.index} 选择角色音色`);
    return;
  }
  if (!shot.voiceText.trim()) {
    showNotice(`镜头 ${shot.index} 没有需要合成的台词`);
    return;
  }
  shot.voiceLoading = true;
  try {
    const tag = /^\s*\[/.test(shot.voiceText) ? '' : emotionTag(shot.emotion);
    const response = await axios.post('/user/voice-clone/tts', {
      voice_id: shot.voiceId,
      text: compileFishAudioTags(`${tag} ${shot.voiceText}`.trim()),
      format: 'mp3',
      speed: 1,
      latency: 'normal',
    });
    shot.voiceUrl = String(response.data?.data?.url || '');
    if (!shot.voiceUrl) throw new Error('语音生成成功但未返回音频');
    showNotice(`镜头 ${shot.index} 的${shot.speaker || '角色'}配音已生成`);
    saveDraft(false);
  } catch (error: any) {
    showNotice(error?.response?.data?.msg || error?.message || '角色配音生成失败');
  } finally {
    shot.voiceLoading = false;
  }
}

function updateLipSyncStatus(shot: ShotItem) {
  shot.lipSyncStatus = shot.lipSyncRequired
    ? (shot.lipSyncVideoUrl.trim() ? 'ready' : 'pending')
    : 'not_required';
}

function finalShotVideo(shot: ShotItem) {
  return shot.lipSyncRequired && shot.lipSyncVideoUrl.trim()
    ? shot.lipSyncVideoUrl.trim()
    : shot.outputVideoUrl.trim();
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
    characters.value = Array.isArray(data.characters) ? data.characters.map((item: any) => normalizeAssetFields(item, 'character')) : characters.value;
    scenes.value = Array.isArray(data.scenes) ? data.scenes.map((item: any) => normalizeAssetFields(item, 'scene')) : scenes.value;
    props.value = Array.isArray(data.props) ? data.props.map((item: any) => normalizeAssetFields(item, 'prop')) : props.value;
    costumes.value = Array.isArray(data.costumes) ? data.costumes.map((item: any) => normalizeAssetFields(item, 'costume')) : costumes.value;
    shots.value = Array.isArray(data.shots) ? data.shots.map(normalizeShotFields) : shots.value;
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

onMounted(() => {
  loadDraft();
  loadVoiceOptions();
});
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
            {{ isLeadVideo ? '从转化目标出发，依次完成线索脚本、导演分镜、统一资产、首帧、表演运镜、多角色配音、口型同步和组装输出；每个项目只对应一条视频。' : '按完整短剧生产流程组织：项目与章节、脚本理解、分镜准备、资产一致性、分镜工作台、任务中心、模型提示词和剪辑输出。' }}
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
                <div v-if="isLeadVideo" class="grid gap-3 md:grid-cols-3">
                  <label>
                    <span class="text-xs font-black text-slate-400">镜头类型</span>
                    <select v-model="selectedShot.shotType" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-bold outline-none focus:border-cyan-300" @change="selectedShot.lipSyncRequired = selectedShot.shotType === 'dialogue'; updateLipSyncStatus(selectedShot)">
                      <option value="dialogue">人物对白</option>
                      <option value="narration">旁白画面</option>
                      <option value="performance">纯表演</option>
                      <option value="transition">转场镜头</option>
                    </select>
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">说话角色</span>
                    <input v-model="selectedShot.speaker" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-300" placeholder="例如：旅人 / 灯神" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">表演情绪</span>
                    <input v-model="selectedShot.emotion" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-300" placeholder="例如：错愕转为恼火" />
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
                <div v-if="isLeadVideo" class="grid gap-3 md:grid-cols-2">
                  <label>
                    <span class="text-xs font-black text-slate-400">镜头运动</span>
                    <textarea v-model="selectedShot.cameraMovement" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-cyan-300"></textarea>
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">转场设计</span>
                    <textarea v-model="selectedShot.transitionDesign" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-cyan-300"></textarea>
                  </label>
                </div>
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
              <div class="flex flex-wrap gap-2">
                <button
                  v-if="assetTab === 'character'"
                  class="inline-flex items-center gap-2 rounded-xl border border-cyan-200 bg-cyan-50 px-4 py-3 text-sm font-black text-cyan-700"
                  @click="generateMissingCharacterIdentitySheets"
                >
                  <ScanFace :size="16" />
                  生成缺失四视图
                </button>
                <button class="inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-4 py-3 text-sm font-black text-white" @click="addAsset(assetTab)">
                  <Plus :size="16" />
                  新增{{ assetTabs.find((item) => item.key === assetTab)?.label }}
                </button>
              </div>
            </div>
            <div class="mb-4 flex flex-wrap gap-2">
              <button v-for="tab in assetTabs" :key="tab.key" class="rounded-xl px-4 py-2 text-sm font-black" :class="assetTab === tab.key ? 'bg-cyan-600 text-white' : 'bg-slate-100 text-slate-500'" @click="assetTab = tab.key">
                {{ tab.label }}
              </button>
            </div>
            <div class="grid gap-4 lg:grid-cols-2">
              <article v-for="asset in currentAssets" :key="asset.id" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <div class="mb-3 flex items-center justify-between gap-3">
                  <input v-model="asset.name" class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-black outline-none focus:border-cyan-300" @input="markCharacterIdentityEdited(asset)" />
                  <button class="rounded-xl bg-white p-2 text-red-500 disabled:text-slate-300" :disabled="asset.locked" @click="deleteAsset(asset.kind, asset.id)">
                    <Trash2 :size="16" />
                  </button>
                </div>
                <div class="grid gap-3 md:grid-cols-2">
                  <label>
                    <span class="text-xs font-black text-slate-400">别名</span>
                    <input v-model="asset.aliases" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" @input="markCharacterIdentityEdited(asset)" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">图片 URL</span>
                    <input v-model="asset.imageUrl" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                  </label>
                </div>
                <label class="mt-3 block">
                  <span class="text-xs font-black text-slate-400">描述</span>
                  <textarea v-model="asset.description" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm leading-6 outline-none focus:border-cyan-300" @input="markCharacterIdentityEdited(asset)"></textarea>
                </label>
                <label class="mt-3 block">
                  <span class="text-xs font-black text-slate-400">视觉设定</span>
                  <textarea v-model="asset.visual" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm leading-6 outline-none focus:border-cyan-300" @input="markCharacterIdentityEdited(asset)"></textarea>
                </label>
                <div v-if="asset.kind === 'character'" class="mt-4 overflow-hidden rounded-xl border border-slate-200 bg-white">
                  <div class="flex aspect-video items-center justify-center bg-slate-100">
                    <Loader2 v-if="asset.identitySheetLoading" :size="24" class="animate-spin text-cyan-600" />
                    <img v-else-if="asset.identitySheetUrl" :src="asset.identitySheetUrl" :alt="`${asset.name} 四视图`" class="h-full w-full object-contain" />
                    <div v-else class="px-4 text-center text-xs leading-5 text-slate-400">
                      AI 将生成正脸特写、正面、侧面和背面四视图，作为后续首帧和 H3 视频的角色参考。
                    </div>
                  </div>
                  <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 p-3">
                    <span class="text-xs font-black" :class="asset.identitySheetApproved ? 'text-emerald-600' : 'text-amber-600'">
                      {{ asset.identitySheetApproved ? '四视图已确认' : (asset.identitySheetUrl ? '四视图待确认' : (asset.identitySheetTaskStatus === 'uncertain' ? '返回中断，待刷新' : '四视图待生成')) }}
                    </span>
                    <div class="flex flex-wrap gap-2">
                      <button
                        v-if="asset.identitySheetTaskId && !asset.identitySheetUrl"
                        class="inline-flex items-center gap-1 rounded-lg border border-cyan-200 bg-cyan-50 px-3 py-2 text-xs font-black text-cyan-700 disabled:opacity-50"
                        :disabled="asset.identitySheetRefreshing"
                        @click="refreshCharacterIdentitySheet(asset)"
                      >
                        <Loader2 v-if="asset.identitySheetRefreshing" :size="14" class="animate-spin" />
                        <RefreshCw v-else :size="14" />
                        刷新结果
                      </button>
                      <button class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-700 disabled:opacity-50" :disabled="asset.identitySheetLoading" @click="generateCharacterIdentitySheet(asset)">
                        <RefreshCw :size="14" />
                        {{ asset.identitySheetUrl ? '重新生成' : '生成' }}
                      </button>
                      <button v-if="asset.identitySheetUrl" class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-black text-white disabled:bg-slate-300" :disabled="asset.identitySheetApproved" @click="approveCharacterIdentitySheet(asset)">
                        <CheckCircle2 :size="14" />
                        {{ asset.identitySheetApproved ? '已确认' : '确认' }}
                      </button>
                    </div>
                  </div>
                </div>
                <p v-if="asset.identitySheetError" class="mt-2 text-xs leading-5 text-red-600">{{ asset.identitySheetError }}</p>
              </article>
            </div>
          </section>

          <section v-if="activeStage === 'studio'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center justify-between gap-3">
              <div class="flex items-center gap-3">
                <Clapperboard class="text-cyan-600" :size="22" />
                <div>
                  <h2 class="font-black text-slate-950">{{ isLeadVideo ? '画面参考' : '分镜工作台' }}</h2>
                  <p class="mt-1 text-xs text-slate-400">{{ isLeadVideo ? '默认用已确认角色四视图和场景参考直出视频；关键镜头再生成或上传首帧精修。' : '生成区负责关键帧、参考图、视频提示词和任务创建。' }}</p>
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
                    <span class="text-xs font-black text-slate-400">{{ isLeadVideo ? '可选首帧 URL' : '关键帧 URL' }}</span>
                    <input v-model="selectedShot.keyframeUrl" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                  </label>
                  <label class="block">
                    <span class="text-xs font-black text-slate-400">补充参考图 URL，逗号分隔</span>
                    <input :value="selectedShot.referenceUrls.join(', ')" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-300" @input="selectedShot.referenceUrls = ($event.target as HTMLInputElement).value.split(/[,，\\s]+/).map((item) => item.trim()).filter(Boolean)" />
                  </label>
                </div>
                <div v-if="isLeadVideo" class="grid gap-3 rounded-2xl border border-cyan-100 bg-cyan-50 p-4 text-xs leading-5 text-cyan-800 md:grid-cols-3">
                  <div>
                    <div class="font-black">当前启动图</div>
                    <p class="mt-1 break-all">{{ firstFrameImageForShot(selectedShot) || '暂无。请先确认角色四视图，或填写首帧/参考图。' }}</p>
                  </div>
                  <div>
                    <div class="font-black">自动参考图</div>
                    <p class="mt-1">{{ videoReferenceImagesForShot(selectedShot).length }} 张，将随视频提示词一起提交。</p>
                  </div>
                  <div>
                    <div class="font-black">推荐用法</div>
                    <p class="mt-1">普通镜头走资产直出；开头钩子、变身、强构图镜头再补首帧。</p>
                  </div>
                </div>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">{{ isLeadVideo ? '可选首帧/参考图提示词' : '首帧提示词' }}</span>
                  <textarea v-model="selectedShot.framePrompt" rows="5" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm leading-6 outline-none focus:border-cyan-300 focus:bg-white"></textarea>
                </label>
                <label v-if="!isLeadVideo" class="block">
                  <span class="text-xs font-black text-slate-400">视频提示词</span>
                  <textarea v-model="selectedShot.videoPrompt" rows="5" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm leading-6 outline-none focus:border-cyan-300 focus:bg-white"></textarea>
                </label>
                <div class="flex flex-wrap gap-2">
                  <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700" @click="refreshFramePrompt(selectedShot)">
                    <RefreshCw :size="16" />
                    刷新首帧提示词
                  </button>
                  <button v-if="!isLeadVideo" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700" @click="refreshVideoPrompt(selectedShot)">
                    <RefreshCw :size="16" />
                    刷新视频提示词
                  </button>
                  <button class="inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-4 py-3 text-sm font-black text-white" :disabled="selectedShot.status !== 'ready'" @click="simulateImageTask(selectedShot)">
                    <ImageIcon :size="16" />
                    {{ isLeadVideo ? '生成关键首帧' : '创建首帧图任务' }}
                  </button>
                  <button v-if="!isLeadVideo" class="inline-flex items-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-black text-white" :disabled="selectedShot.status !== 'ready'" @click="simulateVideoTask(selectedShot)">
                    <PlayCircle :size="16" />
                    创建视频任务
                  </button>
                </div>
              </div>
            </div>
          </section>

          <section v-if="activeStage === 'performance' && isLeadVideo" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
              <div class="flex items-center gap-3">
                <Move3d class="text-cyan-600" :size="22" />
                <div>
                  <h2 class="font-black text-slate-950">表演与运镜</h2>
                  <p class="mt-1 text-xs text-slate-400">H3 生成无声表演底片；运镜、动作节拍和转场在这里逐镜头确认。</p>
                </div>
              </div>
              <label class="min-w-[260px]">
                <span class="text-xs font-black text-slate-400">视频模型</span>
                <select v-model="modelSettings.videoModel" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-bold outline-none focus:border-cyan-300">
                  <option v-for="item in videoModelOptions" :key="item.value" :value="item.value">{{ item.label }}</option>
                </select>
              </label>
            </div>

            <div v-if="selectedShot" class="grid gap-5 xl:grid-cols-[300px_1fr]">
              <div class="space-y-2">
                <button v-for="shot in shots" :key="`performance-${shot.id}`" class="w-full rounded-2xl border p-4 text-left" :class="selectedShotId === shot.id ? 'border-cyan-300 bg-cyan-50' : 'border-slate-100 bg-white'" @click="selectedShotId = shot.id">
                  <div class="flex items-center justify-between text-xs font-black text-slate-400">
                    <span>镜头 {{ shot.index }}</span>
                    <span>{{ shot.shotType === 'dialogue' ? '对白' : shot.shotType === 'narration' ? '旁白' : shot.shotType === 'transition' ? '转场' : '表演' }}</span>
                  </div>
                  <div class="mt-1 text-sm font-black">{{ shot.title }}</div>
                </button>
              </div>
              <div class="space-y-4">
                <div class="grid gap-3 md:grid-cols-2">
                  <label>
                    <span class="text-xs font-black text-slate-400">镜头运动</span>
                    <textarea v-model="selectedShot.cameraMovement" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-cyan-300"></textarea>
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">转场设计</span>
                    <textarea v-model="selectedShot.transitionDesign" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-cyan-300"></textarea>
                  </label>
                </div>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">视频提示词</span>
                  <textarea v-model="selectedShot.videoPrompt" rows="7" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm leading-6 outline-none focus:border-cyan-300 focus:bg-white"></textarea>
                </label>
                <p class="rounded-xl bg-cyan-50 px-4 py-3 text-xs font-bold leading-6 text-cyan-700">
                  线索视频默认走资产直出：优先使用可选首帧，其次使用补充参考图、已确认角色四视图和场景资产图。只有开头钩子、变身、强构图等关键镜头需要先补首帧。
                </p>
                <div class="grid gap-3 md:grid-cols-[1fr_auto_auto] md:items-end">
                  <label>
                    <span class="text-xs font-black text-slate-400">生成视频 URL</span>
                    <input v-model="selectedShot.outputVideoUrl" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                  </label>
                  <button class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black" @click="refreshVideoPrompt(selectedShot)">
                    <RefreshCw :size="16" />刷新提示词
                  </button>
                  <button class="inline-flex items-center justify-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-black text-white" :disabled="selectedShot.status !== 'ready'" @click="simulateVideoTask(selectedShot)">
                    <PlayCircle :size="16" />生成本镜视频
                  </button>
                </div>
                <p v-if="selectedShot.lipSyncRequired" class="rounded-xl bg-amber-50 px-4 py-3 text-xs font-bold leading-6 text-amber-700">
                  这是人物对白镜头。当前 H3 只生成无声表演底片，提示词会抑制随机口型；完成角色配音后，请在第 08 步生成或上传口型同步版。
                </p>
              </div>
            </div>
          </section>

          <section v-if="activeStage === 'voice' && isLeadVideo" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center gap-3">
              <AudioLines class="text-cyan-600" :size="22" />
              <div>
                <h2 class="font-black text-slate-950">多角色配音</h2>
                <p class="mt-1 text-xs text-slate-400">每个说话角色绑定独立音色；中文情绪标签会在提交时转换为语音模型可识别的标签。</p>
              </div>
            </div>
            <div class="space-y-4">
              <article v-for="shot in shots.filter((item) => item.shotType === 'dialogue' || item.shotType === 'narration' || item.voiceText)" :key="`voice-${shot.id}`" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <div class="grid gap-3 lg:grid-cols-[90px_150px_180px_1fr_auto] lg:items-end">
                  <div>
                    <div class="text-xs font-black text-slate-400">镜头 {{ shot.index }}</div>
                    <div class="mt-1 text-sm font-black">{{ shot.speaker || (shot.shotType === 'narration' ? '旁白' : '未指定角色') }}</div>
                  </div>
                  <label>
                    <span class="text-xs font-black text-slate-400">说话角色</span>
                    <input v-model="shot.speaker" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">角色音色</span>
                    <select v-model="shot.voiceId" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300">
                      <option value="">请选择音色</option>
                      <optgroup label="我的音色">
                        <option v-for="voice in voices" :key="voice.id" :value="voice.id">{{ voice.title }}</option>
                      </optgroup>
                      <optgroup label="我的收藏">
                        <option v-for="voice in favoriteVoices" :key="voice.id" :value="voice.voice_id">{{ voice.name }}</option>
                      </optgroup>
                    </select>
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">情绪化台词</span>
                    <textarea v-model="shot.voiceText" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-white p-3 text-sm leading-6 outline-none focus:border-cyan-300" placeholder="[轻柔] 台词 [短停顿] 后半句"></textarea>
                  </label>
                  <button class="inline-flex items-center justify-center gap-2 rounded-xl bg-cyan-600 px-4 py-3 text-sm font-black text-white disabled:opacity-50" :disabled="shot.voiceLoading" @click="generateShotVoice(shot)">
                    <Volume2 :size="16" />{{ shot.voiceLoading ? '生成中' : '生成配音' }}
                  </button>
                </div>
                <audio v-if="shot.voiceUrl" class="mt-3 w-full" :src="shot.voiceUrl" controls></audio>
              </article>
            </div>
          </section>

          <section v-if="activeStage === 'lipsync' && isLeadVideo" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center gap-3">
              <ScanFace class="text-cyan-600" :size="22" />
              <div>
                <h2 class="font-black text-slate-950">口型同步</h2>
                <p class="mt-1 text-xs text-slate-400">对白镜头使用“无声表演底片 + 已确认角色音频”进行口型驱动，非对白镜头直接跳过。</p>
              </div>
            </div>
            <div class="mb-4 rounded-xl border border-cyan-100 bg-cyan-50 p-4 text-sm leading-7 text-cyan-900">
              当前生产原则：先确认配音，再做最终口型。H3 原始视频不得作为人物说话成片直接使用。口型服务接入前，可在外部完成同步后把结果 URL 填回；组装输出会优先使用口型同步版。
            </div>
            <div class="space-y-4">
              <article v-for="shot in shots.filter((item) => item.lipSyncRequired)" :key="`lip-${shot.id}`" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                  <div>
                    <div class="text-xs font-black text-slate-400">镜头 {{ shot.index }} · {{ shot.speaker || '未指定角色' }}</div>
                    <div class="mt-1 text-sm font-black">{{ shot.title }}</div>
                  </div>
                  <span class="rounded-full px-3 py-1 text-xs font-black" :class="shot.lipSyncStatus === 'ready' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'">
                    {{ shot.lipSyncStatus === 'ready' ? '口型已完成' : '等待口型同步' }}
                  </span>
                </div>
                <div class="mt-3 grid gap-3 lg:grid-cols-3">
                  <label>
                    <span class="text-xs font-black text-slate-400">H3 无声表演底片</span>
                    <input v-model="shot.outputVideoUrl" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">角色配音</span>
                    <input v-model="shot.voiceUrl" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">口型同步成片 URL</span>
                    <input v-model="shot.lipSyncVideoUrl" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" @input="updateLipSyncStatus(shot)" />
                  </label>
                </div>
              </article>
              <div v-if="!shots.some((item) => item.lipSyncRequired)" class="rounded-2xl border border-dashed border-slate-200 p-8 text-center text-sm font-bold text-slate-400">
                当前没有需要口型同步的对白镜头。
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
                <h2 class="font-black text-slate-950">{{ isLeadVideo ? '组装输出' : '后期剪辑' }}</h2>
                <p class="mt-1 text-xs text-slate-400">{{ isLeadVideo ? '按镜头顺序汇总最终视频、角色配音和时长；对白镜头优先采用口型同步版。' : '先输出生产包和时间线，后续再接真实合成与剪辑服务。' }}</p>
              </div>
            </div>
            <div class="space-y-3">
              <article v-for="shot in shots" :key="`edit-${shot.id}`" class="grid gap-3 rounded-2xl border border-slate-100 bg-slate-50 p-4 md:grid-cols-[80px_1fr_120px] md:items-center">
                <div class="text-sm font-black text-slate-400">#{{ shot.index }}</div>
                <div>
                  <div class="font-black">{{ shot.title }}</div>
                  <div class="mt-1 text-xs leading-5 text-slate-500">{{ shot.scriptExcerpt }}</div>
                  <div v-if="isLeadVideo" class="mt-1 truncate text-xs font-bold text-cyan-700">
                    最终视频：{{ finalShotVideo(shot) || '尚未生成' }}
                  </div>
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
