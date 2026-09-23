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
import { applyAutomaticChineseTags, compileFishAudioTags } from '../../lib/fish-audio-tags.mjs';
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

type DialogueLine = {
  id: string;
  speaker: string;
  emotion: string;
  text: string;
  voiceText: string;
  voiceId: string;
  voiceUrl: string;
  voiceLoading?: boolean;
};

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
  styleAnchor: string;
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
  identitySheetUploading?: boolean;
};

type ShotItem = {
  id: string;
  index: number;
  title: string;
  scriptExcerpt: string;
  summary: string;
  duration: number;
  shotFunction: string;
  storyTurn: string;
  shotSize: string;
  cameraAngle: string;
  actionBeats: string;
  performanceAction: string;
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
  referenceVideoUrls: string[];
  framePrompt: string;
  videoPrompt: string;
  outputVideoUrl: string;
  shotType: ShotType;
  speaker: string;
  emotion: string;
  cameraMovement: string;
  transitionDesign: string;
  soundDesign: string;
  generationRisk: string;
  voiceId: string;
  voiceText: string;
  voiceUrl: string;
  voiceLoading?: boolean;
  dialogueLines: DialogueLine[];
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
  rawTaskId?: string;
  shotId?: string;
  model?: string;
  modelConfig?: Record<string, any>;
  stage?: string;
  error?: string;
  refreshing?: boolean;
};

type VoiceOption = { id: string; title: string };
type GalleryVoiceOption = { id: number; name: string; voice_id: string; favorite: boolean };

const workbenchProps = withDefaults(defineProps<{
  mode?: 'short-drama' | 'lead-video';
}>(), { mode: 'short-drama' });
const isLeadVideo = computed(() => workbenchProps.mode === 'lead-video');
const storageKey = workbenchProps.mode === 'lead-video' ? 'jingbei_lead_video_studio_draft_v1' : 'jingbei_short_drama_studio_draft_v1';

const textModelOptions = [
  { label: 'DeepSeek Chat（官方·推荐拆解）', value: 'deepseek-chat' },
  { label: 'DeepSeek Reasoner（官方·复杂逻辑备选）', value: 'deepseek-reasoner' },
  { label: 'MiniMax M2.7（官方·备选）', value: 'MiniMax-M2.7' },
] as const;

const imageModelOptions = [
  { label: 'GPT Image 2（默认·ToAPIs）', value: 'gpt-image-2' },
] as const;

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
const activeStage = ref<StageKey>(isLeadVideo.value ? 'chapter' : 'project');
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
const roleVoiceMap = ref<Record<string, string>>({});

const modelSettings = ref({
  textModel: 'deepseek-chat',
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
    content: '按 H3 全能参考写法组织：<Picture 1> 角色四视图、<Picture 2> 可选画面参考、<Video 1> 可选深度参考、<Audio 1> 本镜头配音；口型、表情、动作和运镜共同服务剧情。',
  },
  {
    name: '一致性检查',
    content: '检查角色年龄、服装、场景、道具、情绪是否跨镜头一致，并输出需要修正的镜头。',
  },
]);

const stageItems = computed(() => (isLeadVideo.value
  ? [
      { number: '01', key: 'chapter', label: '脚本拆解', icon: FolderOpen },
      { number: '02', key: 'assets', label: '角色场景资产', icon: Boxes },
      { number: '03', key: 'prep', label: '镜头导演表', icon: ListChecks },
      { number: '04', key: 'voice', label: '配音音效', icon: AudioLines },
      { number: '05', key: 'studio', label: '画面参考', icon: ImageIcon },
      { number: '06', key: 'performance', label: 'H3 成片生成', icon: Move3d },
      { number: '07', key: 'editor', label: '组装输出', icon: Scissors },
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
const selectedShotVideoTasks = computed(() => {
  const shot = selectedShot.value;
  if (!shot) return [];
  return tasks.value.filter((task) =>
    task.kind === 'video'
    && (task.shotId === shot.id || task.relation === `镜头 ${shot.index}`),
  );
});
const canEnterStudio = computed(() => shots.value.length > 0 && preparedCount.value > 0);
const dialogueShots = computed(() => shots.value.filter((item) =>
  item.shotType === 'dialogue'
  && item.lipSyncRequired
  && dialogueLinesForShot(item).length > 0,
));
const dialogueSpeakers = computed(() => {
  const names = dialogueShots.value
    .flatMap((shot) => dialogueLinesForShot(shot).map((line) => String(line.speaker || shot.speaker || '').trim()))
    .filter(Boolean);
  return Array.from(new Set(names));
});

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
  const characterStyleAnchors = characterStyleAnchorsForShot(shot).join('；');
  return [
    `第 ${index} 镜首帧图。`,
    `剧情：${line}`,
    shot?.shotFunction ? `镜头功能：${shot.shotFunction}。` : '',
    shot?.storyTurn ? `剧情转折：${shot.storyTurn}。` : '',
    shot?.shotSize || shot?.cameraAngle ? `景别机位：${shot?.shotSize || '中近景'}，${shot?.cameraAngle || '平视'}。` : '',
    shot?.performanceAction ? `可见表演：${shot.performanceAction}。` : '',
    `项目风格：${project.value.visualStyle}，${project.value.style}。`,
    `角色资产：${shot?.linkedCharacters.join('、') || '本镜头无明确角色'}。`,
    characterStyleAnchors ? `角色统一风格锚点：${characterStyleAnchors}。` : '',
    `场景资产：${shot?.linkedScenes.join('、') || '本镜头无明确场景'}。`,
    `道具资产：${shot?.linkedProps.join('、') || '本镜头无明确道具'}。`,
    '画面要求：真实短视频质感，人物情绪明确，构图有前三秒吸引力，不要水印，不要乱码文字。',
  ].filter(Boolean).join('\n');
}

function voiceOptionsList() {
  return [
    ...voices.value.map((voice) => ({ value: voice.id, label: voice.title, group: '我的音色' })),
    ...favoriteVoices.value.map((voice) => ({ value: voice.voice_id, label: voice.name, group: '我的收藏' })),
  ];
}

function voiceLabel(voiceId: string) {
  const found = voiceOptionsList().find((item) => item.value === voiceId);
  return found?.label || (voiceId ? '已选音色' : '未选择');
}

function syncRoleVoiceMapFromShots() {
  dialogueSpeakers.value.forEach((speaker) => {
    if (roleVoiceMap.value[speaker]) return;
    const existing = shots.value.find((shot) => shot.speaker === speaker && shot.voiceId)?.voiceId || '';
    roleVoiceMap.value[speaker] = existing;
  });
  Object.keys(roleVoiceMap.value).forEach((speaker) => {
    if (!dialogueSpeakers.value.includes(speaker)) delete roleVoiceMap.value[speaker];
  });
}

function setRoleVoice(speaker: string, voiceId: string) {
  roleVoiceMap.value[speaker] = voiceId;
  shots.value.forEach((shot) => {
    if (shot.speaker === speaker && shot.shotType === 'dialogue') shot.voiceId = voiceId;
    shot.dialogueLines?.forEach((line) => {
      if (line.speaker === speaker) line.voiceId = voiceId;
    });
  });
  saveDraft(false);
}

function voiceIdForShot(shot: ShotItem) {
  return String(shot.voiceId || roleVoiceMap.value[String(shot.speaker || '').trim()] || '').trim();
}

function voiceIdForDialogueLine(line: DialogueLine, shot?: ShotItem) {
  const speaker = String(line.speaker || shot?.speaker || '').trim();
  return String(line.voiceId || roleVoiceMap.value[speaker] || shot?.voiceId || '').trim();
}

function dialogueLinesForShot(shot: Partial<ShotItem>) {
  const lines = Array.isArray(shot.dialogueLines) ? shot.dialogueLines : [];
  if (lines.length > 0) return lines.filter((line) => String(line.text || line.voiceText || '').trim());
  const text = String(shot.dialogue || shot.voiceText || '').trim();
  if (!text) return [];
  return [{
    id: 'legacy-dialogue',
    speaker: String(shot.speaker || '').trim(),
    emotion: String(shot.emotion || '自然').trim(),
    text: String(shot.dialogue || '').trim() || text,
    voiceText: String(shot.voiceText || '').trim() || text,
    voiceId: String(shot.voiceId || '').trim(),
    voiceUrl: String(shot.voiceUrl || '').trim(),
    voiceLoading: shot.voiceLoading,
  }];
}

function syncLegacyDialogueFields(shot: ShotItem) {
  const lines = dialogueLinesForShot(shot);
  shot.dialogue = lines.map((line) => `${line.speaker ? `${line.speaker}：` : ''}${line.text}`).join('\n');
  shot.voiceText = lines.map((line) => line.voiceText).filter(Boolean).join('\n');
  shot.voiceUrl = lines.map((line) => line.voiceUrl).filter(Boolean).join('\n');
  shot.speaker = lines.length === 1 ? lines[0].speaker : Array.from(new Set(lines.map((line) => line.speaker).filter(Boolean))).join('、');
}

function inferredChineseVoiceTag(shot: Partial<ShotItem>) {
  const context = [
    shot.emotion,
    shot.summary,
    shot.storyTurn,
    shot.actionBeats,
    shot.performanceAction,
  ].map((item) => String(item || '')).join(' ');
  const rules: Array<[string, RegExp]> = [
    ['生气', /生气|愤怒|恼火|不服|质问|反驳|急了|崩溃|吐槽|错愕/u],
    ['悲伤', /悲伤|难过|失落|委屈|沮丧|哭|低落/u],
    ['兴奋', /兴奋|激动|开心|惊喜|惊讶|惊呼|欢快|得意/u],
    ['气声', /虚弱|疲惫|口渴|喘|无力|干涩|艰难/u],
    ['耳语', /耳语|小声|低声|悄悄/u],
    ['轻柔', /轻柔|温柔|安慰|耐心|平静|放松/u],
    ['强调', /强调|自信|调侃|认真|坚定|解释|推荐|介绍|说服|补充/u],
  ];
  return rules.find(([, pattern]) => pattern.test(context))?.[0] || '';
}

function hasChineseOrFishAudioTag(text: string) {
  return /\[(?:生气|悲伤|尴尬|强调|耳语|轻柔|气声|兴奋|笑声|轻笑|清嗓|抽泣|大哭|叹气|喘气|停顿|短停顿|长停顿|angry|sad|embarrassed|emphasis|whispering|soft|breathy|excited|laughing|chuckling|clear throat|sobbing|crying loudly|sighing|panting|pause|short pause|long pause)\]/i.test(text);
}

function taggedVoiceTextFromDialogue(shot: Partial<ShotItem>) {
  const raw = String(shot.dialogue || shot.voiceText || '').trim();
  if (!raw) return '';
  const tagged = applyAutomaticChineseTags(raw);
  if (hasChineseOrFishAudioTag(tagged)) return tagged;
  const inferredTag = inferredChineseVoiceTag(shot);
  return inferredTag ? `[${inferredTag}] ${tagged}` : tagged;
}

function initializeTaggedVoiceTexts() {
  dialogueShots.value.forEach((shot) => {
    shot.dialogueLines = normalizeDialogueLines(shot).map((line) => ({
      ...line,
      voiceText: line.voiceText && hasChineseOrFishAudioTag(line.voiceText)
        ? line.voiceText
        : taggedVoiceTextFromDialogue({ ...shot, dialogue: line.text || line.voiceText, voiceText: '', speaker: line.speaker, emotion: line.emotion }),
    }));
    syncLegacyDialogueFields(shot);
  });
}

function mediaUrl(url: string) {
  const value = String(url || '').trim();
  if (!value) return '';
  if (/^https?:\/\//i.test(value)) {
    try {
      const parsed = new URL(value);
      if (
        parsed.pathname.startsWith('/uploads/')
        && ['127.0.0.1', 'localhost'].includes(parsed.hostname)
        && parsed.port
        && parsed.port !== '8000'
      ) {
        parsed.port = '8000';
        return parsed.toString();
      }
    } catch {
      return value;
    }
    return value;
  }
  if (/^(data:|blob:|mock:)/i.test(value)) return value;
  if (value.startsWith('//')) return `${window.location.protocol}${value}`;
  if (value.startsWith('/')) {
    const isLocalFrontend = ['127.0.0.1', 'localhost'].includes(window.location.hostname) && window.location.port && window.location.port !== '8000';
    const origin = isLocalFrontend ? `${window.location.protocol}//${window.location.hostname}:8000` : window.location.origin;
    return `${origin}${value}`;
  }
  return value;
}

function mediaUrlList(items: string[]) {
  return [...new Set(items.map((item) => mediaUrl(item)).filter(Boolean))];
}

function normalizeUrlListInput(value: string) {
  return value
    .split(/[,，\s]+/)
    .map((item) => mediaUrl(item))
    .filter(Boolean);
}

function characterIdentityUrl(asset: AssetItem) {
  return mediaUrl(asset.identitySheetUrl || asset.imageUrl);
}

function buildVideoPrompt(line: string, index: number, shot?: Partial<ShotItem>) {
  const isQuietMoment = line.includes('沉默') || line.includes('停顿') || line.includes('犹豫');
  const dialogueMode = shot?.shotType === 'dialogue' || Boolean(shot?.dialogue);
  const dialogueSequence = dialogueLinesForShot(shot || {})
    .map((item, audioIndex) => `${item.speaker || '角色'}：${item.text || item.voiceText}（<Audio ${audioIndex + 1}>）`)
    .join('\n');
  const characterReferences = shot && 'id' in shot ? approvedCharacterReferencesForShot(shot as ShotItem) : [];
  const imageReferences = shot && 'id' in shot ? videoReferenceImagesForShot(shot as ShotItem) : [];
  const videoReferences = shot && 'id' in shot ? videoReferenceVideosForShot(shot as ShotItem) : [];
  const audioReferences = shot && 'id' in shot ? audioReferenceForShot(shot as ShotItem) : [];
  const imageReferenceLine = imageReferences.length
    ? `图片引用：${imageReferences.map((_, imageIndex) => `<Picture ${imageIndex + 1}>`).join('、')}。${characterReferences.length ? `其中 <Picture 1>${characterReferences.length > 1 ? `-<Picture ${characterReferences.length}>` : ''} 是当前镜头角色四视图/身份图，必须严格作为角色外貌、体型、脸型、服装和配饰来源，不要自行换角色。` : ''}后续图片只用于站位、构图、场景和道具参考。`
    : '';
  const videoReferenceLine = videoReferences.length
    ? `视频引用：${videoReferences.map((_, videoIndex) => `<Video ${videoIndex + 1}>`).join('、')}，用于参考动作、深度、节奏或运镜。`
    : '';
  const audioReferenceLine = audioReferences.length
    ? `音频引用：${audioReferences.map((_, audioIndex) => `<Audio ${audioIndex + 1}>`).join('、')}。`
    : '';
  const dialogueLine = dialogueSequence || shot?.voiceText || shot?.dialogue || '';
  const characterStyleAnchors = characterStyleAnchorsForShot(shot).join('；');
  return [
    `第 ${index} 镜视频提示词。`,
    isLeadVideo.value
      ? '使用 H3 全能参考生成最终可剪辑成片。所有 <Picture>、<Video>、<Audio> 都是本镜头实际上传给模型的参考素材，不是泛泛描述。'
      : '保持首帧角色和场景一致，动作自然，时长按镜头设置控制。',
    imageReferenceLine,
    videoReferenceLine,
    shot?.shotFunction ? `镜头功能：${shot.shotFunction}。` : '',
    shot?.storyTurn ? `剧情转折：${shot.storyTurn}。` : '',
    shot?.linkedCharacters?.length ? `本镜头角色：${shot.linkedCharacters.join('、')}。` : '',
    characterStyleAnchors ? `角色统一风格锚点：${characterStyleAnchors}。` : '',
    shot?.linkedScenes?.length ? `本镜头场景：${shot.linkedScenes.join('、')}。` : '',
    shot?.linkedProps?.length ? `本镜头道具：${shot.linkedProps.join('、')}。` : '',
    `景别机位：${shot?.shotSize || '中近景'}，${shot?.cameraAngle || '平视'}。`,
    `动作节拍：${shot?.actionBeats || (isQuietMoment ? '轻微停顿、低头、眼神变化' : '自然表演、轻微转头、手部小动作')}。`,
    `表演动作：${shot?.performanceAction || shot?.actionBeats || '用一个清楚可见的身体动作表达情绪变化'}。`,
    `镜头语言：${shot?.cameraMovement || (index === 1 ? '开场钩子，中近景缓慢推进，快速建立冲突' : '中近景或近景，稳定跟随主体，服务剧情推进')}。`,
    `转场设计：${shot?.transitionDesign || '动作匹配或视线匹配，保持方向连续，不使用花哨模板转场'}。`,
    `表演节奏：${shot?.soundDesign || '按动作、停顿和情绪变化组织表演节奏；视频内不要生成字幕文字'}。`,
    dialogueLine ? `本镜头口型绑定对白：${dialogueLine}。` : '',
    dialogueMode
      ? '本镜头是人物对白镜头：必须使用 04 步已生成的情绪配音作为 H3 全能参考。提示词中的 <Audio 1>、<Audio 2> 等按对白顺序对应本镜头内多句台词；人物只能按各自 <Audio> 开口，嘴型必须跟随音频节奏、停顿和情绪标签，表情随情绪变化，不要变成随机说话或无关口型。禁止朗读脚本，禁止生成旁白，禁止生成不在 <Audio> 中的额外人声。'
      : '本镜头不需要精确口型，重点表现姿态、眼神、情绪和镜头运动。',
    dialogueMode ? (audioReferenceLine || '音频引用：<Audio 1>。') : audioReferenceLine,
    !dialogueMode ? '不要朗读脚本，不要生成旁白，不要生成额外人声；只生成可用于后期组装的画面。' : '',
    '禁止文字、字幕、logo、水印或乱码。画面比例和时长按参数执行，避免白边、黑边和主体漂移。',
  ].filter(Boolean).join('\n');
}

function inferShotType(shot: any): ShotType {
  if (Array.isArray(shot?.dialogueLines) && shot.dialogueLines.length > 0) return 'dialogue';
  if (Array.isArray(shot?.dialogue_lines) && shot.dialogue_lines.length > 0) return 'dialogue';
  if (String(shot?.dialogue || '').trim()) return 'dialogue';
  const text = `${shot?.script_excerpt || ''} ${shot?.summary || ''}`;
  if (/旁白|画外音|解说|narration/i.test(text)) return 'narration';
  if (/转场|切到|镜头切换|transition/i.test(text)) return 'transition';
  return 'performance';
}

function cleanSpeakerLabel(value: string) {
  return value
    .replace(/[“”"'\s，,。.!！?？、；;（(【\[]+$/g, '')
    .replace(/^[“”"'\s，,。.!！?？、；;）)】\]]+/g, '')
    .trim();
}

function resolveDialogueSpeaker(label: string, shot: any) {
  const cleaned = cleanSpeakerLabel(label);
  if (!cleaned) return '';
  const candidates = [
    ...(Array.isArray(shot?.linkedCharacters) ? shot.linkedCharacters : []),
    shot?.speaker,
  ].map((item) => String(item || '').trim()).filter(Boolean);
  return candidates.find((item) => item === cleaned || item.startsWith(`${cleaned}（`) || item.includes(cleaned)) || cleaned;
}

function splitInlineSpeakerDialogue(rawText: string, shot: any): DialogueLine[] {
  const source = String(rawText || '').trim();
  if (!source) return [];
  const matches = Array.from(source.matchAll(/([\p{Script=Han}A-Za-z0-9_（）()·]{1,24})[：:]/gu))
    .map((match) => ({
      index: match.index ?? 0,
      end: (match.index ?? 0) + match[0].length,
      speaker: resolveDialogueSpeaker(match[1] || '', shot),
    }))
    .filter((match) => match.speaker);
  if (matches.length < 2) return [];

  return matches
    .slice(0, 3)
    .map((match, index) => {
      const next = matches[index + 1];
      const text = source.slice(match.end, next ? next.index : source.length).trim();
      const emotion = String(shot?.emotion || '自然').trim();
      return {
        id: uid('dialogue'),
        speaker: match.speaker,
        emotion,
        text,
        voiceText: taggedVoiceTextFromDialogue({ ...shot, dialogue: text, voiceText: '', speaker: match.speaker, emotion }),
        voiceId: '',
        voiceUrl: '',
        voiceLoading: false,
      };
    })
    .filter((line) => line.text || line.voiceText);
}

function normalizeDialogueLines(shot: any): DialogueLine[] {
  const rawLines = Array.isArray(shot?.dialogueLines)
    ? shot.dialogueLines
    : (Array.isArray(shot?.dialogue_lines) ? shot.dialogue_lines : []);
  const lines = rawLines
    .map((line: any) => {
      const text = String(line?.text || line?.dialogue || line?.original_text || '').trim();
      const speaker = String(line?.speaker || '').trim();
      const emotion = String(line?.emotion || shot?.emotion || '自然').trim();
      const voiceText = String(line?.voiceText || line?.voice_text || '').trim();
      return {
        id: String(line?.id || uid('dialogue')),
        speaker,
        emotion,
        text,
        voiceText: voiceText || taggedVoiceTextFromDialogue({ ...shot, dialogue: text, voiceText: '', speaker, emotion }),
        voiceId: String(line?.voiceId || line?.voice_id || '').trim(),
        voiceUrl: String(line?.voiceUrl || line?.voice_url || '').trim(),
        voiceLoading: false,
      };
    })
    .filter((line: DialogueLine) => line.text || line.voiceText);
  if (lines.length > 0) return lines;

  const text = String(shot?.dialogue || '').trim();
  if (!text) return [];
  const splitLines = splitInlineSpeakerDialogue(text, shot);
  if (splitLines.length > 1) return splitLines;
  const speaker = String(shot?.speaker || shot?.linkedCharacters?.[0] || '').trim();
  const emotion = String(shot?.emotion || '自然').trim();
  const voiceText = String(shot?.voiceText || shot?.voice_text || '').trim();
  return [{
    id: uid('dialogue'),
    speaker,
    emotion,
    text,
    voiceText: voiceText || taggedVoiceTextFromDialogue({ ...shot, dialogue: text, voiceText: '', speaker, emotion }),
    voiceId: String(shot?.voiceId || '').trim(),
    voiceUrl: String(shot?.voiceUrl || '').trim(),
    voiceLoading: false,
  }];
}

function normalizeShotFields(shot: any): ShotItem {
  const shotType = (['dialogue', 'narration', 'performance', 'transition'] as ShotType[]).includes(shot?.shotType)
    ? shot.shotType
    : inferShotType(shot);
  const lipSyncRequired = typeof shot?.lipSyncRequired === 'boolean' ? shot.lipSyncRequired : shotType === 'dialogue';
  const dialogueLines = normalizeDialogueLines(shot);
  return {
    ...shot,
    shotType,
    shotFunction: String(shot?.shotFunction || '剧情推进'),
    storyTurn: String(shot?.storyTurn || '承接上一镜并推进当前信息'),
    shotSize: String(shot?.shotSize || '中近景'),
    cameraAngle: String(shot?.cameraAngle || '平视'),
    speaker: String(shot?.speaker || shot?.linkedCharacters?.[0] || ''),
    emotion: String(shot?.emotion || '自然'),
    performanceAction: String(shot?.performanceAction || shot?.actionBeats || ''),
    cameraMovement: String(shot?.cameraMovement || (Number(shot?.index || 1) === 1
      ? '中近景缓慢推进，第一秒建立钩子'
      : '稳定中近景，按角色动作轻微跟随')),
    transitionDesign: String(shot?.transitionDesign || '动作匹配或视线匹配，保持空间方向连续'),
    soundDesign: String(shot?.soundDesign || '保留台词或旁白，环境声克制，关键停顿清楚'),
    generationRisk: String(shot?.generationRisk || '低'),
    referenceVideoUrls: Array.isArray(shot?.referenceVideoUrls) ? shot.referenceVideoUrls : [],
    voiceId: String(shot?.voiceId || ''),
    voiceText: String(shot?.voiceText || '').trim()
      ? String(shot?.voiceText || '')
      : (dialogueLines.length ? dialogueLines.map((line) => line.voiceText).join('\n') : applyAutomaticChineseTags(String(shot?.dialogue || (shotType === 'narration' ? shot?.scriptExcerpt : '')))),
    voiceUrl: String(shot?.voiceUrl || ''),
    voiceLoading: false,
    dialogueLines,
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
    styleAnchor: String(item?.styleAnchor || item?.style_anchor || '').trim(),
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
    identitySheetUploading: false,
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
        duration: Number(shot.duration || 4),
        shotFunction: String(shot.shot_function || ''),
        storyTurn: String(shot.story_turn || ''),
        shotSize: String(shot.shot_size || ''),
        cameraAngle: String(shot.camera_angle || ''),
        actionBeats: String(shot.action_beats || ''),
        performanceAction: String(shot.performance_action || ''),
        dialogue: String(shot.dialogue || ''), linkedCharacters, linkedScenes, linkedProps, linkedCostumes,
        candidateAssets: [...linkedCharacters, ...linkedScenes, ...linkedProps, ...linkedCostumes],
        candidateDialogue: shot.dialogue ? [String(shot.dialogue)] : [], ignoredCandidates: [], status: 'pending',
        keyframeUrl: '', referenceUrls: [], referenceVideoUrls: [], framePrompt: String(shot.frame_prompt || ''),
        videoPrompt: String(shot.video_prompt || ''), outputVideoUrl: '',
        shotType: shot.shot_type,
        speaker: shot.speaker,
        emotion: shot.emotion,
        cameraMovement: shot.camera_movement,
        transitionDesign: shot.transition_design,
        soundDesign: shot.sound_design,
        generationRisk: shot.generation_risk,
        voiceText: shot.voice_text,
        dialogueLines: shot.dialogue_lines,
        lipSyncRequired: shot.lip_sync_required,
      });
      if (!item.framePrompt) item.framePrompt = buildFramePrompt(item.scriptExcerpt, item.index, item);
      if (!item.videoPrompt) item.videoPrompt = buildVideoPrompt(item.scriptExcerpt, item.index, item);
      return item;
    });
    if (!shots.value.length) throw new Error('AI 未返回有效分镜');
    initializeTaggedVoiceTexts();
    syncRoleVoiceMapFromShots();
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
    asset.styleAnchor ? `统一风格锚点：${asset.styleAnchor}` : '',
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

async function uploadCharacterIdentityImage(asset: AssetItem, event: Event) {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  if (!file) return;

  asset.identitySheetUploading = true;
  asset.identitySheetError = '';
  asset.identitySheetApproved = false;

  try {
    const formData = new FormData();
    formData.append('file', file);
    const response = await axios.post('/user/attachment/upload', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    const url = response.data?.data?.url;
    if (!url) throw new Error(response.data?.msg || '上传失败，请稍后重试');
    const normalizedUrl = mediaUrl(url);
    asset.imageUrl = normalizedUrl;
    asset.identitySheetUrl = normalizedUrl;
    asset.identitySheetTaskStatus = 'completed';
    asset.identitySheetTaskId = '';
    showNotice(`${asset.name} 四视图已上传，请确认`);
    saveDraft(false);
  } catch (error: any) {
    asset.identitySheetError = error?.response?.data?.msg || error?.message || '上传失败，请稍后重试';
  } finally {
    asset.identitySheetUploading = false;
    input.value = '';
  }
}

async function generateMissingCharacterIdentitySheets() {
  const pending = characters.value.filter((item) => !item.identitySheetUrl && !item.identitySheetLoading);
  for (const item of pending) await generateCharacterIdentitySheet(item);
}

function approveCharacterIdentitySheet(asset: AssetItem) {
  if (!asset.identitySheetUrl && asset.imageUrl) asset.identitySheetUrl = asset.imageUrl;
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
    .reduce<string[]>((urls, asset) => {
      const identityUrl = asset.identitySheetApproved && asset.identitySheetUrl ? asset.identitySheetUrl : '';
      urls.push(identityUrl || asset.imageUrl);
      return urls;
    }, [])
    .map((url: string) => mediaUrl(url))
    .filter(Boolean);
}

function characterStyleAnchorsForShot(shot?: Partial<ShotItem>) {
  const names = new Set((shot?.linkedCharacters || []).map((item) => item.trim()).filter(Boolean));
  return characters.value
    .filter((asset) => names.has(asset.name) && asset.styleAnchor.trim())
    .map((asset) => `${asset.name}：${asset.styleAnchor.trim()}`);
}

function imageAssetReferencesForShot(shot: ShotItem) {
  const linkedNames = new Set([
    ...shot.linkedScenes,
    ...shot.linkedProps,
    ...shot.linkedCostumes,
  ].map((item) => item.trim()).filter(Boolean));
  return [...scenes.value, ...props.value, ...costumes.value]
    .filter((asset) => linkedNames.has(asset.name))
    .map((asset) => mediaUrl(asset.imageUrl))
    .filter(Boolean);
}

function videoReferenceImagesForShot(shot: ShotItem) {
  return mediaUrlList([
    ...approvedCharacterReferencesForShot(shot),
    ...shot.referenceUrls,
    ...imageAssetReferencesForShot(shot),
  ]);
}

function videoReferenceVideosForShot(shot: ShotItem) {
  return mediaUrlList(shot.referenceVideoUrls || []);
}

function audioReferenceForShot(shot: ShotItem) {
  return mediaUrlList([
    ...dialogueLinesForShot(shot).map((line) => line.voiceUrl),
    ...String(shot.voiceUrl || '').split(/\s+/),
  ]).slice(0, 3);
}

function firstFrameImageForShot(shot: ShotItem) {
  const keyframe = mediaUrl(shot.keyframeUrl);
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
    const done = await refreshVideoTask(task, shot, modelRoute);
    if (done) return;
    saveDraft(false);
  }
  task.status = 'failed';
  task.result = withH3Hint('视频任务已提交，但长时间没有返回结果，请稍后刷新或联系开发者查询任务。');
  saveDraft(false);
}

async function refreshVideoTask(task: RuntimeTask, shot?: ShotItem, modelRoute?: ReturnType<typeof buildShotVideoModelConfig>) {
  const rawTaskId = String(task.rawTaskId || task.id || '').trim();
  const targetShot = shot || shots.value.find((item) => item.id === task.shotId);
  const route = modelRoute || buildShotVideoModelConfig(task.model || modelSettings.value.videoModel, task.modelConfig || {});
  if (!rawTaskId || !targetShot) {
    showNotice('缺少任务编号或镜头信息，无法刷新');
    return false;
  }
  task.refreshing = true;
  try {
    const response = await axios.post('/user/animated-storybook-video/shot-video/status', {
      task_id: rawTaskId,
      model: route.model,
      model_config: route.config,
    });
    const data = response.data?.data || {};
    const status = String(data.status || '').toLowerCase();
    const rawStatus = String(data.raw_status || status || '').trim();
    task.progress = Number.isFinite(Number(data.progress)) ? Number(data.progress) : task.progress;
    task.stage = String(data.stage || rawStatus || '').trim();
    task.error = String(data.error || '').trim();
    task.result = task.stage
      ? `任务 ${rawTaskId} · ${task.stage} · ${task.progress}%`
      : `任务 ${rawTaskId} · ${task.progress}%`;
    if (data.video_url || data.url) {
      targetShot.outputVideoUrl = String(data.video_url || data.url);
      task.status = 'success';
      task.progress = 100;
      task.result = targetShot.outputVideoUrl;
      saveDraft(false);
      showNotice(`镜头 ${targetShot.index} 视频已生成`);
      return true;
    }
    if (status === 'failed' || task.error) {
      task.status = 'failed';
      task.result = withH3Hint(task.error || `任务 ${rawTaskId} 生成失败`);
      saveDraft(false);
      return true;
    }
    task.status = status === 'queued' ? 'queued' : 'running';
    saveDraft(false);
    return false;
  } catch (error: any) {
    task.status = 'failed';
    task.error = error?.response?.data?.msg || error?.response?.data?.message || error?.message || '视频状态刷新失败';
    task.result = withH3Hint(task.error);
    saveDraft(false);
    return true;
  } finally {
    task.refreshing = false;
  }
}

async function simulateVideoTask(shot: ShotItem) {
  const imageUrl = isLeadVideo.value ? firstFrameImageForShot(shot) : String(shot.keyframeUrl || '').trim();
  if (!imageUrl || imageUrl.startsWith('mock://')) {
    showNotice(isLeadVideo.value
      ? '请先在 02 确认角色四视图，或在 04 上传关键帧/参考图，再生成视频'
      : '请先填入有效的关键帧图片 URL，再创建视频任务');
    return;
  }
  const needsDialogueAudio = shot.lipSyncRequired || dialogueLinesForShot(shot).length > 0 || Boolean(String(shot.dialogue || '').trim());
  if (isLeadVideo.value && needsDialogueAudio && audioReferenceForShot(shot).length === 0) {
    showNotice('对白镜头请先在 04 生成或上传情绪配音，再用 H3 全能参考生成口型');
    return;
  }
  const allAudioReferences = mediaUrlList([
    ...dialogueLinesForShot(shot).map((line) => line.voiceUrl),
    ...String(shot.voiceUrl || '').split(/\s+/),
  ]);
  if (allAudioReferences.length > 3) {
    showNotice('H3 全能参考最多支持 3 段音频；请把超过三轮对白的镜头拆开');
    return;
  }

  const modelRoute = buildShotVideoModelConfig(modelSettings.value.videoModel, {
    resolution: '1080p',
    duration: Math.max(4, Math.min(10, Number(shot.duration || 5))),
  });
  const task: RuntimeTask = {
    id: uid('task'),
    kind: 'video',
    relation: `镜头 ${shot.index}`,
    status: 'running',
    progress: 5,
    startedAt: new Date().toLocaleString(),
    result: `${modelRoute.model} 提交中`,
    shotId: shot.id,
    model: modelRoute.model,
    modelConfig: modelRoute.config,
  };
  tasks.value.unshift(task);
  showNotice(`正在提交镜头 ${shot.index} 视频任务`);

  try {
    const response = await axios.post('/user/animated-storybook-video/shot-video', {
      model: modelRoute.model,
      model_config: modelRoute.config,
      h3_mode: modelRoute.model === H3_COMFY_MODEL ? 'reference' : undefined,
      image_url: imageUrl,
      reference_images: videoReferenceImagesForShot(shot),
      reference_videos: videoReferenceVideosForShot(shot),
      reference_audios: audioReferenceForShot(shot),
      prompt: `${buildVideoPrompt(shot.scriptExcerpt, shot.index, shot)}\n\n${modelSettings.value.defaultPrompt}`,
      aspect_ratio: project.value.defaultVideoRatio,
      duration: modelRoute.duration,
      resolution: modelRoute.resolution,
      audio: audioReferenceForShot(shot).length > 0,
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
    task.rawTaskId = rawTaskId;
    task.id = rawTaskId;
    task.status = String(data.status || 'queued').toLowerCase() === 'queued' ? 'queued' : 'running';
    task.progress = Number(data.progress || task.progress || 5);
    task.stage = String(data.stage || data.status || '已提交').trim();
    task.result = `${modelRoute.model} 已提交：${rawTaskId}，正在等待结果`;
    saveDraft(false);
    await pollVideoTask(task, shot, rawTaskId, modelRoute);
  } catch (error: any) {
    task.status = 'failed';
    task.progress = 0;
    task.result = withH3Hint(error?.response?.data?.msg || error?.response?.data?.message || error?.message || '视频任务提交失败');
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
      (item) => `- [${item.kind}] ${item.name}：${item.description || item.visual}${item.kind === 'character' && item.styleAnchor ? `\n  统一风格锚点：${item.styleAnchor}` : ''}${item.identitySheetApproved && item.identitySheetUrl ? `\n  四视图：${item.identitySheetUrl}` : ''}`,
    ),
    '',
    '## 分镜',
    ...shots.value.map(
      (shot) =>
        `${shot.index}. ${shot.title} / ${shot.status}\n台词/脚本：${shot.scriptExcerpt}\n镜头功能：${shot.shotFunction}\n剧情转折：${shot.storyTurn}\n景别机位：${shot.shotSize} / ${shot.cameraAngle}\n动作节拍：${shot.actionBeats}\n表演动作：${shot.performanceAction}\n运镜：${shot.cameraMovement}\n转场：${shot.transitionDesign}\n声音设计：${shot.soundDesign}\n生成风险：${shot.generationRisk}\n首帧提示词：${shot.framePrompt}\n视频提示词：${shot.videoPrompt}`,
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
      roleVoiceMap: roleVoiceMap.value,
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

  if (settings.videoModel === 'wan2.5 / happyhorse 备选' || settings.videoModel === 'happyhorse-1.0-video-edit') settings.videoModel = H3_COMFY_MODEL;

  return {
    ...settings,
    textModel: textValues.includes(settings.textModel) ? settings.textModel : 'deepseek-chat',
    imageModel: imageValues.includes(settings.imageModel) && settings.imageModel !== 'gpt-image-2-official' ? settings.imageModel : 'gpt-image-2',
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

async function generateShotVoice(shot: ShotItem) {
  const line = dialogueLinesForShot(shot)[0];
  if (!line) {
    showNotice(`镜头 ${shot.index} 没有需要合成的台词`);
    return;
  }
  await generateDialogueLineVoice(shot, line);
}

async function generateDialogueLineVoice(shot: ShotItem, line: DialogueLine) {
  const selectedVoiceId = voiceIdForDialogueLine(line, shot);
  if (!selectedVoiceId) {
    showNotice(`请先在顶部为“${line.speaker || shot.speaker || '该角色'}”选择音色`);
    return;
  }
  if (!line.voiceText.trim() && String(line.text || '').trim()) {
    line.voiceText = taggedVoiceTextFromDialogue({ ...shot, dialogue: line.text, voiceText: '', speaker: line.speaker, emotion: line.emotion });
  }
  if (line.voiceText.trim() && !hasChineseOrFishAudioTag(line.voiceText)) {
    line.voiceText = taggedVoiceTextFromDialogue({ ...shot, voiceText: '', dialogue: line.voiceText, speaker: line.speaker, emotion: line.emotion });
  }
  if (!line.voiceText.trim()) {
    showNotice(`镜头 ${shot.index} 没有需要合成的台词`);
    return;
  }
  line.voiceLoading = true;
  try {
    const response = await axios.post('/user/voice-clone/tts', {
      voice_id: selectedVoiceId,
      text: compileFishAudioTags(line.voiceText.trim()),
      format: 'mp3',
      speed: 1,
      latency: 'normal',
    });
    line.voiceId = selectedVoiceId;
    line.voiceUrl = String(response.data?.data?.url || '');
    if (!line.voiceUrl) throw new Error('语音生成成功但未返回音频');
    syncLegacyDialogueFields(shot);
    showNotice(`镜头 ${shot.index} 的${line.speaker || '角色'}配音已生成`);
    saveDraft(false);
  } catch (error: any) {
    showNotice(error?.response?.data?.msg || error?.message || '角色配音生成失败');
  } finally {
    line.voiceLoading = false;
  }
}

function updateLipSyncStatus(shot: ShotItem) {
  shot.lipSyncStatus = shot.lipSyncRequired
    ? (shot.lipSyncVideoUrl.trim() ? 'ready' : 'pending')
    : 'not_required';
}

function finalShotVideo(shot: ShotItem) {
  return shot.outputVideoUrl.trim() || shot.lipSyncVideoUrl.trim();
}

function loadDraft() {
  const raw = localStorage.getItem(storageKey);
  if (!raw) {
    activeStage.value = isLeadVideo.value ? 'chapter' : 'project';
    return;
  }
  try {
    const data = JSON.parse(raw);
    project.value = data.project ?? project.value;
    chapterTitle.value = data.chapterTitle ?? chapterTitle.value;
    rawScript.value = data.rawScript ?? rawScript.value;
    condensedScript.value = data.condensedScript ?? condensedScript.value;
    const savedStage = data.activeStage ?? activeStage.value;
    activeStage.value = stageItems.value.some((item) => item.key === savedStage)
      ? savedStage
      : (isLeadVideo.value ? 'chapter' : 'project');
    assetTab.value = data.assetTab ?? assetTab.value;
    selectedShotId.value = data.selectedShotId ?? selectedShotId.value;
    characters.value = Array.isArray(data.characters) ? data.characters.map((item: any) => normalizeAssetFields(item, 'character')) : characters.value;
    scenes.value = Array.isArray(data.scenes) ? data.scenes.map((item: any) => normalizeAssetFields(item, 'scene')) : scenes.value;
    props.value = Array.isArray(data.props) ? data.props.map((item: any) => normalizeAssetFields(item, 'prop')) : props.value;
    costumes.value = Array.isArray(data.costumes) ? data.costumes.map((item: any) => normalizeAssetFields(item, 'costume')) : costumes.value;
    shots.value = Array.isArray(data.shots) ? data.shots.map(normalizeShotFields) : shots.value;
    tasks.value = Array.isArray(data.tasks) ? data.tasks : tasks.value;
    roleVoiceMap.value = data.roleVoiceMap && typeof data.roleVoiceMap === 'object' ? data.roleVoiceMap : roleVoiceMap.value;
    syncRoleVoiceMapFromShots();
    modelSettings.value = normalizeModelSettings(data.modelSettings);
    promptTemplates.value = Array.isArray(data.promptTemplates) ? data.promptTemplates : promptTemplates.value;
    importedCopywriting.value = data.importedCopywriting && typeof data.importedCopywriting === 'object' ? data.importedCopywriting : null;
    if (!selectedShotId.value && shots.value[0]) selectedShotId.value = shots.value[0].id;
  } catch {
    activeStage.value = isLeadVideo.value ? 'chapter' : 'project';
  }
}

watch(dialogueSpeakers, syncRoleVoiceMapFromShots);

watch(
  [project, chapterTitle, rawScript, condensedScript, activeStage, assetTab, selectedShotId, characters, scenes, props, costumes, shots, tasks, roleVoiceMap, modelSettings, promptTemplates],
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
            {{ isLeadVideo ? '按脚本拆解、角色场景资产、镜头导演表、画面参考、视频生成、配音音效和组装输出完成单条线索视频。' : '按完整短剧生产流程组织：项目与章节、脚本理解、分镜准备、资产一致性、分镜工作台、任务中心、模型提示词和剪辑输出。' }}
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
              @click="activeStage = item.key as StageKey"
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
                <label class="min-w-[240px]">
                  <span class="sr-only">拆解大模型</span>
                  <select
                    v-model="modelSettings.textModel"
                    class="h-full w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-black text-slate-700 outline-none focus:border-cyan-300"
                    :disabled="breakdownLoading"
                    title="拆解大模型"
                  >
                    <option v-for="item in textModelOptions" :key="item.value" :value="item.value">{{ item.label }}</option>
                  </select>
                </label>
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
            <p class="mt-3 rounded-xl bg-slate-50 px-3 py-2 text-xs font-bold leading-5 text-slate-500">
              当前拆解大模型：{{ textModelOptions.find((item) => item.value === modelSettings.textModel)?.label || modelSettings.textModel }}。如果拆解失败，可切换 DeepSeek Reasoner 或 MiniMax 后重新提取；失败不会扣除拆解费用。
            </p>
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
                    <input v-model.number="selectedShot.duration" type="range" min="2" :max="isLeadVideo ? 15 : 8" step="0.5" class="mt-4 w-full accent-cyan-600" />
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
                <div v-if="isLeadVideo" class="grid gap-3 md:grid-cols-2">
                  <label>
                    <span class="text-xs font-black text-slate-400">镜头功能</span>
                    <input v-model="selectedShot.shotFunction" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-300" placeholder="开场钩子 / 反转笑点 / 产品植入 / 行动引导" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">剧情转折</span>
                    <input v-model="selectedShot.storyTurn" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-300" placeholder="从什么状态变成什么状态" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">景别</span>
                    <select v-model="selectedShot.shotSize" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300">
                      <option value="远景">远景</option>
                      <option value="中景">中景</option>
                      <option value="中近景">中近景</option>
                      <option value="近景">近景</option>
                      <option value="特写">特写</option>
                    </select>
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">机位</span>
                    <select v-model="selectedShot.cameraAngle" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300">
                      <option value="平视">平视</option>
                      <option value="低机位">低机位</option>
                      <option value="高机位">高机位</option>
                      <option value="侧拍">侧拍</option>
                      <option value="主观视角">主观视角</option>
                    </select>
                  </label>
                </div>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">动作节拍</span>
                  <textarea v-model="selectedShot.actionBeats" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-cyan-300"></textarea>
                </label>
                <label v-if="isLeadVideo" class="block">
                  <span class="text-xs font-black text-slate-400">表演动作</span>
                  <textarea v-model="selectedShot.performanceAction" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-cyan-300" placeholder="把情绪写成能拍出来的动作，例如：手停住、眼睛睁大、身体后仰"></textarea>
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
                  <label>
                    <span class="text-xs font-black text-slate-400">声音设计</span>
                    <textarea v-model="selectedShot.soundDesign" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-cyan-300" placeholder="台词、旁白、停顿、环境声、音效或 BGM 节奏"></textarea>
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">生成风险</span>
                    <input v-model="selectedShot.generationRisk" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-300" placeholder="低 / 中：多角色同框 / 高：口型+变身" />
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
                    <span class="text-xs font-black text-slate-400">图片 URL / 本地上传</span>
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
                <label v-if="asset.kind === 'character'" class="mt-3 block">
                  <span class="text-xs font-black text-slate-400">统一风格锚点</span>
                  <textarea
                    v-model="asset.styleAnchor"
                    rows="2"
                    class="mt-1 w-full resize-none rounded-xl border border-cyan-100 bg-cyan-50 px-3 py-2 text-sm leading-6 text-cyan-950 outline-none focus:border-cyan-300 focus:bg-white"
                    placeholder="例如：真人轻喜剧广告质感，同一张脸、同一体型、同一发型、同一服饰材质，干净电影光线。不要写本镜头动作。"
                    @input="markCharacterIdentityEdited(asset)"
                  ></textarea>
                </label>
                <div v-if="asset.kind === 'character'" class="mt-4 overflow-hidden rounded-xl border border-slate-200 bg-white">
                  <div class="flex aspect-video items-center justify-center bg-slate-100">
                    <Loader2 v-if="asset.identitySheetLoading" :size="24" class="animate-spin text-cyan-600" />
                    <img v-else-if="characterIdentityUrl(asset)" :src="characterIdentityUrl(asset)" :alt="`${asset.name} 四视图`" class="h-full w-full object-contain" />
                    <div v-else class="px-4 text-center text-xs leading-5 text-slate-400">
                      AI 将生成正脸特写、正面、侧面和背面四视图，作为后续首帧和 H3 视频的角色参考。
                    </div>
                  </div>
                  <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 p-3">
                    <span class="text-xs font-black" :class="asset.identitySheetApproved ? 'text-emerald-600' : 'text-amber-600'">
                      {{ asset.identitySheetApproved ? '四视图已确认' : (characterIdentityUrl(asset) ? '四视图待确认' : (asset.identitySheetTaskStatus === 'uncertain' ? '返回中断，待刷新' : '四视图待生成')) }}
                    </span>
                    <div class="flex flex-wrap gap-2">
                      <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-700" :class="asset.identitySheetUploading ? 'cursor-not-allowed opacity-50' : ''">
                        <Loader2 v-if="asset.identitySheetUploading" :size="14" class="animate-spin" />
                        <ImageIcon v-else :size="14" />
                        上传本地图片
                        <input
                          class="hidden"
                          type="file"
                          accept="image/png,image/jpeg,image/webp,image/*"
                          :disabled="asset.identitySheetUploading"
                          @change="uploadCharacterIdentityImage(asset, $event)"
                        />
                      </label>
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
                        {{ characterIdentityUrl(asset) ? '重新生成' : '生成' }}
                      </button>
                      <button v-if="characterIdentityUrl(asset)" class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-black text-white disabled:bg-slate-300" :disabled="asset.identitySheetApproved" @click="approveCharacterIdentitySheet(asset)">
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
                    <input :value="selectedShot.referenceUrls.join(', ')" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-300" @input="selectedShot.referenceUrls = normalizeUrlListInput(($event.target as HTMLInputElement).value)" />
                  </label>
                  <label v-if="isLeadVideo" class="block">
                    <span class="text-xs font-black text-slate-400">补充参考视频 URL，逗号分隔</span>
                    <input :value="selectedShot.referenceVideoUrls.join(', ')" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-300" @input="selectedShot.referenceVideoUrls = normalizeUrlListInput(($event.target as HTMLInputElement).value)" />
                  </label>
                </div>
                <div v-if="isLeadVideo" class="grid gap-3 rounded-2xl border border-cyan-100 bg-cyan-50 p-4 text-xs leading-5 text-cyan-800 md:grid-cols-2">
                  <div>
                    <div class="font-black">当前启动图</div>
                    <p class="mt-1 break-all">{{ firstFrameImageForShot(selectedShot) || '暂无。请先确认角色四视图，或填写首帧/参考图。' }}</p>
                  </div>
                  <div>
                    <div class="font-black">全能参考素材</div>
                    <p class="mt-1">{{ videoReferenceImagesForShot(selectedShot).length }} 张图、{{ videoReferenceVideosForShot(selectedShot).length }} 个视频、{{ audioReferenceForShot(selectedShot).length }} 段音频，将随视频提示词一起提交。</p>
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
                  <h2 class="font-black text-slate-950">视频生成</h2>
                  <p class="mt-1 text-xs text-slate-400">H3 全能参考生成最终镜头；角色四视图、画面参考、参考视频和该镜头音频会一起参与控制。</p>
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
                <div class="grid gap-3 rounded-2xl border border-slate-100 bg-slate-50 p-4 text-sm md:grid-cols-4">
                  <div>
                    <div class="text-xs font-black text-slate-400">镜头功能</div>
                    <div class="mt-1 font-black text-slate-800">{{ selectedShot.shotFunction }}</div>
                  </div>
                  <div>
                    <div class="text-xs font-black text-slate-400">景别</div>
                    <div class="mt-1 font-black text-slate-800">{{ selectedShot.shotSize }}</div>
                  </div>
                  <div>
                    <div class="text-xs font-black text-slate-400">机位</div>
                    <div class="mt-1 font-black text-slate-800">{{ selectedShot.cameraAngle }}</div>
                  </div>
                  <div>
                    <div class="text-xs font-black text-slate-400">风险</div>
                    <div class="mt-1 font-black text-amber-700">{{ selectedShot.generationRisk }}</div>
                  </div>
                  <div class="md:col-span-4">
                    <div class="text-xs font-black text-slate-400">剧情转折</div>
                    <div class="mt-1 leading-6 text-slate-700">{{ selectedShot.storyTurn }}</div>
                  </div>
                </div>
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
                <div class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                  <div class="mb-3 flex items-center justify-between gap-3">
                    <div>
                      <div class="text-sm font-black text-slate-950">本镜头生成任务</div>
                      <p class="mt-1 text-xs text-slate-400">提交后可在这里查看任务号、阶段、进度并手动刷新结果。</p>
                    </div>
                    <span class="rounded-full bg-white px-3 py-1 text-xs font-black text-slate-500">{{ selectedShotVideoTasks.length }} 个任务</span>
                  </div>
                  <div v-if="selectedShotVideoTasks.length === 0" class="rounded-xl border border-dashed border-slate-200 bg-white p-4 text-center text-xs font-bold text-slate-400">
                    当前镜头还没有视频任务。
                  </div>
                  <div v-else class="space-y-3">
                    <article v-for="task in selectedShotVideoTasks" :key="`shot-video-task-${task.id}`" class="rounded-xl border border-slate-200 bg-white p-3">
                      <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <div>
                          <div class="text-xs font-black text-slate-400">{{ task.startedAt }}</div>
                          <div class="mt-1 break-all text-sm font-black text-slate-800">任务号：{{ task.rawTaskId || task.id }}</div>
                          <div v-if="task.stage" class="mt-1 text-xs font-bold text-cyan-700">阶段：{{ task.stage }} · {{ task.progress }}%</div>
                        </div>
                        <div class="flex items-center gap-2">
                          <span class="rounded-full px-3 py-1 text-xs font-black" :class="task.status === 'success' ? 'bg-emerald-100 text-emerald-700' : task.status === 'failed' ? 'bg-rose-100 text-rose-700' : task.status === 'queued' ? 'bg-amber-100 text-amber-700' : 'bg-cyan-100 text-cyan-700'">{{ task.status }}</span>
                          <button class="inline-flex items-center gap-2 rounded-xl border border-cyan-100 bg-white px-3 py-2 text-xs font-black text-cyan-700 disabled:opacity-50" :disabled="task.refreshing" @click="refreshVideoTask(task, selectedShot)">
                            <RefreshCw :size="14" :class="{ 'animate-spin': task.refreshing }" />刷新结果
                          </button>
                        </div>
                      </div>
                      <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full bg-cyan-600" :style="{ width: `${task.progress}%` }"></div>
                      </div>
                      <div v-if="task.result" class="mt-3 break-all text-xs leading-6 text-slate-500">{{ task.result }}</div>
                      <div v-if="task.error" class="mt-2 break-all rounded-xl bg-rose-50 px-3 py-2 text-xs font-bold leading-6 text-rose-700">{{ task.error }}</div>
                    </article>
                  </div>
                </div>
                <p v-if="selectedShot.lipSyncRequired" class="rounded-xl bg-amber-50 px-4 py-3 text-xs font-bold leading-6 text-amber-700">
                  这是人物对白镜头。必须先在第 04 步生成或上传带情绪标签的配音；第 06 步会把 &lt;Audio 1&gt; 作为 H3 全能参考输入，按音频生成口型、表情和动作。
                </p>
              </div>
            </div>
          </section>

          <section v-if="activeStage === 'voice' && isLeadVideo" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center gap-3">
              <AudioLines class="text-cyan-600" :size="22" />
              <div>
                <h2 class="font-black text-slate-950">配音音效</h2>
                <p class="mt-1 text-xs text-slate-400">这里只处理对白配音：原始台词用于核对内容，情绪标签台词按 Fish Audio 标签规则生成；风声、脚步声等音效留在 H3 视频提示词里。</p>
              </div>
            </div>
            <div class="mb-5 rounded-2xl border border-cyan-100 bg-cyan-50 p-4">
              <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                <div>
                  <div class="text-sm font-black text-cyan-950">角色音色</div>
                  <p class="mt-1 text-xs leading-5 text-cyan-700">按角色统一选择音色，同一角色下方所有对白镜头自动沿用；不用每一句重复选择。</p>
                </div>
                <div class="text-xs font-black text-cyan-700">对白镜头 {{ dialogueShots.length }} 个 / 全部分镜 {{ shots.length }} 个</div>
              </div>
              <div v-if="dialogueSpeakers.length" class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                <label v-for="speaker in dialogueSpeakers" :key="speaker" class="rounded-xl border border-cyan-100 bg-white p-3">
                  <span class="text-xs font-black text-slate-400">{{ speaker }}</span>
                  <select :value="roleVoiceMap[speaker] || ''" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" @change="setRoleVoice(speaker, ($event.target as HTMLSelectElement).value)">
                    <option value="">请选择音色</option>
                    <optgroup label="我的音色">
                      <option v-for="voice in voices" :key="voice.id" :value="voice.id">{{ voice.title }}</option>
                    </optgroup>
                    <optgroup label="我的收藏">
                      <option v-for="voice in favoriteVoices" :key="voice.id" :value="voice.voice_id">{{ voice.name }}</option>
                    </optgroup>
                  </select>
                </label>
              </div>
              <div v-else class="mt-4 rounded-xl border border-dashed border-cyan-200 bg-white/70 p-5 text-center text-sm font-bold text-cyan-700">
                当前没有识别到需要口型同步的对白镜头。
              </div>
            </div>
            <div class="space-y-4">
              <article v-for="shot in dialogueShots" :key="`voice-${shot.id}`" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <div class="flex flex-col gap-1 md:flex-row md:items-center md:justify-between">
                  <div>
                    <div class="text-xs font-black text-slate-400">镜头 {{ shot.index }} · {{ dialogueLinesForShot(shot).length }} 句对白</div>
                    <div class="mt-1 text-sm font-black">{{ shot.title }}</div>
                  </div>
                  <div class="text-xs font-bold text-slate-400">{{ shot.summary }}</div>
                </div>
                <div class="mt-3 space-y-3">
                  <div v-for="(line, lineIndex) in dialogueLinesForShot(shot)" :key="line.id" class="rounded-xl border border-slate-200 bg-white p-3">
                    <div class="grid gap-3 lg:grid-cols-[150px_150px_1fr_auto] lg:items-end">
                      <label>
                        <span class="text-xs font-black text-slate-400">对白 {{ lineIndex + 1 }} 角色</span>
                        <input v-model="line.speaker" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" @input="syncLegacyDialogueFields(shot)" />
                      </label>
                      <div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        <div class="text-xs font-black text-slate-400">使用音色</div>
                        <div class="mt-1 truncate text-sm font-black text-slate-700">{{ voiceLabel(voiceIdForDialogueLine(line, shot)) }}</div>
                      </div>
                      <label>
                        <span class="text-xs font-black text-slate-400">原始台词</span>
                        <textarea v-model="line.text" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-white p-3 text-sm leading-6 outline-none focus:border-cyan-300" placeholder="角色真实说出口的原始台词，不加标签" @input="syncLegacyDialogueFields(shot)"></textarea>
                      </label>
                      <button class="inline-flex items-center justify-center gap-2 rounded-xl bg-cyan-600 px-4 py-3 text-sm font-black text-white disabled:opacity-50" :disabled="line.voiceLoading" @click="generateDialogueLineVoice(shot, line)">
                        <Volume2 :size="16" />{{ line.voiceLoading ? '生成中' : '生成配音' }}
                      </button>
                    </div>
                    <audio v-if="line.voiceUrl" class="mt-3 w-full" :src="mediaUrl(line.voiceUrl)" controls></audio>
                    <div class="mt-3 grid gap-3 lg:grid-cols-2">
                      <label>
                        <span class="text-xs font-black text-slate-400">情绪标签台词</span>
                        <textarea v-model="line.voiceText" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-white p-3 text-sm leading-6 outline-none focus:border-cyan-300" placeholder="[生气] 让你摇了吗？[短停顿] 这烂梗都过时了" @input="syncLegacyDialogueFields(shot)"></textarea>
                      </label>
                      <label>
                        <span class="text-xs font-black text-slate-400">配音音频 URL（可粘贴上传后的音频）</span>
                        <input v-model="line.voiceUrl" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" @input="syncLegacyDialogueFields(shot)" />
                      </label>
                    </div>
                  </div>
                </div>
              </article>
              <div v-if="dialogueShots.length === 0" class="rounded-2xl border border-dashed border-slate-200 p-8 text-center text-sm font-bold text-slate-400">
                当前没有需要生成对白音频的镜头；旁白和环境音可以在镜头声音设计里描述。
              </div>
            </div>
          </section>

          <section v-if="activeStage === 'lipsync' && isLeadVideo" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center gap-3">
              <ScanFace class="text-cyan-600" :size="22" />
              <div>
                <h2 class="font-black text-slate-950">外部精修回填</h2>
                <p class="mt-1 text-xs text-slate-400">H3 已使用镜头音频生成口型；只有口型或表演不理想时，才把外部精修成片 URL 回填到这里。</p>
              </div>
            </div>
            <div class="mb-4 rounded-xl border border-cyan-100 bg-cyan-50 p-4 text-sm leading-7 text-cyan-900">
              当前生产原则：先确认带情绪标签的配音，再生成 H3 全能参考成片。外部精修只是兜底替换通道；默认组装输出使用 H3 成片。
            </div>
            <div class="space-y-4">
              <article v-for="shot in shots.filter((item) => item.lipSyncRequired)" :key="`lip-${shot.id}`" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                  <div>
                    <div class="text-xs font-black text-slate-400">镜头 {{ shot.index }} · {{ shot.speaker || '未指定角色' }}</div>
                    <div class="mt-1 text-sm font-black">{{ shot.title }}</div>
                  </div>
                  <span class="rounded-full px-3 py-1 text-xs font-black" :class="shot.lipSyncStatus === 'ready' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'">
                    {{ shot.lipSyncStatus === 'ready' ? '已有精修版' : '可选精修' }}
                  </span>
                </div>
                <div class="mt-3 grid gap-3 lg:grid-cols-3">
                  <label>
                    <span class="text-xs font-black text-slate-400">H3 成片 URL</span>
                    <input v-model="shot.outputVideoUrl" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">角色配音</span>
                    <input v-model="shot.voiceUrl" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">外部精修成片 URL</span>
                    <input v-model="shot.lipSyncVideoUrl" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" @input="updateLipSyncStatus(shot)" />
                  </label>
                </div>
              </article>
              <div v-if="!shots.some((item) => item.lipSyncRequired)" class="rounded-2xl border border-dashed border-slate-200 p-8 text-center text-sm font-bold text-slate-400">
                当前没有需要外部精修的对白镜头。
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
                    <div class="mt-1 text-xs text-slate-500">{{ task.startedAt }} · {{ task.rawTaskId || task.id }}</div>
                    <div v-if="task.stage" class="mt-1 text-xs font-bold text-cyan-700">阶段：{{ task.stage }} · {{ task.progress }}%</div>
                  </div>
                  <div class="flex items-center gap-2">
                    <span class="rounded-full px-3 py-1 text-xs font-black" :class="task.status === 'success' ? 'bg-emerald-100 text-emerald-700' : task.status === 'running' ? 'bg-cyan-100 text-cyan-700' : 'bg-slate-100 text-slate-500'">{{ task.status }}</span>
                    <button v-if="task.kind === 'video'" class="inline-flex items-center gap-2 rounded-xl border border-cyan-100 bg-white px-3 py-2 text-xs font-black text-cyan-700 disabled:opacity-50" :disabled="task.refreshing" @click="refreshVideoTask(task)">
                      <RefreshCw :size="14" :class="{ 'animate-spin': task.refreshing }" />刷新结果
                    </button>
                    <button class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-600" @click="cancelTask(task)">取消</button>
                  </div>
                </div>
                <div class="mt-3 h-2 overflow-hidden rounded-full bg-white">
                  <div class="h-full rounded-full bg-cyan-600" :style="{ width: `${task.progress}%` }"></div>
                </div>
                <div v-if="task.result" class="mt-3 break-all text-xs leading-6 text-slate-500">{{ task.result }}</div>
                <div v-if="task.error" class="mt-2 break-all rounded-xl bg-rose-50 px-3 py-2 text-xs font-bold leading-6 text-rose-700">{{ task.error }}</div>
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
                <p class="mt-1 text-xs text-slate-400">{{ isLeadVideo ? '按镜头顺序汇总最终视频、角色配音和时长；默认采用 H3 全能参考成片，外部精修仅作为人工兜底替换。' : '先输出生产包和时间线，后续再接真实合成与剪辑服务。' }}</p>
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
