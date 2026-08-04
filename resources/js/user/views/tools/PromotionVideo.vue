<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import {
  BadgeCheck,
  BriefcaseBusiness,
  CheckCircle2,
  Clapperboard,
  Copy,
  FileText,
  Film,
  Image as ImageIcon,
  Layers3,
  ListChecks,
  Music2,
  PackageCheck,
  PlayCircle,
  Plus,
  RefreshCw,
  Save,
  Settings2,
  Sparkles,
  Trash2,
  Wand2,
} from 'lucide-vue-next';
import CopywritingLibraryImporter, { type CopywritingLibraryItem } from '../../components/CopywritingLibraryImporter.vue';

type StageKey = 'brief' | 'script' | 'style' | 'shots' | 'studio' | 'video' | 'audio' | 'package';
type ShotStatus = 'draft' | 'reviewed' | 'generated';

type PromoBrief = {
  title: string;
  category: string;
  audience: string;
  goal: string;
  keyMessage: string;
  proofPoints: string;
  callToAction: string;
  durationTarget: number;
  ratio: string;
};

type PromoStyle = {
  tone: string;
  visualStyle: string;
  colorDirection: string;
  openingStyle: string;
  endingStyle: string;
  avoidList: string;
};

type PromoShot = {
  id: string;
  index: number;
  title: string;
  narration: string;
  duration: number;
  visual: string;
  camera: string;
  transition: string;
  firstFramePrompt: string;
  gridNeeded: boolean;
  gridPrompt: string;
  videoPrompt: string;
  firstFrameUrl: string;
  gridUrl: string;
  videoUrl: string;
  status: ShotStatus;
};

type ModelSettings = {
  textModel: string;
  imageModel: string;
  videoModel: string;
  baseUrl: string;
  apiKey: string;
  resolution: string;
  watermark: boolean;
};

const storageKey = 'jingbei_promotion_video_draft_v1';

const stageItems = [
  { key: 'brief', label: '项目 Brief', icon: BriefcaseBusiness, desc: '目标、受众、核心信息' },
  { key: 'script', label: '旁白脚本', icon: FileText, desc: '宣传片文案与节奏' },
  { key: 'style', label: '风格资产', icon: Wand2, desc: '视觉基调与禁区' },
  { key: 'shots', label: '分镜控制表', icon: ListChecks, desc: '批量审阅镜头' },
  { key: 'studio', label: '首帧与宫格', icon: ImageIcon, desc: '提示词与参考图' },
  { key: 'video', label: '视频生成', icon: Film, desc: '图生视频提示词' },
  { key: 'audio', label: '声音音乐', icon: Music2, desc: '配音、BGM、字幕' },
  { key: 'package', label: '交付包', icon: PackageCheck, desc: '导出制作清单' },
] as const;

const categoryOptions = ['企业品牌', '产品发布', '城市文旅', '项目申报', '教育课程', '公益科普'];
const textModelOptions = ['GPT 5.5（默认）', 'Gemini', 'Claude', 'DeepSeek V4 Fast'];
const imageModelOptions = ['GPT Image 2'];
const videoModelOptions = ['HappyHorse 1.1 R2V', 'Seedance / 自填', 'Wan / 自填', '自定义视频模型'];

const activeStage = ref<StageKey>('brief');
const selectedShotId = ref('');
const notice = ref('');
const copywritingImporterOpen = ref(false);
const importedCopywriting = ref<CopywritingLibraryItem | null>(null);

const brief = ref<PromoBrief>({
  title: '教育服务品牌宣传片',
  category: '教育课程',
  audience: '家长、潜在客户、合作伙伴',
  goal: '建立信任，说明服务价值，并引导咨询。',
  keyMessage: '好的教育服务不是堆功能，而是让孩子持续开口、稳定进步，让家长看得见过程。',
  proofPoints: '固定老师、课后反馈、真实课堂片段、家长沟通、阶段性成长记录。',
  callToAction: '欢迎预约体验课，了解适合孩子的学习方案。',
  durationTarget: 90,
  ratio: '16:9 横屏',
});

const style = ref<PromoStyle>({
  tone: '大气、可信、温暖、有质感，不做硬广。',
  visualStyle: '写实宣传片质感，干净光线，真实生活场景，镜头运动克制但有节奏。',
  colorDirection: '现代明亮、低饱和高级感，重点段落可使用暖色光线增强情绪。',
  openingStyle: '直接进入正文，不做冗长片头。前三秒用强画面和第一句旁白建立主题。',
  endingStyle: '用开阔画面和清晰行动号召收束，避免口号堆叠。',
  avoidList: '不要水印、不要乱码文字、不要假 Logo、不要夸张特效、不要政治或宗教符号、不要敏感地域暗示、不要不真实的手指和面部。',
});

const narrationText = ref(`一堂好课，改变的不只是一次成绩。
它让孩子敢开口，让表达变成习惯。
老师稳定跟进，家长看得见每一次反馈。
从第一次紧张，到慢慢说出完整句子，
成长不是突然发生的，而是在每一次练习里被看见。
鲸贝英语，希望把更适合孩子的外教课，交到每个家庭手里。`);

const brandAssets = ref([
  { id: 'asset-1', name: '核心服务', content: '一对一外教课、固定老师、课后反馈、阶段跟进。' },
  { id: 'asset-2', name: '典型场景', content: '孩子上课、家长查看反馈、老师鼓励表达、学习成果展示。' },
  { id: 'asset-3', name: '可信素材', content: '真实课堂画面、学习记录、家长沟通截图需后期手动替换，避免 AI 生成假文字。' },
]);

const shots = ref<PromoShot[]>([]);
const modelSettings = ref<ModelSettings>({
  textModel: 'GPT 5.5（默认）',
  imageModel: 'GPT Image 2',
  videoModel: 'HappyHorse 1.1 R2V',
  baseUrl: '',
  apiKey: '',
  resolution: '1080P',
  watermark: false,
});

const audioSettings = ref({
  voiceStyle: '沉稳、有质感的纪录片男声 / 或品牌温暖女声',
  sentencePause: 0.4,
  bgmStyle: '温暖、大气、轻纪录片感；前段克制，后段逐渐打开。',
  bgmVolume: 55,
  subtitleStyle: '白字、轻黑描边，可选半透明黑底，避免遮挡主体。',
});

const reviewedCount = computed(() => shots.value.filter((item) => item.status !== 'draft').length);
const generatedCount = computed(() => shots.value.filter((item) => item.status === 'generated').length);
const totalDuration = computed(() => shots.value.reduce((sum, item) => sum + Number(item.duration || 0), 0));
const selectedShot = computed(() => shots.value.find((item) => item.id === selectedShotId.value) || shots.value[0] || null);
const progress = computed(() => {
  if (!shots.value.length) return 0;
  return Math.round((reviewedCount.value / shots.value.length) * 100);
});

let draftSaveTimer: ReturnType<typeof window.setTimeout> | undefined;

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

function splitNarration(text: string) {
  return text
    .split(/\r?\n|(?<=[。！？!?])\s*/g)
    .map((item) => item.trim())
    .filter(Boolean);
}

function estimateDuration(line: string, index: number) {
  const base = Math.max(3.5, Math.min(8, Math.round((line.length / 7) * 10) / 10));
  if (index === 0) return Math.min(4.5, base);
  return base;
}

function shotTitle(line: string, index: number) {
  if (index === 0) return '开场定调';
  if (index >= splitNarration(narrationText.value).length - 1) return '收束行动';
  if (/孩子|用户|客户|家长/.test(line)) return '人物与需求';
  if (/反馈|记录|过程|证明|真实/.test(line)) return '证据呈现';
  if (/成长|改变|价值|未来/.test(line)) return '价值升华';
  return `叙事推进 ${index + 1}`;
}

function cameraFor(index: number, total: number) {
  if (index === 0) return '低速推进或轻微升格，前三秒建立主题和质感。';
  if (index === total - 1) return '由中景缓慢拉开到开阔画面，留出标题或行动号召空间。';
  if (index % 3 === 0) return '横向滑轨或轻推镜，衔接前后场景。';
  if (index % 3 === 1) return '中近景，突出人物动作和情绪。';
  return '特写切入关键物件或证据，再回到人物。';
}

function visualFor(line: string) {
  if (/孩子|学生|开口|句子/.test(line)) return '孩子在真实课堂或学习空间中练习表达，画面干净、表情自然。';
  if (/老师|反馈|家长|记录/.test(line)) return '老师沟通、家长查看反馈、学习记录被整理，但屏幕和纸面文字不可读。';
  if (/成长|改变|习惯/.test(line)) return '多场景蒙太奇：课堂、家庭、练习、微笑，体现长期变化。';
  if (/预约|咨询|欢迎|了解/.test(line)) return '开阔明亮的品牌收束画面，行动号召后期手动添加。';
  return '与项目主题相关的真实生活或工作场景，人物自然，不摆拍。';
}

function buildFirstFramePrompt(shot: Pick<PromoShot, 'index' | 'title' | 'narration' | 'visual'>) {
  return [
    `宣传片第 ${shot.index} 镜首帧图，标题：${shot.title}。`,
    `旁白：${shot.narration}`,
    `画面：${shot.visual}`,
    `项目：${brief.value.title}；类型：${brief.value.category}；目标受众：${brief.value.audience}。`,
    `视觉风格：${style.value.visualStyle}`,
    `色彩方向：${style.value.colorDirection}`,
    `硬性限制：${style.value.avoidList}`,
    '16:9 横屏，高端宣传片质感，主体清晰，画面真实可信，不生成可读文字，不生成水印。'
  ].join('\n');
}

function buildGridPrompt(shot: PromoShot) {
  return [
    `为第 ${shot.index} 镜制作 6-9 格镜头演进参考图。`,
    `镜头主题：${shot.title}`,
    `旁白：${shot.narration}`,
    `从首帧开始，按 ${shot.duration}s 设计镜头路径：起幅、主体动作、转场、落幅。`,
    '宫格图用于控制视频运动和转场，可以是简洁线稿或低细节参考，不要生成文字。'
  ].join('\n');
}

function buildVideoPrompt(shot: PromoShot) {
  return [
    `image1 是强制首帧。生成 ${shot.duration}s 的 16:9 宣传片镜头。`,
    `旁白对应：${shot.narration}`,
    `画面主体：${shot.visual}`,
    `运镜：${shot.camera}`,
    `转场：${shot.transition}`,
    shot.gridNeeded ? '如提供宫格参考，按宫格控制镜头节奏和画面演进，不复制线稿质感。' : '保持首帧构图和主体一致，做自然镜头运动。',
    `限制：${style.value.avoidList}`,
    '不要字幕、不要 Logo、不要水印、不要乱码文字；画面保持真实、稳定、可剪辑。'
  ].join('\n');
}

function createShot(line: string, index: number, total: number): PromoShot {
  const shot: PromoShot = {
    id: uid('promo-shot'),
    index: index + 1,
    title: shotTitle(line, index),
    narration: line,
    duration: estimateDuration(line, index),
    visual: visualFor(line),
    camera: cameraFor(index, total),
    transition: index === total - 1 ? '自然停留，方便后期加标题和 CTA。' : '用动作、光线或相似构图自然衔接下一镜。',
    firstFramePrompt: '',
    gridNeeded: line.length > 24 || /从|到|成长|改变|蒙太奇|过程/.test(line),
    gridPrompt: '',
    videoPrompt: '',
    firstFrameUrl: '',
    gridUrl: '',
    videoUrl: '',
    status: 'draft',
  };
  shot.firstFramePrompt = buildFirstFramePrompt(shot);
  shot.gridPrompt = buildGridPrompt(shot);
  shot.videoPrompt = buildVideoPrompt(shot);
  return shot;
}

function refreshShotPrompts(shot: PromoShot) {
  shot.firstFramePrompt = buildFirstFramePrompt(shot);
  shot.gridPrompt = buildGridPrompt(shot);
  shot.videoPrompt = buildVideoPrompt(shot);
  showNotice(`镜头 ${shot.index} 提示词已刷新`);
}

function fillFromBrief() {
  narrationText.value = [
    `真正打动人的${brief.value.category}，不是把信息讲满。`,
    brief.value.keyMessage,
    `我们看见真实的需求，也看见每一步被认真完成的过程。`,
    brief.value.proofPoints,
    `当这些细节被看见，信任就不再只是一个词。`,
    brief.value.callToAction,
  ].join('\n');
  activeStage.value = 'script';
  showNotice('已按 Brief 生成旁白草稿');
}

function importCopywriting(item: CopywritingLibraryItem) {
  narrationText.value = item.content.trim();
  importedCopywriting.value = item;
  shots.value = [];
  selectedShotId.value = '';
  activeStage.value = 'script';
  saveDraft(false);
  showNotice(`已从文案库导入“${item.title || '未命名文案'}”`);
}

function splitToShots() {
  const lines = splitNarration(narrationText.value);
  if (!lines.length) {
    showNotice('请先输入旁白脚本');
    return;
  }
  shots.value = lines.map((line, index) => createShot(line, index, lines.length));
  selectedShotId.value = shots.value[0]?.id || '';
  activeStage.value = 'shots';
  saveDraft(false);
  showNotice(`已拆分 ${shots.value.length} 个宣传片镜头`);
}

function addShot() {
  const line = '新增旁白，请在这里改写。';
  const shot = createShot(line, shots.value.length, shots.value.length + 1);
  shots.value.push(shot);
  selectedShotId.value = shot.id;
}

function deleteShot(id: string) {
  shots.value = shots.value.filter((item) => item.id !== id).map((item, index) => ({ ...item, index: index + 1 }));
  if (selectedShotId.value === id) selectedShotId.value = shots.value[0]?.id || '';
}

function markReviewed(shot: PromoShot) {
  shot.status = 'reviewed';
  showNotice(`镜头 ${shot.index} 已确认`);
}

function markGenerated(shot: PromoShot) {
  shot.status = 'generated';
  showNotice(`镜头 ${shot.index} 已登记生成`);
}

function markAllReviewed() {
  shots.value.forEach((shot) => {
    if (shot.status === 'draft') shot.status = 'reviewed';
  });
  showNotice('全部镜头已确认');
}

function addAsset() {
  brandAssets.value.push({
    id: uid('asset'),
    name: '新资产',
    content: '补充素材、证明点、场景或品牌信息。',
  });
}

function deleteAsset(id: string) {
  brandAssets.value = brandAssets.value.filter((item) => item.id !== id);
}

function productionPackage() {
  return [
    `# ${brief.value.title} 宣传片制作包`,
    '',
    '## 项目 Brief',
    `类型：${brief.value.category}`,
    `受众：${brief.value.audience}`,
    `目标：${brief.value.goal}`,
    `核心信息：${brief.value.keyMessage}`,
    `证明点：${brief.value.proofPoints}`,
    `行动号召：${brief.value.callToAction}`,
    `目标时长：${brief.value.durationTarget}s；实际分镜时长：${totalDuration.value.toFixed(1)}s；比例：${brief.value.ratio}`,
    '',
    '## 风格约束',
    `基调：${style.value.tone}`,
    `视觉：${style.value.visualStyle}`,
    `色彩：${style.value.colorDirection}`,
    `开场：${style.value.openingStyle}`,
    `结尾：${style.value.endingStyle}`,
    `禁区：${style.value.avoidList}`,
    '',
    '## 关键资产',
    ...brandAssets.value.map((asset) => `- ${asset.name}：${asset.content}`),
    '',
    '## 分镜控制表',
    ...shots.value.map((shot) =>
      [
        `### S${String(shot.index).padStart(2, '0')} ${shot.title}（${shot.duration}s / ${shot.status}）`,
        `旁白：${shot.narration}`,
        `画面：${shot.visual}`,
        `运镜：${shot.camera}`,
        `转场：${shot.transition}`,
        `首帧提示词：${shot.firstFramePrompt}`,
        shot.gridNeeded ? `宫格提示词：${shot.gridPrompt}` : '宫格提示词：不需要',
        `视频提示词：${shot.videoPrompt}`,
        `首帧 URL：${shot.firstFrameUrl || '待补充'}`,
        `宫格 URL：${shot.gridUrl || '待补充'}`,
        `视频 URL：${shot.videoUrl || '待补充'}`,
      ].join('\n'),
    ),
    '',
    '## 声音与音乐',
    `音色：${audioSettings.value.voiceStyle}`,
    `句间停顿：${audioSettings.value.sentencePause}s`,
    `BGM：${audioSettings.value.bgmStyle}`,
    `BGM 音量：${audioSettings.value.bgmVolume}%`,
    `字幕：${audioSettings.value.subtitleStyle}`,
  ].join('\n');
}

async function copyPackage() {
  const text = productionPackage();
  if (navigator.clipboard) {
    await navigator.clipboard.writeText(text);
    showNotice('制作包已复制');
    return;
  }
  showNotice('当前浏览器不支持自动复制，请手动复制导出内容');
}

function saveDraft(withNotice = true) {
  window.localStorage.setItem(
    storageKey,
    JSON.stringify({
      brief: brief.value,
      style: style.value,
      narrationText: narrationText.value,
      brandAssets: brandAssets.value,
      shots: shots.value,
      modelSettings: modelSettings.value,
      audioSettings: audioSettings.value,
      activeStage: activeStage.value,
      selectedShotId: selectedShotId.value,
    }),
  );
  if (withNotice) showNotice('草稿已保存');
}

function scheduleSave() {
  if (draftSaveTimer) window.clearTimeout(draftSaveTimer);
  draftSaveTimer = window.setTimeout(() => saveDraft(false), 300);
}

function loadDraft() {
  const raw = window.localStorage.getItem(storageKey);
  if (!raw) {
    splitToShots();
    activeStage.value = 'brief';
    return;
  }
  try {
    const data = JSON.parse(raw);
    brief.value = data.brief ?? brief.value;
    style.value = data.style ?? style.value;
    narrationText.value = data.narrationText ?? narrationText.value;
    brandAssets.value = Array.isArray(data.brandAssets) ? data.brandAssets : brandAssets.value;
    shots.value = Array.isArray(data.shots) ? data.shots : shots.value;
    modelSettings.value = data.modelSettings ?? modelSettings.value;
    audioSettings.value = data.audioSettings ?? audioSettings.value;
    activeStage.value = data.activeStage ?? activeStage.value;
    selectedShotId.value = data.selectedShotId ?? shots.value[0]?.id ?? '';
  } catch {
    splitToShots();
    activeStage.value = 'brief';
  }
}

watch([brief, style, narrationText, brandAssets, shots, modelSettings, audioSettings, activeStage, selectedShotId], scheduleSave, {
  deep: true,
});

onMounted(loadDraft);
</script>

<template>
  <div class="min-h-screen bg-slate-50 p-6 text-slate-900 md:p-8">
    <div v-if="notice" class="fixed right-6 top-6 z-50 rounded-2xl bg-slate-950 px-5 py-3 text-sm font-black text-white shadow-xl">
      {{ notice }}
    </div>

    <div class="mx-auto max-w-7xl space-y-5">
      <header class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
          <div>
            <div class="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1 text-xs font-black text-emerald-700">
              <Clapperboard :size="14" />
              通用宣传片流程
            </div>
            <h1 class="mt-3 text-3xl font-black tracking-tight">宣传片生成工作台</h1>
            <p class="mt-2 max-w-4xl text-sm leading-7 text-slate-500">
              把“策划案 → 旁白 → 分镜控制表 → 首帧/宫格 → 图生视频 → 配音音乐 → 制作包”的流程沉淀为通用工作台。默认剔除地域、宗教、政治等敏感约束，适合企业、产品、课程、文旅和项目申报类宣传片。
            </p>
          </div>
          <div class="grid min-w-[280px] grid-cols-3 gap-3">
            <div class="rounded-2xl bg-slate-50 p-3 text-center">
              <div class="text-xs font-black text-slate-400">镜头</div>
              <div class="mt-1 text-lg font-black">{{ shots.length }}</div>
            </div>
            <div class="rounded-2xl bg-slate-50 p-3 text-center">
              <div class="text-xs font-black text-slate-400">确认</div>
              <div class="mt-1 text-lg font-black">{{ reviewedCount }}/{{ shots.length }}</div>
            </div>
            <div class="rounded-2xl bg-slate-50 p-3 text-center">
              <div class="text-xs font-black text-slate-400">时长</div>
              <div class="mt-1 text-lg font-black">{{ totalDuration.toFixed(1) }}s</div>
            </div>
          </div>
        </div>
      </header>

      <div class="grid gap-5 xl:grid-cols-[260px_1fr]">
        <aside class="space-y-4 xl:sticky xl:top-6 xl:self-start">
          <section class="rounded-[1.5rem] border border-slate-100 bg-white p-3 shadow-sm">
            <button
              v-for="stage in stageItems"
              :key="stage.key"
              class="mb-2 flex w-full items-center gap-3 rounded-2xl px-3 py-3 text-left transition last:mb-0"
              :class="activeStage === stage.key ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-50'"
              @click="activeStage = stage.key"
            >
              <component :is="stage.icon" :size="18" />
              <span>
                <span class="block text-sm font-black">{{ stage.label }}</span>
                <span class="block text-xs opacity-70">{{ stage.desc }}</span>
              </span>
            </button>
          </section>

          <section class="rounded-[1.5rem] border border-slate-100 bg-white p-4 shadow-sm">
            <div class="mb-2 flex items-center justify-between text-sm font-black">
              <span>流程完成度</span>
              <span>{{ progress }}%</span>
            </div>
            <div class="h-2 overflow-hidden rounded-full bg-slate-100">
              <div class="h-full rounded-full bg-emerald-600" :style="{ width: `${progress}%` }"></div>
            </div>
            <button class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-black text-white" @click="saveDraft()">
              <Save :size="16" />
              保存草稿
            </button>
          </section>
        </aside>

        <main class="space-y-5">
          <section v-if="activeStage === 'brief'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center gap-3">
              <BriefcaseBusiness class="text-emerald-600" :size="22" />
              <div>
                <h2 class="font-black text-slate-950">项目 Brief</h2>
                <p class="mt-1 text-xs text-slate-400">先把宣传片的目标、受众、证明点和行动号召讲清楚。</p>
              </div>
            </div>
            <div class="grid gap-4 lg:grid-cols-3">
              <label>
                <span class="text-xs font-black text-slate-400">项目标题</span>
                <input v-model="brief.title" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 text-sm font-bold outline-none focus:border-emerald-300" />
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">类型</span>
                <select v-model="brief.category" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none focus:border-emerald-300">
                  <option v-for="item in categoryOptions" :key="item" :value="item">{{ item }}</option>
                </select>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">比例</span>
                <select v-model="brief.ratio" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none focus:border-emerald-300">
                  <option>16:9 横屏</option>
                  <option>9:16 竖屏</option>
                  <option>1:1 方屏</option>
                </select>
              </label>
            </div>
            <div class="mt-4 grid gap-4 lg:grid-cols-2">
              <label>
                <span class="text-xs font-black text-slate-400">目标受众</span>
                <textarea v-model="brief.audience" rows="3" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">传播目标</span>
                <textarea v-model="brief.goal" rows="3" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">核心信息</span>
                <textarea v-model="brief.keyMessage" rows="4" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">证明点 / 素材依据</span>
                <textarea v-model="brief.proofPoints" rows="4" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
              </label>
            </div>
            <div class="mt-4 grid gap-4 lg:grid-cols-[1fr_180px]">
              <label>
                <span class="text-xs font-black text-slate-400">行动号召</span>
                <input v-model="brief.callToAction" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 text-sm font-bold outline-none focus:border-emerald-300" />
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">目标时长 {{ brief.durationTarget }}s</span>
                <input v-model.number="brief.durationTarget" type="range" min="30" max="300" step="5" class="mt-5 w-full accent-emerald-600" />
              </label>
            </div>
            <button class="mt-5 inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-black text-white" @click="fillFromBrief">
              <Sparkles :size="16" />
              按 Brief 生成旁白草稿
            </button>
          </section>

          <section v-if="activeStage === 'script'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
              <div class="flex items-center gap-3">
                <FileText class="text-emerald-600" :size="22" />
                <div>
                  <h2 class="font-black text-slate-950">旁白脚本</h2>
                  <p class="mt-1 text-xs text-slate-400">每一句旁白会拆成一个或多个镜头，后续可逐镜头调整。</p>
                </div>
              </div>
              <div class="flex flex-wrap gap-2">
                <button class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-white px-4 py-3 text-sm font-black text-emerald-700" @click="copywritingImporterOpen = true"><FileText :size="16" />从文案库导入</button>
                <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-black text-white" @click="splitToShots"><ListChecks :size="16" />拆分分镜</button>
              </div>
            </div>
            <textarea v-model="narrationText" rows="14" class="w-full resize-none rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm leading-7 outline-none focus:border-emerald-300 focus:bg-white"></textarea>
            <p v-if="importedCopywriting" class="mt-3 text-xs font-bold text-emerald-700">已引用文案：{{ importedCopywriting.title }}</p>
          </section>

          <section v-if="activeStage === 'style'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center gap-3">
              <Wand2 class="text-emerald-600" :size="22" />
              <div>
                <h2 class="font-black text-slate-950">风格资产</h2>
                <p class="mt-1 text-xs text-slate-400">这里是通用宣传片约束，默认移除新疆项目里的敏感地域规则。</p>
              </div>
            </div>
            <div class="grid gap-4 lg:grid-cols-2">
              <label>
                <span class="text-xs font-black text-slate-400">整体基调</span>
                <textarea v-model="style.tone" rows="3" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">视觉风格</span>
                <textarea v-model="style.visualStyle" rows="3" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">色彩方向</span>
                <textarea v-model="style.colorDirection" rows="3" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">开场规则</span>
                <textarea v-model="style.openingStyle" rows="3" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">结尾规则</span>
                <textarea v-model="style.endingStyle" rows="3" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">通用避坑清单</span>
                <textarea v-model="style.avoidList" rows="3" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
              </label>
            </div>
            <div class="mt-5 flex items-center justify-between gap-3">
              <div class="text-sm font-black">关键资产 / 证明点</div>
              <button class="inline-flex items-center gap-2 rounded-xl bg-slate-950 px-3 py-2 text-xs font-black text-white" @click="addAsset">
                <Plus :size="14" />
                新增资产
              </button>
            </div>
            <div class="mt-3 grid gap-3 lg:grid-cols-3">
              <article v-for="asset in brandAssets" :key="asset.id" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <div class="flex gap-2">
                  <input v-model="asset.name" class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-black outline-none focus:border-emerald-300" />
                  <button class="rounded-xl bg-white p-2 text-red-500" @click="deleteAsset(asset.id)">
                    <Trash2 :size="16" />
                  </button>
                </div>
                <textarea v-model="asset.content" rows="4" class="mt-3 w-full resize-none rounded-xl border border-slate-200 bg-white p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
              </article>
            </div>
          </section>

          <section v-if="activeStage === 'shots'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
              <div class="flex items-center gap-3">
                <ListChecks class="text-emerald-600" :size="22" />
                <div>
                  <h2 class="font-black text-slate-950">分镜控制表</h2>
                  <p class="mt-1 text-xs text-slate-400">批量检查旁白、画面、时长、运镜和是否需要宫格参考。</p>
                </div>
              </div>
              <div class="flex flex-wrap gap-2">
                <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700" @click="addShot">
                  <Plus :size="16" />
                  新增镜头
                </button>
                <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-black text-white" @click="markAllReviewed">
                  <CheckCircle2 :size="16" />
                  全部确认
                </button>
              </div>
            </div>
            <div class="space-y-3">
              <article v-for="shot in shots" :key="shot.id" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <div class="grid gap-3 lg:grid-cols-[90px_1fr_120px_90px] lg:items-start">
                  <button class="text-left" @click="selectedShotId = shot.id; activeStage = 'studio'">
                    <span class="block text-xs font-black text-slate-400">镜头</span>
                    <span class="text-lg font-black">S{{ String(shot.index).padStart(2, '0') }}</span>
                  </button>
                  <div class="space-y-3">
                    <input v-model="shot.title" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-black outline-none focus:border-emerald-300" />
                    <textarea v-model="shot.narration" rows="2" class="w-full resize-none rounded-xl border border-slate-200 bg-white p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
                    <textarea v-model="shot.visual" rows="2" class="w-full resize-none rounded-xl border border-slate-200 bg-white p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
                  </div>
                  <label>
                    <span class="text-xs font-black text-slate-400">时长 {{ shot.duration }}s</span>
                    <input v-model.number="shot.duration" type="range" min="2" max="12" step="0.5" class="mt-4 w-full accent-emerald-600" />
                    <label class="mt-4 flex items-center gap-2 text-xs font-black text-slate-500">
                      <input v-model="shot.gridNeeded" type="checkbox" class="h-4 w-4 accent-emerald-600" />
                      需要宫格
                    </label>
                  </label>
                  <div class="flex flex-col gap-2">
                    <span class="rounded-full px-2 py-1 text-center text-[10px] font-black" :class="shot.status === 'generated' ? 'bg-emerald-600 text-white' : shot.status === 'reviewed' ? 'bg-cyan-100 text-cyan-700' : 'bg-amber-100 text-amber-700'">
                      {{ shot.status }}
                    </span>
                    <button class="rounded-xl bg-white px-3 py-2 text-xs font-black text-emerald-700" @click="refreshShotPrompts(shot)">刷新</button>
                    <button class="rounded-xl bg-white px-3 py-2 text-xs font-black text-slate-700" @click="markReviewed(shot)">确认</button>
                    <button class="rounded-xl bg-white px-3 py-2 text-xs font-black text-red-500" @click="deleteShot(shot.id)">删除</button>
                  </div>
                </div>
              </article>
            </div>
          </section>

          <section v-if="activeStage === 'studio'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center gap-3">
              <ImageIcon class="text-emerald-600" :size="22" />
              <div>
                <h2 class="font-black text-slate-950">首帧与宫格</h2>
                <p class="mt-1 text-xs text-slate-400">逐镜头确认首帧图提示词；需要复杂运动或转场的镜头可加宫格路径。</p>
              </div>
            </div>
            <div class="grid gap-5 xl:grid-cols-[280px_1fr]">
              <div class="space-y-2">
                <button
                  v-for="shot in shots"
                  :key="`studio-${shot.id}`"
                  class="w-full rounded-2xl border p-3 text-left"
                  :class="selectedShotId === shot.id ? 'border-emerald-300 bg-emerald-50' : 'border-slate-100 bg-white'"
                  @click="selectedShotId = shot.id"
                >
                  <div class="text-xs font-black text-slate-400">S{{ String(shot.index).padStart(2, '0') }} · {{ shot.status }}</div>
                  <div class="mt-1 text-sm font-black">{{ shot.title }}</div>
                  <div class="mt-1 line-clamp-2 text-xs leading-5 text-slate-500">{{ shot.narration }}</div>
                </button>
              </div>
              <div v-if="selectedShot" class="space-y-4">
                <div class="grid gap-3 lg:grid-cols-2">
                  <label>
                    <span class="text-xs font-black text-slate-400">首帧图片 URL</span>
                    <input v-model="selectedShot.firstFrameUrl" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 text-sm outline-none focus:border-emerald-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">宫格参考 URL</span>
                    <input v-model="selectedShot.gridUrl" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-3 text-sm outline-none focus:border-emerald-300" />
                  </label>
                </div>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">首帧提示词</span>
                  <textarea v-model="selectedShot.firstFramePrompt" rows="8" class="mt-2 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm leading-6 outline-none focus:border-emerald-300 focus:bg-white"></textarea>
                </label>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">宫格提示词</span>
                  <textarea v-model="selectedShot.gridPrompt" rows="5" class="mt-2 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm leading-6 outline-none focus:border-emerald-300 focus:bg-white"></textarea>
                </label>
                <div class="flex flex-wrap gap-2">
                  <button class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-black text-white" @click="markReviewed(selectedShot)">
                    <BadgeCheck :size="16" />
                    确认首帧设计
                  </button>
                  <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700" @click="refreshShotPrompts(selectedShot)">
                    <RefreshCw :size="16" />
                    刷新提示词
                  </button>
                </div>
              </div>
            </div>
          </section>

          <section v-if="activeStage === 'video'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center gap-3">
              <Film class="text-emerald-600" :size="22" />
              <div>
                <h2 class="font-black text-slate-950">视频生成</h2>
                <p class="mt-1 text-xs text-slate-400">先沉淀每个镜头的视频提示词和结果 URL。真实接口后续可直接按这些字段接入。</p>
              </div>
            </div>
            <div class="mb-5 grid gap-3 lg:grid-cols-4">
              <label>
                <span class="text-xs font-black text-slate-400">文本模型</span>
                <select v-model="modelSettings.textModel" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none focus:border-emerald-300">
                  <option v-for="item in textModelOptions" :key="item">{{ item }}</option>
                </select>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">图片模型</span>
                <select v-model="modelSettings.imageModel" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none focus:border-emerald-300">
                  <option v-for="item in imageModelOptions" :key="item">{{ item }}</option>
                </select>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">视频模型</span>
                <select v-model="modelSettings.videoModel" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none focus:border-emerald-300">
                  <option v-for="item in videoModelOptions" :key="item">{{ item }}</option>
                </select>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">分辨率</span>
                <select v-model="modelSettings.resolution" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none focus:border-emerald-300">
                  <option>1080P</option>
                  <option>720P</option>
                  <option>4K</option>
                </select>
              </label>
            </div>
            <div v-if="selectedShot" class="space-y-4">
              <label class="block">
                <span class="text-xs font-black text-slate-400">当前镜头视频提示词</span>
                <textarea v-model="selectedShot.videoPrompt" rows="8" class="mt-2 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm leading-6 outline-none focus:border-emerald-300 focus:bg-white"></textarea>
              </label>
              <div class="grid gap-3 lg:grid-cols-[1fr_auto]">
                <input v-model="selectedShot.videoUrl" class="rounded-xl border border-slate-200 px-3 py-3 text-sm outline-none focus:border-emerald-300" placeholder="生成后的视频 URL 或本地路径" />
                <button class="inline-flex items-center justify-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-black text-white" @click="markGenerated(selectedShot)">
                  <PlayCircle :size="16" />
                  登记生成
                </button>
              </div>
            </div>
          </section>

          <section v-if="activeStage === 'audio'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center gap-3">
              <Music2 class="text-emerald-600" :size="22" />
              <div>
                <h2 class="font-black text-slate-950">声音音乐</h2>
                <p class="mt-1 text-xs text-slate-400">宣传片最终效果很依赖旁白和 BGM，先把剪辑规则沉淀下来。</p>
              </div>
            </div>
            <div class="grid gap-4 lg:grid-cols-2">
              <label>
                <span class="text-xs font-black text-slate-400">配音音色</span>
                <textarea v-model="audioSettings.voiceStyle" rows="3" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
              </label>
              <label>
                <span class="text-xs font-black text-slate-400">BGM 方向</span>
                <textarea v-model="audioSettings.bgmStyle" rows="3" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
              </label>
              <label class="rounded-2xl bg-slate-50 p-4">
                <span class="text-sm font-black text-slate-700">句间停顿 {{ audioSettings.sentencePause }}s</span>
                <input v-model.number="audioSettings.sentencePause" type="range" min="0" max="1.5" step="0.1" class="mt-4 w-full accent-emerald-600" />
              </label>
              <label class="rounded-2xl bg-slate-50 p-4">
                <span class="text-sm font-black text-slate-700">BGM 音量 {{ audioSettings.bgmVolume }}%</span>
                <input v-model.number="audioSettings.bgmVolume" type="range" min="0" max="100" step="1" class="mt-4 w-full accent-emerald-600" />
              </label>
            </div>
            <label class="mt-4 block">
              <span class="text-xs font-black text-slate-400">字幕样式</span>
              <textarea v-model="audioSettings.subtitleStyle" rows="3" class="mt-2 w-full resize-none rounded-xl border border-slate-200 p-3 text-sm leading-6 outline-none focus:border-emerald-300"></textarea>
            </label>
          </section>

          <section v-if="activeStage === 'package'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
              <div class="flex items-center gap-3">
                <PackageCheck class="text-emerald-600" :size="22" />
                <div>
                  <h2 class="font-black text-slate-950">交付包</h2>
                  <p class="mt-1 text-xs text-slate-400">给剪辑、Hermes 或外部模型调用使用。</p>
                </div>
              </div>
              <button class="inline-flex items-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-black text-white" @click="copyPackage">
                <Copy :size="16" />
                复制制作包
              </button>
            </div>
            <textarea :value="productionPackage()" readonly rows="26" class="w-full resize-none rounded-2xl border border-slate-200 bg-slate-950 p-4 font-mono text-xs leading-6 text-slate-100 outline-none"></textarea>
          </section>
        </main>
      </div>
      <CopywritingLibraryImporter :open="copywritingImporterOpen" destructive @close="copywritingImporterOpen = false" @import="importCopywriting" />
    </div>
  </div>
</template>
