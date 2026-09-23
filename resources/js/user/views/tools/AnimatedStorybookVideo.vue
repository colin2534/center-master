<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import {
  BookOpen,
  CheckCircle2,
  Clapperboard,
  Copy,
  FileText,
  Image as ImageIcon,
  LibraryBig,
  Loader2,
  Maximize2,
  Music2,
  PlayCircle,
  Plus,
  RefreshCw,
  Save,
  Sparkles,
  Trash2,
  Upload,
  Video,
  Volume2,
  Wand2,
} from 'lucide-vue-next';
import { classifyAnimationRisk, createSafeAnimationPlan } from '../../lib/animation-risk.mjs';
import {
  defaultAnimatedStyleAnchor,
  defaultStaticPortraitStyleAnchor,
  defaultStorybookImageQuality,
  defaultStorybookImageModel,
  resolveStorybookImageQuality,
  resolveStorybookImageModel,
  resolveStorybookStyleAnchor,
} from '../../lib/storybook-image-defaults.mjs';
import { shouldStartStoryPlan } from '../../lib/story-plan-trigger.mjs';
import { splitStoryScriptText } from '../../lib/story-script-segmentation.mjs';
import { isImageGenerationLocked } from '../../lib/image-generation-state.mjs';
import { resolveShotReferences } from '../../lib/storybook-shot-references.mjs';
import { localStorybookStages, storybookVoiceText, videoDurationForAudio } from '../../lib/local-storybook-workflow.mjs';
import { currentShotAssetSource, stripStorybookAssetBlocks } from '../../lib/storybook-asset-blocks.mjs';
import CopywritingLibraryImporter, { type CopywritingLibraryItem } from '../../components/CopywritingLibraryImporter.vue';
import {
  animationModelLabel,
  animationModelCost,
  animationModelOptions,
  buildShotVideoModelConfig,
  defaultAnimationModel,
  isRefinementRecommended,
  recommendedAnimationModel,
} from '../../lib/video-model-routing.mjs';

const workbenchProps = withDefaults(defineProps<{
  staticMode?: boolean;
  localMode?: boolean;
}>(), {
  staticMode: false,
  localMode: false,
});

type CharacterCard = {
  id: string;
  name: string;
  role: string;
  visual: string;
  personality: string;
  notes: string;
  seriesDefault?: boolean;
  identitySheetUrl?: string;
  identitySheetApproved?: boolean;
  identitySheetLoading?: boolean;
  identitySheetError?: string;
  identitySheetTaskId?: string;
  identitySheetTaskStatus?: string;
  identitySheetRefreshing?: boolean;
};

type AssetCard = {
  id: string;
  name: string;
  visual: string;
  usage: string;
  locked: boolean;
  seriesDefault?: boolean;
  referenceImageUrl?: string;
  referenceImageApproved?: boolean;
  referenceImageLoading?: boolean;
  referenceImageError?: string;
  referenceImageTaskId?: string;
  referenceImageTaskStatus?: string;
  referenceImageRefreshing?: boolean;
};

type AssetTab = 'characters' | 'scenes' | 'props' | 'costumes';
type StageKey = 'script' | 'assets' | 'shots' | 'studio' | 'animation' | 'audio' | 'upscale' | 'output' | 'publish';

type Shot = {
  firstFrameAssetIds?: string[];
  firstFrameFingerprint?: string;
  id: number;
  kind: 'opening' | 'story' | 'ending';
  english: string;
  chinese: string;
  scene: string;
  emotion: string;
  linkedAssets: string;
  prompt: string;
  imageUrl: string;
  prepared: boolean;
  imageApproved: boolean;
  imageLoading?: boolean;
  imageError?: string;
  imageRequestId?: string;
  imageTaskId?: string;
  imageTaskStatus?: string;
  imageRefreshing?: boolean;
  imageBilledAmount?: number;
  animationPrompt: string;
  animationPromptEdited?: boolean;
  animationPromptApproved?: boolean;
  videoUrl: string;
  videoApproved: boolean;
  videoLoading?: boolean;
  videoError?: string;
  videoTaskId?: string;
  videoRawTaskId?: string;
  videoStatus?: string;
  videoProgress?: number;
  videoRefreshing?: boolean;
  animationModel?: string;
  animationModelManual?: boolean;
  voiceUrl?: string;
  voiceText?: string;
  audioDuration?: number;
  audioLoading?: boolean;
  audioError?: string;
  upscaledVideoUrl?: string;
  upscaleLoading?: boolean;
  upscaleError?: string;
  duration: number;
  storyFact: string;
  storyFactEdited?: boolean;
  animationBeats: string;
  animationBeatsEdited?: boolean;
};

type AiStoryPlanShot = {
  id: number;
  kind?: Shot['kind'];
  english: string;
  chinese: string;
  scene: string;
  emotion: string;
  linked_assets?: string;
  linkedAssets?: string;
  image_prompt?: string;
  prompt?: string;
  story_fact?: string;
  storyFact?: string;
  animation_beats?: string;
  animationBeats?: string;
  recommended_edit_duration?: number;
  recommendedEditDuration?: number;
};

type AiStoryPlanAssets = {
  characters?: Array<Partial<CharacterCard>>;
  scenes?: Array<Partial<AssetCard>>;
  props?: Array<Partial<AssetCard>>;
  costumes?: Array<Partial<AssetCard>>;
};

type VideoModelWorkbenchConfig = {
  name: string;
  provider: string;
  base_url: string;
  api_key: string;
  auth_type: string;
  api_key_header: string;
  model: string;
  submit_path: string;
  query_path: string;
  image_field: string;
  image_transport: string;
  task_id_path: string;
  status_path: string;
  progress_path: string;
  video_url_path: string;
  error_path: string;
  extra_payload_json: string;
  extra_headers_json: string;
};

const storageKey = workbenchProps.localMode
  ? 'jingbei_local_storybook_video_draft_v1'
  : (workbenchProps.staticMode ? 'jingbei_static_storybook_video_draft_v1' : 'jingbei_animated_storybook_video_draft_v1');
const seriesDefaultAssetsKey = workbenchProps.localMode
  ? 'jingbei_local_storybook_series_default_assets_v1'
  : (workbenchProps.staticMode ? 'jingbei_static_storybook_series_default_assets_v1' : 'jingbei_animated_storybook_series_default_assets_v1');
const animationPromptVersion = 13;
const builtInBgm = {
  name: '快乐学英语内置 BGM',
  url: '/uploads/audios/storybook/default/happy-english-instrumental.wav',
  size: 13367084,
};
const littleFoxReferenceImages = Array.from({ length: 16 }, (_, index) => `/uploads/images/storybook/little-fox-ref/shot_${String(index + 1).padStart(3, '0')}.png`);

const defaultScript = `One day, Little Fox was tired.
Bird asked: 'What's wrong?'
'I help everyone,' said Fox.
I pushed Bunny's cart.
I picked up Bird's letter.
I carried Monkey's basket.
I help and help... I'm so tired now.
'Helping is kind,' said Bird.
But saying 'no' is okay too.
The next day.
Bunny asked: 'Push my toy box?'
He took a deep breath.
'Sorry, I need to rest.'
'That's okay! I'll ask Monkey.'
Saying 'no' is okay.
Can you be brave enough to say 'no'?`;

const translationMap: Record<string, string> = {
  'One day, Little Fox was tired.': '有一天，小狐狸累坏了。',
  "Bird asked: 'What's wrong?'": '小鸟问：“你怎么了？”',
  "'I help everyone,' said Fox.": '“我一直在帮大家。”小狐狸说。',
  "I pushed Bunny's cart.": '我帮小兔推车。',
  "I picked up Bird's letter.": '我帮小鸟捡信。',
  "I carried Monkey's basket.": '我帮小猴提篮子。',
  "I help and help... I'm so tired now.": '我帮了一次又一次，现在真的好累。',
  "'Helping is kind,' said Bird.": '小鸟说：“帮助别人很善良。”',
  "But saying 'no' is okay too.": '但是，说“不”也没关系。',
  'The next day.': '第二天。',
  "Bunny asked: 'Push my toy box?'": '小兔问：“能帮我推玩具箱吗？”',
  'He took a deep breath.': '他深深吸了一口气。',
  "'Sorry, I need to rest.'": '“对不起，我需要休息。”',
  "'That's okay! I'll ask Monkey.'": '“没关系！我去问小猴。”',
  "Saying 'no' is okay.": '说“不”也没关系。',
  "Can you be brave enough to say 'no'?": '你也能勇敢地说“不”吗？',
};

const assetTabs = [
  { key: 'characters', label: '角色' },
  { key: 'scenes', label: '场景' },
  { key: 'props', label: '道具' },
  { key: 'costumes', label: '服装' },
] as const;

const animatedStageItems = [
  { key: 'script', label: '01 脚本拆解', icon: BookOpen, desc: '正文、台词、分镜' },
  { key: 'assets', label: '02 风格资产', icon: Wand2, desc: '角色、场景、道具' },
  { key: 'shots', label: '03 分镜列表', icon: FileText, desc: '审阅提示词、生图与确认' },
  { key: 'animation', label: '04 表演动画', icon: Video, desc: '角色动作与情绪' },
  { key: 'audio', label: '05 声音字幕', icon: Volume2, desc: 'BGM、朗读、字幕' },
  { key: 'output', label: '06 组装输出', icon: PlayCircle, desc: '生成 MP4' },
  { key: 'publish', label: '07 发布素材', icon: Clapperboard, desc: '标题、简介、标签' },
] as const;

const stageItems = computed(() => workbenchProps.staticMode
  ? [
      { key: 'script', label: '01 脚本拆解', icon: BookOpen, desc: '正文、台词、分镜' },
      { key: 'assets', label: '02 风格资产', icon: Wand2, desc: '角色、场景、道具' },
      { key: 'shots', label: '03 分镜列表', icon: FileText, desc: '审阅提示词、生图与确认' },
      { key: 'audio', label: '04 声音字幕', icon: Volume2, desc: 'BGM、朗读、字幕' },
      { key: 'output', label: '05 组装输出', icon: PlayCircle, desc: '素材包与 MP4' },
      { key: 'publish', label: '06 发布素材', icon: Clapperboard, desc: '标题、简介、标签' },
    ]
  : (workbenchProps.localMode
      ? localStorybookStages.map((stage) => ({
          ...stage,
          icon: stage.key === 'audio' ? Volume2 : stage.key === 'animation' ? Video : stage.key === 'upscale' ? Maximize2 : stage.key === 'assets' ? Wand2 : stage.key === 'shots' ? FileText : stage.key === 'output' ? PlayCircle : stage.key === 'publish' ? Clapperboard : BookOpen,
        }))
      : animatedStageItems),
);

const columnName = ref('鲸贝英语故事');
const aspectRatio = ref(workbenchProps.staticMode ? '9:16 竖屏' : '16:9 横屏');
const productionMode = ref(workbenchProps.staticMode ? '静态竖版分镜图' : '首帧表演动画');
const outputPlatform = ref('抖音 / 小红书');
const scriptText = ref(defaultScript);
const materialImporterOpen = ref(false);
const importedMaterial = ref<CopywritingLibraryItem | null>(null);
const openingTitleEn = ref('Little Fox Learns to Say No');
const openingTitleCn = ref('小狐狸学会说“不”');
const endingLineEn = ref('Can you be brave enough to say "no"?');
const endingLineCn = ref('你也能勇敢地说“不”吗？');
const defaultStyleAnchor = workbenchProps.staticMode ? defaultStaticPortraitStyleAnchor : defaultAnimatedStyleAnchor;
const styleAnchor = ref(defaultStyleAnchor);
const openingTitleEnabled = ref(false);
const openingTitleText = ref('Little Fox Learns to Say No');
const openingTitleSubtext = ref('学会拒绝的小狐狸');
const openingTitleSize = ref(64);
const openingTitleColor = ref('#ffffff');
const openingTitlePosition = ref('center');
const openingTitleBgOpacity = ref(28);
const openingTitleDuration = ref(3);

const imageModel = ref(defaultStorybookImageModel);
const imageSize = ref(workbenchProps.staticMode ? '1024x1536' : '1536x1024');
const imageQuality = ref(defaultStorybookImageQuality);
const batchGenerating = ref(false);
const batchProgress = ref('');
const storyPlanning = ref(false);
const storyPlanError = ref('');
const plannedScriptFingerprint = ref('');
const videoModelOptions = [
  { value: 'grok-imagine-video', label: '云雾 Grok（对照，不推荐）' },
  { value: 'pixverse-video', label: 'pixverse-video' },
  { value: 'wan2.6-flash', label: 'ToAPIs Wan 2.6 Flash' },
  { value: 'minimax-h3-comfy', label: 'MiniMax H3' },
  { value: 'wan/v2.6/image-to-video/flash', label: 'APIZ Wan 2.6 Flash' },
  { value: 'ark/seedance-2.0', label: 'APIZ Seedance 2.0 Ark' },
  { value: 'fal-ai/bytedance/seedance/v1/lite/image-to-video', label: 'APIZ Seedance Lite' },
  { value: 'seedance', label: '火山 Seedance（自填）' },
  { value: 'custom-video', label: '自定义视频模型' },
];
const toapisWanVideoConfigDefaults: VideoModelWorkbenchConfig = {
  name: 'ToAPIs Wan 2.6 Flash',
  provider: 'toapis',
  base_url: '',
  api_key: '',
  auth_type: 'bearer',
  api_key_header: 'Authorization',
  model: 'wan2.6-flash',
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
const h3VideoConfigDefaults: VideoModelWorkbenchConfig = {
  name: 'MiniMax H3',
  provider: 'h3_comfy',
  base_url: '',
  api_key: '',
  auth_type: 'none',
  api_key_header: 'Authorization',
  model: 'minimax-h3-comfy',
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
const defaultVideoModel = h3VideoConfigDefaults.model;
const videoModel = ref(defaultVideoModel);
const videoResolution = ref('720p');
const videoDuration = ref(5);
const videoAudio = ref(false);
const animatedWanShotUnitCost = computed(() => animationModelCost(defaultAnimationModel(), videoResolution.value));
const animatedGeminiShotUnitCost = computed(() => animationModelCost('gemini_omni_flash', videoResolution.value));
const batchAnimating = ref(false);
const batchRefreshingVideos = ref(false);
const batchAnimationProgress = ref('');
const videoConfigExpanded = ref(true);
const videoPreset = ref('h3-comfy');
const videoModelConfig = ref<VideoModelWorkbenchConfig>({ ...h3VideoConfigDefaults });

const voiceId = ref('6b65084226ff45d1a3b5bacb530eff39');
const useTts = ref(true);
const bgmFile = ref<File | null>(null);
const bgmName = ref('');
const bgmFileSize = ref(0);
const bgmStoredUrl = ref('');
const bgmUploading = ref(false);
const bgmError = ref('');
const bgmVolume = ref(75);
const titlePause = ref(1);
const sentencePause = ref(0.5);
const subtitleOpacity = ref(70);
const assembling = ref(false);
const packagingAssets = ref(false);
const assembleError = ref('');
const videoUrl = ref('');
const assetPackageUrl = ref('');

const videoTitle = ref('小狐狸学会说“不”：Can you say no?');
const videoDescription = ref('一篇情绪教育 + 自我边界意识启蒙的英语小故事。孩子第一次意识到：帮助别人很好，但学会休息、学会拒绝，也很重要。');
const tags = ref('英语启蒙,英语绘本,儿童英语,情绪教育,亲子英语');
const notice = ref('');
const activeAssetTab = ref<AssetTab>('characters');
const activeStage = ref<StageKey>('script');

type SeriesDefaultAssets = {
  enabled: boolean;
  styleAnchor: string;
  characters: CharacterCard[];
  scenes: AssetCard[];
  props: AssetCard[];
  costumes: AssetCard[];
  updatedAt: string;
};

function createDefaultCharacters(): CharacterCard[] {
  return [
    { id: 'fox', name: 'Little Fox', role: '主角', visual: '橙色小狐狸，白色脸颊和白尾尖，黄色上衣，蓝色背带裤，红白格围巾，棕色小鞋。', personality: '善良、敏感、愿意帮忙，但一开始不太会拒绝。', notes: '表情要大，眼睛有情绪，整体可爱但不要塑料感。', seriesDefault: true },
    { id: 'bird', name: 'Bird', role: '引导者', visual: '小小的蓝色小鸟，圆眼睛，可以停在树枝或小狐狸身边。', personality: '温柔、关心朋友，会说出故事里的价值点。', notes: '推动“帮助别人很好，但说不也可以”的转折。' },
    { id: 'bunny', name: 'Bunny', role: '朋友', visual: '米白色小兔，绿色小外套，带一个玩具箱或小推车。', personality: '开朗，不强迫别人，被拒绝后能接受。', notes: '片尾用来证明拒绝不会破坏关系。' },
  ];
}

function createDefaultScenes(): AssetCard[] {
  return [
    { id: 'forest-path', name: '温暖森林小路', visual: '明亮森林、浅绿色草地、柔和阳光、小花和树干，有童话感但构图清晰。', usage: '主要故事场景，承担当下发生的多数分镜。', locked: true },
    { id: 'forest-bench', name: '树桩休息区', visual: '森林里的树桩或小长椅，旁边有小花和落叶，适合表现小狐狸疲惫休息。', usage: '用于疲惫、揉眼睛、朋友安慰等镜头。', locked: true },
  ];
}

function createDefaultProps(): AssetCard[] {
  return [
    { id: 'toy-cart', name: '小推车 / 玩具箱', visual: '木质小推车或玩具箱，里面有积木、小熊玩具和小车。', usage: '小兔请求小狐狸帮忙时出现。', locked: true },
    { id: 'letter', name: '小鸟的信', visual: '浅黄色信封，掉在草地上，边角圆润。', usage: '表现小狐狸帮助小鸟。', locked: true },
    { id: 'basket', name: '小猴的篮子', visual: '藤编篮子，装着水果和小物件。', usage: '表现小狐狸帮助小猴。', locked: true },
  ];
}

function createDefaultCostumes(): AssetCard[] {
  return [
    { id: 'fox-main-costume', name: '小狐狸固定服装', visual: '黄色上衣、蓝色背带裤、红白格围巾、棕色小鞋。', usage: '所有小狐狸镜头必须保持一致。', locked: true, seriesDefault: true },
    { id: 'bunny-costume', name: '小兔固定服装', visual: '绿色小外套、棕色短裤、橙色小领结。', usage: '小兔出现时保持一致。', locked: true },
  ];
}

function cloneList<T>(items: T[]): T[] {
  return JSON.parse(JSON.stringify(items || []));
}

function mergeAssetsById<T extends { id: string }>(defaultItems: T[], inferredItems: T[]): T[] {
  const merged = new Map<string, T>();
  cloneList(defaultItems).forEach((item) => {
    if (item.id) merged.set(item.id, item);
  });
  cloneList(inferredItems).forEach((item) => {
    if (item.id && !merged.has(item.id)) merged.set(item.id, item);
  });
  return Array.from(merged.values());
}

function assetText(item: { id?: string; name?: string; visual?: string }) {
  return `${item.id || ''} ${item.name || ''} ${item.visual || ''}`.toLowerCase();
}

function seriesAssetMatchesScript(item: { id?: string; name?: string; visual?: string }, script: string) {
  const source = `${assetText(item)} ${script}`.toLowerCase();
  const aliases = [
    ['fox', '小狐狸', '狐狸'],
    ['cat', 'kitten', '小猫', '猫咪'],
    ['girl', '小女孩', '女孩'],
    ['boy', '小男孩', '男孩'],
    ['crow', 'raven', '乌鸦'],
    ['bird', '小鸟'],
    ['bunny', 'rabbit', '小兔', '兔子'],
    ['monkey', '小猴', '猴子'],
  ];
  const assetAliases = aliases.filter((group) => group.some((alias) => assetText(item).includes(alias)));
  if (assetAliases.length > 0) return assetAliases.some((group) => group.some((alias) => script.toLowerCase().includes(alias)));

  const name = String(item.name || '').trim().toLowerCase();
  return name.length > 1 && script.toLowerCase().includes(name);
}

function makeAssetId(prefix: string) {
  return `${prefix}-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 7)}`;
}

function addAsset(tab: AssetTab = activeAssetTab.value) {
  if (tab === 'characters') {
    characters.value.push({
      id: makeAssetId('character'),
      name: '新角色',
      role: '配角',
      visual: '请填写角色外貌、颜色、体型和稳定特征。',
      personality: '请填写性格和表演特点。',
      notes: '',
      seriesDefault: false,
      identitySheetUrl: '',
      identitySheetApproved: false,
      identitySheetLoading: false,
      identitySheetError: '',
      identitySheetTaskId: '',
      identitySheetTaskStatus: '',
      identitySheetRefreshing: false,
    });
  } else {
    const item: AssetCard = {
      id: makeAssetId(tab.slice(0, -1) || 'asset'),
      name: tab === 'scenes' ? '新场景' : tab === 'props' ? '新道具' : '新服装',
      visual: '请填写稳定视觉特征。',
      usage: '请填写适用镜头或用途。',
      locked: true,
      seriesDefault: false,
      referenceImageUrl: '',
      referenceImageApproved: false,
      referenceImageLoading: false,
      referenceImageError: '',
      referenceImageTaskId: '',
      referenceImageTaskStatus: '',
      referenceImageRefreshing: false,
    };
    if (tab === 'scenes') scenes.value.push(item);
    if (tab === 'props') props.value.push(item);
    if (tab === 'costumes') costumes.value.push(item);
  }
  persistAssetEdits();
}

function removeAsset(tab: AssetTab, index: number) {
  if (tab === 'characters') characters.value.splice(index, 1);
  if (tab === 'scenes') scenes.value.splice(index, 1);
  if (tab === 'props') props.value.splice(index, 1);
  if (tab === 'costumes') costumes.value.splice(index, 1);
  persistAssetEdits();
}

function relevantSeriesDefaults(script: string): SeriesDefaultAssets | null {
  const profile = useSeriesDefaultAssets.value ? seriesDefaultAssets.value : null;
  if (!profile) return null;

  return {
    ...profile,
    characters: profile.characters.filter((item) => seriesAssetMatchesScript(item, script)),
    scenes: profile.scenes.filter((item) => seriesAssetMatchesScript(item, script)),
    props: profile.props.filter((item) => seriesAssetMatchesScript(item, script)),
    costumes: profile.costumes.filter((item) => seriesAssetMatchesScript(item, script)),
  };
}

function storyPlanAssetSummary() {
  // A fresh story plan must not inherit whatever happened to be open in the draft.
  // Only explicitly saved defaults that are provably mentioned in this script may be supplied.
  const defaults = relevantSeriesDefaults(scriptText.value);
  if (!defaults) return '';

  const characterText = defaults.characters.map((item) => `${item.name}: ${item.visual}; 性格: ${item.personality}`).join('\n');
  const sceneText = defaults.scenes.map((item) => `${item.name}: ${item.visual}; 用途: ${item.usage}`).join('\n');
  const propText = defaults.props.map((item) => `${item.name}: ${item.visual}; 用途: ${item.usage}`).join('\n');
  const costumeText = defaults.costumes.map((item) => `${item.name}: ${item.visual}; 用途: ${item.usage}`).join('\n');
  return `用户明确保留且与当前脚本匹配的系列资产：\n角色：${characterText}\n场景：${sceneText}\n道具：${propText}\n服装：${costumeText}`;
}

function loadSeriesDefaultAssets() {
  const raw = localStorage.getItem(seriesDefaultAssetsKey);
  if (!raw) {
    seriesDefaultAssets.value = null;
    return;
  }

  try {
    const data = JSON.parse(raw);
    seriesDefaultAssets.value = {
      enabled: data.enabled !== false,
      styleAnchor: String(data.styleAnchor || ''),
      characters: Array.isArray(data.characters) ? data.characters : [],
      scenes: Array.isArray(data.scenes) ? data.scenes : [],
      props: Array.isArray(data.props) ? data.props : [],
      costumes: Array.isArray(data.costumes) ? data.costumes : [],
      updatedAt: String(data.updatedAt || ''),
    };
    useSeriesDefaultAssets.value = seriesDefaultAssets.value.enabled;
  } catch {
    seriesDefaultAssets.value = null;
  }
}

function persistSeriesDefaultEnabled() {
  if (!seriesDefaultAssets.value) return;
  const next = {
    ...seriesDefaultAssets.value,
    enabled: useSeriesDefaultAssets.value,
  };
  seriesDefaultAssets.value = next;
  localStorage.setItem(seriesDefaultAssetsKey, JSON.stringify(next));
}

function saveCurrentAssetsAsSeriesDefault() {
  const defaultCharacters = characters.value.filter((item) => item.seriesDefault);
  const defaultScenes = scenes.value.filter((item) => item.seriesDefault);
  const defaultProps = props.value.filter((item) => item.seriesDefault);
  const defaultCostumes = costumes.value.filter((item) => item.seriesDefault);
  if (defaultCharacters.length + defaultScenes.length + defaultProps.length + defaultCostumes.length === 0) {
    showNotice('请先勾选至少一个默认资产');
    return;
  }

  const next: SeriesDefaultAssets = {
    enabled: true,
    styleAnchor: styleAnchor.value,
    characters: cloneList(defaultCharacters),
    scenes: cloneList(defaultScenes),
    props: cloneList(defaultProps),
    costumes: cloneList(defaultCostumes),
    updatedAt: new Date().toISOString(),
  };
  seriesDefaultAssets.value = next;
  useSeriesDefaultAssets.value = true;
  localStorage.setItem(seriesDefaultAssetsKey, JSON.stringify(next));
  saveDraft(false);
  showNotice('已保存为系列默认资产');
}

function clearSeriesDefaultAssets() {
  localStorage.removeItem(seriesDefaultAssetsKey);
  seriesDefaultAssets.value = null;
  useSeriesDefaultAssets.value = false;
  saveDraft(false);
  showNotice('已清除系列默认资产');
}

function hasAny(text: string, keywords: string[]) {
  const lower = text.toLowerCase();
  return keywords.some((keyword) => lower.includes(keyword.toLowerCase()));
}

function isCrowStoryContext(line = '') {
  const fullText = `${scriptText.value}\n${line}`;
  return hasAny(fullText, ['crow', 'raven', '小乌鸦', '乌鸦'])
    || (hasAny(fullText, ['cheese', '奶酪', '干酪']) && hasAny(fullText, ['tree', 'branch', '树', '树枝', 'sing', '唱歌']));
}

type CrowShotState = 'fox-has-cheese' | 'cheese-falling' | 'crow-singing' | 'cheese-in-crow-mouth' | 'praise' | 'establish' | 'generic';

type WholeStoryPlanItem = {
  storyFact: string;
  animationBeats: string;
};

function hasPositiveEvent(text: string, keywords: string[], negations: string[]) {
  const lower = text.toLowerCase();
  return keywords.some((keyword) => {
    const index = lower.indexOf(keyword.toLowerCase());
    if (index < 0) return false;
    const before = lower.slice(Math.max(0, index - 18), index);
    return !negations.some((negation) => before.includes(negation.toLowerCase()));
  });
}

function inferCrowShotState(line = '', visual = ''): CrowShotState {
  const lineOnly = line.toLowerCase();
  const visualOnly = visual.toLowerCase();

  if (hasAny(lineOnly, ['grabbed', 'picked up', 'pick up', 'took the cheese', 'takes the cheese', 'caught the cheese', 'carried the cheese', 'ran away', 'runs away', 'run away', 'running with', 'fox grabbed', 'fox picked', 'fox took', 'fox caught', '抓起', '捡起', '拿起', '接住', '带着奶酪', '叼着奶酪跑', '开始奔跑', '跑走'])) {
    return 'fox-has-cheese';
  }
  if (hasPositiveEvent(lineOnly, ['dropped', 'drop', 'fell', 'falling', 'falls', '掉落', '落下', '掉下来', '往下掉'], ['do not', 'don’t', "don't", 'not', 'no', '不要', '不能', '禁止', '避免', '不可'])) {
    return 'cheese-falling';
  }
  if (hasAny(lineOnly, ['crow sang', 'crow sings', 'crow starts to sing', 'crow started to sing', 'crow began to sing', 'crow opened', 'opened her beak', 'opened his beak', 'opened its beak', 'open beak', '乌鸦唱', '乌鸦开始唱', '乌鸦张开', '张嘴唱', '开口唱'])) {
    return 'crow-singing';
  }
  if (hasAny(lineOnly, ['beautiful voice', 'nice voice', 'good voice', 'sing beautifully', 'can you sing', 'please sing', '夸奖', '好听', '声音', '唱歌一定', '唱歌很好'])) {
    return 'praise';
  }
  if (hasAny(`${lineOnly}\n${visualOnly}`, ['held a cheese', 'hold a cheese', 'with a cheese', 'has a cheese', 'holding cheese', 'cheese in its beak', 'cheese in her beak', 'cheese in his beak', 'cheese in the crow', '嘴里叼着奶酪', '叼着奶酪', '拿着奶酪'])) {
    return 'cheese-in-crow-mouth';
  }
  if (hasAny(lineOnly, ['saw', 'see', 'look', 'tree', 'branch', '看见', '看到', '树上', '树枝'])) {
    return 'establish';
  }
  return 'generic';
}

function allowsCharacterTravel(line = '', visual = '') {
  return hasAny(`${line}\n${visual}`, ['run', 'running', 'ran', 'walk', 'walking', 'rush', 'away', 'toward', 'right side', 'left side', 'move to', 'moves to', 'step toward', '跑', '奔跑', '跑走', '走', '冲', '移动', '位移', '跑向', '走向', '向右', '向左', '离开', '奔向']);
}

function inferCharactersFromScript(text: string): CharacterCard[] {
  const result: CharacterCard[] = [];
  const push = (card: CharacterCard) => {
    if (!result.some((item) => item.id === card.id)) result.push(card);
  };

  if (hasAny(text, ['little fox', 'fox', '小狐狸', '狐狸'])) {
    push({ id: 'fox', name: 'Little Fox', role: '主角', visual: '橙色小狐狸，白色脸颊和白尾尖，体型小巧，表情机灵可爱。服装默认沿用黄色上衣、蓝色背带裤、红白格围巾、棕色小鞋，除非脚本另有要求。', personality: '聪明、会观察、会表达情绪，动作要有儿童绘本里的灵动感。', notes: '所有镜头保持五官、毛色、服装一致；不要变成写实狐狸。' });
  }
  if (hasAny(text, ['kitten', 'cat', '小猫', '猫咪'])) {
    push({ id: 'cat', name: 'Kitten', role: '角色', visual: '一只可爱的小猫，毛色、服装和体型以脚本描述为准，五官清晰，表情有动画感。', personality: '按脚本设定。', notes: '所有镜头保持毛色、五官和服装一致。' });
  }
  if (hasAny(text, ['little girl', 'girl', '小女孩', '女孩'])) {
    push({ id: 'girl', name: 'Little Girl', role: '角色', visual: '一个儿童女孩，发型、肤色、服装和年龄以脚本描述为准，五官清晰，表情有动画感。', personality: '按脚本设定。', notes: '所有镜头保持发型、服装和五官一致。' });
  }
  if (hasAny(text, ['crow', 'raven', '小乌鸦', '乌鸦'])) {
    push({ id: 'crow', name: 'Crow', role: '关键角色', visual: '黑色小乌鸦，圆眼睛，短喙，停在树枝上时轮廓清楚，可爱但不凶，羽毛有轻微蓝黑光泽。', personality: '有点骄傲、容易被夸奖打动，动作以歪头、眨眼、张嘴为主。', notes: '乌鸦嘴里有食物时要保持清楚；说话或唱歌时才张嘴。' });
  }
  if (!isCrowStoryContext(text) && hasAny(text, ['bird', '小鸟'])) {
    push({ id: 'bird', name: 'Bird', role: '朋友', visual: '小小的蓝色小鸟，圆眼睛，可以停在树枝或角色身边。', personality: '温柔、关心朋友。', notes: '只在脚本明确出现小鸟时使用。' });
  }
  if (hasAny(text, ['bunny', 'rabbit', '小兔', '兔子'])) {
    push({ id: 'bunny', name: 'Bunny', role: '朋友', visual: '米白色小兔，绿色小外套，表情开朗。', personality: '开朗、友好、不强迫别人。', notes: '只在脚本明确出现小兔时使用。' });
  }
  if (hasAny(text, ['monkey', '小猴', '猴子'])) {
    push({ id: 'monkey', name: 'Monkey', role: '朋友', visual: '棕色小猴，圆脸，大眼睛，动作活泼。', personality: '活泼、友好、有点冒失。', notes: '只在脚本明确出现小猴时使用。' });
  }

  return result.length > 0 ? result : [{ id: 'story-protagonist', name: '故事主角', role: '待 AI 确认', visual: '请依据新脚本识别主角的外貌、服装、年龄与稳定特征。', personality: '请依据新脚本确认。', notes: 'AI 故事计划生成后会用实际角色资产替换。' }];
}

function inferScenesFromScript(text: string): AssetCard[] {
  const inferred: AssetCard[] = [];
  if (hasAny(text, ['forest', 'woods', '树林', '森林'])) {
    inferred.push({ id: 'storybook-forest', name: '绘本森林', visual: '温暖明亮的儿童绘本森林，背景柔和低对比，角色轮廓清晰，适合横屏分镜。', usage: '作为故事主场景，承载多数角色互动。', locked: true });
  }
  if (hasAny(text, ['crow', 'raven', '小乌鸦', '乌鸦', 'tree', 'branch', '树枝', '大树'])) {
    inferred.push({ id: 'tree-branch', name: '大树枝头', visual: '一棵结实的大树，树枝横向伸出，能让乌鸦停在上面；背景保持简洁，不抢角色。', usage: '乌鸦站在树枝上、狐狸在树下说话的核心场景。', locked: true });
  }
  if (hasAny(text, ['rest', 'tired', '累', '休息'])) {
    inferred.push({ id: 'rest-area', name: '森林休息区', visual: '森林里的树桩或小长椅，旁边有小花和落叶，适合表现疲惫和安慰。', usage: '用于疲惫、休息、情绪转折镜头。', locked: true });
  }
  return inferred.length > 0 ? inferred : [{ id: 'story-main-scene', name: '故事主场景', visual: '请依据新脚本识别主场景、空间结构和关键环境物。', usage: 'AI 故事计划生成后会用实际场景资产替换。', locked: true }];
}

function inferPropsFromScript(text: string): AssetCard[] {
  const propsList: AssetCard[] = [];
  const push = (card: AssetCard) => {
    if (!propsList.some((item) => item.id === card.id)) propsList.push(card);
  };
  if (hasAny(text, ['cheese', '奶酪', '干酪'])) push({ id: 'cheese', name: '奶酪', visual: '一小块金黄色奶酪，形状清楚，能被乌鸦叼在嘴里，也能从树上掉落。', usage: '狐狸和乌鸦故事的关键道具。', locked: true });
  if (hasAny(text, ['meat', '肉', '食物'])) push({ id: 'food-piece', name: '食物', visual: '一小块适合乌鸦叼着的食物，形状简单清楚，不要血腥。', usage: '狐狸想得到的关键道具。', locked: true });
  if (hasAny(text, ['letter', '信'])) push({ id: 'letter', name: '信封', visual: '浅黄色信封，边角圆润。', usage: '脚本中出现信件时使用。', locked: true });
  if (hasAny(text, ['cart', 'toy box', '小推车', '玩具箱'])) push({ id: 'toy-cart', name: '小推车 / 玩具箱', visual: '木质小推车或玩具箱，里面有积木、小熊玩具和小车。', usage: '脚本中出现推车或玩具箱时使用。', locked: true });
  if (hasAny(text, ['basket', '篮子'])) push({ id: 'basket', name: '篮子', visual: '藤编篮子，装着水果和小物件。', usage: '脚本中出现篮子时使用。', locked: true });
  return propsList;
}

function inferCostumesFromScript(text: string): AssetCard[] {
  const costumeList: AssetCard[] = [];
  if (hasAny(text, ['little fox', 'fox', '小狐狸', '狐狸'])) costumeList.push({ id: 'fox-main-costume', name: '小狐狸固定服装', visual: '黄色上衣、蓝色背带裤、红白格围巾、棕色小鞋。', usage: '所有小狐狸镜头必须保持一致。', locked: true });
  if (hasAny(text, ['bunny', 'rabbit', '小兔', '兔子'])) costumeList.push({ id: 'bunny-costume', name: '小兔固定服装', visual: '绿色小外套、棕色短裤、橙色小领结。', usage: '小兔出现时保持一致。', locked: true });
  return costumeList;
}

const characters = ref<CharacterCard[]>(createDefaultCharacters());
const scenes = ref<AssetCard[]>(createDefaultScenes());
const props = ref<AssetCard[]>(createDefaultProps());
const costumes = ref<AssetCard[]>(createDefaultCostumes());
const useSeriesDefaultAssets = ref(true);
const seriesDefaultAssets = ref<SeriesDefaultAssets | null>(null);
const shots = ref<Shot[]>([]);
const selectedShotId = ref(1);
const draftReady = ref(false);
const draftFileInput = ref<HTMLInputElement | null>(null);
let draftSaveTimer = 0;

const selectedShot = computed(() => shots.value.find((item) => item.id === selectedShotId.value) || shots.value[0]);
const preparedCount = computed(() => shots.value.filter((item) => item.prepared).length);
const imageApprovedCount = computed(() => shots.value.filter((item) => item.imageApproved).length);
const videoApprovedCount = computed(() => shots.value.filter((item) => item.videoApproved).length);
const audioReadyCount = computed(() => shots.value.filter((item) => Boolean(item.voiceUrl)).length);
const upscaleReadyCount = computed(() => shots.value.filter((item) => Boolean(item.upscaledVideoUrl)).length);
const totalDuration = computed(() => Math.round(shots.value.reduce((sum, item) => sum + item.duration, 0)));
const readyForStaticCompose = computed(() => shots.value.length > 0 && imageApprovedCount.value === shots.value.length);
const readyForAnimatedCompose = computed(() => readyForStaticCompose.value && videoApprovedCount.value === shots.value.length);
const readyForOutput = computed(() => workbenchProps.localMode
  ? readyForAnimatedCompose.value && upscaleReadyCount.value === shots.value.length
  : (workbenchProps.staticMode ? readyForStaticCompose.value : readyForAnimatedCompose.value));
const currentAssetList = computed(() => {
  if (activeAssetTab.value === 'scenes') return scenes.value;
  if (activeAssetTab.value === 'props') return props.value;
  if (activeAssetTab.value === 'costumes') return costumes.value;
  return [];
});
const seriesDefaultAssetCount = computed(() => {
  const profile = seriesDefaultAssets.value;
  if (!profile) return 0;
  return profile.characters.length + profile.scenes.length + profile.props.length + profile.costumes.length;
});
const tagsList = computed(() =>
  tags.value
    .split(/[,锛孿s]+/)
    .map((item) => item.trim())
    .filter(Boolean),
);

function normalizeVideoModel(model: any) {
  const value = String(model || '').trim();
  return videoModelOptions.some((item) => item.value === value) ? value : defaultVideoModel;
}

function videoAspectRatioValue() {
  if (aspectRatio.value.includes('9:16')) return '9:16';
  if (aspectRatio.value.includes('1:1')) return '1:1';
  return '16:9';
}

function videoModelPayload() {
  return {
    ...h3VideoConfigDefaults,
    base_url: '',
    api_key: '',
    model: defaultVideoModel,
  };
}

function shotVideoRoute(shot: Shot) {
  return buildShotVideoModelConfig(workbenchProps.localMode ? 'minimax-h3-comfy' : (shot.animationModel || defaultAnimationModel()), {
    resolution: workbenchProps.localMode ? '720p' : videoResolution.value,
    duration: workbenchProps.localMode ? shot.duration : videoDuration.value,
  });
}

function withH3UnavailableHint(message: string, model?: string) {
  const activeModel = model || defaultAnimationModel();
  const hint = activeModel === 'minimax-h3-comfy'
    ? (workbenchProps.localMode ? '；请确认本机 ComfyUI 已启动并可访问 127.0.0.1:8188' : '；MiniMax H3 依赖云端模型服务，如不能使用，请联系管理员开机')
    : '';
  return hint && !message.includes(hint.replace(/^；/, '')) ? `${message}${hint}` : message;
}

function shotAnimationModelLabel(shot: Shot) {
  return animationModelLabel(shot.animationModel || defaultAnimationModel());
}

function shotRefinementRecommended(shot: Shot) {
  return isRefinementRecommended(shot);
}

function ensureShotAnimationModel(shot: Shot, force = false) {
  if (workbenchProps.localMode) {
    shot.animationModel = 'minimax-h3-comfy';
    shot.animationModelManual = false;
    return;
  }
  if (!shot.animationModel || force) {
    shot.animationModel = defaultAnimationModel();
  }
}

function onShotAnimationModelChange(shot: Shot, value: string) {
  shot.animationModel = value;
  shot.animationModelManual = true;
  saveDraft(false);
}

function removeAudioFromExtraPayload(json: string) {
  const raw = String(json || '').trim();
  if (!raw) return '';
  try {
    const parsed = JSON.parse(raw);
    if (!parsed || Array.isArray(parsed) || typeof parsed !== 'object') return raw;
    delete parsed.audio;
    return Object.keys(parsed).length > 0 ? JSON.stringify(parsed) : '';
  } catch {
    return raw;
  }
}

function normalizeCurrentVideoModelConfig() {
  const provider = String(videoModelConfig.value.provider || '').trim();
  const model = String(videoModelConfig.value.model || videoModel.value || '').trim();
  if (provider === 'toapis' || model === 'wan2.6-flash') {
    videoModelConfig.value.provider = 'toapis';
    videoModelConfig.value.model = 'wan2.6-flash';
    videoModelConfig.value.submit_path = '/videos/generations';
    videoModelConfig.value.query_path = '/videos/generations/{task_id}';
    videoModelConfig.value.image_field = 'image_urls';
    videoModelConfig.value.image_transport = 'upload_to_toapis';
    videoModelConfig.value.task_id_path = 'id';
    videoModelConfig.value.status_path = 'status';
    videoModelConfig.value.progress_path = 'progress';
    videoModelConfig.value.video_url_path = 'result.data.0.url';
    videoModelConfig.value.error_path = 'error.message';
    videoModelConfig.value.extra_payload_json = removeAudioFromExtraPayload(videoModelConfig.value.extra_payload_json) || '{"watermark":false}';
  }
  if (provider === 'h3_comfy' || model === 'minimax-h3-comfy') {
    videoModelConfig.value.provider = 'h3_comfy';
    videoModelConfig.value.model = 'minimax-h3-comfy';
    videoModelConfig.value.auth_type = 'none';
    videoModelConfig.value.submit_path = '/prompt';
    videoModelConfig.value.query_path = '/history/{task_id}';
    videoModelConfig.value.image_field = 'image';
    videoModelConfig.value.image_transport = 'data_url';
    videoModelConfig.value.task_id_path = 'prompt_id';
    videoModelConfig.value.status_path = 'status';
    videoModelConfig.value.progress_path = 'progress';
    videoModelConfig.value.video_url_path = 'video_url';
    videoModelConfig.value.error_path = 'error';
    videoModelConfig.value.extra_payload_json = '';
  }
  if (
    provider === 'apiz'
    || model === 'wan/v2.6/image-to-video/flash'
    || model === 'ark/seedance-2.0'
    || model === 'fal-ai/bytedance/seedance/v1/lite/image-to-video'
  ) {
    videoModelConfig.value.provider = 'apiz';
    videoModelConfig.value.submit_path = '/api/v3/tasks/create';
    videoModelConfig.value.query_path = '/api/v3/tasks/query';
    videoModelConfig.value.image_field = 'image_url';
    videoModelConfig.value.image_transport = 'upload_to_apiz';
    videoModelConfig.value.task_id_path = 'task_id';
    videoModelConfig.value.status_path = 'status';
    videoModelConfig.value.progress_path = 'progress';
    videoModelConfig.value.video_url_path = 'result.video_url';
    videoModelConfig.value.error_path = 'error';
    videoModelConfig.value.extra_payload_json = removeAudioFromExtraPayload(videoModelConfig.value.extra_payload_json);
  }
  videoAudio.value = false;
}

function applyVideoPreset(preset: string) {
  const currentApiKey = videoModelConfig.value.api_key;
  const currentBaseUrl = videoModelConfig.value.base_url;
  const presets: Record<string, Partial<VideoModelWorkbenchConfig> & { videoModel: string }> = {
    'yunwu-grok': {
      videoModel: 'grok-imagine-video',
      name: '云雾 Grok 对照',
      provider: 'yunwu',
      model: 'grok-imagine-video',
      submit_path: '/video/generations',
      query_path: '/video/generations/{task_id}',
      image_field: 'image,image_urls',
      image_transport: 'data_url',
      task_id_path: 'data.id',
      status_path: 'data.status',
      progress_path: 'data.progress',
      video_url_path: 'data.video_url',
      error_path: 'error.message',
    },
    'yunwu-pixverse': {
      videoModel: 'pixverse-video',
      name: '云雾 PixVerse',
      provider: 'yunwu',
      model: 'pixverse-video',
      submit_path: '/video/generations',
      query_path: '/video/generations/{task_id}',
      image_field: 'image,image_urls',
      image_transport: 'data_url',
      task_id_path: 'data.id',
      status_path: 'data.status',
      progress_path: 'data.progress',
      video_url_path: 'data.video_url',
      error_path: 'error.message',
    },
    'toapis-wan': {
      videoModel: 'wan2.6-flash',
      ...toapisWanVideoConfigDefaults,
    },
    'h3-comfy': {
      videoModel: 'minimax-h3-comfy',
      ...h3VideoConfigDefaults,
    },
    'apiz-wan': {
      videoModel: 'wan/v2.6/image-to-video/flash',
      name: 'APIZ Wan 2.6 Flash',
      provider: 'apiz',
      model: 'wan/v2.6/image-to-video/flash',
      base_url: '',
      api_key: '',
      submit_path: '/api/v3/tasks/create',
      query_path: '/api/v3/tasks/query',
      image_field: 'image_url',
      image_transport: 'upload_to_apiz',
      task_id_path: 'task_id',
      status_path: 'status',
      progress_path: 'progress',
      video_url_path: 'result.video_url',
      error_path: 'error',
    },
    'apiz-seedance-2': {
      videoModel: 'ark/seedance-2.0',
      name: 'APIZ Seedance 2.0 Ark',
      provider: 'apiz',
      model: 'ark/seedance-2.0',
      base_url: '',
      api_key: '',
      submit_path: '/api/v3/tasks/create',
      query_path: '/api/v3/tasks/query',
      image_field: 'image_url',
      image_transport: 'upload_to_apiz',
      task_id_path: 'task_id',
      status_path: 'status',
      progress_path: 'progress',
      video_url_path: 'result.video_url',
      error_path: 'error',
    },
    'apiz-seedance-lite': {
      videoModel: 'fal-ai/bytedance/seedance/v1/lite/image-to-video',
      name: 'APIZ Seedance Lite',
      provider: 'apiz',
      model: 'fal-ai/bytedance/seedance/v1/lite/image-to-video',
      base_url: '',
      api_key: '',
      submit_path: '/api/v3/tasks/create',
      query_path: '/api/v3/tasks/query',
      image_field: 'image_url',
      image_transport: 'upload_to_apiz',
      task_id_path: 'task_id',
      status_path: 'status',
      progress_path: 'progress',
      video_url_path: 'result.video_url',
      error_path: 'error',
    },
    'volcengine-seedance': {
      videoModel: 'seedance',
      name: '火山 Seedance',
      provider: 'custom',
      model: 'seedance',
      submit_path: '/video/generations',
      query_path: '/video/generations/{task_id}',
      image_field: 'image_url',
      image_transport: 'url',
      task_id_path: 'id',
      status_path: 'status',
      progress_path: 'progress',
      video_url_path: 'video_url',
      error_path: 'error.message',
    },
    custom: {
      videoModel: 'custom-video',
      name: '自定义视频模型',
      provider: 'custom',
      model: videoModelConfig.value.model || 'custom-video',
    },
  };
  const next = presets[preset] || presets['h3-comfy'];
  const keepManualEndpoint = preset === 'volcengine-seedance' || preset === 'custom';
  videoModel.value = next.videoModel;
  videoModelConfig.value = {
    ...videoModelConfig.value,
    ...next,
    api_key: keepManualEndpoint ? currentApiKey : '',
    base_url: keepManualEndpoint ? currentBaseUrl : '',
  };
  normalizeCurrentVideoModelConfig();
  saveDraft(false);
}

function syncModelConfigModel() {
  videoModelConfig.value.model = videoModel.value;
  normalizeCurrentVideoModelConfig();
  saveDraft(false);
}

function stageStatus(key: StageKey) {
  if (key === 'script') return shots.value.length > 0 ? '已拆解' : '待拆解';
  if (key === 'assets') return styleAnchor.value.trim() && characters.value.length > 0 ? '已配置' : '待配置';
  if (key === 'shots') return imageApprovedCount.value === shots.value.length && shots.value.length > 0 ? '已确认' : `${imageApprovedCount.value}/${shots.value.length || 0}`;
  if (key === 'studio') return imageApprovedCount.value === shots.value.length && shots.value.length > 0 ? '已确认' : `${imageApprovedCount.value}/${shots.value.length || 0}`;
  if (key === 'animation') return videoApprovedCount.value === shots.value.length && shots.value.length > 0 ? '已确认' : `${videoApprovedCount.value}/${shots.value.length || 0}`;
  if (key === 'audio') return workbenchProps.localMode ? `${audioReadyCount.value}/${shots.value.length || 0}` : (bgmStoredUrl.value || bgmFile.value ? '有 BGM' : '可选');
  if (key === 'upscale') return upscaleReadyCount.value === shots.value.length && shots.value.length > 0 ? '已完成' : `${upscaleReadyCount.value}/${shots.value.length || 0}`;
  if (key === 'output') return videoUrl.value ? '已生成' : '待生成';
  return videoTitle.value.trim() ? '已准备' : '待填写';
}

function showNotice(message: string) {
  notice.value = message;
  window.setTimeout(() => {
    if (notice.value === message) notice.value = '';
  }, 1800);
}

function scheduleAutoSave() {
  if (!draftReady.value) return;
  window.clearTimeout(draftSaveTimer);
  draftSaveTimer = window.setTimeout(() => saveDraft(false), 600);
}

function splitScript(text: string) {
  return splitStoryScriptText(text);
}

function inferChineseSubtitle(line: string) {
  const exact = translationMap[line];
  if (exact) return exact;

  const lower = line.toLowerCase().trim();
  const normalized = lower.replace(/[“”"]/g, "'").replace(/\s+/g, ' ');

  if (normalized.includes('fox') && normalized.includes('saw') && normalized.includes('crow')) return '小狐狸看见乌鸦在树上。';
  if (normalized.includes('crow') && normalized.includes('held') && normalized.includes('cheese')) return '小乌鸦叼着一块奶酪。';
  if (normalized.includes('beautiful') && normalized.includes('voice')) return '你的声音一定很好听。';
  if (normalized.includes('please') && normalized.includes('sing')) return '请你唱一首歌吧。';
  if (normalized.includes('crow') && (normalized.includes('sang') || normalized.includes('opened'))) return '小乌鸦张开嘴唱了起来。';
  if (normalized.includes('cheese') && (normalized.includes('fell') || normalized.includes('dropped') || normalized.includes('drop'))) return '奶酪从树上掉了下来。';
  if (normalized.includes('fox') && (normalized.includes('grabbed') || normalized.includes('picked up') || normalized.includes('took')) && normalized.includes('cheese')) return '小狐狸抓起奶酪。';
  if (normalized.includes('fox') && (normalized.includes('ran away') || normalized.includes('runs away') || normalized.includes('run away'))) return '小狐狸带着奶酪跑开了。';
  if (normalized.includes('crow') && (normalized.includes('sad') || normalized.includes('sorry'))) return '小乌鸦后悔极了。';
  if (normalized.includes('fox') && normalized.includes('smiled')) return '小狐狸笑了。';

  return line;
}

function estimateDuration(text: string, kind: Shot['kind']) {
  if (kind === 'opening' || kind === 'ending') return 3.5;
  return Math.max(2.8, Math.min(5.5, text.replace(/[^\w]/g, '').length / 8 + 1.3));
}

function normalizeRecommendedEditDuration(value: unknown, fallback = 4) {
  const duration = Number(value);
  if (duration === 4 || duration === 5) return duration;
  return fallback;
}

/* disabled: corrupted helper block kept for reference during recovery
function inferScene(line: string, index: number) {
  const lower = line.toLowerCase();
  if (lower.includes('tired')) return '灏忕嫄鐙哥珯鍦ㄦ俯鏆栨．鏋楀皬璺笂锛屼綆鐫€澶达紝鐪肩潧鏈夌偣鍥帮紝鍍忓垰鍒氬府瀹屽緢澶氬繖銆傝鑹蹭富浣撳崰鐢婚潰杈冨ぇ锛岃〃鎯呮竻妤氥€?;
  if (lower.includes('what') || lower.includes('bird asked')) return '灏忛笩鍋滃湪鏍戞灊涓婏紝杞昏交浣庡ご鐪嬪悜灏忕嫄鐙革紝灏忕嫄鐙告姮澶村洖搴旓紝鐢婚潰娓╂煍瀹夐潤銆?;
  if (lower.includes('everyone')) return '灏忕嫄鐙告憡寮€灏忔墜锛岃韩杈规诞鐜板嚑涓贰娣＄殑鍥炲繂鐢婚潰锛岃〃杈惧畠涓€鐩村湪甯湅鍙嬨€?;
  if (lower.includes('bunny') && lower.includes('cart')) return '灏忕嫄鐙哥敤鍔涙帹鐫€灏忓厰鐨勫皬鎺ㄨ溅锛屽皬鍏斿湪鏃佽竟鎸ユ墜鎰熻阿锛屽姩浣滆嚜鐒讹紝涓嶅じ寮犮€?;
  if (lower.includes('letter')) return '灏忕嫄鐙稿集鑵版崱璧蜂竴灏佽惤鍦ㄨ崏鍦颁笂鐨勪俊锛屽皬楦熷湪鏃佽竟鐒︽€ュ張鎰熸縺銆?;
  if (lower.includes('monkey') && lower.includes('basket')) return '灏忕嫄鐙告姳鐫€姣旇嚜宸辫繕澶х殑绡瓙锛岃繙澶勫皬鐚存湁鐐逛笉濂芥剰鎬濄€?;
  if (lower.includes('help and help')) return '灏忕嫄鐙稿潗鍦ㄦ爲妗╂梺鎻夌溂鐫涳紝鑲╄唨鏀炬澗涓嬫潵锛屾槑鏄剧疮鍧忎簡銆?;
  if (lower.includes('helping is kind')) return '灏忛笩闈犺繎灏忕嫄鐙革紝鐢婚潰鍍忔湅鍙嬩箣闂磋鐪熻璇濓紝妫灄鍏夌嚎鏌斿拰銆?;
  if (lower.includes('no') && lower.includes('okay')) return '灏忕嫄鐙哥湅鐫€灏忛笩锛岃〃鎯呬粠濮斿眻鎱㈡參鍙樻垚鐞嗚В锛屾．鏋楀厜绾挎洿鏄庝寒銆?;
  if (lower.includes('next day')) return '绗簩澶╂竻鏅紝妫灄闃冲厜娲掍笅鏉ワ紝灏忕嫄鐙镐粠灏忓眿鏃佽蛋鍑烘潵銆?;
  if (lower.includes('toy box')) return '灏忓厰鎺ㄧ潃鐜╁叿绠辨潵鍒板皬鐙愮嫺闈㈠墠锛屾湡寰呭湴闂畠鑳戒笉鑳藉府蹇欍€?;
  if (lower.includes('deep breath')) return '灏忕嫄鐙搁棴涓婄溂鐫涙繁鍛煎惛锛屽弻鎵嬫斁鍦ㄨ兏鍓嶏紝鍑嗗鍕囨暍琛ㄨ揪銆?;
  if (lower.includes('sorry')) return '灏忕嫄鐙告俯鍜屽湴瀵瑰皬鍏旇璇濓紝琛ㄦ儏璁ょ湡浣嗕笉瀹虫€曘€?;
  if (lower.includes("that's okay")) return '灏忓厰绗戠潃鎽嗘憜鎵嬶紝灏忕嫄鐙告儕鍠滃湴鍙戠幇鏈嬪弸骞舵病鏈夌敓姘斻€?;
  return `妫灄缁樻湰鍦烘櫙涓殑绗?${index + 1} 涓暅澶达紝灏忕嫄鐙稿拰鏈嬪弸鑷劧浜掑姩锛岀敾闈㈡俯鏆栨竻鏅般€俙;
}

function inferEmotion(line: string) {
  const lower = line.toLowerCase();
  if (lower.includes('tired') || lower.includes('so tired')) return '鐤叉儷銆佸灞堛€侀渶瑕佷紤鎭?;
  if (lower.includes('deep breath')) return '绱у紶浣嗛紦璧峰媷姘?;
  if (lower.includes('sorry')) return '娓╁拰銆佸潥瀹?;
  if (lower.includes("that's okay")) return '杞绘澗銆佽鎺ョ撼';
  if (lower.includes('no')) return '鐞嗚В杈圭晫銆佽瀹夋叞';
  if (lower.includes('help')) return '鍠勮壇銆佸姫鍔?;
  return '娓╂殩銆佺鐪熴€佽嚜鐒?;
}

function assetSummary() {
  const characterText = characters.value.map((item) => `${item.name}: ${item.visual}; 鎬ф牸: ${item.personality}`).join('\n');
  const sceneText = scenes.value.map((item) => `${item.name}: ${item.visual}; 鐢ㄩ€? ${item.usage}`).join('\n');
  const propText = props.value.map((item) => `${item.name}: ${item.visual}; 鐢ㄩ€? ${item.usage}`).join('\n');
  const costumeText = costumes.value.map((item) => `${item.name}: ${item.visual}; 鐢ㄩ€? ${item.usage}`).join('\n');
  return `瑙掕壊璧勪骇:\n${characterText}\n\n鍦烘櫙璧勪骇:\n${sceneText}\n\n閬撳叿璧勪骇:\n${propText}\n\n鏈嶈璧勪骇:\n${costumeText}`;
}

function inferLinkedAssets(line: string, kind: Shot['kind']) {
  const lower = line.toLowerCase();
  const linked = ['Little Fox', '娓╂殩妫灄灏忚矾', '灏忕嫄鐙稿浐瀹氭湇瑁?];
  if (kind === 'opening' || kind === 'ending') linked.push('Bird', 'Bunny');
  if (lower.includes('bird') || lower.includes('letter')) linked.push('Bird', '灏忛笩鐨勪俊');
  if (lower.includes('bunny') || lower.includes('cart') || lower.includes('toy box')) linked.push('Bunny', '灏忔帹杞?/ 鐜╁叿绠?, '灏忓厰鍥哄畾鏈嶈');
  if (lower.includes('basket') || lower.includes('monkey')) linked.push('灏忕尨鐨勭瀛?);
  if (lower.includes('tired') || lower.includes('help and help')) linked.push('鏍戞々浼戞伅鍖?);
  return Array.from(new Set(linked)).join('銆?);
}

function buildPrompt(line: string, scene: string, emotion: string, linkedAssets: string, kind: Shot['kind']) {
  const kindText = kind === 'opening' ? '鐗囧ご闀滃ご' : kind === 'ending' ? '鐗囧熬闀滃ご' : '鏁呬簨鍒嗛暅';
  return `${kindText}
鐢婚潰鎻忚堪锛?{scene}
鎯呯华锛?{emotion}
鍏宠仈璧勪骇锛?{linkedAssets}

${assetSummary()}

鐢婚潰椋庢牸锛?{styleAnchor.value}
鏈暅澶村彴璇嶏細${line}

鐢熸垚瑕佹眰锛氬彧鐢熸垚鐢婚潰锛屼笉瑕佸湪鍥剧墖涓坊鍔犱换浣曟枃瀛椼€佸瓧骞曘€乴ogo銆佹按鍗版垨涔辩爜銆傛í灞忔瀯鍥撅紝涓讳綋娓呮锛屽悗缁細缁熶竴娣诲姞瀛楀箷銆俙;
}

function buildAnimationPrompt(shot: Pick<Shot, 'english' | 'scene' | 'emotion' | 'kind'>) {
  const subjectAction = shot.english || shot.scene;
  return [
    '鎶婅繖寮犲効绔ョ粯鏈垎闀滃浘鍋氭垚娓╂煍銆佺紦鎱€佽嚜鐒剁殑杞诲姩鐢汇€?,
    `鏈暅澶村彴璇嶏細${subjectAction}`,
    `鐢婚潰鎯呯华锛?{shot.emotion}`,
    '鍔ㄤ綔瑕佹眰锛氳鑹插彧鍋氬皬骞呭姩浣滐紝渚嬪鐪ㄧ溂銆佽交寰懠鍚搞€佸ご閮ㄨ交杞讳笅鍨傛垨鎶捣銆佹墜閮ㄧ粏寰姩浣滐紱妫灄鑳屾櫙鍙互鏈夎交寰鍚规爲鍙躲€佸厜褰辩紦鎱㈠彉鍖栥€?,
    '闀滃ご瑕佹眰锛氶潪甯歌交寰殑鎺ㄨ繎鎴栨í绉诲嵆鍙紝涓嶈蹇€熸憞鏅冿紝涓嶈澶у箙鍙樺舰锛屼笉瑕佹敼鍙樿鑹叉湇瑁呫€佷簲瀹樺拰鏋勫浘銆?,
    '椋庢牸瑕佹眰锛氫繚鎸佸師鍥剧殑鍎跨缁樻湰鎵嬬粯璐ㄦ劅銆佽疆寤撴竻鏅般€佹俯鏆栨不鎰堬紝涓嶈鍙樻垚鍐欏疄銆?D銆佹暟瀛楁极鐢绘垨澶稿紶鍔ㄧ敾銆?,
    '瀛楀箷鍜屾枃瀛楋細涓嶈鍦ㄨ棰戠敾闈㈤噷鐢熸垚浠讳綍鏂囧瓧銆乴ogo銆佹按鍗版垨涔辩爜锛屽悗鏈熶細缁熶竴鍔犲瓧骞曘€?,
  ].join('\n');
}

function createShot(id: number, kind: Shot['kind'], english: string, chinese: string, index: number): Shot {
  const scene = kind === 'opening'
    ? '鐗囧ご鐢婚潰锛屽皬鐙愮嫺绔欏湪妫灄鍏ュ彛锛岀敾闈㈢暀鍑哄共鍑€鍖哄煙鐢ㄤ簬鍚庢湡鏀炬爣棰橈紝鏁翠綋鍙埍涓旀湁鏁呬簨鎰熴€?
    : kind === 'ending'
      ? '鐗囧熬鐢婚潰锛屽皬鐙愮嫺鍜屾湅鍙嬩滑鍦ㄦ．鏋楀皬璺笂寰瑧鎸ユ墜锛岀敾闈㈡俯鏌旀敹鏉燂紝閫傚悎鎻愬嚭浜掑姩闂銆?
      : inferScene(english, index);
  const emotion = kind === 'opening' ? '濂藉銆佹俯鏆栥€佸紩鍑烘晠浜? : kind === 'ending' ? '娌绘剤銆侀紦鍔便€佽交鏉? : inferEmotion(english);
  const linkedAssets = inferLinkedAssets(english, kind);

  return {
    id,
    kind,
    english,
    chinese,
    scene,
    emotion,
    linkedAssets,
    prompt: buildPrompt(english, scene, emotion, linkedAssets, kind),
    imageUrl: '',
    prepared: false,
    imageApproved: false,
    imageLoading: false,
    imageError: '',
    animationPrompt: buildAnimationPrompt({ english, scene, emotion, kind }),
    videoUrl: '',
    videoApproved: false,
    videoLoading: false,
    videoError: '',
    videoTaskId: '',
    videoStatus: '',
    videoProgress: 0,
    videoRefreshing: false,
    duration: estimateDuration(english, kind),
  };
}

*/

function inferScene(line: string, index: number) {
  const lower = line.toLowerCase();
  const crowContext = isCrowStoryContext(line);
  if (crowContext && hasAny(lower, ['crow', 'raven', '乌鸦', 'bird', '小鸟', 'tree', 'branch', '树', '树枝', 'cheese', '奶酪', 'sing', '唱歌', 'voice', '声音', 'saw'])) {
    if (lower.includes('cheese') || lower.includes('奶酪') || lower.includes('food') || lower.includes('食物') || lower.includes('meat') || lower.includes('肉')) {
      return '小乌鸦停在大树枝头，嘴里叼着一小块食物或奶酪；小狐狸站在树下抬头看着它，画面干净，角色轮廓清楚。';
    }
    if (lower.includes('saw') || lower.includes('tree') || lower.includes('branch') || lower.includes('树')) {
      return '小狐狸站在大树下抬头看见树枝上的小乌鸦；小乌鸦通体黑色，圆眼睛，短喙，嘴里叼着一小块金黄色奶酪，两个角色都清楚可见。';
    }
    if (lower.includes('sing') || lower.includes('唱') || lower.includes('open') || lower.includes('张嘴')) {
      return '小乌鸦在树枝上被夸得开心，微微张开嘴准备唱歌；小狐狸在树下露出期待的表情。';
    }
    return '小乌鸦站在大树枝头，小狐狸在树下与它互动，森林背景柔和，突出两个角色的表情。';
  }
  if (lower.includes('cheese') || lower.includes('奶酪')) return '一小块金黄色奶酪从树枝附近掉落，小狐狸在树下抬头或伸手，画面表现故事转折但保持温和可爱。';
  if (lower.includes('tired')) return '小狐狸站在温暖森林小路上，低着头，眼睛有点困，像刚刚帮完很多忙。角色主体占画面较大，表情清楚。';
  if (lower.includes('what') || lower.includes('bird asked')) return '小鸟停在树枝上，轻轻低头看向小狐狸，小狐狸抬头回应，画面温柔安静。';
  if (lower.includes('everyone')) return '小狐狸摊开小手，身边浮现几个淡淡的回忆画面，表达它一直在帮朋友。';
  if (lower.includes('bunny') && lower.includes('cart')) return '小狐狸用力推着小兔的小推车，小兔在旁边挥手感谢，动作自然，不夸张。';
  if (lower.includes('letter')) return '小狐狸弯腰捡起一封落在草地上的信，小鸟在旁边焦急又感激。';
  if (lower.includes('monkey') && lower.includes('basket')) return '小狐狸抱着比自己还大的篮子，远处小猴有点不好意思。';
  if (lower.includes('help and help')) return '小狐狸坐在树桩旁揉眼睛，肩膀放松下来，明显累坏了。';
  if (lower.includes('helping is kind')) return '小鸟靠近小狐狸，像朋友之间认真说话，森林光线柔和。';
  if (lower.includes('no') && lower.includes('okay')) return '小狐狸看着小鸟，表情从委屈慢慢变成理解，森林光线更明亮。';
  if (lower.includes('next day')) return '第二天清晨，森林阳光洒下来，小狐狸从小屋旁走出来。';
  if (lower.includes('toy box')) return '小兔推着玩具箱来到小狐狸面前，期待地问它能不能帮忙。';
  if (lower.includes('deep breath')) return '小狐狸闭上眼睛深呼吸，双手放在胸前，准备勇敢表达。';
  if (lower.includes('sorry')) return '小狐狸温和地对小兔说话，表情认真但不害怕。';
  if (lower.includes("that's okay")) return '小兔笑着摆摆手，小狐狸惊喜地发现朋友并没有生气。';
  return `森林绘本场景中的第 ${index + 1} 个镜头，小狐狸和朋友自然互动，画面温暖清晰。`;
}

function inferEmotion(line: string) {
  const lower = line.toLowerCase();
  if (lower.includes('tired') || lower.includes('so tired')) return '疲惫、委屈、需要休息';
  if (lower.includes('deep breath')) return '紧张但鼓起勇气';
  if (lower.includes('sorry')) return '温和、坚定';
  if (lower.includes("that's okay")) return '轻松、被接纳';
  if (lower.includes('no')) return '理解边界、被安慰';
  if (lower.includes('help')) return '善良、努力';
  return '温暖、童真、自然';
}

function assetSummary() {
  const characterText = characters.value.map((item) => `${item.name}: ${item.visual}; 性格: ${item.personality}`).join('\n');
  const sceneText = scenes.value.map((item) => `${item.name}: ${item.visual}; 用途: ${item.usage}`).join('\n');
  const propText = props.value.map((item) => `${item.name}: ${item.visual}; 用途: ${item.usage}`).join('\n');
  const costumeText = costumes.value.map((item) => `${item.name}: ${item.visual}; 用途: ${item.usage}`).join('\n');
  return `角色资产:\n${characterText}\n\n场景资产:\n${sceneText}\n\n道具资产:\n${propText}\n\n服装资产:\n${costumeText}`;
}

function currentAssetGenerationConstraints() {
  return [
    '以下是用户已确认并可能手动编辑过的全局风格，生成时必须以此为最终准则；不得沿用旧故事角色、服装、场景或道具。',
    `统一风格锚点：${styleAnchor.value}`,
  ].join('\n\n');
}

function shotAssetSource(shot: Partial<Pick<Shot, 'linkedAssets' | 'english' | 'scene' | 'prompt' | 'storyFact' | 'animationBeats'>>) {
  return currentShotAssetSource(shot);
}

function assetAppearsInCurrentShot(item: { id?: string; name?: string; visual?: string }, source: string) {
  return seriesAssetMatchesScript(item, source);
}

function currentShotAssetSummary(shot: Partial<Pick<Shot, 'linkedAssets' | 'english' | 'scene' | 'prompt' | 'storyFact' | 'animationBeats'>>) {
  const source = shotAssetSource(shot);
  const linkedCharacters = charactersForShot(shot);
  const linkedScenes = scenes.value.filter((item) => assetAppearsInCurrentShot(item, source));
  const linkedProps = props.value.filter((item) => assetAppearsInCurrentShot(item, source));
  const characterSource = linkedCharacters.map((item) => item.name).join('\n');
  const linkedCostumes = costumes.value.filter((item) => assetAppearsInCurrentShot(item, `${source}\n${characterSource}`));

  return [
    linkedCharacters.length ? `当前镜头角色资产:\n${linkedCharacters.map((item) => `${item.name}: ${item.visual}; 性格: ${item.personality}`).join('\n')}` : '',
    linkedScenes.length ? `当前镜头场景资产:\n${linkedScenes.map((item) => `${item.name}: ${item.visual}; 用途: ${item.usage}`).join('\n')}` : '',
    linkedProps.length ? `当前镜头道具资产:\n${linkedProps.map((item) => `${item.name}: ${item.visual}; 用途: ${item.usage}`).join('\n')}` : '',
    linkedCostumes.length ? `当前镜头服装资产:\n${linkedCostumes.map((item) => `${item.name}: ${item.visual}; 用途: ${item.usage}`).join('\n')}` : '',
  ].filter(Boolean).join('\n\n');
}

function charactersForShot(shot: Partial<Pick<Shot, 'linkedAssets' | 'english' | 'scene' | 'prompt' | 'storyFact' | 'animationBeats'>>) {
  const source = [shot.storyFact, shot.linkedAssets, shot.scene].filter(Boolean).join('\n');
  return characters.value.filter((item) => assetAppearsInCurrentShot(item, source)).slice(0, 3);
}

function approvedCharacterReferencesForShot(shot: Partial<Pick<Shot, 'linkedAssets' | 'english' | 'scene' | 'prompt' | 'storyFact' | 'animationBeats'>>) {
  return charactersForShot(shot)
    .filter((item) => item.identitySheetApproved && item.identitySheetUrl)
    .map((item) => item.identitySheetUrl as string);
}

function characterIdentityPrompt(item: CharacterCard) {
  return [
    '生成一张儿童动画角色四视图身份设定表，横向四栏排布，四栏必须是完全同一个角色。',
    '从左到右依次为：正脸头肩特写、全身正面、全身侧面、全身背面。',
    '四个视图必须严格保持相同的头身比例、体型胖瘦、脸型、五官间距、毛色或肤色、发型、服装款式、服装颜色、鞋子和配饰。',
    '角色保持自然站姿和中性友好表情，不做剧情动作；背景使用干净的浅灰白纯色，不放场景、道具、文字、标注、边框、logo或水印。',
    `角色名称：${item.name}`,
    `角色身份：${item.role}`,
    `固定外观：${item.visual}`,
    `性格气质：${item.personality}`,
    item.notes ? `补充约束：${item.notes}` : '',
    `统一视觉风格：${styleAnchor.value}`,
    '这张图是后续所有分镜的角色身份锁定依据，优先保证角色可辨识度和跨视图一致性，不要生成四个不同角色。',
  ].filter(Boolean).join('\n');
}

function markCharacterIdentityEdited(item: CharacterCard) {
  item.identitySheetApproved = false;
  persistAssetEdits();
}

async function generateCharacterIdentitySheet(item: CharacterCard) {
  if (item.identitySheetLoading) return;
  if (item.identitySheetTaskStatus === 'uncertain' && !item.identitySheetUrl) {
    const confirmed = window.confirm('上一条四视图请求的返回连接已中断，重新生成可能再次产生费用。请先点击“刷新结果”；确认仍要重新生成吗？');
    if (!confirmed) return;
  }
  item.identitySheetLoading = true;
  item.identitySheetError = '';
  item.identitySheetApproved = false;
  const clientRequestId = createClientRequestId();
  item.identitySheetTaskId = clientRequestId;
  item.identitySheetTaskStatus = 'processing';
  saveDraft(false);

  try {
    const response = await fetch('/user/image-studio/generate', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        prompt: characterIdentityPrompt(item),
        model: imageModel.value,
        size: '1536x1024',
        quality: imageQuality.value,
        response_format: 'url',
        client_request_id: clientRequestId,
        aspect_ratio: '16:9',
      }),
    });
    const data = await response.json().catch(() => ({}));
    item.identitySheetTaskId = data.data?.client_request_id || clientRequestId;
    item.identitySheetTaskStatus = data.data?.result_status || (response.ok ? 'completed' : 'uncertain');
    if (!response.ok || data.code !== 200) throw new Error(data.msg || '角色四视图生成失败');
    const image = data.data?.images?.[0];
    if (!image?.url) throw new Error('角色四视图结果为空');
    item.identitySheetUrl = image.url;
    item.identitySheetTaskStatus = 'completed';
    item.identitySheetApproved = false;
    showNotice(`${item.name} 四视图已生成，请确认`);
  } catch (error: any) {
    item.identitySheetError = error?.message || '角色四视图生成失败，请稍后重试';
    if (!item.identitySheetTaskStatus || item.identitySheetTaskStatus === 'processing') item.identitySheetTaskStatus = 'uncertain';
  } finally {
    item.identitySheetLoading = false;
    saveDraft(false);
  }
}

async function refreshCharacterIdentitySheet(item: CharacterCard) {
  if (!item.identitySheetTaskId || item.identitySheetRefreshing) return;
  item.identitySheetRefreshing = true;
  try {
    const response = await fetch(`/user/image-studio/results/${encodeURIComponent(item.identitySheetTaskId)}`, {
      headers: { Accept: 'application/json' },
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) throw new Error(data.msg || '四视图任务查询失败');
    item.identitySheetTaskStatus = data.data?.status || item.identitySheetTaskStatus;
    const image = data.data?.images?.[0];
    if (image?.url) {
      item.identitySheetUrl = image.url;
      item.identitySheetError = '';
      item.identitySheetTaskStatus = 'completed';
      showNotice(`${item.name} 四视图结果已恢复`);
    } else {
      item.identitySheetError = data.msg || '网站暂未保存到可用图片，请不要立即重复生成';
    }
  } catch (error: any) {
    item.identitySheetError = error?.message || '四视图任务查询失败';
  } finally {
    item.identitySheetRefreshing = false;
    saveDraft(false);
  }
}

async function generateMissingCharacterIdentitySheets() {
  const pending = characters.value.filter((item) => !item.identitySheetUrl && !item.identitySheetLoading);
  for (const item of pending) await generateCharacterIdentitySheet(item);
}

function approveCharacterIdentitySheet(item: CharacterCard) {
  if (!item.identitySheetUrl) return;
  item.identitySheetApproved = true;
  saveDraft(false);
  showNotice(`${item.name} 四视图已确认`);
}

function onCharacterIdentityFileChange(event: Event, item: CharacterCard) {
  const target = event.target as HTMLInputElement;
  const file = target.files?.[0];
  if (!file) return;

  const reader = new FileReader();
  reader.onload = () => {
    item.identitySheetUrl = String(reader.result || '');
    item.identitySheetApproved = false;
    item.identitySheetError = '';
    item.identitySheetTaskStatus = '';
    saveDraft(false);
    target.value = '';
  };
  reader.readAsDataURL(file);
}

function assetReferencePrompt(item: AssetCard, tab: AssetTab) {
  const isScene = tab === 'scenes';
  return [
    isScene
      ? '生成一张儿童绘本动画场景参考图，用于后续 H3 分镜保持空间、色彩和环境一致。'
      : '生成一张儿童绘本动画道具参考图，用于后续 H3 分镜保持道具形状、颜色和材质一致。',
    isScene
      ? '画面只表现环境，不放主角、配角、文字、标注、logo 或水印；构图清楚，空间层次明确。'
      : '画面只表现单个道具或一组同类道具，使用干净浅色背景，不放人物、文字、标注、logo 或水印。',
    `名称：${item.name}`,
    `固定视觉特征：${item.visual}`,
    `用途：${item.usage}`,
    `统一视觉风格：${styleAnchor.value}`,
    isScene
      ? '这张图是后续分镜的场景参考，只用于锁定环境氛围、空间关系、色彩和材质，不要求后续镜头复制完全相同机位。'
      : '这张图是后续分镜的道具参考，只用于锁定外形、颜色、材质和可识别特征，不要求后续镜头复制纯色背景。',
  ].filter(Boolean).join('\n');
}

function markAssetReferenceEdited(item: AssetCard) {
  item.referenceImageApproved = false;
  persistAssetEdits();
}

async function generateAssetReferenceImage(item: AssetCard, tab: AssetTab) {
  if (!['scenes', 'props'].includes(tab) || item.referenceImageLoading) return;
  if (item.referenceImageTaskStatus === 'uncertain' && !item.referenceImageUrl) {
    const confirmed = window.confirm('上一条参考图请求的返回连接已中断，重新生成可能再次产生费用。请先点击“刷新结果”；确认仍要重新生成吗？');
    if (!confirmed) return;
  }

  item.referenceImageLoading = true;
  item.referenceImageError = '';
  item.referenceImageApproved = false;
  const clientRequestId = createClientRequestId();
  item.referenceImageTaskId = clientRequestId;
  item.referenceImageTaskStatus = 'processing';
  saveDraft(false);

  try {
    const response = await fetch('/user/image-studio/generate', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        prompt: assetReferencePrompt(item, tab),
        model: imageModel.value,
        size: '1536x1024',
        quality: imageQuality.value,
        response_format: 'url',
        client_request_id: clientRequestId,
        aspect_ratio: '16:9',
      }),
    });
    const data = await response.json().catch(() => ({}));
    item.referenceImageTaskId = data.data?.client_request_id || clientRequestId;
    item.referenceImageTaskStatus = data.data?.result_status || (response.ok ? 'completed' : 'uncertain');
    if (!response.ok || data.code !== 200) throw new Error(data.msg || '参考图生成失败');
    const image = data.data?.images?.[0];
    if (!image?.url) throw new Error('参考图结果为空');
    item.referenceImageUrl = image.url;
    item.referenceImageTaskStatus = 'completed';
    item.referenceImageApproved = false;
    showNotice(`${item.name} 参考图已生成，请确认`);
  } catch (error: any) {
    item.referenceImageError = error?.message || '参考图生成失败，请稍后重试';
    if (!item.referenceImageTaskStatus || item.referenceImageTaskStatus === 'processing') item.referenceImageTaskStatus = 'uncertain';
  } finally {
    item.referenceImageLoading = false;
    saveDraft(false);
  }
}

async function refreshAssetReferenceImage(item: AssetCard) {
  if (!item.referenceImageTaskId || item.referenceImageRefreshing) return;
  item.referenceImageRefreshing = true;
  try {
    const response = await fetch(`/user/image-studio/results/${encodeURIComponent(item.referenceImageTaskId)}`, {
      headers: { Accept: 'application/json' },
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) throw new Error(data.msg || '参考图任务查询失败');
    item.referenceImageTaskStatus = data.data?.status || item.referenceImageTaskStatus;
    const image = data.data?.images?.[0];
    if (image?.url) {
      item.referenceImageUrl = image.url;
      item.referenceImageError = '';
      item.referenceImageTaskStatus = 'completed';
      showNotice(`${item.name} 参考图结果已恢复`);
    } else {
      item.referenceImageError = data.msg || '网站暂未保存到可用图片，请不要立即重复生成';
    }
  } catch (error: any) {
    item.referenceImageError = error?.message || '参考图任务查询失败';
  } finally {
    item.referenceImageRefreshing = false;
    saveDraft(false);
  }
}

async function generateMissingAssetReferenceImages(tab: AssetTab) {
  if (!['scenes', 'props'].includes(tab)) return;
  const list = tab === 'scenes' ? scenes.value : props.value;
  const pending = list.filter((item) => !item.referenceImageUrl && !item.referenceImageLoading);
  for (const item of pending) await generateAssetReferenceImage(item, tab);
}

function approveAssetReferenceImage(item: AssetCard) {
  if (!item.referenceImageUrl) return;
  item.referenceImageApproved = true;
  saveDraft(false);
  showNotice(`${item.name} 参考图已确认`);
}

function onAssetReferenceFileChange(event: Event, item: AssetCard) {
  const target = event.target as HTMLInputElement;
  const file = target.files?.[0];
  if (!file) return;

  const reader = new FileReader();
  reader.onload = () => {
    item.referenceImageUrl = String(reader.result || '');
    item.referenceImageApproved = false;
    item.referenceImageError = '';
    item.referenceImageTaskStatus = '';
    saveDraft(false);
    target.value = '';
  };
  reader.readAsDataURL(file);
}

function currentShotAnimationAssetConstraints(shot: Partial<Pick<Shot, 'linkedAssets' | 'english' | 'scene' | 'prompt' | 'storyFact' | 'animationBeats'>>) {
  const assetBlock = currentShotAssetSummary(shot);

  return [
    '动画阶段以已确认首帧为最高优先级。只保持首帧中可见的角色身份、可见服装、构图、颜色、背景和手绘绘本质感。',
    '如果资产卡、动画提示词和首帧图存在冲突，必须以首帧图的可见状态和遮挡关系为准。',
    assetBlock,
    '服装一致性只适用于首帧中可见的部分。被被子、桌子、草丛、道具、画面边缘或其他物体遮挡的身体、裤子、鞋子、尾巴、手脚等，必须继续保持被遮挡。',
    '不要为了展示完整服装而让肢体穿透遮挡物、从被子里伸出、从桌子下露出，或新增首帧中没有出现的身体部位。',
  ].filter(Boolean).join('\n\n');
}

function stripGlobalAssetBlocks(prompt: string) {
  return stripStorybookAssetBlocks(prompt);
}

function criticalFactConstraints(shot: Partial<Pick<Shot, 'english' | 'scene' | 'prompt' | 'storyFact' | 'animationBeats'>>) {
  const source = `${shot.english || ''}\n${shot.scene || ''}\n${shot.prompt || ''}\n${shot.storyFact || ''}\n${shot.animationBeats || ''}`.toLowerCase();
  const constraints: string[] = [];
  const hasSleepwalking = hasAny(source, ['sleepwalk', 'sleepwalking', '梦游']);
  const hasClosedEyes = hasAny(source, ['closed eyes', 'eyes closed', 'close his eyes', 'close her eyes', '闭眼', '闭着眼睛', '眼睛闭着']);
  if (hasSleepwalking || hasClosedEyes) {
    constraints.push('关键事实保持：如果本镜头角色处于梦游、睡觉或闭眼状态，必须保持眼睛闭着或半闭，不要变成清醒睁眼走路。');
  }
  if (hasAny(source, ['in mouth', '嘴里', '叼着', '含着'])) {
    constraints.push('关键事实保持：嘴里叼着或含着的物体必须继续保持在嘴边，除非本镜头明确写了张嘴、掉落、拿走。');
  }
  if (hasAny(source, ['gone', 'left', '驶离', '离开', '已经走了', '已经离开'])) {
    constraints.push('关键事实保持：已经离开或已经消失的对象不要重新进入画面。');
  }
  if (hasAny(source, ['under blanket', 'blanket', '被子', '盖着'])) {
    constraints.push('关键事实保持：被被子遮挡的身体部位继续被遮挡，不要为了展示服装让手脚穿透被子。');
  }
  return constraints.join('\n');
}

function promptWithCurrentAssetConstraints(shot: Pick<Shot, 'prompt' | 'english' | 'scene' | 'linkedAssets'> & Partial<Pick<Shot, 'storyFact' | 'animationBeats'>>) {
  return [
    enforceImagePromptConsistency({ ...shot, prompt: stripGlobalAssetBlocks(shot.prompt) }),
    currentAssetGenerationConstraints(),
    currentShotAssetSummary(shot),
    criticalFactConstraints(shot),
    '本镜头只允许使用当前关联资产和脚本事实；没有在当前镜头关联资产或剧情事实中出现的角色、场景、道具不要生成。',
  ].filter(Boolean).join('\n\n');
}

function animationPromptWithCurrentAssetConstraints(shot: Shot) {
  if (workbenchProps.localMode) {
    const prompt = shot.animationPromptEdited
      && shot.animationPrompt.includes('integrated_multimodal_description:')
      ? shot.animationPrompt
      : buildLocalH3DirectorPrompt({ ...shot, animationBeats: shot.animationBeats });
    return prompt.replace(
      /overall_soundscape:[\s\S]*?(?=\n\nnon_diegetic_music:|$)/,
      'overall_soundscape: 本地 H3 不接收旁白音频参考。本镜头只生成无配音画面，角色不因旁白内容开口；旁白音频仅用于确定镜头时长，并在最终合成阶段作为后期配音加入。',
    );
  }
  const voiceUrl = String(shot.voiceUrl || '').trim();
  const referenceCharacters = charactersForShot(shot)
    .filter((item) => item.identitySheetApproved && item.identitySheetUrl);
  const referenceGuide = workbenchProps.localMode
    ? [
        '参考素材说明：@图片1 是本镜头首帧和构图依据，画面中的所有角色、站位、景别和场景关系以它为准。',
        ...referenceCharacters.map((item, index) => `@图片${index + 2} 是角色“${item.name}”的四视图身份参考，只用于锁定该角色的脸型、体型、服装和配色，不照搬四宫格排版或白色背景。`),
      ].join('\n')
    : '';
  const audioReference = voiceUrl
    ? [
        `对白/朗读文本：${shot.english || shot.chinese || ''}`,
        `音频参考：@音频1 是本镜头 04 步确认的配音音频，人物开口、口型、表情节奏必须贴合 @音频1；如果本镜头没有人物说话，也按 @音频1 的旁白节奏安排轻表演。`,
        '声音规则：对白和旁白以 @音频1 为准；风声、脚步声、雨声等环境音效可以根据提示词自然生成，但不要覆盖对白。',
      ].join('\n')
    : '';
  return [
    referenceGuide,
    stripGlobalAssetBlocks(shot.animationPrompt),
    audioReference,
    criticalFactConstraints(shot),
    currentShotAnimationAssetConstraints(shot),
    '执行规则：当前已确认首帧图高于文字描述；有 @音频1 时，H3 必须走全能参考并以音频约束口型和表演节奏。只执行当前镜头允许的中低风险动作，不补充人物、车辆、道具或后续剧情。',
  ].filter(Boolean).join('\n\n');
}

function audioReferenceForAnimatedShot(shot: Shot) {
  if (workbenchProps.localMode) return [];
  const voiceUrl = String(shot.voiceUrl || '').trim();
  return voiceUrl ? [voiceUrl] : [];
}

function persistAssetEdits() {
  shots.value.forEach((shot) => {
    if (!shot.animationPromptEdited && !shot.animationPromptApproved) {
      shot.animationPrompt = buildAnimationPrompt(shot);
    }
  });
  saveDraft(false);
}

function inferLinkedAssets(line: string, kind: Shot['kind']) {
  const lower = line.toLowerCase();
  const crowContext = isCrowStoryContext(line);
  const linked: string[] = [];
  const add = (...items: string[]) => items.forEach((item) => {
    if (item && !linked.includes(item)) linked.push(item);
  });

  if (characters.value.some((item) => item.id === 'fox') && (hasAny(lower, ['fox', '小狐狸', '狐狸']) || linked.length === 0)) {
    add('Little Fox', '小狐狸固定服装');
  }
  if (characters.value.some((item) => item.id === 'crow') && (crowContext || hasAny(lower, ['crow', 'raven', '小乌鸦', '乌鸦']))) add('Crow');
  if (!crowContext && characters.value.some((item) => item.id === 'bird') && hasAny(lower, ['bird', '小鸟'])) add('Bird');
  if (characters.value.some((item) => item.id === 'bunny') && hasAny(lower, ['bunny', 'rabbit', '小兔', '兔子'])) add('Bunny', '小兔固定服装');
  if (characters.value.some((item) => item.id === 'monkey') && hasAny(lower, ['monkey', '小猴', '猴子'])) add('Monkey');

  if (scenes.value.some((item) => item.id === 'tree-branch') && (crowContext || hasAny(lower, ['crow', 'raven', '乌鸦', 'tree', 'branch', '树枝', '大树']))) add('大树枝头');
  if (scenes.value.some((item) => item.id === 'storybook-forest')) add('绘本森林');
  if (scenes.value.some((item) => item.id === 'forest-path')) add('温暖森林小路');

  if (!crowContext && characters.value.some((item) => item.id === 'bird') && props.value.some((item) => item.id === 'letter') && hasAny(lower, ['bird', '小鸟', 'letter', '信'])) add('Bird', '信封');
  if (characters.value.some((item) => item.id === 'bunny') && props.value.some((item) => item.id === 'toy-cart') && hasAny(lower, ['bunny', 'rabbit', '小兔', '兔子', 'cart', 'toy box', '小推车', '玩具箱'])) add('Bunny', '小推车 / 玩具箱', '小兔固定服装');
  if (characters.value.some((item) => item.id === 'monkey') && props.value.some((item) => item.id === 'basket') && hasAny(lower, ['basket', '篮子', 'monkey', '小猴', '猴子'])) add('Monkey', '篮子');
  if (crowContext || lower.includes('crow') || lower.includes('raven') || lower.includes('乌鸦')) add('Crow', '大树枝头');
  if (crowContext || lower.includes('cheese') || lower.includes('奶酪')) add('奶酪');
  if (lower.includes('meat') || lower.includes('肉') || lower.includes('食物')) add('食物');
  if (scenes.value.some((item) => item.id === 'rest-area' || item.id === 'forest-bench') && hasAny(lower, ['tired', 'help and help', '累', '休息'])) add(scenes.value.some((item) => item.id === 'rest-area') ? '森林休息区' : '树桩休息区');
  return Array.from(new Set(linked)).join('、');
}

function buildPrompt(line: string, scene: string, emotion: string, linkedAssets: string, kind: Shot['kind']) {
  const kindText = kind === 'opening' ? '片头镜头' : kind === 'ending' ? '片尾镜头' : '故事分镜';
  if (workbenchProps.localMode) return [
    '首帧静态画面（第 0 秒）：',
    `起始画面依据：${scene}`,
    `起始情绪：${emotion}`,
    `关联资产：${linkedAssets}`,
    `画面风格：${styleAnchor.value}`,
    '仅取上述画面的起始瞬间，明确景别、构图、角色站位、初始姿态、视线和道具位置。动作尚未完成，后续动作与结果不出现在本图中。单幅画面，无文字、字幕、水印或多格排版。',
  ].join('\n');
  const shotAssets = currentShotAssetSummary({ english: line, scene, linkedAssets });
  return `${kindText}
画面描述：${scene}
情绪：${emotion}
关联资产：${linkedAssets}

${shotAssets}

画面风格：${styleAnchor.value}
本镜头台词：${line}

生成要求：只生成画面，不要在图片中添加任何文字、字幕、logo、水印或乱码。横屏构图，主体清晰，后续会统一添加字幕。没有在当前镜头关联资产中出现的角色、场景、道具不要生成。`;
}

function hasLittleFoxInShot(text: string) {
  return /little\s*fox|fox|小狐狸|狐狸/i.test(text);
}

function enforceImagePromptConsistency(shot: Pick<Shot, 'english' | 'scene' | 'linkedAssets' | 'prompt'>) {
  const source = `${shot.english}\n${shot.scene}\n${shot.linkedAssets}\n${shot.prompt}`;
  const prompt = String(shot.prompt || '').trim();
  const constraints: string[] = [];

  if (hasLittleFoxInShot(source)) {
    constraints.push(
      '角色一致性硬约束：如果画面中出现 Little Fox / 小狐狸，必须保持同一只橙色小狐狸，白色脸颊和白尾尖，穿黄色上衣、蓝色牛仔背带裤、红白格围巾、棕色小鞋。围巾不能变成纯红色、蓝色或其他颜色；上衣不能变成绿色、红色或白色；背带裤必须是蓝色牛仔材质。'
    );
  }

  constraints.push('画面中不要生成任何文字、字幕、logo、水印或乱码。');

  return [prompt, ...constraints].filter(Boolean).join('\n\n');
}

function inferPerformanceBeats(line: string, scene = '', imagePrompt = '', plannedCrowState?: CrowShotState) {
  const lower = line.toLowerCase();
  const isCrowStory = isCrowStoryContext(`${line}\n${scene}\n${imagePrompt}`);
  const ambientPerformance = '如果本镜头没有明确剧情动作，只做原地轻表演：眨眼、轻微转头、轻轻点头、呼吸起伏、耳朵或尾巴小幅摆动；不要新增故事事件，不要提前演后续剧情。';
  const crowState = plannedCrowState || inferCrowShotState(line, `${scene}\n${imagePrompt}`);
  if (isCrowStory) {
    if (crowState === 'fox-has-cheese') {
      return '0-1秒：小狐狸已经拿到奶酪，身体朝画面右侧准备移动。1-2秒：小狐狸抱紧或拿稳奶酪，迈出第一步。2-4秒：小狐狸向画面右侧小跑，允许角色在画面内发生清楚位移，背景保持稳定。4-5秒：小狐狸带着奶酪跑到画面右侧附近，动作轻快但不要变形；不要再要求奶酪留在乌鸦嘴里。';
    }
    if (crowState === 'cheese-falling') {
      return '0-1秒：小乌鸦在树枝上张开嘴开始唱歌。1-2秒：嘴里的奶酪刚刚松开。2-3.5秒：奶酪从乌鸦嘴边自然下落，小狐狸在树下抬头等待。3.5-5秒：奶酪落向小狐狸附近，角色表情清楚，动作不要夸张。';
    }
    if (crowState === 'crow-singing') {
      return '0-1秒：小乌鸦被夸奖后开心地抬头。1-2秒：小乌鸦准备张嘴唱歌，奶酪仍在嘴里。2-3.5秒：小乌鸦开始张嘴，奶酪从嘴里松动并开始下落。3.5-5秒：小狐狸在树下露出期待表情，奶酪下落过程清楚。';
    }
    if (crowState === 'praise') {
      return '0-1秒：小狐狸站在树下抬头看着乌鸦，露出夸奖和期待的表情。1-2秒：小狐狸可以轻轻抬手或点头，像是在继续赞美乌鸦。2-3.5秒：小乌鸦听到夸奖后微微挺胸、歪头或眨眼，表现骄傲和动摇，但嘴巴保持闭合。3.5-5秒：画面停在“乌鸦被夸得心动”的状态；奶酪继续留在乌鸦嘴里，不要张嘴唱歌，不要掉落。';
    }
    if (crowState === 'cheese-in-crow-mouth') {
      return '0-1秒：小乌鸦稳稳站在树枝上，嘴里叼着奶酪。1-2秒：小狐狸在树下抬头看向乌鸦。2-3.5秒：小狐狸做出轻微期待表情，可以眨眼或轻轻点头，小乌鸦只眨眼或微微歪头。3.5-5秒：奶酪必须继续留在乌鸦嘴里，不要提前掉落，不要推进到唱歌情节。';
    }
    if (crowState === 'establish') {
      return '0-1秒：保持首帧构图，小狐狸站在树下抬头看向树枝。1-2秒：小狐狸轻微眨眼、抬头或轻轻点头。2-3.5秒：小乌鸦在树枝上轻微歪头或眨眼，嘴里的奶酪保持不动。3.5-5秒：画面停留在“小狐狸发现乌鸦”的状态，只做原地轻表演，不要让乌鸦唱歌，不要让奶酪掉落。';
    }
    return `0-1秒：保持首帧构图，小狐狸在树下，小乌鸦在树枝上。1-2秒：小狐狸轻微抬头、眨眼或轻轻点头。2-3.5秒：小乌鸦轻微歪头或眨眼回应。3.5-5秒：两个角色保持清晰互动，动作小而明确。${ambientPerformance}`;
  }
  if (lower.includes('tired')) {
    return '0-1秒：小狐狸眼皮低垂，站在原地显得疲惫。1-2秒：头慢慢低下，耳朵轻轻垂下来，肩膀放松。2-3.5秒：小狐狸做一个无声叹气的小动作，胸口轻微起伏。3.5-5秒：短暂闭眼再睁开，保留可爱又疲惫的表情。';
  }
  if (lower.includes('what') || lower.includes('bird asked')) {
    return '0-1秒：说话角色轻轻向前，做很小的嘴部动作。1-2秒：小狐狸慢慢抬眼看向对方，嘴巴闭合。2-3.5秒：说话角色做一个轻微手势或翅膀动作。3.5-5秒：小狐狸安静聆听，表情清楚。';
  }
  if (lower.includes('everyone')) {
    return '0-1秒：小狐狸低头摊开小手。1-2秒：左右轻轻看一眼，像在回想很多请求。2-3.5秒：肩膀再次放松下垂。3.5-5秒：小狐狸轻轻指向自己，表达自己帮了很多忙。';
  }
  if (lower.includes('bunny asked')) {
    return '0-1秒：小兔面对小狐狸做很小的说话嘴部动作。1-2秒：小狐狸看向小兔和玩具箱，嘴巴闭合。2-3.5秒：小兔轻轻指向玩具箱。3.5-5秒：小狐狸犹豫但保持温和，表现是否帮忙的压力。';
  }
  if (lower.includes('cart') || lower.includes('toy box')) {
    return '0-1秒：小狐狸注意到小推车或玩具箱，表情犹豫。1-2秒：身体轻轻前倾，表现压力或准备帮忙。2-3.5秒：手伸向物品但停住。3.5-5秒：面部表情清楚表现内心选择。';
  }
  if (lower.includes('letter')) {
    return '0-1秒：小狐狸看向草地上的信。1-2秒：小狐狸小心弯腰。2-3.5秒：用很小的手部动作捡起信。3.5-5秒：小狐狸看向对方，表情温柔。';
  }
  if (lower.includes('basket')) {
    return '0-1秒：小狐狸双手握住篮子。1-2秒：篮子显得有点重，身体轻微晃动。2-3.5秒：小狐狸努力站稳。3.5-5秒：继续尝试，表情善良但明显疲惫。';
  }
  if (lower.includes('help and help')) {
    return '0-1秒：小狐狸坐下或微微塌下肩膀。1-2秒：慢慢揉一下眼睛。2-3.5秒：无声叹气并低头。3.5-5秒：停留在疲惫但可爱的表情上，让观众产生共情。';
  }
  if (lower.includes('helping is kind')) {
    return '0-1秒：说话角色轻轻靠近，嘴部动作非常小。1-2秒：做一个安慰性的轻微手势。2-3.5秒：小狐狸安静听着，眼神疲惫但认真。3.5-5秒：小狐狸轻轻点头，嘴巴闭合。';
  }
  if (lower.includes('no') && lower.includes('okay')) {
    return '0-1秒：小狐狸表情不确定。1-2秒：对方轻轻点头安慰。2-3.5秒：小狐狸肩膀放松。3.5-5秒：小狐狸露出很小的安心笑容。';
  }
  if (lower.includes('deep breath')) {
    return '0-1秒：小狐狸闭上眼睛，把手放在胸前。1-2秒：胸口轻轻抬起，表现吸气。2-3.5秒：慢慢呼气，胸口落下。3.5-5秒：睁开眼睛，显得更平静、更勇敢。';
  }
  if (lower.includes('sorry') || lower.includes('rest')) {
    return '0-1秒：小狐狸面对对方，眼神紧张但友好。1-2秒：小狐狸轻轻摇头一次，幅度很小。2-3.5秒：一只手放在胸前，表达自己需要休息。3.5-5秒：保持平静、坚定、友好的表情。';
  }
  if (lower.includes("that's okay")) {
    return '0-1秒：对方微笑并做很小的说话嘴部动作，同时友好挥手。1-2秒：小狐狸惊讶地看着对方，嘴巴闭合。2-3.5秒：小狐狸放松并露出安心笑容。3.5-5秒：两个角色保持温暖、被接纳的感觉。';
  }
  return `0-1秒：保持首帧构图，建立当前情绪。1-2秒：角色轻微眨眼、呼吸或转头。2-3.5秒：加入一个符合当前情绪的轻微身体动作，例如轻轻点头、耳朵小幅摆动、尾巴轻摆或手部小动作。3.5-5秒：停留在清楚可读的最终情绪上。${ambientPerformance}动作以角色表演为主，不要靠镜头推近完成。`;
}

function inferSpeakingRule(line: string, storyFact = '') {
  const lower = line.toLowerCase();
  if (isCrowStoryContext(`${line}\n${storyFact}`)) {
    const crowState = inferCrowShotState(`${line}\n${storyFact}`);
    if (crowState === 'fox-has-cheese') {
      return '说话规则：本镜头不做口型同步。小狐狸已经拿到奶酪，重点是拿稳奶酪并移动；不要再要求乌鸦嘴里的奶酪保持静止。';
    }
    if (crowState === 'cheese-falling' || crowState === 'crow-singing') {
      return '说话规则：本镜头明确涉及小乌鸦唱歌或张嘴，小乌鸦可以轻微张嘴；奶酪只允许在张嘴之后自然下落。小狐狸在树下保持期待表情。';
    }
    return '说话规则：本镜头不做口型同步。小乌鸦嘴巴保持闭合，奶酪稳定在嘴里；小狐狸也保持闭嘴，只用抬头、眼神和表情表演。';
  }
  if (lower.includes('bird asked') || lower.includes('helping is kind')) {
    return '说话规则：对方正在说话，只有说话角色可以有很小的嘴部动作。小狐狸必须安静听着，嘴巴闭合，用眼神、耳朵、头部角度、肩膀和姿态回应。';
  }
  if (lower.includes('bunny asked') || lower.includes("that's okay")) {
    return '说话规则：对方正在说话，只有对方可以有很小的嘴部动作。小狐狸安静聆听，嘴巴闭合，用表情和身体语言回应。';
  }
  if (lower.includes("'i help everyone") || lower.includes('said fox') || lower.includes('sorry') || lower.includes('i need to rest')) {
    return '说话规则：小狐狸正在说话。小狐狸可以有很小的嘴部动作，但不要做夸张口型同步。';
  }
  return '说话规则：本镜头按旁白处理，不做明显口型同步。角色嘴巴基本闭合，通过眼神、表情、姿态和小动作表达含义。';
}

function crowStoryFact(crowState: CrowShotState) {
  const stateText: Record<CrowShotState, string> = {
    establish: '本镜头只建立场景：小狐狸在树下看见树枝上的小乌鸦。乌鸦嘴里的奶酪仍然稳定存在，不发生掉落。',
    'cheese-in-crow-mouth': '本镜头展示小乌鸦嘴里叼着奶酪，小狐狸在树下观察或准备说话。奶酪不能掉落，也不能被狐狸拿到。',
    praise: '本镜头是小狐狸夸奖乌鸦、诱导乌鸦心动的阶段。乌鸦可以骄傲或动摇，但还不能张嘴唱歌，奶酪不能掉落。',
    'crow-singing': '本镜头是乌鸦张嘴唱歌的阶段。奶酪只能在乌鸦张嘴之后开始松动或掉落。',
    'cheese-falling': '本镜头是奶酪从乌鸦嘴边自然掉落的阶段。小狐狸可以在树下等待或准备接住，但还没有跑走。',
    'fox-has-cheese': '本镜头发生在奶酪已经离开乌鸦之后。小狐狸拿到奶酪并开始移动或跑开，不能再要求奶酪留在乌鸦嘴里。',
    generic: '本镜头只表现当前句子的剧情，不补演前后镜头的事件。奶酪、乌鸦、小狐狸的位置必须符合当前句子。',
  };
  return stateText[crowState];
}

function inferStoryFact(shot: Pick<Shot, 'english' | 'scene' | 'prompt'>, index: number, allShots: Array<Pick<Shot, 'english' | 'scene' | 'prompt'>>) {
  const line = shot.english;
  const context = `${line}\n${shot.scene}\n${shot.prompt}`;
  if (isCrowStoryContext(context)) {
    return crowStoryFact(inferCrowShotState(line));
  }

  const previous = allShots[index - 1]?.english || '';
  const next = allShots[index + 1]?.english || '';
  return [
    `本镜头只表现第 ${index + 1} 句内容：${line}`,
    previous ? `前一镜头已经结束：${previous}` : '',
    next ? `后一镜头尚未发生：${next}` : '',
    '不要提前演后续剧情，不要把整段故事塞进一个 5 秒镜头。',
  ].filter(Boolean).join(' ');
}

function inferWholeStoryPlan(targetShots: Shot[]): WholeStoryPlanItem[] {
  const crowStory = targetShots.some((shot) => isCrowStoryContext(`${shot.english}\n${shot.scene}\n${shot.prompt}`));
  return targetShots.map((shot, index) => {
    const previous = targetShots[index - 1]?.english || '';
    const next = targetShots[index + 1]?.english || '';
    if (crowStory) {
      const crowState = inferCrowShotState(shot.english);
      const storyFact = [
        crowStoryFact(crowState),
        previous ? `前一镜头已经结束：${previous}` : '',
        next ? `后一镜头尚未发生：${next}` : '',
        '本镜头只允许表现当前剧情阶段，不能把后续唱歌、掉奶酪、拿奶酪、跑走等事件提前塞进当前 5 秒。',
      ].filter(Boolean).join(' ');
      return {
        storyFact,
        animationBeats: inferPerformanceBeats(shot.english, currentShotVisualSource(shot), shot.prompt, crowState),
      };
    }
    return {
      storyFact: inferStoryFact(shot, index, targetShots),
      animationBeats: inferPerformanceBeats(shot.english, currentShotVisualSource(shot), shot.prompt),
    };
  });
}

function currentShotVisualSource(shot: Pick<Shot, 'scene'> & Partial<Pick<Shot, 'prompt'>>) {
  const prompt = String(shot.prompt || '').trim();
  if (prompt) return prompt;
  return String(shot.scene || '').trim();
}

function animationRiskForShot(shot: Partial<Pick<Shot, 'storyFact' | 'animationBeats' | 'scene' | 'prompt'>>) {
  return classifyAnimationRisk({
    storyFact: String(shot.storyFact || ''),
    animationBeats: String(shot.animationBeats || ''),
    scene: `${String(shot.scene || '')}\n${String(shot.prompt || '')}`,
  });
}

function visibleAnimationSubject(shot: Partial<Pick<Shot, 'linkedAssets' | 'english'>>) {
  const source = `${String(shot.linkedAssets || '')}\n${String(shot.english || '')}`;
  const character = characters.value.find((item) => seriesAssetMatchesScript(item, source));
  return character?.name || '画面中的主角';
}

function buildAnimationPrompt(shot: Pick<Shot, 'english' | 'scene' | 'emotion' | 'kind' | 'duration'> & Partial<Pick<Shot, 'prompt' | 'linkedAssets' | 'storyFact' | 'animationBeats'>>) {
  if (workbenchProps.localMode) return buildLocalH3DirectorPrompt(shot);
  const imagePrompt = stripGlobalAssetBlocks(currentShotVisualSource(shot));
  const effectiveScene = imagePrompt || shot.scene;
  const storyFact = String(shot.storyFact || '').trim();
  const risk = animationRiskForShot(shot);
  const highRisk = risk.level === 'high';
  const performanceBeats = highRisk
    ? createSafeAnimationPlan({ emotion: shot.emotion, visibleSubject: visibleAnimationSubject(shot) })
    : (String(shot.animationBeats || '').trim() || inferPerformanceBeats(shot.english, effectiveScene, imagePrompt));
  const speakingRule = inferSpeakingRule(shot.english, storyFact);
  const crowState = inferCrowShotState(`${shot.english}\n${storyFact}`);
  const movementAllowed = !highRisk && allowsCharacterTravel(`${shot.english}\n${performanceBeats}`, `${storyFact}\n${effectiveScene}`);
  const crowConstraint = !highRisk && isCrowStoryContext(`${shot.english}\n${storyFact}`)
    ? ({
        'fox-has-cheese': '狐狸和乌鸦故事事实约束：本镜头发生在奶酪已经离开乌鸦之后。奶酪应在小狐狸手里、怀里或身边；不要再要求奶酪留在乌鸦嘴里，也不要让乌鸦重新叼着奶酪。',
        'cheese-falling': '狐狸和乌鸦故事事实约束：本镜头是奶酪掉落阶段。奶酪可以从乌鸦嘴边自然下落，小狐狸可以准备接住；不要提前让小狐狸已经跑走。',
        'crow-singing': '狐狸和乌鸦故事事实约束：本镜头是乌鸦张嘴唱歌阶段。奶酪只允许在张嘴之后松动或下落，不要在开头就已经落地。',
        'cheese-in-crow-mouth': '狐狸和乌鸦故事事实约束：本镜头只是展示乌鸦叼着奶酪。奶酪必须继续留在乌鸦嘴里；不要张嘴唱歌，不要掉落。',
        praise: '狐狸和乌鸦故事事实约束：本镜头是小狐狸夸奖乌鸦的诱导阶段。乌鸦可以骄傲、心动、歪头或眨眼，但不能张嘴唱歌，奶酪不能掉落。',
        establish: '狐狸和乌鸦故事事实约束：本镜头只是建立“小狐狸看见乌鸦”的场景。不要推进到夸奖、唱歌或奶酪掉落。',
        generic: '狐狸和乌鸦故事事实约束：只表现当前分镜事实，不要补演后续剧情。',
      } as Record<CrowShotState, string>)[crowState]
    : '';
  const movementRule = highRisk
    ? '镜头运动规则：本镜头已自动降为安全表演。镜头固定，背景和叙事性物体保持首帧状态，只允许主角做原地表情、呼吸、眨眼、轻微转头或姿态变化。'
    : movementAllowed
    ? '镜头运动规则：本镜头包含跑、走或位移动作。允许角色在画面内发生清楚的小幅到中幅位移，例如向右侧跑出一段距离；不要把角色锁成原地跑步。镜头可以轻微跟随，但不要剧烈摇晃。'
    : '镜头运动规则：本镜头没有明确位移动作时，镜头基本锁定，角色只做表情、姿态和小幅表演。';
  const editDuration = normalizeRecommendedEditDuration(shot.duration);
  const generationDuration = workbenchProps.localMode
    ? Math.min(15, Math.max(4, Number(shot.duration || 4)))
    : Math.min(6, Math.max(4, Number(videoDuration.value || 5)));
  const targetEditDuration = Math.min(editDuration, generationDuration);
  const timingRule = `剪辑节奏：本次生成 ${generationDuration} 秒素材，建议在前 ${targetEditDuration} 秒内完成本镜唯一动作并自然收住；剩余时间只保持呼吸和轻微表情，不新增剧情。`;
  const durationAdaptation = generationDuration === 5
    ? ''
    : `时长适配：动作拆解若使用 5 秒时间轴，请按比例压缩或延展到 ${generationDuration} 秒，动作顺序和剧情边界保持不变。`;
  const firstBeatEnd = Math.max(1, Math.round(generationDuration * 0.25 * 10) / 10);
  const performanceEnd = Math.max(firstBeatEnd + 1, Math.round(generationDuration * 0.8 * 10) / 10);
  const directorTimeline = workbenchProps.localMode
    ? [
        `导演时间轴（总时长 ${generationDuration} 秒，以 @音频1 的真实节奏为准）：`,
        `0-${firstBeatEnd} 秒：建立当前场景、人物关系和情绪，保持首帧构图连续，角色开始自然呼吸、眨眼和视线反应。`,
        `${firstBeatEnd}-${performanceEnd} 秒：完成当前镜头台词与核心表演；说话角色口型严格贴合 @音频1，非说话角色只做倾听、视线和轻微反应，不抢戏。`,
        `${performanceEnd}-${generationDuration} 秒：动作自然收住，保留情绪余韵，为下一镜头留出可剪辑停顿，不新增剧情。`,
      ].join('\n')
    : '';
  return [
    '使用已确认分镜图作为严格首帧。必须保持首帧里的角色外貌、可见服装、构图、颜色、背景、遮挡关系和手绘绘本质感，不要重新设计画面。',
    `视频目标：图生视频，${generationDuration}秒，${workbenchProps.localMode ? '使用 @音频1 约束对白节奏与口型' : '无原生声音'}。首帧图是视觉锁定依据，不是宽泛参考。`,
    '动画重点：做角色表演，而不是简单推镜。主要动作来自眼神、眨眼、头部角度、耳朵、肩膀、手部、姿态、呼吸和情绪停顿。',
    `无关键剧情动作的镜头：允许眨眼、轻轻点头、轻微转头、呼吸起伏、耳朵或尾巴小幅摆动，让画面有生命感；禁止为了填满${generationDuration}秒而提前演后续剧情。`,
    highRisk ? `安全降级：检测到${risk.reason}。该剧情事实只由首帧和旁白表达，动画不执行对象进出、出现消失、转移、复杂遮挡或数量变化。` : '',
    timingRule,
    durationAdaptation,
    directorTimeline,
    movementRule,
    speakingRule,
    crowConstraint,
    !highRisk && storyFact ? `当前剧情事实：${storyFact}` : '',
    `动作拆解（生成素材为 ${generationDuration} 秒）：${performanceBeats}`,
    highRisk ? '当前画面由首帧图片直接提供，不再重复包含高风险状态变化的文字描述。' : `当前画面描述（以已编辑图片提示词为准）：${effectiveScene}`,
    !highRisk && imagePrompt && shot.scene ? `系统原始画面描述（仅作辅助，不覆盖已编辑图片提示词）：${shot.scene}` : '',
    `当前情绪：${shot.emotion}`,
    !highRisk && shot.linkedAssets ? `当前关联资产：${shot.linkedAssets}` : '',
    currentShotAnimationAssetConstraints(shot),
    `本镜头台词/旁白：${shot.english}`,
    '辅助运动可以有非常轻微的树叶摆动、光线呼吸或衣物细动，但不能替代角色表演。',
    '禁止问题：不要生成发光或模糊的耳朵边缘、光晕描边、边缘糊化、毛发融化、爪子变形、可见服装改变、身体或鞋子穿透被子/桌子/草丛等遮挡物、背景漂移、过度数字漫画感、塑料3D感。',
    '画面中不要生成任何文字、字幕、logo、水印或乱码。',
  ].filter(Boolean).join('\n');
}

function localH3CoreAction(beats: string) {
  return beats.replace(/(?:^|\n)\s*\d+(?:\.\d+)?\s*-\s*\d+(?:\.\d+)?\s*秒\s*[：:]\s*/g, ' ').replace(/\s+/g, ' ').trim();
}

function localH3CameraPlan(shot: Pick<Shot, 'english' | 'scene' | 'storyFact' | 'id'>, duration: number) {
  const source = `${shot.english}\n${shot.scene}\n${shot.storyFact || ''}`.toLowerCase();
  const cutAt = Math.max(2, Math.round(duration * 0.55 * 10) / 10);
  if (hasAny(source, ['变成', '变化为', 'transform', 'turns into', 'magically'])) {
    return `0-${cutAt}秒保持稳定中景建立人物和物体的原始状态；${cutAt}秒轻切到物体近景，固定镜头观察变化过程；结尾轻切回角色反应。每次切镜都保持空间方向、角色身份和物体连续。`;
  }
  if (hasAny(source, ['said', 'asked', 'replied', '说', '问', '回答']) || /[?？]/.test(shot.english)) {
    return `前半段保持稳定的双人或主体中景；${cutAt}秒根据说话或反应轻切一次中近景，切后镜头固定，不做持续推拉。`;
  }
  if (hasAny(source, ['walk', 'run', '跑', '走', '飞'])) {
    return '采用小幅平移或跟随镜头配合主体移动，动作收住后镜头固定；不使用快速摇镜或大幅变焦。';
  }
  const plans = [
    '全程固定镜头，以角色表情、呼吸和局部动作形成画面变化。',
    '开头做一次很轻的短距离推近，随后保持固定，不持续推镜。',
    `前半段固定中景，${cutAt}秒轻切一次更近的反应景别，切后保持固定。`,
    '镜头做一次小幅水平移动建立空间关系，随后固定在主体上。',
  ];
  return plans[Math.abs(Number(shot.id || 1) - 1) % plans.length];
}

function buildLocalH3DirectorPrompt(shot: Pick<Shot, 'english' | 'scene' | 'emotion' | 'kind' | 'duration'> & Partial<Pick<Shot, 'id' | 'prompt' | 'linkedAssets' | 'storyFact' | 'animationBeats' | 'firstFrameAssetIds'>>) {
  const duration = Math.min(15, Math.max(4, Number(shot.duration || 4)));
  const visibleIds = new Set(shot.firstFrameAssetIds || []);
  const assetDefinitions = [
    ...characters.value.filter((item) => visibleIds.has(item.id)).map((item) => `角色「${item.name}」：${item.visual}`),
    ...scenes.value.filter((item) => visibleIds.has(item.id)).map((item) => `场景「${item.name}」：${item.visual}`),
    ...props.value.filter((item) => visibleIds.has(item.id)).map((item) => `道具「${item.name}」：${item.visual}`),
  ];
  const initialFrame = String(shot.prompt || shot.scene || '').trim();
  const actionPlan = localH3CoreAction(String(shot.animationBeats || ''));
  const cameraPlan = localH3CameraPlan({ id: Number(shot.id || 1), english: shot.english, scene: shot.scene, storyFact: shot.storyFact }, duration);
  return [
    'For the target video, at 0.00 seconds into the target video, <Picture 1> (from [Shot 1]) is fully referenced.',
    '',
    `integrated_multimodal_description: [Shot 1] 16:9 手绘儿童绘本动画，完整继承 <Picture 1> 的角色身份、构图、站位、景别、遮挡、场景、道具外观、颜色和纸张水彩质感。${assetDefinitions.length ? `首帧可见资产定义：${assetDefinitions.join('；')}。` : ''}第0秒状态：${initialFrame}。从这个状态连续向前发展，${actionPlan || '角色只做自然呼吸、眨眼和轻微视线变化'}。总时长 ${duration} 秒，动作在结束前自然收住。${shot.storyFact ? `当前剧情边界：${shot.storyFact}。` : ''}情绪为${shot.emotion || '自然'}。镜头设计：${cameraPlan}不得提前演下一镜头，不新增首帧之外的角色或无关道具，不改变角色身份、服装、体型和画风，不生成文字、字幕、logo或水印。`,
    '',
    'overall_soundscape: 本地 H3 不接收旁白音频参考。本镜头只生成无配音画面，角色不因旁白内容开口；旁白音频仅用于确定镜头时长，并在最终合成阶段作为后期配音加入。',
    '',
    'non_diegetic_music: N/A',
  ].join('\n');
}

function buildLocalAudioTimedBeats(shot: Shot) {
  if (!shot.voiceUrl || !Number(shot.audioDuration)) return '';
  const duration = videoDurationForAudio(shot.audioDuration);
  const openingEnd = Math.max(1, Math.round(duration * 0.25 * 10) / 10);
  const performanceEnd = Math.max(openingEnd + 1, Math.round(duration * 0.8 * 10) / 10);
  const shotCharacters = charactersForShot(shot);
  const lower = shot.english.toLowerCase();
  const corePerformance = shotCharacters.length > 1 && (lower.includes('bird asked') || lower.includes("what's wrong"))
    ? '小鸟始终站在小狐狸身旁，关切地看着小狐狸；两名角色均不做说话口型，只通过眼神、耳朵、肩膀和姿态完成无声表演。两个角色始终清晰可见。'
    : localH3CoreAction(inferPerformanceBeats(shot.english, currentShotVisualSource(shot), shot.prompt));
  return [
    `0-${openingEnd}秒：延续首帧构图，建立人物关系和当前情绪，以自然呼吸、眨眼和视线变化起势。`,
    `${openingEnd}-${performanceEnd}秒：${corePerformance}`,
    `${performanceEnd}-${duration}秒：动作自然收住，保留情绪余韵和可剪辑停顿，不推进下一段剧情。`,
  ].join('\n');
}

function prepareLocalDirectorPlan(shot: Shot, overwrite = true) {
  if (!shot.voiceUrl || !Number(shot.audioDuration)) {
    shot.animationBeats = '';
    shot.animationPrompt = '';
    shot.animationBeatsEdited = false;
    shot.animationPromptEdited = false;
    shot.animationPromptApproved = false;
    return;
  }

  shot.duration = videoDurationForAudio(shot.audioDuration);
  if (overwrite || !shot.animationBeats.trim()) {
    shot.animationBeats = buildLocalAudioTimedBeats(shot);
    shot.animationBeatsEdited = false;
  }
  if (overwrite || !shot.animationPrompt.trim()) {
    shot.animationPrompt = buildAnimationPrompt(shot);
    shot.animationPromptEdited = false;
    shot.animationPromptApproved = false;
  }
}

function createShot(id: number, kind: Shot['kind'], english: string, chinese: string, index: number): Shot {
  const scene = kind === 'opening'
    ? '片头画面，小狐狸站在森林入口，画面留出干净区域用于后期放标题，整体可爱且有故事感。'
    : kind === 'ending'
      ? '片尾画面，小狐狸和朋友们在森林小路上微笑挥手，画面温柔收束，适合提出互动问题。'
      : inferScene(english, index);
  const emotion = kind === 'opening' ? '好奇、温暖、引出故事' : kind === 'ending' ? '治愈、鼓励、轻松' : inferEmotion(english);
  const linkedAssets = inferLinkedAssets(english, kind);
  const duration = normalizeRecommendedEditDuration(estimateDuration(english, kind), 4);

  const shot: Shot = {
    id,
    kind,
    english,
    chinese: chinese || inferChineseSubtitle(english),
    scene,
    emotion,
    linkedAssets,
    prompt: buildPrompt(english, scene, emotion, linkedAssets, kind),
    imageUrl: '',
    prepared: false,
    imageApproved: false,
    imageLoading: false,
    imageError: '',
    storyFact: '',
    storyFactEdited: false,
    animationBeats: '',
    animationBeatsEdited: false,
    animationPrompt: buildAnimationPrompt({ english, scene, emotion, kind, duration }),
    animationPromptEdited: false,
    animationPromptApproved: false,
    videoUrl: '',
    videoApproved: false,
    videoLoading: false,
    videoError: '',
    videoTaskId: '',
    videoRawTaskId: '',
    videoStatus: '',
    videoProgress: 0,
    videoRefreshing: false,
    animationModel: '',
    animationModelManual: false,
    duration,
  };
  ensureShotAnimationModel(shot);

  return shot;
}

function createShotFromAiPlan(item: AiStoryPlanShot, index: number): Shot {
  const linkedAssets = String(item.linked_assets || item.linkedAssets || '').trim();
  const prompt = String(item.image_prompt || item.prompt || '').trim();
  const storyFact = String(item.story_fact || item.storyFact || '').trim();
  const animationBeats = String(item.animation_beats || item.animationBeats || '').trim();
  const shot: Shot = {
    id: index + 1,
    kind: 'story',
    english: String(item.english || '').trim(),
    chinese: String(item.chinese || '').trim(),
    scene: String(item.scene || '').trim(),
    emotion: String(item.emotion || '').trim(),
    linkedAssets,
    prompt,
    imageUrl: '',
    prepared: false,
    imageApproved: false,
    imageLoading: false,
    imageError: '',
    storyFact,
    storyFactEdited: false,
    animationBeats,
    animationBeatsEdited: false,
    animationPrompt: '',
    animationPromptEdited: false,
    animationPromptApproved: false,
    videoUrl: '',
    videoApproved: false,
    videoLoading: false,
    videoError: '',
    videoTaskId: '',
    videoRawTaskId: '',
    videoStatus: '',
    videoProgress: 0,
    videoRefreshing: false,
    animationModel: '',
    animationModelManual: false,
    voiceText: storybookVoiceText(String(item.english || '').trim(), String(item.emotion || '').trim()),
    duration: normalizeRecommendedEditDuration(item.recommended_edit_duration ?? item.recommendedEditDuration, 4),
  };
  shot.prompt = enforceImagePromptConsistency(shot);
  if (animationRiskForShot(shot).level === 'high') {
    shot.animationBeats = createSafeAnimationPlan({
      emotion: shot.emotion,
      visibleSubject: visibleAnimationSubject(shot),
    });
  }
  shot.animationPrompt = buildAnimationPrompt(shot);
  ensureShotAnimationModel(shot);
  return shot;
}

function normalizeAiCharacters(items: unknown): CharacterCard[] {
  if (!Array.isArray(items)) return [];
  return items.map((item, index) => {
    const source = (item || {}) as Partial<CharacterCard>;
    return {
      id: String(source.id || `character-${index + 1}`),
      name: String(source.name || `角色 ${index + 1}`),
      role: String(source.role || '角色'),
      visual: String(source.visual || ''),
      personality: String(source.personality || ''),
      notes: String(source.notes || ''),
      seriesDefault: false,
      identitySheetUrl: String(source.identitySheetUrl || ''),
      identitySheetApproved: Boolean(source.identitySheetApproved),
      identitySheetLoading: false,
      identitySheetError: '',
      identitySheetTaskId: String(source.identitySheetTaskId || ''),
      identitySheetTaskStatus: String(source.identitySheetTaskStatus || ''),
      identitySheetRefreshing: false,
    };
  }).filter((item) => item.visual.trim() !== '');
}

function normalizeAiAssetCards(items: unknown, kind: string): AssetCard[] {
  if (!Array.isArray(items)) return [];
  return items.map((item, index) => {
    const source = (item || {}) as Partial<AssetCard>;
    return {
      id: String(source.id || `${kind}-${index + 1}`),
      name: String(source.name || `${kind} ${index + 1}`),
      visual: String(source.visual || ''),
      usage: String(source.usage || ''),
      locked: true,
      seriesDefault: false,
    };
  }).filter((item) => item.visual.trim() !== '');
}

function applyAiStoryAssets(rawAssets: unknown) {
  const assets = (rawAssets || {}) as AiStoryPlanAssets;
  const aiCharacters = normalizeAiCharacters(assets.characters);
  const aiScenes = normalizeAiAssetCards(assets.scenes, 'scene');
  const aiProps = normalizeAiAssetCards(assets.props, 'prop');
  const aiCostumes = normalizeAiAssetCards(assets.costumes, 'costume');
  const defaults = relevantSeriesDefaults(scriptText.value);

  const previousCharacters = characters.value;
  const charactersWithPreservedIdentity = aiCharacters.map((item) => {
    const previous = previousCharacters.find((candidate) => candidate.id === item.id || candidate.name.trim().toLowerCase() === item.name.trim().toLowerCase());
    if (!previous?.identitySheetUrl) return item;
    return {
      ...item,
      identitySheetUrl: previous.identitySheetUrl,
      identitySheetApproved: previous.identitySheetApproved,
      identitySheetLoading: false,
      identitySheetError: '',
      identitySheetTaskId: previous.identitySheetTaskId,
      identitySheetTaskStatus: previous.identitySheetTaskStatus,
      identitySheetRefreshing: false,
    };
  });
  characters.value = mergeAssetsById(defaults?.characters || [], charactersWithPreservedIdentity);
  scenes.value = mergeAssetsById(defaults?.scenes || [], aiScenes);
  props.value = mergeAssetsById(defaults?.props || [], aiProps);
  costumes.value = mergeAssetsById(defaults?.costumes || [], aiCostumes);
}

function applyWholeStoryPlan(targetShots: Shot[], preserveManualAnimation = true) {
  const wholePlan = inferWholeStoryPlan(targetShots);
  targetShots.forEach((shot, index) => {
    shot.chinese = shot.chinese || inferChineseSubtitle(shot.english);
    shot.linkedAssets = shot.linkedAssets || inferLinkedAssets(shot.english, shot.kind);
    if (!shot.storyFact.trim()) {
      shot.storyFact = wholePlan[index]?.storyFact || inferStoryFact(shot, index, targetShots);
    }
    if (workbenchProps.localMode) {
      prepareLocalDirectorPlan(shot, !preserveManualAnimation || (!shot.animationPromptEdited && !shot.animationPromptApproved));
      ensureShotAnimationModel(shot);
      return;
    }
    if (!shot.animationBeats.trim()) {
      shot.animationBeats = wholePlan[index]?.animationBeats || inferPerformanceBeats(shot.english, currentShotVisualSource(shot), shot.prompt);
    }
    if (!shot.animationBeatsEdited && animationRiskForShot(shot).level === 'high') {
      shot.animationBeats = createSafeAnimationPlan({
        emotion: shot.emotion,
        visibleSubject: visibleAnimationSubject(shot),
      });
    }
    if (!preserveManualAnimation || (!shot.animationPromptEdited && !shot.animationPromptApproved)) {
      shot.animationPrompt = buildAnimationPrompt(shot);
      shot.animationPromptEdited = false;
      shot.animationPromptApproved = false;
    }
    ensureShotAnimationModel(shot);
  });
}

function shotStateKey(shot: Pick<Shot, 'kind' | 'english' | 'chinese'>) {
  return `${shot.kind}|${shot.english.trim()}|${shot.chinese.trim()}`;
}

function mergePreviousShotState(nextShot: Shot, previous?: Shot): Shot {
  if (!previous) return nextShot;
  const sameLine = shotStateKey(previous) === shotStateKey(nextShot);

  return {
    ...nextShot,
    scene: nextShot.scene,
    emotion: nextShot.emotion,
    linkedAssets: nextShot.linkedAssets,
    prompt: nextShot.prompt,
    imageUrl: sameLine ? (previous.imageUrl || '') : '',
    prepared: sameLine ? Boolean(previous.prepared) : false,
    imageApproved: sameLine ? Boolean(previous.imageUrl && previous.imageApproved) : false,
    imageRequestId: sameLine ? previous.imageRequestId : '',
    imageBilledAmount: sameLine ? previous.imageBilledAmount : undefined,
    storyFact: sameLine ? (previous.storyFact || nextShot.storyFact) : nextShot.storyFact,
    animationBeats: sameLine ? (previous.animationBeats || nextShot.animationBeats) : nextShot.animationBeats,
    animationPrompt: sameLine && (previous.animationPromptEdited || previous.animationPromptApproved) ? previous.animationPrompt : nextShot.animationPrompt,
    animationPromptEdited: sameLine ? Boolean(previous.animationPromptEdited) : false,
    animationPromptApproved: sameLine ? Boolean(previous.animationPromptApproved) : false,
    videoUrl: sameLine ? (previous.videoUrl || '') : '',
    videoApproved: sameLine ? Boolean(previous.videoUrl && previous.videoApproved) : false,
    videoTaskId: sameLine ? previous.videoTaskId : '',
    videoRawTaskId: sameLine ? previous.videoRawTaskId : '',
    videoStatus: sameLine ? previous.videoStatus : '',
    videoProgress: sameLine ? previous.videoProgress : 0,
    videoRefreshing: false,
    animationModel: sameLine ? (previous.animationModel || nextShot.animationModel) : nextShot.animationModel,
    animationModelManual: sameLine ? Boolean(previous.animationModelManual) : false,
    voiceUrl: sameLine ? String(previous.voiceUrl || '') : '',
    voiceText: sameLine ? String(previous.voiceText || nextShot.voiceText || '') : String(nextShot.voiceText || ''),
    audioDuration: sameLine ? Number(previous.audioDuration || 0) : 0,
    storyFactEdited: sameLine ? Boolean(previous.storyFactEdited) : false,
    animationBeatsEdited: sameLine ? Boolean(previous.animationBeatsEdited) : false,
    duration: sameLine ? (previous.duration || nextShot.duration) : nextShot.duration,
  };
}

function isDefaultLittleFoxScript() {
  return splitScript(scriptText.value).join('\n') === splitScript(defaultScript).join('\n');
}

function currentScriptFingerprint() {
  return splitScript(scriptText.value).join('\n');
}

function resetForNewScript(showMessage = true, preserveImportedMaterial = false) {
  if (currentScriptFingerprint() === plannedScriptFingerprint.value) return;

  clearAssetsForNewScript();
  shots.value = [];
  selectedShotId.value = 1;
  assetPackageUrl.value = '';
  videoUrl.value = '';
  if (!preserveImportedMaterial) importedMaterial.value = null;
  updatePublishMaterialsFromScript();
  saveDraft(false);
  if (showMessage) showNotice('检测到新脚本，已清空旧分镜和素材；请重新生成完整故事计划。');
}

function openMaterialImporter() {
  materialImporterOpen.value = true;
}

function importMaterialAsScript(document: CopywritingLibraryItem) {
  scriptText.value = document.content.trim();
  importedMaterial.value = document;
  resetForNewScript(false, true);
  materialImporterOpen.value = false;
  showNotice(`已从文案库导入“${document.title || '未命名文案'}”，请生成完整故事计划后再进入后续步骤。`);
  saveDraft(false);
}

function clearAssetsForNewScript() {
  const profile = relevantSeriesDefaults(scriptText.value);
  characters.value = cloneList(profile?.characters || []);
  scenes.value = cloneList(profile?.scenes || []);
  props.value = cloneList(profile?.props || []);
  costumes.value = cloneList(profile?.costumes || []);
}

function applyLittleFoxReferenceImages(force = false) {
  if (!isDefaultLittleFoxScript()) {
    showNotice('当前脚本不是默认小狐狸脚本，未自动填入参考图');
    return;
  }

  let applied = 0;
  shots.value.forEach((shot, index) => {
    const imageUrl = littleFoxReferenceImages[index] || '';
    if (!imageUrl) return;
    if (!force && shot.imageUrl) return;

    shot.imageUrl = imageUrl;
    shot.imageApproved = true;
    shot.prepared = true;
    shot.imageError = '';
    shot.videoUrl = '';
    shot.videoApproved = false;
    shot.videoTaskId = '';
    shot.videoRawTaskId = '';
    shot.videoStatus = '';
    shot.videoProgress = 0;
    shot.videoRefreshing = false;
    applied += 1;
  });

  if (applied > 0) {
    saveDraft(false);
  }
  showNotice(applied > 0 ? `已填入 ${applied} 张小狐狸参考图` : '小狐狸参考图已存在');
}

function inferredPublishTitle(lines: string[]) {
  const allText = lines.join(' ').toLowerCase();
  if (allText.includes('fox') && allText.includes('crow')) return '小狐狸和小乌鸦：别被夸奖冲昏头';
  if (allText.includes('fox')) return '小狐狸英语绘本：一个成长小故事';
  const firstLine = lines[0] || '儿童英语绘本故事';
  const firstCn = inferChineseSubtitle(firstLine);
  return `${firstCn || firstLine}｜儿童英语绘本`;
}

function inferredPublishDescription(lines: string[]) {
  const preview = lines
    .slice(0, 6)
    .map((line) => inferChineseSubtitle(line) || line)
    .filter(Boolean)
    .join(' ');
  if (!preview) return '一篇适合亲子共读的儿童英语绘本故事，用温暖画面和简单台词帮助孩子理解成长中的小道理。';
  return `一篇适合亲子共读的儿童英语绘本故事。${preview} 通过简单台词和动画画面，帮助孩子理解故事里的成长启示。`;
}

function inferredPublishTags(lines: string[]) {
  const allText = lines.join(' ').toLowerCase();
  const result = ['英语启蒙', '英语绘本', '儿童英语', '儿童故事', '亲子英语'];
  if (allText.includes('fox')) result.push('小狐狸');
  if (allText.includes('crow')) result.push('经典寓言');
  if (allText.includes('no')) result.push('情绪教育');
  return Array.from(new Set(result)).join(',');
}

function updatePublishMaterialsFromScript(lines = splitScript(scriptText.value)) {
  videoTitle.value = inferredPublishTitle(lines);
  videoDescription.value = inferredPublishDescription(lines);
  tags.value = inferredPublishTags(lines);
}

async function rebuildShots(trigger = 'manual') {
  if (!shouldStartStoryPlan(trigger)) return;
  if (storyPlanning.value) return;
  storyPlanError.value = '';
  storyPlanning.value = true;
  const storyLines = splitScript(scriptText.value);
  if (storyLines.length === 0) {
    storyPlanning.value = false;
    storyPlanError.value = '请先输入脚本';
    showNotice('请先输入脚本');
    return;
  }

  resetForNewScript(false);
  const isDefaultScript = isDefaultLittleFoxScript();

  try {
    const response = await fetch('/user/animated-storybook-video/story-plan', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify({
        script: scriptText.value,
        style_anchor: styleAnchor.value,
        asset_summary: storyPlanAssetSummary(),
      }),
    });

    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) {
      throw new Error(data.msg || 'AI 故事计划生成失败');
    }

    const planShots = Array.isArray(data.data?.shots) ? data.data.shots : [];
    if (planShots.length === 0) {
      throw new Error('AI 没有返回有效分镜');
    }

    applyAiStoryAssets(data.data?.assets);

    const previousByKey = new Map(shots.value.map((shot) => [shotStateKey(shot), shot]));
    const previousById = new Map(shots.value.map((shot) => [shot.id, shot]));
    const nextShots: Shot[] = planShots
      .map((item: AiStoryPlanShot, index: number) => createShotFromAiPlan(item, index))
      .map((shot: Shot) => (isDefaultScript ? mergePreviousShotState(shot, previousByKey.get(shotStateKey(shot)) || previousById.get(shot.id)) : shot));

    shots.value = nextShots;
    if (workbenchProps.localMode) applyWholeStoryPlan(shots.value, true);
    plannedScriptFingerprint.value = currentScriptFingerprint();
    selectedShotId.value = nextShots[0]?.id || 1;
    const publish = data.data?.publish || {};
    videoTitle.value = String(publish.title || '').trim() || inferredPublishTitle(storyLines);
    videoDescription.value = String(publish.description || '').trim() || inferredPublishDescription(storyLines);
    tags.value = Array.isArray(publish.tags) && publish.tags.length > 0
      ? publish.tags.join(',')
      : inferredPublishTags(storyLines);

    if (isDefaultScript) {
      shots.value.forEach((shot, index) => {
        const imageUrl = littleFoxReferenceImages[index] || '';
        if (!imageUrl || shot.imageUrl) return;
        shot.imageUrl = imageUrl;
        shot.imageApproved = true;
        shot.prepared = true;
      });
    }
    saveDraft(false);
    showNotice('AI 已生成完整故事计划，后续流程和发布素材已更新');
    void generateMissingCharacterIdentitySheets();
  } catch (error: any) {
    const message = error?.message || 'AI 故事计划生成失败';
    storyPlanError.value = message;
    showNotice(message);
  } finally {
    storyPlanning.value = false;
  }
}

function refreshSelectedPrompt() {
  const shot = selectedShot.value;
  if (!shot) return;
  refreshShotPrompt(shot);
}

function firstFrameFingerprint(shot: Shot) {
  return JSON.stringify([shot.prompt, shot.english, shot.scene, shot.storyFact, shot.linkedAssets]);
}

async function prepareFirstFrame(shot: Shot, force = false) {
  if (!force && shot.firstFrameFingerprint === firstFrameFingerprint(shot) && shot.firstFrameAssetIds) return;
  const response = await fetch('/user/animated-storybook-video/first-frame-plan', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({
      context: JSON.stringify({ script: shot.english, scene: shot.scene, storyFact: shot.storyFact, currentPrompt: shot.prompt }),
      assets: [
        ...characters.value.map((item) => ({ id: item.id, name: item.name, kind: '角色', visual: item.visual })),
        ...scenes.value.map((item) => ({ id: item.id, name: item.name, kind: '场景', visual: item.visual })),
        ...props.value.map((item) => ({ id: item.id, name: item.name, kind: '道具', visual: item.visual })),
      ],
    }),
  });
  const result = await response.json();
  if (!response.ok || !result.data?.prompt) throw new Error(result.msg || '首帧状态提取失败，未提交生图');
  shot.prompt = result.data.prompt;
  shot.firstFrameAssetIds = result.data.visible_asset_ids;
  shot.firstFrameFingerprint = firstFrameFingerprint(shot);
  shot.prepared = false;
  saveDraft(false);
}

async function refreshShotPrompt(shot: Shot) {
  if (workbenchProps.localMode) {
    if (shot.imageLoading) return;
    shot.imageLoading = true;
    try {
      await prepareFirstFrame(shot, true);
      shot.imageError = '';
      shot.imageApproved = false;
      showNotice('首帧提示词已刷新，仅描述起始画面');
    } catch (error: any) { shot.imageError = error.message; }
    finally { shot.imageLoading = false; saveDraft(false); }
    return;
  }
  shot.linkedAssets = shot.linkedAssets.trim() || inferLinkedAssets(shot.english, shot.kind);
  shot.prompt = enforceImagePromptConsistency({
    ...shot,
    prompt: buildPrompt(shot.english, shot.scene, shot.emotion, shot.linkedAssets, shot.kind),
  });
  shot.prepared = false;
  shot.imageApproved = false;
  saveDraft(false);
  showNotice('镜头提示词已刷新');
}

function approvePreparation(shot: Shot) {
  syncAnimationPromptFromCurrentShot(shot);
  shot.prepared = true;
  saveDraft(false);
  showNotice(`镜头 ${shot.id} 提示词已确认`);
}

function approveAllPreparation() {
  shots.value.forEach((shot) => {
    syncAnimationPromptFromCurrentShot(shot);
    shot.prepared = true;
  });
  saveDraft(false);
  showNotice('全部分镜提示词已确认');
}

function approveAllImages() {
  const available = shots.value.filter((shot) => Boolean(shot.imageUrl));
  available.forEach((shot) => {
    shot.imageApproved = true;
    shot.prepared = true;
    syncAnimationPromptFromCurrentShot(shot);
  });
  saveDraft(false);
  showNotice(`已确认 ${available.length} 张已有图片`);
}

function approveImage(shot: Shot) {
  if (!shot.imageUrl) {
    showNotice('请先生成或上传图片');
    return;
  }
  shot.imageApproved = true;
  shot.prepared = true;
  syncAnimationPromptFromCurrentShot(shot);
  saveDraft(false);
  showNotice(`镜头 ${shot.id} 图片已确认`);
}

function createClientRequestId() {
  if (typeof crypto?.randomUUID === 'function') return crypto.randomUUID();

  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (token) => {
    const random = Math.floor(Math.random() * 16);
    const value = token === 'x' ? random : ((random & 0x3) | 0x8);
    return value.toString(16);
  });
}

async function generateShotImage(shot: Shot) {
  if (!shot.prompt.trim()) return;
  if (shot.imageLoading) return;
  if (workbenchProps.localMode) {
    shot.imageLoading = true;
    try { await prepareFirstFrame(shot); }
    catch (error: any) { shot.imageError = error.message; return; }
    finally { shot.imageLoading = false; }
  }
  const source = String(shot.linkedAssets || '').trim();
  const isLinked = (item: { id: string; name: string }) => {
    if (workbenchProps.localMode) return (shot.firstFrameAssetIds || []).includes(item.id);
    const links = source.toLowerCase().split(/[、,，;；\n|]+/).map((value) => value.trim());
    return links.includes(item.id.toLowerCase()) || links.includes(item.name.trim().toLowerCase());
  };
  const shotReferences = [
    ...characters.value.filter(isLinked).map((item) => ({ name: item.name, kind: '角色', url: item.identitySheetUrl, approved: item.identitySheetApproved })),
    ...scenes.value.filter(isLinked).map((item) => ({ name: item.name, kind: '场景', url: item.referenceImageUrl, approved: item.referenceImageApproved })),
    ...props.value.filter(isLinked).map((item) => ({ name: item.name, kind: '道具', url: item.referenceImageUrl, approved: item.referenceImageApproved })),
  ];
  const { references, describedAssets } = resolveShotReferences(shotReferences);
  if (workbenchProps.localMode) {
    if (references.length > 10) {
      shot.imageError = '每个分镜最多使用 10 张参考图，请精简关联资产。';
      showNotice(shot.imageError);
      return;
    }
  }
  if (shot.imageTaskStatus === 'uncertain') {
    const confirmed = window.confirm('上一条请求的返回连接已中断，重新生成可能产生一笔新的图片费用。确认继续重新生成吗？');
    if (!confirmed) return;
  }

  const clientRequestId = createClientRequestId();
  const characterReferenceUrls = workbenchProps.localMode ? references.map((item) => item.url as string) : approvedCharacterReferencesForShot(shot);
  const shotPrompt = workbenchProps.localMode ? [
    '生成本镜头第 0 秒的一张静态首帧。只呈现起始瞬间的构图、站位、姿态、表情、道具归属和光线；不画动作过程、后续结果、多格漫画、拼贴或文字。若下方描述包含连续动作，只取最初状态，后续动作交给视频阶段。',
    ...references.map((item, index) => `参考图 ${index + 1}：${item.kind}「${item.name}」。${item.kind === '角色' ? '四视图是同一个角色，只借用身份外观，不复制四栏或生成多个分身。' : item.kind === '场景' ? '保留环境特征和画风，按首帧所需视角重新构图。' : '保留道具外观，数量和位置按首帧描述。'}`),
    ...(describedAssets.length ? [`以下资产未附独立参考图，按文字描述自然绘制：${describedAssets.map((item) => item.name).join('、')}。若已在场景参考图中可见则沿用其外观，不要重复添加。`] : []),
    `首帧画面描述：\n${stripGlobalAssetBlocks(shot.prompt)}`,
    '未提供图片的资产按首帧描述生成。禁止补入首帧描述以外的物件，参考图中的额外物件也不得复制进来。',
    currentAssetGenerationConstraints(),
    '参考图用于外观一致性，不代表所有对象都要出现在首帧；只画首帧描述中可见的对象。',
  ].join('\n\n') : [
    characterReferenceUrls.length > 0 ? `输入参考图是当前镜头实际出现的 ${characterReferenceUrls.length} 个角色四视图身份表。每张参考图只用于锁定对应角色的脸型、五官、头身比例、体型、毛色或肤色、服装和配饰；不要复制四栏排版、纯色背景或设定表构图，也不要生成参考图中有但当前剧情事实未出现的角色。请生成下面描述的全新剧情画面。` : '',
    promptWithCurrentAssetConstraints(shot),
  ].filter(Boolean).join('\n\n');
  shot.imageTaskId = clientRequestId;
  shot.imageTaskStatus = 'processing';
  shot.imageLoading = true;
  shot.imageError = '';
  shot.imageApproved = false;
  saveDraft(false);

  const controller = new AbortController();
  const timeout = window.setTimeout(() => controller.abort(), 260000);

  try {
    const response = await fetch('/user/image-studio/generate', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      signal: controller.signal,
      body: JSON.stringify({
        prompt: shotPrompt,
        model: imageModel.value,
        size: imageSize.value,
        quality: imageQuality.value,
        response_format: 'url',
        client_request_id: clientRequestId,
        aspect_ratio: videoAspectRatioValue(),
        reference_urls: characterReferenceUrls,
        reference_mode: workbenchProps.localMode ? 'separate' : undefined,
      }),
    });

    const data = await response.json().catch(() => ({}));
    shot.imageTaskId = data.data?.client_request_id || clientRequestId;
    shot.imageTaskStatus = data.data?.result_status || (response.ok ? 'completed' : 'uncertain');
    if (!response.ok || data.code !== 200) {
      throw new Error(data.msg || '图片生成失败，请稍后重试');
    }

    const image = data.data?.images?.[0];
    if (!image?.url) throw new Error('图片生成结果为空');

    shot.imageUrl = image.url;
    shot.imageRequestId = data.data?.request_id || '';
    shot.imageBilledAmount = data.data?.billed_amount;
    shot.imageTaskStatus = 'completed';
    saveDraft(false);
    showNotice(`镜头 ${shot.id} 图片已生成`);
  } catch (error: any) {
    shot.imageError = error?.name === 'AbortError'
      ? '图片生成等待超时，上游可能已经生成并计费。请先点击“刷新结果”查询网站是否已保存；如果仍无结果，请不要直接重新生成。'
      : (error?.message || '图片生成失败，请稍后重试');
    if (!shot.imageTaskStatus || shot.imageTaskStatus === 'processing') {
      shot.imageTaskStatus = 'uncertain';
    }
    saveDraft(false);
  } finally {
    window.clearTimeout(timeout);
    shot.imageLoading = false;
  }
}

async function generatePreparedImages() {
  const pending = shots.value.filter((shot) => shot.prepared && !shot.imageApproved && !shot.imageLoading);
  if (pending.length === 0) {
    showNotice('没有待生成的已确认分镜');
    return;
  }

  batchGenerating.value = true;
  try {
    for (let index = 0; index < pending.length; index += 1) {
      batchProgress.value = `正在生成 ${index + 1}/${pending.length}`;
      selectedShotId.value = pending[index].id;
      await generateShotImage(pending[index]);
    }
  } finally {
    batchGenerating.value = false;
    batchProgress.value = '';
  }
}

function refreshAnimationPrompt(shot: Shot) {
  ensureShotAnimationModel(shot);
  shot.animationPrompt = buildAnimationPrompt(shot);
  shot.animationPromptEdited = false;
  shot.animationPromptApproved = false;
  shot.videoApproved = false;
  saveDraft(false);
  showNotice(`镜头 ${shot.id} 动画提示词已刷新`);
}

async function generateLocalShotAudio(shot: Shot) {
  if (!voiceId.value.trim()) {
    showNotice('请先填写朗读音色 ID');
    return;
  }
  shot.audioLoading = true;
  shot.audioError = '';
  shot.voiceText = shot.voiceText?.trim() || storybookVoiceText(shot.english, shot.emotion);
  try {
    const response = await fetch('/user/animated-storybook-video/shot-audio', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        shot_id: shot.id,
        english: shot.english,
        emotion: shot.emotion,
        voice_text: shot.voiceText,
        voice_id: voiceId.value.trim(),
      }),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) throw new Error(data.msg || '分镜配音生成失败');
    shot.voiceUrl = String(data.data?.url || '');
    shot.audioDuration = Number(data.data?.audio_duration || 0);
    prepareLocalDirectorPlan(shot, true);
    shot.videoApproved = false;
    shot.upscaledVideoUrl = '';
    saveDraft(false);
    showNotice(`镜头 ${shot.id} 配音已生成，H3 时长 ${shot.duration} 秒`);
  } catch (error: any) {
    shot.audioError = error?.message || '分镜配音生成失败';
  } finally {
    shot.audioLoading = false;
  }
}

async function generateAllLocalShotAudios() {
  for (const shot of shots.value) {
    if (!shot.voiceUrl) await generateLocalShotAudio(shot);
  }
}

function prepareShotVoiceText(shot: Shot, overwrite = false) {
  if (overwrite || !shot.voiceText?.trim()) {
    shot.voiceText = storybookVoiceText(shot.english, shot.emotion);
  }
}

function openStage(stage: StageKey) {
  if (workbenchProps.localMode && stage === 'audio') {
    shots.value.forEach((shot) => prepareShotVoiceText(shot));
    saveDraft(false);
  }
  activeStage.value = stage;
}

async function upscaleLocalShot(shot: Shot) {
  if (!shot.videoUrl) {
    showNotice('请先生成并确认本镜头视频');
    return;
  }
  shot.upscaleLoading = true;
  shot.upscaleError = '';
  try {
    const response = await fetch('/user/animated-storybook-video/shot-upscale', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ shot_id: shot.id, video_url: shot.videoUrl }),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) throw new Error(data.msg || '分镜超分失败');
    shot.upscaledVideoUrl = String(data.data?.url || '');
    saveDraft(false);
    showNotice(`镜头 ${shot.id} 已超分至 2K`);
  } catch (error: any) {
    shot.upscaleError = error?.message || '分镜超分失败';
  } finally {
    shot.upscaleLoading = false;
  }
}

async function upscaleAllLocalShots() {
  for (const shot of shots.value) {
    if (shot.videoApproved && !shot.upscaledVideoUrl) await upscaleLocalShot(shot);
  }
}

function syncAnimationPromptFromCurrentShot(shot: Shot) {
  ensureShotAnimationModel(shot);
  if (shot.animationPromptEdited || shot.animationPromptApproved) return;
  const nextPrompt = buildAnimationPrompt(shot);
  if (shot.animationPrompt === nextPrompt) return;
  shot.animationPrompt = nextPrompt;
  shot.videoApproved = false;
  saveDraft(false);
}

function markShotPlanEdited(shot: Shot, options: { promptChanged?: boolean; textChanged?: boolean } = {}) {
  if (options.textChanged && !shot.chinese.trim()) {
    shot.chinese = inferChineseSubtitle(shot.english);
  }
  if (options.textChanged) {
    shot.storyFact = '';
    shot.animationBeats = '';
    shot.storyFactEdited = false;
    shot.animationBeatsEdited = false;
  }
  if (options.promptChanged) {
    shot.prepared = false;
    shot.imageTaskStatus = '';
    shot.imageError = '';
  }
  applyWholeStoryPlan(shots.value, true);
  syncAnimationPromptFromCurrentShot(shot);
  scheduleAutoSave();
}

function markStoryPlanFieldEdited(shot: Shot, field: 'storyFact' | 'animationBeats') {
  if (field === 'storyFact') shot.storyFactEdited = true;
  if (field === 'animationBeats') shot.animationBeatsEdited = true;
  syncAnimationPromptFromCurrentShot(shot);
  scheduleAutoSave();
}

function updateShotEditDuration(shot: Shot, value: unknown) {
  shot.duration = normalizeRecommendedEditDuration(value, 4);
  syncAnimationPromptFromCurrentShot(shot);
  scheduleAutoSave();
}

function markAnimationPromptEdited(shot: Shot) {
  shot.animationPromptEdited = true;
  shot.animationPromptApproved = false;
  shot.videoApproved = false;
  scheduleAutoSave();
}

function approveAnimationPrompt(shot: Shot) {
  if (!shot.animationPrompt.trim()) {
    showNotice('请先填写动画提示词');
    return;
  }
  shot.animationPromptEdited = true;
  shot.animationPromptApproved = true;
  shot.videoApproved = false;
  saveDraft(false);
  showNotice(`镜头 ${shot.id} 动画提示词已确认`);
}

function approveAllAnimationPrompts() {
  const available = shots.value.filter((shot) => shot.animationPrompt.trim());
  available.forEach((shot) => {
    shot.animationPromptEdited = true;
    shot.animationPromptApproved = true;
    shot.videoApproved = false;
  });
  saveDraft(false);
  showNotice(`已确认 ${available.length} 条动画提示词`);
}

function approveVideo(shot: Shot) {
  if (!shot.videoUrl) {
    showNotice('请先生成本镜头动画');
    return;
  }
  shot.videoApproved = true;
  shot.videoStatus = 'completed';
  shot.videoProgress = 100;
  saveDraft(false);
  showNotice(`镜头 ${shot.id} 动画已确认`);
}

function approveAllVideos() {
  const available = shots.value.filter((shot) => Boolean(shot.videoUrl));
  available.forEach((shot) => {
    shot.videoApproved = true;
    shot.videoStatus = 'completed';
    shot.videoProgress = 100;
  });
  saveDraft(false);
  showNotice(`已确认 ${available.length} 条已有动画`);
}

function hasSubmittedVideoTask(shot: Shot) {
  return Boolean((shot.videoRawTaskId || shot.videoTaskId || '').trim());
}

async function queryShotVideoStatus(shot: Shot, taskId: string) {
  const route = shotVideoRoute(shot);
  const response = await fetch('/user/animated-storybook-video/shot-video/status', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    body: JSON.stringify({
      task_id: shot.videoRawTaskId || taskId,
      model: route.model,
      model_config: route.config,
    }),
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok || data.code !== 200) {
    throw new Error(withH3UnavailableHint(data.msg || '动画任务查询失败', route.model));
  }

  return data.data || {};
}

function applyShotVideoStatus(shot: Shot, result: Record<string, any>) {
  shot.videoStatus = result.status || shot.videoStatus || '';
  shot.videoProgress = Number(result.progress || shot.videoProgress || 0);

  if (result.raw_task_id && !shot.videoRawTaskId) {
    shot.videoRawTaskId = String(result.raw_task_id);
  }

  if (result.task_id && !shot.videoTaskId) {
    shot.videoTaskId = String(result.task_id);
  }

  if (result.status === 'completed') {
    const videoUrl = result.video_url || result.url || '';
    if (!videoUrl) throw new Error('动画任务已完成，但没有返回视频地址');
    shot.videoUrl = videoUrl;
    shot.videoStatus = 'completed';
    shot.videoProgress = 100;
    shot.videoApproved = false;
    shot.videoError = '';
  }

  if (result.status === 'failed') {
    throw new Error(withH3UnavailableHint(result.error || '动画生成失败', shot.animationModel || defaultAnimationModel()));
  }
}

async function refreshShotImageResult(shot: Shot) {
  if (!shot.imageTaskId) {
    shot.imageError = '这条旧任务没有查询编号，请联系开发者核对。';
    return;
  }

  shot.imageRefreshing = true;
  try {
    const response = await fetch(`/user/image-studio/results/${encodeURIComponent(shot.imageTaskId)}`, {
      headers: { Accept: 'application/json' },
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) {
      throw new Error(data.msg || '刷新图片结果失败');
    }

    shot.imageTaskStatus = String(data.data?.status || '');
    const image = data.data?.images?.[0];
    if (shot.imageTaskStatus === 'completed' && image?.url) {
      shot.imageUrl = image.url;
      shot.imageRequestId = data.data?.request_id || shot.imageRequestId || '';
      shot.imageBilledAmount = data.data?.billed_amount;
      shot.imageError = '';
      showNotice(`镜头 ${shot.id} 图片结果已恢复`);
    } else {
      shot.imageError = data.msg || '图片结果尚未返回，请联系开发者核对。';
    }
    saveDraft(false);
  } catch (error: any) {
    shot.imageError = error?.message || '刷新图片结果失败，请联系开发者核对。';
  } finally {
    shot.imageRefreshing = false;
  }
}

async function refreshShotVideoStatus(shot: Shot, showResult = true) {
  const taskId = shot.videoRawTaskId || shot.videoTaskId || '';
  if (!taskId) {
    if (showResult) showNotice('本镜头还没有可查询的动画任务号');
    return false;
  }

  shot.videoRefreshing = true;
  shot.videoError = '';
  try {
    const result = await queryShotVideoStatus(shot, taskId);
    applyShotVideoStatus(shot, result);
    saveDraft(false);
    if (showResult) {
      showNotice(result.status === 'completed' ? `镜头 ${shot.id} 动画结果已刷新` : `镜头 ${shot.id} 当前状态：${shot.videoStatus || '处理中'}`);
    }
    return shot.videoStatus === 'completed' && Boolean(shot.videoUrl);
  } catch (error: any) {
    shot.videoError = error?.message || '动画任务查询失败';
    if (showResult) showNotice(shot.videoError || '动画任务查询失败');
    return false;
  } finally {
    shot.videoRefreshing = false;
  }
}

async function refreshSubmittedShotVideos(showResult = true) {
  const pending = shots.value.filter((shot) => hasSubmittedVideoTask(shot) && !shot.videoUrl && !shot.videoLoading && !shot.videoRefreshing);
  if (pending.length === 0) {
    if (showResult) showNotice('没有需要刷新的动画任务');
    return;
  }

  batchRefreshingVideos.value = true;
  try {
    const results = await Promise.all(pending.map((shot) => refreshShotVideoStatus(shot, false).catch(() => false)));
    const completed = results.filter(Boolean).length;
    const failed = pending.filter((shot) => shot.videoError).length;
    if (showResult) {
      showNotice(`已刷新 ${pending.length} 个任务，取回 ${completed} 个视频${failed ? `，${failed} 个查询失败` : ''}`);
    }
  } finally {
    batchRefreshingVideos.value = false;
  }
}

async function pollShotVideo(shot: Shot, taskId: string) {
  for (let attempt = 0; attempt < 90; attempt += 1) {
    await new Promise((resolve) => window.setTimeout(resolve, attempt === 0 ? 1500 : 5000));
    const result = await queryShotVideoStatus(shot, taskId);
    applyShotVideoStatus(shot, result);
    saveDraft(false);

    if (result.status === 'completed') {
      showNotice(`镜头 ${shot.id} 动画已生成`);
      return;
    }
  }

  throw new Error(withH3UnavailableHint('动画任务还在处理中，可稍后点击“刷新任务结果”取回视频', shot.animationModel || defaultAnimationModel()));
}

async function generateShotVideo(shot: Shot) {
  if (!shot.imageUrl || !shot.imageApproved) {
    showNotice('请先确认本镜头图片');
    return;
  }
  if (workbenchProps.localMode && !shot.voiceUrl) {
    showNotice('请先在 04 分镜音频中生成本镜头配音');
    return;
  }
  ensureShotAnimationModel(shot);
  const route = shotVideoRoute(shot);
  if (animationRiskForShot(shot).level === 'high') {
    shot.animationPrompt = buildAnimationPrompt(shot);
    shot.animationPromptEdited = false;
    shot.animationPromptApproved = true;
  } else if (!shot.animationPrompt.trim()) {
    refreshAnimationPrompt(shot);
  } else {
    syncAnimationPromptFromCurrentShot(shot);
  }

  shot.videoLoading = true;
  shot.videoError = '';
  shot.videoApproved = false;
  shot.videoStatus = 'submitting';
  shot.videoProgress = 0;
  const audioReferences = audioReferenceForAnimatedShot(shot);
  const characterReferences: string[] = [];

  try {
    const response = await fetch('/user/animated-storybook-video/shot-video', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify({
        model: route.model,
        model_config: route.config,
        image_url: shot.imageUrl,
        prompt: animationPromptWithCurrentAssetConstraints(shot),
        aspect_ratio: videoAspectRatioValue(),
        duration: route.duration,
        resolution: route.resolution,
        h3_mode: workbenchProps.localMode ? 'first_last' : (route.model === defaultAnimationModel() && audioReferences.length > 0 ? 'reference' : undefined),
        reference_images: characterReferences,
        reference_audios: audioReferences,
        audio: !workbenchProps.localMode && audioReferences.length > 0,
      }),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) {
      throw new Error(withH3UnavailableHint(data.msg || '动画任务提交失败', route.model));
    }

    const billing = data.data?.billing;
    if (billing?.cost) {
      showNotice(`镜头 ${shot.id} 动画任务已提交，模型：${shotAnimationModelLabel(shot)}，已扣费 ${billing.cost} 元，当前余额 ${billing.balance ?? '-'} 元`);
    }

    const directVideoUrl = data.data?.video_url || data.data?.url || '';
    if (directVideoUrl) {
      shot.videoUrl = directVideoUrl;
      shot.videoApproved = true;
      shot.videoStatus = 'completed';
      shot.videoProgress = 100;
      showNotice(`镜头 ${shot.id} 动画已生成`);
      saveDraft(false);
      return;
    }

    const taskId = data.data?.task_id || data.data?.id || '';
    const rawTaskId = data.data?.raw_task_id || data.data?.id || taskId;
    if (!taskId) throw new Error(withH3UnavailableHint('动画任务没有返回 task_id', route.model));

    shot.videoTaskId = taskId;
    shot.videoRawTaskId = rawTaskId;
    shot.videoStatus = data.data?.status || 'queued';
    shot.videoProgress = Number(data.data?.progress || 0);
    saveDraft(false);
    await pollShotVideo(shot, taskId);
  } catch (error: any) {
    shot.videoError = withH3UnavailableHint(error?.message || '动画生成失败', route.model);
  } finally {
    shot.videoLoading = false;
  }
}

async function generateApprovedShotVideos() {
  const pending = shots.value.filter((shot) => shot.imageApproved && !shot.videoApproved && !shot.videoLoading);
  if (pending.length === 0) {
    showNotice('没有待生成动画的已确认分镜图');
    return;
  }

  batchAnimating.value = true;
  try {
    for (let index = 0; index < pending.length; index += 1) {
      batchAnimationProgress.value = `正在生成 ${index + 1}/${pending.length}`;
      selectedShotId.value = pending[index].id;
      await generateShotVideo(pending[index]);
    }
  } finally {
    batchAnimating.value = false;
    batchAnimationProgress.value = '';
  }
}

function onImageFileChange(event: Event, shot: Shot) {
  const target = event.target as HTMLInputElement;
  const file = target.files?.[0];
  if (!file) return;

  const reader = new FileReader();
  reader.onload = () => {
    shot.imageUrl = String(reader.result || '');
    shot.imageApproved = false;
    saveDraft(false);
  };
  reader.readAsDataURL(file);
}

async function onShotVideoFileChange(event: Event, shot: Shot) {
  const target = event.target as HTMLInputElement;
  const file = target.files?.[0];
  if (!file) return;

  shot.videoLoading = true;
  shot.videoError = '';
  shot.videoApproved = false;
  shot.videoStatus = 'uploading';
  shot.videoProgress = 0;

  try {
    const form = new FormData();
    form.append('video', file);
    const response = await fetch('/user/animated-storybook-video/shot-video/upload', {
      method: 'POST',
      headers: { Accept: 'application/json' },
      body: form,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) {
      throw new Error(data.msg || '本地动画视频上传失败');
    }

    shot.videoUrl = data.data?.url || '';
    shot.videoTaskId = '';
    shot.videoRawTaskId = '';
    shot.videoStatus = 'completed';
    shot.videoProgress = 100;
    shot.videoApproved = false;
    saveDraft(false);
    showNotice(`镜头 ${shot.id} 本地动画视频已上传`);
  } catch (error: any) {
    shot.videoError = error?.message || '本地动画视频上传失败';
    shot.videoStatus = 'failed';
  } finally {
    shot.videoLoading = false;
    target.value = '';
  }
}

async function onBgmChange(event: Event) {
  const target = event.target as HTMLInputElement;
  bgmFile.value = target.files?.[0] || null;
  bgmName.value = bgmFile.value?.name || '';
  bgmFileSize.value = bgmFile.value?.size || 0;
  bgmStoredUrl.value = '';
  bgmError.value = '';

  if (!bgmFile.value) {
    saveDraft(false);
    return;
  }

  bgmUploading.value = true;
  try {
    const form = new FormData();
    form.append('bgm', bgmFile.value);
    const response = await fetch('/user/storybook-video/bgm', {
      method: 'POST',
      headers: { Accept: 'application/json' },
      body: form,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) {
      throw new Error(data.msg || 'BGM 上传失败');
    }
    bgmStoredUrl.value = data.data?.url || '';
    bgmName.value = data.data?.name || bgmName.value;
    bgmFileSize.value = data.data?.size || bgmFileSize.value;
    saveDraft(false);
    showNotice('BGM 已保存到草稿');
  } catch (error: any) {
    bgmError.value = error?.message || 'BGM 上传失败';
  } finally {
    bgmUploading.value = false;
  }
}

function useBuiltInBgm() {
  bgmFile.value = null;
  bgmName.value = builtInBgm.name;
  bgmFileSize.value = builtInBgm.size;
  bgmStoredUrl.value = builtInBgm.url;
  bgmError.value = '';
  saveDraft(false);
  showNotice('已使用内置 BGM');
}

function clearBgm() {
  bgmFile.value = null;
  bgmName.value = '';
  bgmFileSize.value = 0;
  bgmStoredUrl.value = '';
  bgmError.value = '';
  saveDraft(false);
  showNotice('已移除 BGM');
}

async function assembleVideo() {
  if (!readyForOutput.value || assembling.value) return;

  assembling.value = true;
  assembleError.value = '';
  videoUrl.value = '';

  const form = new FormData();
  form.append('payload', JSON.stringify(animatedOutputPayload()));

  if (bgmFile.value) form.append('bgm', bgmFile.value);

  try {
    const response = await fetch(workbenchProps.staticMode ? '/user/storybook-video/assemble' : '/user/animated-storybook-video/assemble', {
      method: 'POST',
      headers: {
        Accept: 'application/json',
      },
      body: form,
    });

    const responseText = await response.text();
    let data: any = {};
    try {
      data = responseText ? JSON.parse(responseText) : {};
    } catch {
      data = {};
    }
    if (!response.ok || data.code !== 200) {
      const detail = data.msg || responseText || `HTTP ${response.status}`;
      const message = String(detail).slice(0, 600);
      throw new Error(message.startsWith('视频合成失败') ? message : `视频合成失败：${message}`);
    }

    videoUrl.value = data.data?.url || '';
    showNotice('视频已生成');
  } catch (error: any) {
    assembleError.value = error?.message || '视频组装失败';
  } finally {
    assembling.value = false;
  }
}

function animatedOutputPayload() {
  return {
    aspect_ratio: videoAspectRatioValue(),
    video_resolution: videoResolution.value,
    voice_id: voiceId.value,
    use_tts: workbenchProps.localMode ? false : useTts.value,
    use_existing_audio: workbenchProps.localMode,
    bgm_volume: bgmVolume.value,
    bgm_expected: Boolean(bgmStoredUrl.value || bgmFile.value),
    bgm_url: bgmStoredUrl.value,
    title_pause: 0,
    sentence_pause: sentencePause.value,
    subtitle_opacity: subtitleOpacity.value,
    opening_title_enabled: false,
    opening_title: openingTitleText.value,
    opening_title_subtitle: openingTitleSubtext.value,
    opening_title_size: openingTitleSize.value,
    opening_title_color: openingTitleColor.value,
    opening_title_position: openingTitlePosition.value,
    opening_title_bg_opacity: openingTitleBgOpacity.value,
    opening_title_duration: openingTitleDuration.value,
    title: videoTitle.value,
    shots: shots.value.map((shot) => ({
      id: shot.id,
      kind: shot.kind,
      english: shot.english,
      chinese: shot.chinese,
      emotion: shot.emotion,
      duration: shot.duration,
      image_url: shot.imageUrl,
      video_url: workbenchProps.localMode ? (shot.upscaledVideoUrl || shot.videoUrl) : shot.videoUrl,
      voice_url: shot.voiceUrl || '',
      voice_text: shot.voiceText || '',
      animation_prompt: shot.animationPrompt,
      animation_model: shot.animationModel || recommendedAnimationModel(shot),
      story_fact: shot.storyFact,
      animation_beats: shot.animationBeats,
    })),
  };
}

async function packageAssets() {
  if (!readyForOutput.value || packagingAssets.value) return;

  packagingAssets.value = true;
  assembleError.value = '';
  assetPackageUrl.value = '';

  const form = new FormData();
  form.append('payload', JSON.stringify(animatedOutputPayload()));
  if (bgmFile.value) form.append('bgm', bgmFile.value);

  try {
    const response = await fetch(workbenchProps.staticMode ? '/user/storybook-video/package-assets' : '/user/animated-storybook-video/package-assets', {
      method: 'POST',
      headers: {
        Accept: 'application/json',
      },
      body: form,
    });

    const responseText = await response.text();
    let data: any = {};
    try {
      data = responseText ? JSON.parse(responseText) : {};
    } catch {
      data = {};
    }
    if (!response.ok || data.code !== 200) {
      const detail = data.msg || responseText || `HTTP ${response.status}`;
      const message = String(detail).slice(0, 600);
      throw new Error(message.startsWith('素材打包失败') ? message : `素材打包失败：${message}`);
    }

    assetPackageUrl.value = data.data?.url || '';
    showNotice('素材包已生成');
  } catch (error: any) {
    assembleError.value = error?.message || '素材打包失败';
  } finally {
    packagingAssets.value = false;
  }
}

async function copyText(text: string, message = '已复制') {
  await navigator.clipboard.writeText(text);
  showNotice(message);
}

function productionPackage() {
  return [
    `# ${videoTitle.value}`,
    '',
    '## 栏目设置',
    `- 栏目：${columnName.value}`,
    `- 平台：${outputPlatform.value}`,
    `- 比例：${aspectRatio.value}`,
    `- 模式：${productionMode.value}`,
    '',
    '## 声音与合成',
    `- 朗读音色：${voiceId.value}`,
    `- 使用 TTS：${useTts.value ? '是' : '否'}`,
    `- BGM：${bgmName.value || '未上传'}`,
    `- BGM 音量：${bgmVolume.value}%`,
    `- 句间停顿：${sentencePause.value}s`,
    `- 字幕框透明度：${subtitleOpacity.value}%`,
    '',
    '## 分镜',
    ...shots.value.map(
      (shot) =>
        `${shot.id}. [${shot.kind}] ${shot.english} / ${shot.chinese}\n   提示词确认：${shot.prepared ? 'ready' : 'pending'}；图片确认：${shot.imageApproved ? 'approved' : 'pending'}；动画确认：${shot.videoApproved ? 'approved' : 'pending'}\n   视频模型：${shotAnimationModelLabel(shot)}\n   剧情事实：${shot.storyFact || '待生成'}\n   画面：${shot.scene}\n   动画动作：${shot.animationBeats || '待生成'}\n   图片：${shot.imageUrl || '待生成'}\n   动画：${shot.videoUrl || shot.videoTaskId || '待生成'}`,
    ),
  ].join('\n');
}

function currentDraftPayload() {
  return {
      columnName: columnName.value,
      animationPromptVersion,
      aspectRatio: aspectRatio.value,
      productionMode: productionMode.value,
      outputPlatform: outputPlatform.value,
      styleAnchor: styleAnchor.value,
      scriptText: scriptText.value,
      importedMaterial: importedMaterial.value,
      plannedScriptFingerprint: plannedScriptFingerprint.value,
      openingTitleEn: openingTitleEn.value,
      openingTitleCn: openingTitleCn.value,
      endingLineEn: endingLineEn.value,
      endingLineCn: endingLineCn.value,
      openingTitleEnabled: openingTitleEnabled.value,
      openingTitleText: openingTitleText.value,
      openingTitleSubtext: openingTitleSubtext.value,
      openingTitleSize: openingTitleSize.value,
      openingTitleColor: openingTitleColor.value,
      openingTitlePosition: openingTitlePosition.value,
      openingTitleBgOpacity: openingTitleBgOpacity.value,
      openingTitleDuration: openingTitleDuration.value,
      imageModel: imageModel.value,
      imageSize: imageSize.value,
      imageQuality: imageQuality.value,
      videoModel: defaultVideoModel,
      videoPreset: 'h3-comfy',
      videoConfigExpanded: false,
      videoModelConfig: { ...h3VideoConfigDefaults, api_key: '', base_url: '' },
      videoResolution: videoResolution.value,
      videoDuration: videoDuration.value,
      videoAudio: false,
      voiceId: voiceId.value,
      useTts: useTts.value,
      bgmName: bgmName.value,
      bgmFileSize: bgmFileSize.value,
      bgmStoredUrl: bgmStoredUrl.value,
      bgmVolume: bgmVolume.value,
      titlePause: titlePause.value,
      sentencePause: sentencePause.value,
      subtitleOpacity: subtitleOpacity.value,
      videoTitle: videoTitle.value,
      videoDescription: videoDescription.value,
      tags: tags.value,
      useSeriesDefaultAssets: useSeriesDefaultAssets.value,
      characters: characters.value,
      scenes: scenes.value,
      props: props.value,
      costumes: costumes.value,
      shots: shots.value,
      savedAt: new Date().toISOString(),
    };
}

function saveDraft(withNotice = true) {
  try {
    localStorage.setItem(storageKey, JSON.stringify(currentDraftPayload()));

    if (withNotice) showNotice('草稿已保存');
  } catch (error) {
    console.warn('Failed to save animated storybook draft', error);
    if (withNotice) showNotice('草稿过大，当前页面结果已保留，但未写入本地草稿');
  }
}

function exportDraft() {
  saveDraft(false);
  const payload = currentDraftPayload();
  const title = (videoTitle.value || columnName.value || 'storybook-draft')
    .replace(/[\\/:*?"<>|]+/g, '-')
    .replace(/\s+/g, '-')
    .slice(0, 48);
  const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = `${workbenchProps.staticMode ? 'static-storybook' : 'animated-storybook'}-${title}-${new Date().toISOString().slice(0, 10)}.json`;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
  showNotice('草稿文件已导出');
}

function triggerImportDraft() {
  draftFileInput.value?.click();
}

function importDraftFromFile(event: Event) {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  if (!file) return;
  const reader = new FileReader();
  reader.onload = () => {
    try {
      const text = String(reader.result || '');
      const data = JSON.parse(text);
      if (!data || !Array.isArray(data.shots)) {
        showNotice('草稿文件格式不正确');
        return;
      }
      localStorage.setItem(storageKey, JSON.stringify(data));
      loadDraft();
      showNotice('草稿已导入并加载');
    } catch {
      showNotice('草稿文件读取失败');
    } finally {
      input.value = '';
    }
  };
  reader.readAsText(file);
}

function hydrateShot(item: any): Shot {
  const shot = {
    id: Number(item.id || 1),
    kind: item.kind || 'story',
    english: String(item.english || ''),
    chinese: String(item.chinese || inferChineseSubtitle(String(item.english || ''))),
    scene: String(item.scene || ''),
    emotion: String(item.emotion || ''),
    linkedAssets: String(item.linkedAssets || ''),
    prompt: stripGlobalAssetBlocks(String(item.prompt || '')),
    imageUrl: String(item.imageUrl || ''),
    prepared: Boolean(item.prepared),
    imageApproved: Boolean(item.imageApproved),
    imageLoading: false,
    imageError: '',
    imageRequestId: item.imageRequestId || '',
    imageTaskId: item.imageTaskId || '',
    imageTaskStatus: item.imageTaskStatus || '',
    imageRefreshing: false,
    imageBilledAmount: item.imageBilledAmount,
    storyFact: String(item.storyFact || ''),
    storyFactEdited: Boolean(item.storyFactEdited),
    animationBeats: String(item.animationBeats || ''),
    animationBeatsEdited: Boolean(item.animationBeatsEdited),
    animationPrompt: stripGlobalAssetBlocks(String(item.animationPrompt || '')),
    animationPromptEdited: Boolean(item.animationPromptEdited),
    animationPromptApproved: Boolean(item.animationPromptApproved),
    videoUrl: String(item.videoUrl || ''),
    videoApproved: Boolean(item.videoApproved),
    videoLoading: false,
    videoError: '',
    videoTaskId: String(item.videoTaskId || ''),
    videoRawTaskId: String(item.videoRawTaskId || ''),
    videoStatus: String(item.videoStatus || ''),
    videoProgress: Number(item.videoProgress || 0),
    videoRefreshing: false,
    animationModel: String(item.animationModel || ''),
    animationModelManual: Boolean(item.animationModelManual),
    voiceUrl: String(item.voiceUrl || ''),
    voiceText: String(item.voiceText || storybookVoiceText(String(item.english || ''), String(item.emotion || ''))),
    audioDuration: Number(item.audioDuration || 0),
    audioLoading: false,
    audioError: '',
    upscaledVideoUrl: String(item.upscaledVideoUrl || ''),
    upscaleLoading: false,
    upscaleError: '',
    duration: normalizeRecommendedEditDuration(item.duration, 4),
  } as Shot;
  if (!shot.animationPrompt.trim()) {
    shot.animationPrompt = buildAnimationPrompt(shot);
  }
  ensureShotAnimationModel(shot);
  return shot;
}

function normalizeStoryShots(items: any[]): Shot[] {
  return items
    .map(hydrateShot)
    .filter((shot) => shot.kind === 'story')
    .map((shot, index) => ({
      ...shot,
      id: index + 1,
      kind: 'story',
    }));
}

function loadDraft() {
  loadSeriesDefaultAssets();
  const raw = localStorage.getItem(storageKey);
  if (!raw) {
    shots.value = [];
    draftReady.value = true;
    return;
  }

  try {
    const data = JSON.parse(raw);
    columnName.value = data.columnName ?? columnName.value;
    aspectRatio.value = data.aspectRatio ?? aspectRatio.value;
    productionMode.value = data.productionMode ?? productionMode.value;
    outputPlatform.value = data.outputPlatform ?? outputPlatform.value;
    styleAnchor.value = resolveStorybookStyleAnchor(data.styleAnchor, workbenchProps.staticMode);
    scriptText.value = data.scriptText ?? scriptText.value;
    importedMaterial.value = data.importedMaterial && typeof data.importedMaterial === 'object' ? data.importedMaterial : null;
    plannedScriptFingerprint.value = String(data.plannedScriptFingerprint || (Array.isArray(data.shots) && data.shots.length > 0 ? currentScriptFingerprint() : ''));
    openingTitleEn.value = data.openingTitleEn ?? openingTitleEn.value;
    openingTitleCn.value = data.openingTitleCn ?? openingTitleCn.value;
    endingLineEn.value = data.endingLineEn ?? endingLineEn.value;
    endingLineCn.value = data.endingLineCn ?? endingLineCn.value;
    openingTitleEnabled.value = false;
    openingTitleText.value = data.openingTitleText ?? openingTitleEn.value ?? openingTitleText.value;
    openingTitleSubtext.value = data.openingTitleSubtext ?? openingTitleCn.value ?? openingTitleSubtext.value;
    openingTitleSize.value = data.openingTitleSize ?? openingTitleSize.value;
    openingTitleColor.value = data.openingTitleColor ?? openingTitleColor.value;
    openingTitlePosition.value = data.openingTitlePosition ?? openingTitlePosition.value;
    openingTitleBgOpacity.value = data.openingTitleBgOpacity ?? openingTitleBgOpacity.value;
    openingTitleDuration.value = data.openingTitleDuration ?? openingTitleDuration.value;
    imageModel.value = resolveStorybookImageModel(data.imageModel);
    imageSize.value = data.imageSize ?? imageSize.value;
    imageQuality.value = resolveStorybookImageQuality(data.imageQuality, data.imageModel);
    videoModel.value = defaultVideoModel;
    videoPreset.value = 'h3-comfy';
    videoConfigExpanded.value = false;
    videoModelConfig.value = { ...h3VideoConfigDefaults };
    normalizeCurrentVideoModelConfig();
    videoResolution.value = data.videoResolution ?? videoResolution.value;
    videoDuration.value = 5;
    videoAudio.value = false;
    voiceId.value = data.voiceId ?? voiceId.value;
    useTts.value = data.useTts ?? useTts.value;
    bgmName.value = data.bgmName ?? bgmName.value;
    bgmFileSize.value = data.bgmFileSize ?? bgmFileSize.value;
    bgmStoredUrl.value = data.bgmStoredUrl ?? bgmStoredUrl.value;
    bgmVolume.value = data.bgmVolume ?? bgmVolume.value;
    titlePause.value = data.titlePause ?? titlePause.value;
    sentencePause.value = data.sentencePause ?? sentencePause.value;
    subtitleOpacity.value = typeof data.subtitleOpacity === 'number' ? data.subtitleOpacity : subtitleOpacity.value;
    videoTitle.value = data.videoTitle ?? videoTitle.value;
    videoDescription.value = data.videoDescription ?? videoDescription.value;
    tags.value = data.tags ?? tags.value;
    useSeriesDefaultAssets.value = typeof data.useSeriesDefaultAssets === 'boolean' ? data.useSeriesDefaultAssets : useSeriesDefaultAssets.value;
    characters.value = data.characters ?? characters.value;
    scenes.value = data.scenes ?? scenes.value;
    props.value = data.props ?? props.value;
    costumes.value = data.costumes ?? costumes.value;
    shots.value = Array.isArray(data.shots) ? normalizeStoryShots(data.shots) : [];
    applyWholeStoryPlan(shots.value, true);
    if (Number(data.animationPromptVersion || 1) < animationPromptVersion) {
      shots.value = shots.value.map((shot) => ({
        ...shot,
        animationPrompt: (shot.animationPromptEdited || shot.animationPromptApproved) ? shot.animationPrompt : buildAnimationPrompt(shot),
      }));
    }
    selectedShotId.value = shots.value[0]?.id || 1;
    if (shots.value.length === 0) rebuildShots('restore');
    if (shots.value.length > 0 && isDefaultLittleFoxScript() && shots.value.some((shot) => !shot.imageUrl)) {
      applyLittleFoxReferenceImages(false);
    }
  } catch {
    shots.value = [];
    storyPlanError.value = '草稿读取失败，请重新生成完整故事计划';
  } finally {
    draftReady.value = true;
  }
}

onMounted(async () => {
  await loadDraft();
  if (new URLSearchParams(window.location.search).get('copywriting')) openMaterialImporter();
  window.setTimeout(() => {
    refreshSubmittedShotVideos(false);
  }, 800);
});

watch(
  [
    columnName,
    aspectRatio,
    productionMode,
    outputPlatform,
    styleAnchor,
    scriptText,
    openingTitleEn,
    openingTitleCn,
    endingLineEn,
    endingLineCn,
    openingTitleEnabled,
    openingTitleText,
    openingTitleSubtext,
    openingTitleSize,
    openingTitleColor,
    openingTitlePosition,
    openingTitleBgOpacity,
    openingTitleDuration,
    imageModel,
    imageSize,
    imageQuality,
    videoModel,
    videoPreset,
    videoConfigExpanded,
    videoModelConfig,
    videoResolution,
    videoDuration,
    videoAudio,
    voiceId,
    useTts,
    bgmName,
    bgmFileSize,
    bgmStoredUrl,
    bgmVolume,
    titlePause,
    sentencePause,
    subtitleOpacity,
    videoTitle,
    videoDescription,
    tags,
  ],
  scheduleAutoSave,
);

watch([characters, scenes, props, costumes, shots], scheduleAutoSave, { deep: true });
watch(videoModelConfig, scheduleAutoSave, { deep: true });
</script>

<template>
  <div class="min-h-screen bg-slate-50 p-6 text-slate-900 md:p-10">
    <div class="mx-auto max-w-[1500px] space-y-6">
      <header class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
          <div class="inline-flex items-center gap-2 rounded-full bg-cyan-50 px-3 py-1 text-xs font-black text-cyan-700">
            <BookOpen :size="14" />
            {{ workbenchProps.staticMode ? '静态绘本' : '动画绘本' }}
          </div>
          <h1 class="mt-3 text-3xl font-black tracking-tight">{{ workbenchProps.localMode ? '本地绘本工作台' : (workbenchProps.staticMode ? '绘本视频工作台' : '动画绘本工作台') }}</h1>
          <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">
            {{ workbenchProps.staticMode ? '在同一个页面完成脚本拆分、资产确认、竖版图片生成、声音字幕、素材包下载与 MP4 组装。' : '在同一个页面完成脚本拆分、资产确认、GPT 图片生成、首帧图生轻动画、声音字幕和 MP4 组装。' }}
          </p>
          <p class="mt-2 max-w-3xl rounded-2xl bg-amber-50 px-4 py-2 text-xs font-bold leading-5 text-amber-800">
            草稿会自动保存在当前浏览器。关机后同一电脑、同一浏览器再次打开通常可继续；换电脑、换浏览器或清除站点数据前，请先导出草稿文件。
          </p>
        </div>
        <div class="flex flex-wrap gap-2">
          <button class="inline-flex items-center gap-2 rounded-2xl border border-slate-200 bg-white px-5 py-3 text-sm font-black text-slate-700" @click="saveDraft()">
            <Save :size="18" />
            保存草稿
          </button>
          <button class="inline-flex items-center gap-2 rounded-2xl border border-slate-200 bg-white px-5 py-3 text-sm font-black text-slate-700" @click="exportDraft">
            <Copy :size="18" />
            导出草稿
          </button>
          <button class="inline-flex items-center gap-2 rounded-2xl border border-slate-200 bg-white px-5 py-3 text-sm font-black text-slate-700" @click="triggerImportDraft">
            <Upload :size="18" />
            导入草稿
          </button>
          <input ref="draftFileInput" type="file" accept="application/json,.json" class="hidden" @change="importDraftFromFile" />
          <button class="inline-flex items-center gap-2 rounded-2xl bg-slate-950 px-5 py-3 text-sm font-black text-white" @click="copyText(productionPackage(), '生产包已复制')">
            <Copy :size="18" />
            复制生产包
          </button>
        </div>
      </header>

      <div v-if="notice" class="fixed right-6 top-6 z-50 rounded-2xl bg-slate-950 px-5 py-3 text-sm font-black text-white shadow-xl">
        {{ notice }}
      </div>

      <div class="grid gap-6 xl:grid-cols-[260px_minmax(0,1fr)_320px]">
        <aside class="space-y-4 xl:sticky xl:top-6 xl:self-start">
          <section class="rounded-[1.5rem] border border-slate-100 bg-white p-4 shadow-sm">
            <div class="mb-4 text-sm font-black text-slate-950">{{ workbenchProps.localMode ? '本地绘本 SOP' : (workbenchProps.staticMode ? '静态绘本 SOP' : '动画绘本 SOP') }}</div>
            <div class="space-y-2">
              <button
                v-for="item in stageItems"
                :key="item.key"
                class="w-full rounded-2xl border p-3 text-left transition"
                :class="activeStage === (item.key as StageKey) ? 'border-cyan-300 bg-cyan-50 shadow-sm' : 'border-slate-100 bg-white hover:bg-slate-50'"
                @click="openStage(item.key as StageKey)"
              >
                <div class="flex items-center justify-between gap-2">
                  <div class="flex items-center gap-2">
                    <component :is="item.icon" class="text-cyan-600" :size="17" />
                    <span class="text-sm font-black text-slate-900">{{ item.label }}</span>
                  </div>
                  <span class="rounded-full bg-slate-100 px-2 py-1 text-[10px] font-black text-slate-500">{{ stageStatus(item.key as StageKey) }}</span>
                </div>
                <div class="mt-1 pl-7 text-xs text-slate-400">{{ item.desc }}</div>
              </button>
            </div>
          </section>

          <section class="rounded-[1.5rem] border border-slate-100 bg-white p-4 shadow-sm">
            <div class="mb-3 text-sm font-black">流程状态</div>
            <div class="space-y-3 text-xs leading-6 text-slate-500">
              <div class="rounded-2xl bg-emerald-50 p-3 text-emerald-700">
                <div class="font-black">分镜图片</div>
                <p>{{ imageApprovedCount }}/{{ shots.length }} 已确认</p>
              </div>
              <div class="rounded-2xl bg-cyan-50 p-3 text-cyan-700">
                <div class="font-black">图片</div>
                <p>{{ imageApprovedCount }}/{{ shots.length }} 已确认</p>
              </div>
              <div v-if="!workbenchProps.staticMode" class="rounded-2xl bg-violet-50 p-3 text-violet-700">
                <div class="font-black">动画</div>
                <p>{{ videoApprovedCount }}/{{ shots.length }} 已确认</p>
              </div>
              <div class="rounded-2xl bg-slate-50 p-3 text-slate-600">
                <div class="font-black">合成</div>
                <p>{{ workbenchProps.staticMode ? '竖版图片可直接打包下载，也可在网站内组装为图片切换视频。' : '不生成片头片尾，视频直接从正文第一句开始。' }}</p>
              </div>
            </div>
          </section>
        </aside>

        <main class="space-y-6">
          <section v-if="activeStage === 'script'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm md:p-6">
            <div class="mb-5 flex items-center gap-3">
              <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-cyan-50 text-cyan-600">
                <FileText :size="22" />
              </div>
              <div>
                <h2 class="font-black text-slate-950">01 脚本输入与完整故事计划</h2>
                <p class="mt-1 text-xs text-slate-400">{{ workbenchProps.staticMode ? '输入正文后，一次性生成资产、分镜、字幕、竖版图片提示词和发布素材。' : '输入正文后，一次性生成分镜、字幕、图片提示词、剧情事实和动画动作拆解。' }}</p>
              </div>
            </div>
            <div class="mb-4 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-bold leading-6 text-amber-800">
              风险提示：拆解完成后请不要随意改动脚本。脚本文本一旦改动，系统会把它视为新的脚本输入，后续已生成或已确认的资产、分镜、图片、动画等内容可能会被清空，需要重新走流程。
            </div>
            <div class="grid gap-4 lg:grid-cols-[1fr_260px]">
              <label class="block">
                <span class="flex items-center justify-between gap-3 text-xs font-black text-slate-400">
                  正文脚本
                  <button type="button" class="inline-flex items-center gap-1 rounded-lg border border-cyan-200 bg-white px-2.5 py-1.5 text-xs font-black text-cyan-700 transition hover:bg-cyan-50" @click="openMaterialImporter()">
                    <LibraryBig :size="14" /> 从文案库导入
                  </button>
                </span>
                <textarea v-model="scriptText" rows="12" class="mt-2 w-full resize-none rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm leading-7 outline-none focus:border-cyan-300 focus:bg-white" @change="() => resetForNewScript()"></textarea>
                <p v-if="importedMaterial" class="mt-2 inline-flex items-center gap-1 rounded-lg bg-cyan-50 px-2.5 py-1.5 text-xs font-bold text-cyan-700">
                  <LibraryBig :size="13" /> 已引用文案：{{ importedMaterial.title || '未命名文案' }}
                </p>
              </label>
              <div class="space-y-3">
                <div class="rounded-2xl border border-cyan-100 bg-cyan-50 p-4 text-xs leading-6 text-cyan-800">
                  <div class="font-black">分镜规则</div>
                  <p class="mt-1">不生成标题图，不生成结尾引导图。正文第 1 行就是视频第 1 个镜头。后续步骤只做确认和微调。</p>
                </div>
                <button class="flex w-full items-center justify-center gap-2 rounded-xl bg-cyan-600 px-4 py-3 text-sm font-black text-white hover:bg-cyan-700 disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="storyPlanning" @click="rebuildShots('manual')">
                  <Loader2 v-if="storyPlanning" :size="17" class="animate-spin" />
                  <Wand2 v-else :size="17" />
                  {{ storyPlanning ? 'AI 正在拆解...' : '生成完整故事计划' }}
                </button>
                <div v-if="storyPlanError" class="rounded-2xl border border-red-100 bg-red-50 p-3 text-xs font-bold leading-5 text-red-700">
                  {{ storyPlanError }}
                </div>
              </div>
            </div>
          </section>

          <section v-if="activeStage === 'assets'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm md:p-6">
            <div class="mb-5 flex items-center gap-3">
              <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-violet-50 text-violet-600">
                <Sparkles :size="22" />
              </div>
              <div>
                <h2 class="font-black text-slate-950">02 风格与资产确认</h2>
                <p class="mt-1 text-xs text-slate-400">这里决定角色稳定性。后续每个分镜提示词都会引用这些资产。</p>
              </div>
            </div>

            <label class="block">
              <span class="text-xs font-black text-slate-400">统一风格锚点</span>
              <textarea v-model="styleAnchor" rows="4" class="mt-2 w-full resize-none rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm leading-7 outline-none focus:border-cyan-300 focus:bg-white" @input="persistAssetEdits"></textarea>
            </label>

            <div class="mt-5 rounded-2xl border border-violet-100 bg-violet-50 p-4">
              <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div>
                  <div class="text-sm font-black text-violet-950">系列默认资产</div>
                  <p class="mt-1 text-xs leading-5 text-violet-700">
                    适合“小狐狸系列”这类连续绘本。只会保留新脚本中仍明确出现的默认资产；输入小猫、小女孩等新故事时，旧资产不会混入。
                  </p>
                  <p v-if="seriesDefaultAssets" class="mt-1 text-xs font-bold text-violet-600">
                    已保存 {{ seriesDefaultAssetCount }} 个默认资产
                  </p>
                </div>
                <div class="flex flex-wrap gap-2">
                  <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-white px-3 py-2 text-xs font-black text-violet-800">
                    <input v-model="useSeriesDefaultAssets" type="checkbox" class="accent-violet-600" @change="persistSeriesDefaultEnabled" />
                    启用默认资产
                  </label>
                  <button class="rounded-xl bg-violet-600 px-4 py-2 text-xs font-black text-white transition hover:bg-violet-700" @click="saveCurrentAssetsAsSeriesDefault">
                    保存当前为默认
                  </button>
                  <button class="rounded-xl border border-violet-200 bg-white px-4 py-2 text-xs font-black text-violet-700 transition hover:bg-violet-100" @click="clearSeriesDefaultAssets">
                    清除默认
                  </button>
                </div>
              </div>
            </div>

            <div class="mt-5 flex flex-wrap gap-2">
              <button v-for="tab in assetTabs" :key="tab.key" class="rounded-xl px-4 py-2 text-sm font-black transition" :class="activeAssetTab === tab.key ? 'bg-slate-950 text-white' : 'bg-slate-100 text-slate-500'" @click="activeAssetTab = tab.key">
                {{ tab.label }}
              </button>
              <button class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-black text-emerald-700 transition hover:bg-emerald-100" @click="addAsset(activeAssetTab)">
                <Plus :size="16" />
                新增{{ assetTabs.find((tab) => tab.key === activeAssetTab)?.label }}
              </button>
              <button class="rounded-xl border border-violet-200 bg-violet-50 px-4 py-2 text-sm font-black text-violet-700 transition hover:bg-violet-100" :disabled="storyPlanning" @click="rebuildShots('manual')">
                AI 重建完整计划
              </button>
              <button v-if="activeAssetTab === 'characters'" class="inline-flex items-center gap-2 rounded-xl border border-cyan-200 bg-cyan-50 px-4 py-2 text-sm font-black text-cyan-700 transition hover:bg-cyan-100" @click="generateMissingCharacterIdentitySheets">
                <Sparkles :size="16" />
                生成缺失的角色四视图
              </button>
              <button v-if="activeAssetTab === 'scenes' || activeAssetTab === 'props'" class="inline-flex items-center gap-2 rounded-xl border border-cyan-200 bg-cyan-50 px-4 py-2 text-sm font-black text-cyan-700 transition hover:bg-cyan-100" @click="generateMissingAssetReferenceImages(activeAssetTab)">
                <Sparkles :size="16" />
                生成缺失的{{ activeAssetTab === 'scenes' ? '场景' : '道具' }}参考图
              </button>
            </div>

            <div v-if="activeAssetTab === 'characters'" class="mt-4 grid gap-4 lg:grid-cols-3">
              <article v-for="(item, index) in characters" :key="item.id" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <div class="mb-3 flex items-center justify-between gap-2">
                  <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-white px-3 py-2 text-xs font-black text-violet-700">
                    <input v-model="item.seriesDefault" type="checkbox" class="accent-violet-600" @change="persistAssetEdits" />
                    系列默认
                  </label>
                  <button class="inline-flex items-center gap-1 rounded-xl border border-red-100 bg-white px-3 py-2 text-xs font-black text-red-500 hover:bg-red-50" @click="removeAsset('characters', index)">
                    <Trash2 :size="14" />
                    删除
                  </button>
                </div>
                <input v-model="item.name" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-black outline-none" @input="markCharacterIdentityEdited(item)" />
                <textarea v-model="item.visual" rows="3" class="mt-3 w-full resize-none rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs leading-5 outline-none" @input="markCharacterIdentityEdited(item)"></textarea>
                <textarea v-model="item.personality" rows="2" class="mt-3 w-full resize-none rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs leading-5 outline-none" @input="markCharacterIdentityEdited(item)"></textarea>

                <div class="mt-4 overflow-hidden rounded-xl border border-slate-200 bg-white">
                  <div class="flex aspect-video items-center justify-center bg-slate-100">
                    <Loader2 v-if="item.identitySheetLoading" :size="24" class="animate-spin text-cyan-600" />
                    <img v-else-if="item.identitySheetUrl" :src="item.identitySheetUrl" :alt="`${item.name} 四视图`" class="h-full w-full object-contain" />
                    <div v-else class="px-4 text-center text-xs leading-5 text-slate-400">AI 将生成正脸特写、正面、侧面和背面四视图</div>
                  </div>
                  <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 p-3">
                    <span class="text-xs font-black" :class="item.identitySheetApproved ? 'text-emerald-600' : 'text-amber-600'">
                      {{ item.identitySheetApproved ? '四视图已确认' : (item.identitySheetUrl ? '四视图待确认' : (item.identitySheetTaskStatus === 'uncertain' ? '返回中断，待刷新' : '四视图待生成')) }}
                    </span>
                    <div class="flex gap-2">
                      <button v-if="item.identitySheetTaskId && !item.identitySheetUrl" class="inline-flex items-center gap-1 rounded-lg border border-cyan-200 bg-cyan-50 px-3 py-2 text-xs font-black text-cyan-700 disabled:opacity-50" :disabled="item.identitySheetRefreshing" @click="refreshCharacterIdentitySheet(item)">
                        <Loader2 v-if="item.identitySheetRefreshing" :size="14" class="animate-spin" />
                        <RefreshCw v-else :size="14" />
                        刷新结果
                      </button>
                      <button class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-700 disabled:opacity-50" :disabled="item.identitySheetLoading" @click="generateCharacterIdentitySheet(item)">
                        <RefreshCw :size="14" />
                        {{ item.identitySheetUrl ? '重新生成' : '生成' }}
                      </button>
                      <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-700 hover:border-cyan-200 hover:text-cyan-700">
                        <Upload :size="14" />
                        上传
                        <input class="hidden" type="file" accept="image/*" @change="onCharacterIdentityFileChange($event, item)" />
                      </label>
                      <button v-if="item.identitySheetUrl" class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-black text-white disabled:bg-slate-300" :disabled="item.identitySheetApproved" @click="approveCharacterIdentitySheet(item)">
                        <CheckCircle2 :size="14" />
                        {{ item.identitySheetApproved ? '已确认' : '确认' }}
                      </button>
                    </div>
                  </div>
                </div>
                <p v-if="item.identitySheetError" class="mt-2 text-xs leading-5 text-red-600">{{ item.identitySheetError }}</p>
              </article>
            </div>

            <div v-else class="mt-4 grid gap-4 lg:grid-cols-3">
              <article v-for="(item, index) in currentAssetList" :key="item.id" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <div class="mb-3 flex items-center justify-between gap-2">
                  <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-white px-3 py-2 text-xs font-black text-violet-700">
                    <input v-model="item.seriesDefault" type="checkbox" class="accent-violet-600" @change="persistAssetEdits" />
                    系列默认
                  </label>
                  <button class="inline-flex items-center gap-1 rounded-xl border border-red-100 bg-white px-3 py-2 text-xs font-black text-red-500 hover:bg-red-50" @click="removeAsset(activeAssetTab, index)">
                    <Trash2 :size="14" />
                    删除
                  </button>
                </div>
                <input v-model="item.name" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-black outline-none" @input="persistAssetEdits" />
                <textarea v-model="item.visual" rows="3" class="mt-3 w-full resize-none rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs leading-5 outline-none" @input="markAssetReferenceEdited(item)"></textarea>
                <input v-model="item.usage" class="mt-3 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-none" @input="markAssetReferenceEdited(item)" />
                <div v-if="activeAssetTab === 'scenes' || activeAssetTab === 'props'" class="mt-4 overflow-hidden rounded-xl border border-slate-200 bg-white">
                  <div class="flex aspect-video items-center justify-center bg-slate-100">
                    <Loader2 v-if="item.referenceImageLoading" :size="24" class="animate-spin text-cyan-600" />
                    <img v-else-if="item.referenceImageUrl" :src="item.referenceImageUrl" :alt="`${item.name} 参考图`" class="h-full w-full object-contain" />
                    <div v-else class="px-4 text-center text-xs leading-5 text-slate-400">
                      {{ activeAssetTab === 'scenes' ? 'AI 将生成场景环境参考图，也可本地上传' : 'AI 将生成道具外观参考图，也可本地上传' }}
                    </div>
                  </div>
                  <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 p-3">
                    <span class="text-xs font-black" :class="item.referenceImageApproved ? 'text-emerald-600' : 'text-amber-600'">
                      {{ item.referenceImageApproved ? '参考图已确认' : (item.referenceImageUrl ? '参考图待确认' : (item.referenceImageTaskStatus === 'uncertain' ? '返回中断，待刷新' : '参考图待生成')) }}
                    </span>
                    <div class="flex gap-2">
                      <button v-if="item.referenceImageTaskId && !item.referenceImageUrl" class="inline-flex items-center gap-1 rounded-lg border border-cyan-200 bg-cyan-50 px-3 py-2 text-xs font-black text-cyan-700 disabled:opacity-50" :disabled="item.referenceImageRefreshing" @click="refreshAssetReferenceImage(item)">
                        <Loader2 v-if="item.referenceImageRefreshing" :size="14" class="animate-spin" />
                        <RefreshCw v-else :size="14" />
                        刷新结果
                      </button>
                      <button class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-700 disabled:opacity-50" :disabled="item.referenceImageLoading" @click="generateAssetReferenceImage(item, activeAssetTab)">
                        <RefreshCw :size="14" />
                        {{ item.referenceImageUrl ? '重新生成' : '生成' }}
                      </button>
                      <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-700 hover:border-cyan-200 hover:text-cyan-700">
                        <Upload :size="14" />
                        上传
                        <input class="hidden" type="file" accept="image/*" @change="onAssetReferenceFileChange($event, item)" />
                      </label>
                      <button v-if="item.referenceImageUrl" class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-black text-white disabled:bg-slate-300" :disabled="item.referenceImageApproved" @click="approveAssetReferenceImage(item)">
                        <CheckCircle2 :size="14" />
                        {{ item.referenceImageApproved ? '已确认' : '确认' }}
                      </button>
                    </div>
                  </div>
                </div>
                <p v-if="item.referenceImageError" class="mt-2 text-xs leading-5 text-red-600">{{ item.referenceImageError }}</p>
              </article>
            </div>
          </section>

          <section v-if="activeStage === 'shots'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm md:p-6">
            <div class="mb-5 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
              <div class="flex items-center gap-3">
                <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600">
                  <Clapperboard :size="22" />
                </div>
                <div>
                  <h2 class="font-black text-slate-950">{{ workbenchProps.localMode ? '03 分镜首帧图' : '03 分镜列表' }}</h2>
                  <p class="mt-1 text-xs text-slate-400">确认提示词后，才进入批量生图。</p>
                </div>
              </div>
              <button class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-black text-white" @click="approveAllPreparation">
                <CheckCircle2 :size="17" />
                全部确认提示词
              </button>
            </div>
            <div class="mb-4 flex flex-wrap gap-2">
              <button class="inline-flex items-center justify-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-black text-white disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="batchGenerating" @click="generatePreparedImages">
                <Loader2 v-if="batchGenerating" :size="17" class="animate-spin" />
                <Sparkles v-else :size="17" />
                {{ batchGenerating ? batchProgress : '批量生成已确认分镜' }}
              </button>
              <button class="inline-flex items-center justify-center gap-2 rounded-xl border border-cyan-200 bg-cyan-50 px-4 py-3 text-sm font-black text-cyan-700" @click="approveAllImages">
                <CheckCircle2 :size="17" />
                批量确认已有图片
              </button>
              <button class="inline-flex items-center justify-center gap-2 rounded-xl border border-violet-200 bg-violet-50 px-4 py-3 text-sm font-black text-violet-700" @click="applyLittleFoxReferenceImages(true)">
                <ImageIcon :size="17" />
                填入小狐狸参考图
              </button>
            </div>

            <div class="space-y-4">
              <article v-for="shot in shots" :key="`detail-${shot.id}`" class="rounded-2xl border p-4 transition" :class="selectedShotId === shot.id ? 'border-cyan-300 bg-cyan-50/60' : 'border-slate-100 bg-white'">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                  <button class="text-left" @click="selectedShotId = shot.id">
                    <div class="text-xs font-black text-slate-400">镜头 {{ shot.id }} · {{ shot.kind }}</div>
                    <div class="mt-1 text-sm font-black text-slate-950">{{ shot.english }}</div>
                    <div class="mt-1 text-xs leading-5 text-slate-500">{{ shot.chinese || '中文待补充' }}</div>
                  </button>
                  <div class="flex shrink-0 flex-wrap gap-2">
                    <span class="rounded-full px-2 py-1 text-[10px] font-black" :class="shot.prepared ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-400'">
                      {{ shot.prepared ? 'prompt ok' : 'prompt pending' }}
                    </span>
                    <span class="rounded-full px-2 py-1 text-[10px] font-black" :class="shot.imageApproved ? 'bg-cyan-600 text-white' : (shot.imageUrl ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-400')">
                      {{ shot.imageApproved ? '图片已确认' : (shot.imageUrl ? '图片待确认' : '未生成图片') }}
                    </span>
                  </div>
                </div>

                <div class="mt-4 grid gap-4 xl:grid-cols-[1fr_220px]">
                  <div class="space-y-3">
                    <div v-if="!workbenchProps.localMode" class="grid gap-3 md:grid-cols-2">
                      <label>
                        <span class="text-xs font-black text-slate-400">英文 / 配音</span>
                        <input v-model="shot.english" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-bold outline-none focus:border-cyan-300" @input="markShotPlanEdited(shot, { textChanged: true })" />
                      </label>
                      <label>
                        <span class="text-xs font-black text-slate-400">中文字幕</span>
                        <input v-model="shot.chinese" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-bold outline-none focus:border-cyan-300" @input="markShotPlanEdited(shot)" />
                      </label>
                    </div>
                    <label class="block">
                      <span class="text-xs font-black text-slate-400">画面描述</span>
                      <textarea v-model="shot.scene" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm leading-6 outline-none focus:border-cyan-300" @input="markShotPlanEdited(shot)" @blur="syncAnimationPromptFromCurrentShot(shot)"></textarea>
                    </label>
                    <div class="grid gap-3 md:grid-cols-2">
                      <label>
                        <span class="text-xs font-black text-slate-400">情绪</span>
                        <input v-model="shot.emotion" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" @input="markShotPlanEdited(shot)" @blur="syncAnimationPromptFromCurrentShot(shot)" />
                      </label>
                      <label>
                        <span class="text-xs font-black text-slate-400">关联资产</span>
                        <input v-model="shot.linkedAssets" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" @input="markShotPlanEdited(shot)" @blur="syncAnimationPromptFromCurrentShot(shot)" />
                      </label>
                    </div>
                    <label class="block">
                      <span class="text-xs font-black text-slate-400">{{ workbenchProps.localMode ? '首帧提示词（第 0 秒静态画面）' : '图片提示词（中文）' }}</span>
                      <textarea v-model="shot.prompt" rows="5" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm leading-6 outline-none focus:border-cyan-300 focus:bg-white" @input="markShotPlanEdited(shot, { promptChanged: true })" @blur="syncAnimationPromptFromCurrentShot(shot)"></textarea>
                    </label>
                    <div class="flex flex-wrap gap-2">
                      <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-700" @click="refreshShotPrompt(shot)">
                        <RefreshCw :size="14" />
                        刷新提示词
                      </button>
                      <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-3 py-2 text-xs font-black text-white" @click="approvePreparation(shot)">
                        <CheckCircle2 :size="14" />
                        确认提示词
                      </button>
                      <button class="inline-flex items-center gap-2 rounded-xl bg-slate-950 px-3 py-2 text-xs font-black text-white disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="isImageGenerationLocked(shot)" @click="generateShotImage(shot)">
                        <Loader2 v-if="shot.imageLoading" :size="14" class="animate-spin" />
                        <Sparkles v-else :size="14" />
                        {{ shot.imageUrl ? '重生本图' : '生成图片' }}
                      </button>
                      <button v-if="shot.imageTaskId" class="inline-flex items-center gap-2 rounded-xl border border-cyan-200 bg-cyan-50 px-3 py-2 text-xs font-black text-cyan-700 disabled:cursor-not-allowed disabled:opacity-50" :disabled="shot.imageRefreshing" @click="refreshShotImageResult(shot)">
                        <Loader2 v-if="shot.imageRefreshing" :size="14" class="animate-spin" />
                        <RefreshCw v-else :size="14" />
                        刷新结果
                      </button>
                      <button class="inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-3 py-2 text-xs font-black text-white" @click="approveImage(shot)">
                        <CheckCircle2 :size="14" />
                        确认图片
                      </button>
                    </div>
                    <div v-if="shot.imageError" class="rounded-xl border border-red-100 bg-red-50 p-3 text-xs font-bold text-red-600">
                      {{ shot.imageError }}
                    </div>
                  </div>

                  <div>
                    <div class="relative overflow-hidden rounded-2xl bg-slate-100" :class="workbenchProps.staticMode ? 'aspect-[2/3]' : 'aspect-video'">
                      <div v-if="shot.imageApproved" class="absolute right-2 top-2 z-10 rounded-full bg-cyan-600 px-3 py-1 text-[10px] font-black text-white shadow">
                        已确认
                      </div>
                      <div v-else-if="shot.imageUrl" class="absolute right-2 top-2 z-10 rounded-full bg-amber-500 px-3 py-1 text-[10px] font-black text-white shadow">
                        待确认
                      </div>
                      <div v-if="shot.imageLoading" class="flex h-full w-full items-center justify-center">
                        <Loader2 :size="24" class="animate-spin text-cyan-600" />
                      </div>
                      <img v-else-if="shot.imageUrl" :src="shot.imageUrl" class="h-full w-full object-cover" />
                      <div v-else class="flex h-full w-full items-center justify-center text-xs font-bold text-slate-300">暂无图片</div>
                    </div>
                    <input v-model="shot.imageUrl" class="mt-3 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-none focus:border-cyan-300" placeholder="图片 URL 或 data URL" />
                    <label class="mt-3 flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-dashed border-slate-300 bg-white px-3 py-2 text-xs font-black text-slate-600 hover:border-cyan-300 hover:text-cyan-700">
                      <Upload :size="14" />
                      上传本地图片
                      <input class="hidden" type="file" accept="image/*" @change="onImageFileChange($event, shot)" />
                    </label>
                  </div>
                </div>
              </article>
            </div>

            <div class="hidden grid gap-3 lg:grid-cols-2">
              <button v-for="shot in shots" :key="shot.id" class="rounded-2xl border p-4 text-left transition" :class="selectedShotId === shot.id ? 'border-cyan-300 bg-cyan-50' : 'border-slate-100 bg-white hover:bg-slate-50'" @click="selectedShotId = shot.id">
                <div class="flex items-start justify-between gap-3">
                  <div class="min-w-0">
                    <div class="text-xs font-black text-slate-400">镜头 {{ shot.id }} · {{ shot.kind }}</div>
                    <div class="mt-1 truncate text-sm font-black text-slate-900">{{ shot.english }}</div>
                    <div class="mt-1 truncate text-xs text-slate-500">{{ shot.chinese || '中文待补充' }}</div>
                  </div>
                  <div class="flex shrink-0 flex-col items-end gap-1">
                    <span class="rounded-full px-2 py-1 text-[10px] font-black" :class="shot.prepared ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-400'">
                      {{ shot.prepared ? 'prompt ok' : 'prompt pending' }}
                    </span>
                    <span class="rounded-full px-2 py-1 text-[10px] font-black" :class="shot.imageApproved ? 'bg-cyan-600 text-white' : (shot.imageUrl ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-400')">
                      {{ shot.imageApproved ? '图片已确认' : (shot.imageUrl ? '图片待确认' : '未生成图片') }}
                    </span>
                  </div>
                </div>
              </button>
            </div>
          </section>

          <section v-if="activeStage === 'studio'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm md:p-6">
            <div class="mb-5 flex items-center gap-3">
              <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-rose-50 text-rose-600">
                <ImageIcon :size="22" />
              </div>
              <div>
                <h2 class="font-black text-slate-950">04 分镜工作台</h2>
                <p class="mt-1 text-xs text-slate-400">当前页直接生成图片，不再跳转图片生成工具。</p>
              </div>
            </div>

            <div class="mb-5 grid gap-3 md:grid-cols-3">
              <label>
                <span class="text-xs font-black text-slate-400">图片模型</span>
                <select v-model="imageModel" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none">
                  <option value="gpt-image-2">GPT Image 2（默认·ToAPIs）</option>
                  <option value="gpt-image-1">gpt-image-1</option>
                </select>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">图片尺寸</span>
                <select v-model="imageSize" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none">
                  <option value="1536x1024">横图 1536x1024</option>
                  <option value="1024x1024">方图 1024x1024</option>
                  <option value="1024x1536">竖图 1024x1536</option>
                </select>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">质量</span>
                <select v-model="imageQuality" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none">
                  <option value="auto">自动</option>
                  <option value="high">高质量</option>
                  <option value="medium">中等</option>
                  <option value="low">低消耗</option>
                </select>
              </label>
            </div>

            <div v-if="selectedShot" class="grid gap-5 xl:grid-cols-[1fr_360px]">
              <div class="space-y-4">
                <div class="grid gap-3 md:grid-cols-2">
                  <label>
                    <span class="text-xs font-black text-slate-400">英文字幕 / 朗读文本</span>
                    <input v-model="selectedShot.english" class="mt-1 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" @input="markShotPlanEdited(selectedShot, { textChanged: true })" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">中文字幕</span>
                    <input v-model="selectedShot.chinese" class="mt-1 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" @input="markShotPlanEdited(selectedShot)" />
                  </label>
                </div>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">画面描述</span>
                  <textarea v-model="selectedShot.scene" rows="3" class="mt-1 w-full resize-none rounded-xl border border-slate-200 p-4 text-sm leading-7 outline-none focus:border-cyan-300" @input="markShotPlanEdited(selectedShot)" @blur="syncAnimationPromptFromCurrentShot(selectedShot)"></textarea>
                </label>
                <div class="grid gap-3 md:grid-cols-2">
                  <label class="block">
                    <span class="text-xs font-black text-slate-400">情绪</span>
                    <input v-model="selectedShot.emotion" class="mt-1 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" @input="markShotPlanEdited(selectedShot)" @blur="syncAnimationPromptFromCurrentShot(selectedShot)" />
                  </label>
                  <label class="block">
                    <span class="text-xs font-black text-slate-400">关联资产</span>
                    <input v-model="selectedShot.linkedAssets" class="mt-1 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" @input="markShotPlanEdited(selectedShot)" @blur="syncAnimationPromptFromCurrentShot(selectedShot)" />
                  </label>
                </div>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">{{ workbenchProps.localMode ? '首帧提示词（第 0 秒静态画面）' : '图片提示词' }}</span>
                  <textarea v-model="selectedShot.prompt" rows="9" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm leading-7 outline-none focus:border-cyan-300 focus:bg-white" @input="markShotPlanEdited(selectedShot, { promptChanged: true })" @blur="syncAnimationPromptFromCurrentShot(selectedShot)"></textarea>
                </label>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">剧情事实</span>
                  <textarea v-model="selectedShot.storyFact" rows="2" class="mt-1 w-full resize-none rounded-xl border border-amber-100 bg-amber-50 p-4 text-sm leading-7 text-amber-900 outline-none focus:border-amber-300 focus:bg-white" @input="markStoryPlanFieldEdited(selectedShot, 'storyFact')" @blur="syncAnimationPromptFromCurrentShot(selectedShot)"></textarea>
                </label>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">5秒动作拆解</span>
                  <textarea v-model="selectedShot.animationBeats" rows="3" class="mt-1 w-full resize-none rounded-xl border border-violet-100 bg-violet-50 p-4 text-sm leading-7 text-violet-950 outline-none focus:border-violet-300 focus:bg-white" @input="markStoryPlanFieldEdited(selectedShot, 'animationBeats')" @blur="syncAnimationPromptFromCurrentShot(selectedShot)"></textarea>
                </label>
                <div class="flex flex-wrap gap-2">
                  <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700" @click="refreshSelectedPrompt">
                    <RefreshCw :size="16" />
                    刷新提示词
                  </button>
                  <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-black text-white" @click="approvePreparation(selectedShot)">
                    <CheckCircle2 :size="16" />
                    确认提示词
                  </button>
                  <button class="inline-flex items-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-black text-white disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="isImageGenerationLocked(selectedShot)" @click="generateShotImage(selectedShot)">
                    <Loader2 v-if="selectedShot.imageLoading" :size="16" class="animate-spin" />
                    <Sparkles v-else :size="16" />
                    {{ selectedShot.imageUrl ? '重新生成本图' : '生成本镜头图片' }}
                  </button>
                  <button v-if="selectedShot.imageTaskId" class="inline-flex items-center gap-2 rounded-xl border border-cyan-200 bg-cyan-50 px-4 py-3 text-sm font-black text-cyan-700 disabled:cursor-not-allowed disabled:opacity-50" :disabled="selectedShot.imageRefreshing" @click="refreshShotImageResult(selectedShot)">
                    <Loader2 v-if="selectedShot.imageRefreshing" :size="16" class="animate-spin" />
                    <RefreshCw v-else :size="16" />
                    刷新结果
                  </button>
                  <button class="inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-4 py-3 text-sm font-black text-white" @click="approveImage(selectedShot)">
                    <CheckCircle2 :size="16" />
                    确认图片
                  </button>
                  <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700" @click="copyText(selectedShot.prompt, '镜头提示词已复制')">
                    <Copy :size="16" />
                    复制提示词
                  </button>
                </div>
                <div v-if="selectedShot.imageError" class="rounded-xl border border-red-100 bg-red-50 p-3 text-sm font-bold text-red-600">
                  {{ selectedShot.imageError }}
                </div>
              </div>

              <div class="space-y-4">
                <div class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                  <div class="mb-3 flex items-center justify-between text-xs font-black text-slate-400">
                    <span>分镜图片</span>
                    <span>{{ selectedShot.imageApproved ? '已确认' : '待确认' }}</span>
                  </div>
                  <div class="relative aspect-video overflow-hidden rounded-2xl bg-white">
                    <div v-if="selectedShot.imageApproved" class="absolute right-2 top-2 z-10 rounded-full bg-cyan-600 px-3 py-1 text-[10px] font-black text-white shadow">
                      已确认
                    </div>
                    <div v-else-if="selectedShot.imageUrl" class="absolute right-2 top-2 z-10 rounded-full bg-amber-500 px-3 py-1 text-[10px] font-black text-white shadow">
                      待确认
                    </div>
                    <div v-if="selectedShot.imageLoading" class="flex h-full w-full items-center justify-center">
                      <Loader2 :size="28" class="animate-spin text-cyan-600" />
                    </div>
                    <img v-else-if="selectedShot.imageUrl" :src="selectedShot.imageUrl" class="h-full w-full object-cover" />
                    <div v-else class="flex h-full w-full items-center justify-center text-sm font-bold text-slate-300">暂无图片</div>
                  </div>
                  <input v-model="selectedShot.imageUrl" class="mt-3 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-none focus:border-cyan-300" placeholder="粘贴图片 URL 或 data URL" />
                  <label class="mt-3 flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-dashed border-slate-300 bg-white px-4 py-3 text-sm font-black text-slate-600 hover:border-cyan-300 hover:text-cyan-700">
                    <Upload :size="16" />
                    上传本地图片
                    <input class="hidden" type="file" accept="image/*" @change="onImageFileChange($event, selectedShot)" />
                  </label>
                </div>

                <button class="flex w-full items-center justify-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-black text-white disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="batchGenerating" @click="generatePreparedImages">
                  <Loader2 v-if="batchGenerating" :size="16" class="animate-spin" />
                  <Sparkles v-else :size="16" />
                  {{ batchGenerating ? batchProgress : '批量生成已确认分镜' }}
                </button>
              </div>
            </div>
          </section>

          <section v-if="activeStage === 'animation'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm md:p-6">
            <div class="mb-5 flex items-center gap-3">
              <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-violet-50 text-violet-600">
                <Video :size="22" />
              </div>
              <div>
                <h2 class="font-black text-slate-950">{{ workbenchProps.localMode ? '05 本机 H3 分镜生成' : '04 首帧图生表演动画' }}</h2>
                <p class="mt-1 text-xs text-slate-400">{{ workbenchProps.localMode ? '使用已确认分镜图，通过本机 ComfyUI API 提交任务；只读取 04 步音频的时长，不上传音频内容，配音在最终组装时加入。' : '使用已确认分镜图作为首帧图，优先生成角色表情、姿态和情绪动作，而不是简单推镜。' }}</p>
              </div>
            </div>

            <div v-if="!workbenchProps.localMode" class="mb-5 grid gap-3 md:grid-cols-4">
              <div class="rounded-2xl border border-violet-100 bg-violet-50 p-4 md:col-span-2">
                <div class="text-sm font-black text-violet-900">第三方视频生成服务</div>
                <p class="mt-2 text-xs leading-5 text-violet-700">
                  目前使用人数不多，限时开放：Wan 2.6 Flash 为 720P 0.8 元 / 5S 分镜、1080P 1.4 元 / 5S 分镜；Gemini Omni Flash（6S）为 720P 1 元 / 分镜、1080P 1.6 元 / 分镜；MiniMax H3 支持 4-6S，720P 0.5 元 / 分镜、1080P 0.8 元 / 分镜。当前普通模型预计 {{ animatedWanShotUnitCost }} 元 / 分镜，精修模型预计 {{ animatedGeminiShotUnitCost }} 元 / 分镜。使用前请先联系开发者确认余额充足，微信 colin2534。
                </p>
                <p class="mt-2 text-xs leading-5 text-violet-700">
                  所有镜头默认使用 MiniMax H3；开头第一镜、强情绪镜头和角色表演镜头只标记为“推荐精修”，不会自动切换模型。MiniMax H3 依赖云端本地模型服务，如不能使用，请联系管理员开机；需要备用模型时，可在单镜头右侧人工切换为 Wan 2.6 Flash 或 Gemini Omni Flash。
                </p>
              </div>
              <label>
                <span class="text-xs font-black text-slate-400">分辨率</span>
                <select v-model="videoResolution" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none">
                  <option value="720p">720p</option>
                  <option value="1080p">1080p</option>
                </select>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">单镜头时长 {{ videoDuration }}s</span>
                <select v-model.number="videoDuration" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none">
                  <option :value="4">4s</option>
                  <option :value="5">5s</option>
                  <option :value="6">6s</option>
                </select>
              </label>
              <label class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <span class="text-sm font-black text-slate-700">模型原生声音</span>
                <div class="mt-3 flex items-center gap-3">
                  <input v-model="videoAudio" type="checkbox" disabled class="h-5 w-5 accent-violet-600 disabled:opacity-50" />
                  <span class="text-xs text-slate-500">已固定关闭，统一用网站 TTS 和 BGM，降低单镜头成本。</span>
                </div>
              </label>
            </div>

            <div v-if="workbenchProps.localMode" class="mb-5 grid gap-3 md:grid-cols-3">
              <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 md:col-span-2">
                <div class="text-sm font-black text-emerald-900">本机 ComfyUI API · 127.0.0.1:8188</div>
                <p class="mt-2 text-xs leading-5 text-emerald-700">固定使用 MiniMax H3 低显存工作流，原始输出 768P。每个任务都保留任务号、状态和刷新结果按钮。</p>
              </div>
              <div class="rounded-2xl border border-slate-200 bg-white p-4 text-xs leading-6 text-slate-600">
                <div class="font-black text-slate-900">时长规则</div>
                <p>最短 4 秒，按音频向上取整，最长 15 秒。</p>
              </div>
            </div>

            <div v-if="false" class="mb-5 rounded-2xl border border-violet-100 bg-white p-4">
              <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                <div>
                  <div class="text-sm font-black text-slate-950">视频模型实验配置</div>
                  <p class="mt-1 text-xs leading-5 text-slate-500">仅作用于当前动画绘本工作台。用于快速测试云雾、ToAPIs、火山或其他兼容接口，不进入全站模型中转。</p>
                </div>
                <button class="rounded-xl border border-violet-100 bg-violet-50 px-3 py-2 text-xs font-black text-violet-700" @click="videoConfigExpanded = !videoConfigExpanded">
                  {{ videoConfigExpanded ? '收起配置' : '展开配置' }}
                </button>
              </div>

              <div v-if="videoConfigExpanded" class="mt-4 space-y-4">
                <div class="grid gap-3 md:grid-cols-4">
                  <label>
                    <span class="text-xs font-black text-slate-400">预设</span>
                    <select v-model="videoPreset" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none" @change="applyVideoPreset(videoPreset)">
                      <option value="yunwu-grok">云雾 Grok 对照</option>
                        <option value="yunwu-pixverse">云雾 PixVerse</option>
                        <option value="toapis-wan">ToAPIs Wan 2.6 Flash</option>
                        <option value="h3-comfy">MiniMax H3</option>
                        <option value="apiz-wan">APIZ Wan 2.6 Flash</option>
                        <option value="apiz-seedance-2">APIZ Seedance 2.0 Ark</option>
                        <option value="apiz-seedance-lite">APIZ Seedance Lite</option>
                        <option value="volcengine-seedance">火山 Seedance</option>
                      <option value="custom">自定义</option>
                    </select>
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">配置名称</span>
                    <input v-model="videoModelConfig.name" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 text-sm outline-none focus:border-violet-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">供应商</span>
                    <select v-model="videoModelConfig.provider" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none">
                      <option value="yunwu">云雾</option>
                      <option value="toapis">ToAPIs</option>
                      <option value="apiz">APIZ</option>
                      <option value="custom">自定义 / 火山</option>
                    </select>
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">鉴权方式</span>
                    <select v-model="videoModelConfig.auth_type" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none">
                      <option value="bearer">Bearer Token</option>
                      <option value="api_key_header">自定义 Header</option>
                      <option value="none">无鉴权</option>
                    </select>
                  </label>
                </div>

                <div class="grid gap-3 md:grid-cols-3">
                  <label class="md:col-span-1">
                    <span class="text-xs font-black text-slate-400">Base URL</span>
                    <input v-model="videoModelConfig.base_url" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-mono text-xs outline-none focus:border-violet-300" placeholder="例如 https://api.example.com/v1" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">API Key</span>
                    <input v-model="videoModelConfig.api_key" type="password" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-mono text-xs outline-none focus:border-violet-300" placeholder="仅保存到本机浏览器草稿" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">模型名</span>
                    <input v-model="videoModelConfig.model" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-mono text-xs outline-none focus:border-violet-300" placeholder="seedance / wan2.6-flash / ..." />
                  </label>
                </div>

                <div class="grid gap-3 md:grid-cols-4">
                  <label>
                    <span class="text-xs font-black text-slate-400">提交路径</span>
                    <input v-model="videoModelConfig.submit_path" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-mono text-xs outline-none focus:border-violet-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">查询路径</span>
                    <input v-model="videoModelConfig.query_path" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-mono text-xs outline-none focus:border-violet-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">首帧字段</span>
                    <input v-model="videoModelConfig.image_field" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-mono text-xs outline-none focus:border-violet-300" placeholder="image / image_urls / image_url" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">首帧传入方式</span>
                    <select v-model="videoModelConfig.image_transport" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-xs font-bold outline-none">
                      <option value="auto">自动</option>
                      <option value="data_url">Data URL</option>
                      <option value="url">直接 URL</option>
                      <option value="upload_to_toapis">上传到 ToAPIs</option>
                      <option value="upload_to_apiz">上传到 APIZ</option>
</select>
                  </label>
                </div>

                <div class="grid gap-3 md:grid-cols-5">
                  <label>
                    <span class="text-xs font-black text-slate-400">任务 ID 字段</span>
                    <input v-model="videoModelConfig.task_id_path" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-mono text-xs outline-none focus:border-violet-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">状态字段</span>
                    <input v-model="videoModelConfig.status_path" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-mono text-xs outline-none focus:border-violet-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">进度字段</span>
                    <input v-model="videoModelConfig.progress_path" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-mono text-xs outline-none focus:border-violet-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">视频 URL 字段</span>
                    <input v-model="videoModelConfig.video_url_path" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-mono text-xs outline-none focus:border-violet-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">错误字段</span>
                    <input v-model="videoModelConfig.error_path" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-mono text-xs outline-none focus:border-violet-300" />
                  </label>
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                  <label>
                    <span class="text-xs font-black text-slate-400">额外请求参数 JSON</span>
                    <textarea v-model="videoModelConfig.extra_payload_json" rows="3" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-mono text-xs outline-none focus:border-violet-300" placeholder='{"watermark":false}'></textarea>
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">额外请求头 JSON</span>
                    <textarea v-model="videoModelConfig.extra_headers_json" rows="3" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 font-mono text-xs outline-none focus:border-violet-300" placeholder='{"X-Request-Source":"storybook"}'></textarea>
                  </label>
                </div>
              </div>
            </div>

            <div class="mb-5 rounded-2xl border border-violet-100 bg-violet-50 p-4 text-sm leading-6 text-violet-800">
              <div class="font-black">生成规则</div>
              <p class="mt-1">动画只执行中低风险表演：低头、眼神、肩膀、手部、呼吸、短距离动作和情绪停顿。车辆进出、对象出现消失、复杂交接与遮挡变化会自动改为原地轻表演，剧情由首帧和旁白表达。</p>
            </div>

            <div class="mb-5 flex flex-wrap gap-2">
              <button class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-black text-emerald-700" @click="approveAllAnimationPrompts">
                <CheckCircle2 :size="16" />
                批量确认提示词
              </button>
              <button class="inline-flex items-center gap-2 rounded-xl bg-violet-600 px-4 py-3 text-sm font-black text-white disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="batchAnimating" @click="generateApprovedShotVideos">
                <Loader2 v-if="batchAnimating" :size="16" class="animate-spin" />
                <Sparkles v-else :size="16" />
                {{ batchAnimating ? batchAnimationProgress : '批量生成已确认图片的动画' }}
              </button>
              <button class="inline-flex items-center gap-2 rounded-xl border border-violet-200 bg-white px-4 py-3 text-sm font-black text-violet-700 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400" :disabled="batchRefreshingVideos" @click="refreshSubmittedShotVideos(true)">
                <Loader2 v-if="batchRefreshingVideos" :size="16" class="animate-spin" />
                <RefreshCw v-else :size="16" />
                {{ batchRefreshingVideos ? '正在刷新任务结果...' : '刷新已提交任务结果' }}
              </button>
              <button class="inline-flex items-center gap-2 rounded-xl border border-cyan-200 bg-cyan-50 px-4 py-3 text-sm font-black text-cyan-700" @click="approveAllVideos">
                <CheckCircle2 :size="16" />
                批量确认已有动画
              </button>
            </div>

            <div class="space-y-4">
              <article v-for="shot in shots" :key="`animation-${shot.id}`" class="rounded-2xl border p-4 transition" :class="selectedShotId === shot.id ? 'border-violet-300 bg-violet-50/60' : 'border-slate-100 bg-white'">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                  <button class="text-left" @click="selectedShotId = shot.id">
                    <div class="text-xs font-black text-slate-400">镜头 {{ shot.id }} · {{ shot.kind }}</div>
                    <div class="mt-1 text-sm font-black text-slate-950">{{ shot.english }}</div>
                    <div class="mt-1 text-xs leading-5 text-slate-500">{{ shot.chinese || '中文待补充' }}</div>
                  </button>
                  <div class="flex shrink-0 flex-wrap gap-2">
                    <span class="rounded-full px-2 py-1 text-[10px] font-black" :class="shotRefinementRecommended(shot) ? 'bg-fuchsia-100 text-fuchsia-700' : 'bg-slate-100 text-slate-400'">
                      {{ shotRefinementRecommended(shot) ? '推荐精修' : '普通镜头' }}
                    </span>
                    <span class="rounded-full px-2 py-1 text-[10px] font-black" :class="shot.imageApproved ? 'bg-cyan-600 text-white' : 'bg-slate-100 text-slate-400'">
                      {{ shot.imageApproved ? '图片已确认' : '图片未确认' }}
                    </span>
                    <span class="rounded-full px-2 py-1 text-[10px] font-black" :class="shot.videoApproved ? 'bg-violet-600 text-white' : (shot.videoUrl ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-400')">
                      {{ shot.videoApproved ? '动画已确认' : (shot.videoUrl ? '动画待确认' : (shot.videoStatus || '未生成')) }}
                    </span>
                    <span class="rounded-full px-2 py-1 text-[10px] font-black" :class="shot.animationPromptApproved ? 'bg-emerald-600 text-white' : (shot.animationPromptEdited ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-400')">
                      {{ shot.animationPromptApproved ? '提示词已确认' : (shot.animationPromptEdited ? '手动提示词' : '系统提示词') }}
                    </span>
                    <span class="rounded-full bg-violet-50 px-2 py-1 text-[10px] font-black text-violet-700">
                      {{ workbenchProps.localMode && !shot.voiceUrl ? '待音频定时长' : `建议剪辑 ${shot.duration}s` }}
                    </span>
                    <span v-if="animationRiskForShot(shot).level === 'high'" class="rounded-full bg-rose-50 px-2 py-1 text-[10px] font-black text-rose-700">
                      高风险已降级
                    </span>
                  </div>
                </div>

                <div class="mt-4 grid gap-4 xl:grid-cols-[1fr_320px]">
                  <div class="space-y-3">
                    <div class="grid gap-3 rounded-xl border border-slate-100 bg-slate-50 p-3 md:items-end" :class="workbenchProps.localMode ? '' : 'md:grid-cols-[1fr_220px]'">
                      <div class="text-xs leading-5 text-slate-500">
                        <div class="font-black text-slate-700">本镜头视频模型</div>
                        <p class="mt-1">
                          <template v-if="workbenchProps.localMode">本地 MiniMax H3（固定）。四视图只用于生成一致的分镜首帧；本步骤使用已确认首帧和 04 步音频时长生成动画。</template>
                          <template v-else>当前：{{ shotAnimationModelLabel(shot) }}。{{ shotRefinementRecommended(shot) ? '本镜头属于重点镜头，建议需要时切精修。' : '本镜头默认普通模型即可。' }}</template>
                        </p>
                      </div>
                      <label v-if="!workbenchProps.localMode">
                        <span class="text-xs font-black text-slate-400">人工切换</span>
                        <select :value="shot.animationModel || defaultAnimationModel()" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-black outline-none focus:border-violet-300" @change="onShotAnimationModelChange(shot, ($event.target as HTMLSelectElement).value)">
                          <option v-for="option in animationModelOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                      </label>
                    </div>
                    <div class="rounded-xl border border-amber-100 bg-amber-50 p-3 text-xs leading-5 text-amber-900">
                      <div class="font-black">当前剧情事实</div>
                      <p class="mt-1">{{ shot.storyFact || '未生成' }}</p>
                    </div>
                    <div class="rounded-xl border border-violet-100 bg-violet-50 p-3 text-xs leading-5 text-violet-900">
                      <div class="font-black">{{ workbenchProps.localMode && !shot.voiceUrl ? '动作拆解（待音频确认）' : `动作拆解（建议 ${shot.duration} 秒，素材生成 ${workbenchProps.localMode ? shot.duration : 5} 秒）` }}</div>
                      <p v-if="!workbenchProps.localMode || shot.voiceUrl" class="mt-1 whitespace-pre-wrap">{{ shot.animationBeats || '未生成' }}</p>
                      <p v-else class="mt-1 text-violet-600">等待第 04 步音频生成后，按真实音频时长生成导演时间轴。</p>
                    </div>
                    <label class="block">
                      <span class="text-xs font-black text-slate-400">建议剪辑时长</span>
                      <div v-if="workbenchProps.localMode" class="mt-1 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-black text-slate-700">
                        {{ shot.voiceUrl ? `${shot.duration} 秒（按音频 ${shot.audioDuration || 0} 秒自动规划）` : '待第 04 步音频确认后自动规划' }}
                      </div>
                      <select v-else :value="shot.duration" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-violet-300" @change="updateShotEditDuration(shot, ($event.target as HTMLSelectElement).value)">
                        <option :value="4">4 秒：普通表演 / 短互动</option>
                        <option :value="5">5 秒：连续动作 / 状态变化</option>
                      </select>
                    </label>
                    <label v-if="!workbenchProps.localMode || shot.voiceUrl" class="block">
                      <span class="text-xs font-black text-slate-400">动画提示词</span>
                      <textarea v-model="shot.animationPrompt" rows="6" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm leading-6 outline-none focus:border-violet-300 focus:bg-white" @input="markAnimationPromptEdited(shot)" @blur="saveDraft(false)"></textarea>
                    </label>
                    <div v-else class="rounded-xl border border-dashed border-slate-200 bg-white px-4 py-4 text-xs leading-5 text-slate-500">
                      动画提示词尚未定稿。请先在第 04 步生成本镜头音频，系统会根据实际秒数生成分段导演提示词。
                    </div>
                    <label class="block">
                      <span class="text-xs font-black text-slate-400">本镜头配音音频 URL（可选）</span>
                      <input v-model="shot.voiceUrl" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-none focus:border-violet-300" placeholder="粘贴 04 步生成或上传后的 mp3 / wav 地址；本地绘本只用于确定时长和后期合成" @blur="saveDraft(false)" />
                      <span class="mt-1 block text-[11px] leading-5 text-slate-400">当前绘本模式不会把旁白音频传给 H3，避免角色被旁白驱动口型；音频会在最终组装时作为后期配音加入。多角色对白的分段音频参考模式后续单独启用。</span>
                    </label>
                    <div class="flex flex-wrap gap-2">
                      <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-700" @click="refreshAnimationPrompt(shot)">
                        <RefreshCw :size="14" />
                        刷新动画提示词
                      </button>
                      <button class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-black text-emerald-700" @click="approveAnimationPrompt(shot)">
                        <CheckCircle2 :size="14" />
                        确认提示词
                      </button>
                      <button class="inline-flex items-center gap-2 rounded-xl bg-violet-600 px-3 py-2 text-xs font-black text-white disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="shot.videoLoading || !shot.imageApproved" @click="generateShotVideo(shot)">
                        <Loader2 v-if="shot.videoLoading" :size="14" class="animate-spin" />
                        <Sparkles v-else :size="14" />
                        {{ shot.videoUrl ? '重新生成动画' : '生成动画' }}
                      </button>
                      <button class="inline-flex items-center gap-2 rounded-xl border border-violet-200 bg-white px-3 py-2 text-xs font-black text-violet-700 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400" :disabled="shot.videoLoading || shot.videoRefreshing || !hasSubmittedVideoTask(shot)" @click="refreshShotVideoStatus(shot, true)">
                        <Loader2 v-if="shot.videoRefreshing" :size="14" class="animate-spin" />
                        <RefreshCw v-else :size="14" />
                        刷新任务结果
                      </button>
                      <button class="inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-3 py-2 text-xs font-black text-white disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="!shot.videoUrl" @click="approveVideo(shot)">
                        <CheckCircle2 :size="14" />
                        确认动画
                      </button>
                    </div>
                    <div v-if="shot.videoTaskId || shot.videoStatus" class="rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-500">
                      <div>任务：{{ shot.videoTaskId || '未提交' }}</div>
                      <div>状态：{{ shot.videoStatus || '未生成' }} · 进度 {{ shot.videoProgress || 0 }}%</div>
                    </div>
                    <div v-if="shot.videoError" class="rounded-xl border border-red-100 bg-red-50 p-3 text-xs font-bold text-red-600">
                      {{ shot.videoError }}
                    </div>
                  </div>

                  <div class="space-y-3">
                    <div class="relative aspect-video overflow-hidden rounded-2xl bg-slate-100">
                      <video v-if="shot.videoUrl" class="h-full w-full object-cover" controls :src="shot.videoUrl"></video>
                      <img v-else-if="shot.imageUrl" :src="shot.imageUrl" class="h-full w-full object-cover" />
                      <div v-else class="flex h-full w-full items-center justify-center text-xs font-bold text-slate-300">暂无图片</div>
                    </div>
                    <input v-model="shot.videoUrl" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-none focus:border-violet-300" placeholder="动画视频 URL" />
                    <label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-dashed border-slate-300 bg-white px-3 py-2 text-xs font-black text-slate-600 hover:border-violet-300 hover:text-violet-700">
                      <Upload :size="14" />
                      上传本地视频
                      <input class="hidden" type="file" accept="video/mp4,video/webm,video/quicktime,video/x-m4v,video/*" @change="onShotVideoFileChange($event, shot)" />
                    </label>
                  </div>
                </div>
              </article>
            </div>
          </section>

          <section v-if="activeStage === 'upscale' && workbenchProps.localMode" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm md:p-6">
            <div class="mb-5 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
              <div class="flex items-center gap-3">
                <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-fuchsia-50 text-fuchsia-600"><Maximize2 :size="22" /></div>
                <div>
                  <h2 class="font-black text-slate-950">06 分镜超分</h2>
                  <p class="mt-1 text-xs text-slate-400">只对已确认的 H3 分镜执行 Real-ESRGAN，输出统一 2560×1440 的 2K 素材。</p>
                </div>
              </div>
              <button class="inline-flex items-center gap-2 rounded-xl bg-fuchsia-600 px-4 py-3 text-sm font-black text-white" @click="upscaleAllLocalShots">
                <Maximize2 :size="16" />超分全部已确认分镜
              </button>
            </div>
            <div class="grid gap-4 lg:grid-cols-2">
              <article v-for="shot in shots" :key="`upscale-${shot.id}`" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <div class="flex items-center justify-between gap-3">
                  <div class="text-sm font-black text-slate-900">镜头 {{ shot.id }}</div>
                  <span class="text-xs font-bold" :class="shot.upscaledVideoUrl ? 'text-emerald-600' : 'text-slate-400'">{{ shot.upscaledVideoUrl ? '2K 已完成' : '待超分' }}</span>
                </div>
                <video v-if="shot.upscaledVideoUrl || shot.videoUrl" class="mt-3 aspect-video w-full rounded-xl bg-black object-cover" controls :src="shot.upscaledVideoUrl || shot.videoUrl"></video>
                <button class="mt-3 inline-flex items-center gap-2 rounded-xl bg-slate-950 px-4 py-2 text-xs font-black text-white disabled:bg-slate-300" :disabled="shot.upscaleLoading || !shot.videoApproved" @click="upscaleLocalShot(shot)">
                  <Loader2 v-if="shot.upscaleLoading" :size="14" class="animate-spin" />
                  <Maximize2 v-else :size="14" />{{ shot.upscaledVideoUrl ? '重新超分' : '超分至 2K' }}
                </button>
                <p v-if="shot.upscaleError" class="mt-2 text-xs font-bold text-red-600">{{ shot.upscaleError }}</p>
              </article>
            </div>
          </section>

          <section v-if="activeStage === 'audio'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm md:p-6">
            <div class="mb-5 flex items-center gap-3">
              <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-blue-50 text-blue-600">
                <Volume2 :size="22" />
              </div>
              <div>
                <h2 class="font-black text-slate-950">{{ workbenchProps.localMode ? '04 分镜音频与时长' : (workbenchProps.staticMode ? '04 声音、BGM 与字幕' : '05 声音、BGM 与字幕') }}</h2>
                <p class="mt-1 text-xs text-slate-400">{{ workbenchProps.localMode ? '先生成带情绪标签的逐镜音频，再用真实音频时长规划对应 H3 视频。' : '组装视频时使用这些参数；对白镜头的情绪配音也可以填回单镜头，作为 H3 全能参考音频。' }}</p>
              </div>
            </div>
            <div v-if="workbenchProps.localMode" class="mb-5 space-y-4">
              <div class="flex flex-col gap-3 rounded-2xl border border-cyan-100 bg-cyan-50 p-4 md:flex-row md:items-end md:justify-between">
                <label class="flex-1">
                  <span class="text-xs font-black text-cyan-800">统一朗读音色 ID</span>
                  <input v-model="voiceId" class="mt-2 w-full rounded-xl border border-cyan-200 bg-white px-4 py-3 font-mono text-sm outline-none focus:border-cyan-400" placeholder="填写声音广场中的 Fish Audio 音色 ID" />
                </label>
                <button class="inline-flex items-center justify-center gap-2 rounded-xl bg-cyan-600 px-5 py-3 text-sm font-black text-white" @click="generateAllLocalShotAudios">
                  <Volume2 :size="16" />生成全部缺失音频
                </button>
              </div>
              <article v-for="shot in shots" :key="`audio-${shot.id}`" class="grid gap-4 rounded-2xl border border-slate-100 bg-slate-50 p-4 lg:grid-cols-[minmax(0,1fr)_300px]">
                <div>
                  <div class="text-sm font-black text-slate-900">镜头 {{ shot.id }} · {{ shot.emotion || '自然' }}</div>
                  <p class="mt-2 text-xs font-bold text-slate-400">原始台词</p>
                  <p class="mt-1 text-sm leading-6 text-slate-700">{{ shot.english }}</p>
                  <p class="mt-1 text-xs text-slate-400">{{ shot.chinese }}</p>
                  <label class="mt-3 block">
                    <span class="flex items-center justify-between gap-3 text-xs font-black text-cyan-700">
                      情绪标签台词
                      <button type="button" class="font-bold text-slate-400 hover:text-cyan-700" @click="prepareShotVoiceText(shot, true)">恢复系统标签</button>
                    </span>
                    <textarea v-model="shot.voiceText" rows="3" class="mt-2 w-full resize-y rounded-xl border border-cyan-200 bg-white px-3 py-2 text-sm leading-6 outline-none focus:border-cyan-400" placeholder="系统会按镜头情绪自动加入 Fish Audio 标签，也可在生成前手动编辑"></textarea>
                  </label>
                </div>
                <div class="space-y-2">
                  <audio v-if="shot.voiceUrl" class="w-full" controls :src="shot.voiceUrl"></audio>
                  <div class="text-xs text-slate-500">音频 {{ shot.audioDuration || 0 }} 秒 · H3 {{ shot.duration }} 秒</div>
                  <button class="inline-flex items-center gap-2 rounded-xl bg-slate-950 px-4 py-2 text-xs font-black text-white disabled:bg-slate-300" :disabled="shot.audioLoading" @click="generateLocalShotAudio(shot)">
                    <Loader2 v-if="shot.audioLoading" :size="14" class="animate-spin" />
                    <Volume2 v-else :size="14" />{{ shot.voiceUrl ? '重新生成' : '生成配音' }}
                  </button>
                  <p v-if="shot.audioError" class="text-xs font-bold text-red-600">{{ shot.audioError }}</p>
                </div>
              </article>
            </div>
            <div class="mb-5 rounded-2xl border border-cyan-100 bg-cyan-50 p-4 text-sm leading-6 text-cyan-800">
              <div class="font-black">合成规则</div>
              <p class="mt-1">{{ workbenchProps.localMode ? '不加入片头和片尾分镜；第 1 个正文镜头就是视频开头。配音只用于确定分镜时长，并在最终组装时加入，不作为 H3 参考输入。' : '不加入片头和片尾分镜；第 1 个正文镜头就是视频开头。对白或旁白镜头先生成带情绪标签的配音，再把音频 URL 填到对应分镜，H3 会按 @音频1 约束口型、表情和节奏；风声、雨声等环境音效写进提示词即可。' }}</p>
            </div>

            <div v-if="!workbenchProps.localMode" class="grid gap-4 md:grid-cols-3">
              <label>
                <span class="text-xs font-black text-slate-400">朗读音色 ID</span>
                <input v-model="voiceId" class="mt-2 w-full rounded-2xl border border-slate-200 px-4 py-3 font-mono text-sm outline-none focus:border-cyan-300" />
              </label>
              <label class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <span class="text-sm font-black text-slate-700">使用音色朗读</span>
                <div class="mt-3 flex items-center gap-3">
                  <input v-model="useTts" type="checkbox" class="h-5 w-5 accent-cyan-600" />
                  <span class="text-xs text-slate-500">全部正文镜头按此开关处理。</span>
                </div>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">句间停顿 {{ sentencePause }}s</span>
                <input v-model.number="sentencePause" class="mt-4 w-full accent-cyan-600" type="range" min="0" max="1.5" step="0.1" />
              </label>
            </div>

            <div class="mt-5 grid gap-4 md:grid-cols-3">
              <label class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <span class="flex items-center gap-2 text-sm font-black text-slate-700">
                  <Music2 :size="17" />
                  上传 BGM
                </span>
                <input class="mt-4 block w-full text-xs" type="file" accept="audio/*" @change="onBgmChange" />
                <div class="mt-3 flex flex-wrap gap-2">
                  <button type="button" class="rounded-xl bg-cyan-600 px-3 py-2 text-xs font-black text-white" @click="useBuiltInBgm">
                    使用内置 BGM
                  </button>
                  <button type="button" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-black text-slate-600" @click="clearBgm">
                    移除 BGM
                  </button>
                </div>
                <div class="mt-2 truncate text-xs text-slate-500">{{ bgmUploading ? 'BGM 上传中...' : (bgmName || '未上传，视频可无 BGM') }}</div>
                <div v-if="bgmStoredUrl" class="mt-1 text-xs font-bold text-emerald-600">已保存到草稿，刷新后可继续组装</div>
                <div v-if="bgmError" class="mt-1 text-xs font-bold text-red-600">{{ bgmError }}</div>
              </label>
              <label class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <span class="text-sm font-black text-slate-700">BGM 音量 {{ bgmVolume }}%</span>
                <input v-model.number="bgmVolume" class="mt-4 w-full accent-cyan-600" type="range" min="0" max="100" step="1" />
              </label>
              <label class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <span class="text-sm font-black text-slate-700">字幕底框透明度 {{ subtitleOpacity }}%</span>
                <input v-model.number="subtitleOpacity" class="mt-4 w-full accent-cyan-600" type="range" min="0" max="95" step="1" />
                <div class="mt-2 text-xs text-slate-400">数值越大越透明。70% 是淡淡一层黑底板，不会糊住画面。</div>
              </label>
            </div>
          </section>

          <section v-if="activeStage === 'output'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm md:p-6">
            <div class="mb-5 flex items-center gap-3">
              <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-slate-950 text-white">
                <PlayCircle :size="22" />
              </div>
              <div>
                <h2 class="font-black text-slate-950">{{ workbenchProps.staticMode ? '05 组装输出' : '06 组装输出' }}</h2>
                <p class="mt-1 text-xs text-slate-400">{{ workbenchProps.staticMode ? '所有竖版分镜图确认后，可先下载图片、音频和字幕素材包；也可在网站内生成图片切换 MP4。' : '所有分镜动画确认后，点击按钮在网站内生成 MP4。' }}</p>
              </div>
            </div>
            <div class="grid gap-4" :class="workbenchProps.staticMode ? 'md:grid-cols-3' : 'md:grid-cols-4'">
              <div class="rounded-2xl bg-slate-50 p-4">
                <div class="text-xs font-black text-slate-400">镜头数量</div>
                <div class="mt-2 text-sm font-black">{{ shots.length }} 个镜头</div>
                <div class="mt-1 text-xs text-slate-500">约 {{ totalDuration }} 秒，TTS 模式会按音频时长重算</div>
              </div>
              <div class="rounded-2xl bg-slate-50 p-4">
                <div class="text-xs font-black text-slate-400">提示词确认</div>
                <div class="mt-2 text-sm font-black">{{ preparedCount }}/{{ shots.length }}</div>
              </div>
              <div class="rounded-2xl bg-slate-50 p-4">
                <div class="text-xs font-black text-slate-400">图片确认</div>
                <div class="mt-2 text-sm font-black">{{ imageApprovedCount }}/{{ shots.length }}</div>
              </div>
              <div v-if="!workbenchProps.staticMode" class="rounded-2xl bg-slate-50 p-4">
                <div class="text-xs font-black text-slate-400">动画确认</div>
                <div class="mt-2 text-sm font-black">{{ videoApprovedCount }}/{{ shots.length }}</div>
              </div>
            </div>

            <div class="mt-5 flex flex-wrap gap-2">
              <button class="inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-5 py-3 text-sm font-black text-white disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="!readyForOutput || assembling" @click="assembleVideo">
                <Loader2 v-if="assembling" :size="16" class="animate-spin" />
                <PlayCircle v-else :size="16" />
                {{ assembling ? '组装中...' : '组装成视频' }}
              </button>
              <button class="inline-flex items-center gap-2 rounded-xl bg-slate-950 px-5 py-3 text-sm font-black text-white disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="!readyForOutput || packagingAssets" @click="packageAssets">
                <Loader2 v-if="packagingAssets" :size="16" class="animate-spin" />
                <Save v-else :size="16" />
                {{ packagingAssets ? '打包中...' : '打包下载分镜素材' }}
              </button>
              <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700" @click="copyText(productionPackage(), '生产包已复制')">
                <Copy :size="16" />
                复制生产包
              </button>
            </div>
            <div class="mt-2 text-xs leading-5 text-slate-400">{{ workbenchProps.staticMode ? '素材包包含逐镜头竖版图片、SRT 字幕和元数据；启用配音时会同步生成逐镜头 MP3，方便在剪映里微调。' : '素材包包含逐镜头视频、首帧图、SRT 字幕和元数据；启用配音时会同步生成逐镜头 MP3，方便在剪映里微调。' }}</div>

            <div v-if="assembleError" class="mt-4 rounded-xl border border-red-100 bg-red-50 p-4 text-sm font-bold text-red-600">
              {{ assembleError }}
            </div>

            <div v-if="assetPackageUrl" class="mt-5 rounded-2xl border border-slate-200 bg-slate-50 p-4">
              <div class="text-sm font-black text-slate-800">分镜素材包已生成</div>
              <a class="mt-3 inline-flex items-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-black text-white" :href="assetPackageUrl" target="_blank" rel="noreferrer">
                下载 ZIP 素材包
              </a>
            </div>

            <div v-if="videoUrl" class="mt-5 rounded-2xl border border-emerald-100 bg-emerald-50 p-4">
              <div class="text-sm font-black text-emerald-700">视频已生成</div>
              <video class="mt-3 w-full max-w-3xl rounded-2xl bg-black" controls :src="videoUrl"></video>
              <a class="mt-3 inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-black text-white" :href="videoUrl" target="_blank" rel="noreferrer">
                打开 / 下载视频
              </a>
            </div>
          </section>

          <section v-if="activeStage === 'publish'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm md:p-6">
            <div class="mb-5 flex items-center gap-3">
              <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-orange-50 text-orange-600">
                <FileText :size="22" />
              </div>
              <div>
                <h2 class="font-black text-slate-950">{{ workbenchProps.staticMode ? '06 发布素材' : '07 发布素材' }}</h2>
                <p class="mt-1 text-xs text-slate-400">视频生成后，标题、简介和标签也一起沉淀下来。</p>
              </div>
            </div>
            <label class="block">
              <span class="text-xs font-black text-slate-400">标题</span>
              <input v-model="videoTitle" class="mt-2 w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" />
            </label>
            <label class="mt-4 block">
              <span class="text-xs font-black text-slate-400">简介</span>
              <textarea v-model="videoDescription" rows="4" class="mt-2 w-full resize-none rounded-2xl border border-slate-200 p-4 text-sm leading-7 outline-none focus:border-cyan-300"></textarea>
            </label>
            <label class="mt-4 block">
              <span class="text-xs font-black text-slate-400">标签，逗号分隔</span>
              <input v-model="tags" class="mt-2 w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" />
            </label>
            <div class="mt-4 flex flex-wrap gap-2">
              <span v-for="tag in tagsList" :key="tag" class="rounded-full bg-cyan-50 px-3 py-1 text-xs font-black text-cyan-700">#{{ tag }}</span>
            </div>
          </section>
        </main>

        <aside class="space-y-4 xl:sticky xl:top-6 xl:self-start">
          <section class="rounded-[1.5rem] border border-slate-100 bg-white p-4 shadow-sm">
            <div class="mb-3 text-sm font-black">当前镜头预览</div>
            <div class="relative overflow-hidden rounded-2xl bg-slate-100" :class="workbenchProps.staticMode ? 'aspect-[2/3]' : 'aspect-video'">
              <div v-if="selectedShot?.imageApproved" class="absolute right-2 top-2 z-10 rounded-full bg-cyan-600 px-3 py-1 text-[10px] font-black text-white shadow">
                已确认
              </div>
              <div v-else-if="selectedShot?.imageUrl" class="absolute right-2 top-2 z-10 rounded-full bg-amber-500 px-3 py-1 text-[10px] font-black text-white shadow">
                待确认
              </div>
              <video v-if="selectedShot?.videoUrl" :src="selectedShot.videoUrl" class="h-full w-full object-cover" controls></video>
              <img v-else-if="selectedShot?.imageUrl" :src="selectedShot.imageUrl" class="h-full w-full object-cover" />
              <div v-else class="flex h-full w-full items-center justify-center text-xs font-bold text-slate-400">图片待生成</div>
            </div>
            <div v-if="selectedShot" class="mt-4 space-y-2">
              <div class="text-xs font-black text-slate-400">镜头 {{ selectedShot.id }}</div>
              <div class="text-sm leading-6 font-black text-slate-900">{{ selectedShot.english }}</div>
              <div class="text-xs leading-5 text-slate-500">{{ selectedShot.chinese }}</div>
            </div>
          </section>

          <section class="rounded-[1.5rem] border border-slate-100 bg-white p-4 shadow-sm">
            <div class="mb-3 text-sm font-black">字幕样式</div>
            <div class="rounded-2xl bg-slate-950 p-4 text-center">
              <div class="inline-block rounded-lg px-4 py-2 text-white" :style="{ backgroundColor: `rgba(0,0,0,${1 - subtitleOpacity / 100})` }">
                <div class="text-lg font-black" style="text-shadow: 0 1px 2px #000">{{ selectedShot?.english || 'English subtitle' }}</div>
                <div class="mt-1 text-sm font-black" style="text-shadow: 0 1px 2px #000">{{ selectedShot?.chinese || '中文字幕' }}</div>
              </div>
            </div>
          </section>

        </aside>
      </div>

      <CopywritingLibraryImporter :open="materialImporterOpen" destructive @close="materialImporterOpen = false" @import="importMaterialAsScript" />
    </div>
  </div>
</template>
