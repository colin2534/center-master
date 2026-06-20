<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import {
  BookOpen,
  CheckCircle2,
  Clapperboard,
  Copy,
  FileText,
  Image as ImageIcon,
  Loader2,
  Music2,
  PlayCircle,
  RefreshCw,
  Save,
  Sparkles,
  Upload,
  Volume2,
  Wand2,
} from 'lucide-vue-next';

type CharacterCard = {
  id: string;
  name: string;
  role: string;
  visual: string;
  personality: string;
  notes: string;
};

type AssetCard = {
  id: string;
  name: string;
  visual: string;
  usage: string;
  locked: boolean;
};

type AssetTab = 'characters' | 'scenes' | 'props' | 'costumes';
type StageKey = 'script' | 'assets' | 'shots' | 'studio' | 'audio' | 'output' | 'publish';

type Shot = {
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
  imageBilledAmount?: number;
  duration: number;
};

const storageKey = 'jingbei_storybook_video_draft_v3';
const builtInBgm = {
  name: '快乐学英语内置BGM',
  url: '/uploads/audios/storybook/default/happy-english-instrumental.wav',
  size: 13367084,
};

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

const stageItems = [
  { key: 'script', label: '脚本拆解', icon: BookOpen, desc: '标题、正文、分镜' },
  { key: 'assets', label: '风格资产', icon: Wand2, desc: '角色、场景、道具' },
  { key: 'shots', label: '分镜列表', icon: FileText, desc: '批量审阅提示词' },
  { key: 'studio', label: '分镜工作台', icon: ImageIcon, desc: '生图与确认' },
  { key: 'audio', label: '声音字幕', icon: Volume2, desc: 'BGM、朗读、字幕' },
  { key: 'output', label: '组装输出', icon: PlayCircle, desc: '生成 MP4' },
  { key: 'publish', label: '发布素材', icon: Clapperboard, desc: '标题、简介、标签' },
] as const;

const columnName = ref('萌宝英语故事');
const aspectRatio = ref('16:9 横屏');
const productionMode = ref('静态分镜图');
const outputPlatform = ref('抖音 / 小红书');
const scriptText = ref(defaultScript);
const openingTitleEn = ref('Little Fox Learns to Say No');
const openingTitleCn = ref('小狐狸学会说“不”');
const endingLineEn = ref('Can you be brave enough to say "no"?');
const endingLineCn = ref('你也能勇敢地说“不”吗？');
const legacyStyleAnchor = '16:9 横屏儿童绘本画面。角色主体偏大，轮廓线条清晰，表情明确，色彩明亮温暖，有水彩纸感但不要泥版画质感。小狐狸固定形象：橙色毛发、白色脸颊和白尾尖、黄色上衣、蓝色背带裤、红白格围巾、棕色小鞋。画面干净、可爱、适合短视频竖屏中展示横屏画面。不要文字、不要水印、不要乱码。';
const digitalComicStyleAnchor = '高清横屏 16:9 儿童英语绘本动画风格。主体角色必须清晰突出，使用干净明确的深棕色或深灰色轮廓线，边缘清楚，五官大而可爱，表情明确，角色像动画角色一样站在前景。背景保持温馨森林绘本感，但必须降低细节密度，背景略微柔和、略虚化、低对比，不要抢主体。角色背后保留一块相对干净的深绿色或低饱和背景区域，用来衬托角色轮廓。色彩要求：角色颜色鲜明，背景颜色比角色更暗、更柔和；避免角色和背景使用同一色系导致融合。小狐狸固定形象：橙色毛发、白色脸颊和白尾尖、黄色上衣、蓝色背带裤、红白格围巾、棕色小鞋。画面构图：角色占画面高度 45%-60%，位于视觉中心或三分线附近，主体完整，不被字幕遮挡。背景只作为氛围，不要出现过多花草、树干、强烈光斑压住角色。整体明亮、童真、治愈，但主体必须第一眼被看到。风格关键词：children storybook animation, clear character silhouette, clean outline, cute expressive eyes, soft painted background, subject separation, gentle cinematic lighting。禁止：不要让角色融入背景；不要过度水彩晕染；不要背景比角色更清晰；不要强烈金黄色逆光；不要高密度花草树木贴着主体；不要模糊边缘；不要泥版画质感；不要低对比角色；不要文字、不要水印、不要乱码。';
const defaultStyleAnchor = legacyStyleAnchor;
const styleAnchor = ref(defaultStyleAnchor);
const openingTitleEnabled = ref(false);
const openingTitleText = ref('Little Fox Learns to Say No');
const openingTitleSubtext = ref('学会拒绝的小狐狸');
const openingTitleSize = ref(64);
const openingTitleColor = ref('#ffffff');
const openingTitlePosition = ref('center');
const openingTitleBgOpacity = ref(28);
const openingTitleDuration = ref(3);

const imageModel = ref('gpt-image-2');
const imageSize = ref('1536x1024');
const imageQuality = ref('auto');
const batchGenerating = ref(false);
const batchProgress = ref('');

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
const assembleError = ref('');
const videoUrl = ref('');

const videoTitle = ref('小狐狸学会说“不”：Can you say no?');
const videoDescription = ref('一篇情绪教育 + 自我边界意识启蒙的英语小故事。孩子第一次意识到：帮助别人很好，但学会休息、学会拒绝，也很重要。');
const tags = ref('英语启蒙,英语绘本,儿童英语,情绪教育,亲子英语');
const notice = ref('');
const activeAssetTab = ref<AssetTab>('characters');
const activeStage = ref<StageKey>('script');

const characters = ref<CharacterCard[]>([
  {
    id: 'fox',
    name: 'Little Fox',
    role: '主角',
    visual: '橙色小狐狸，白色脸颊和白尾尖，黄色上衣，蓝色背带裤，红白格围巾，棕色小鞋。',
    personality: '善良、敏感、愿意帮忙，但一开始不太会拒绝。',
    notes: '表情要大，眼睛有情绪，整体可爱但不要幼稚塑料感。',
  },
  {
    id: 'bird',
    name: 'Bird',
    role: '引导者',
    visual: '小小的蓝色小鸟，圆眼睛，可以停在树枝或小狐狸身边。',
    personality: '温柔、关心朋友，会说出故事里的价值点。',
    notes: '负责推动“帮助别人很好，但说不也可以”的转折。',
  },
  {
    id: 'bunny',
    name: 'Bunny',
    role: '朋友',
    visual: '米白色小兔，绿色小外套，带一个玩具箱或小推车。',
    personality: '开朗，不强迫别人，被拒绝后能接受。',
    notes: '片尾用来证明拒绝不会破坏关系。',
  },
]);

const scenes = ref<AssetCard[]>([
  {
    id: 'forest-path',
    name: '温暖森林小路',
    visual: '明亮森林、浅绿色草地、柔和阳光、小花和树干，有童话感但构图清晰。',
    usage: '主要故事场景，承担当下发生的多数分镜。',
    locked: true,
  },
  {
    id: 'forest-bench',
    name: '树桩休息区',
    visual: '森林里的树桩或小长椅，旁边有小花和落叶，适合表现小狐狸疲惫休息。',
    usage: '用于疲惫、揉眼睛、朋友安慰等镜头。',
    locked: true,
  },
]);

const props = ref<AssetCard[]>([
  { id: 'toy-cart', name: '小推车 / 玩具箱', visual: '木质小推车或玩具箱，里面有积木、小熊玩具和小车。', usage: '小兔请求小狐狸帮忙时出现。', locked: true },
  { id: 'letter', name: '小鸟的信', visual: '浅黄色信封，掉在草地上，边角圆润。', usage: '表现小狐狸帮助小鸟。', locked: true },
  { id: 'basket', name: '小猴的篮子', visual: '藤编篮子，装着水果和小物件。', usage: '表现小狐狸帮助小猴。', locked: true },
]);

const costumes = ref<AssetCard[]>([
  { id: 'fox-main-costume', name: '小狐狸固定服装', visual: '黄色上衣、蓝色背带裤、红白格围巾、棕色小鞋。', usage: '所有小狐狸镜头必须保持一致。', locked: true },
  { id: 'bunny-costume', name: '小兔固定服装', visual: '绿色小外套、棕色短裤、橙色小领结。', usage: '小兔出现时保持一致。', locked: true },
]);

const shots = ref<Shot[]>([]);
const selectedShotId = ref(1);
const draftReady = ref(false);
let draftSaveTimer = 0;

const selectedShot = computed(() => shots.value.find((item) => item.id === selectedShotId.value) || shots.value[0]);
const preparedCount = computed(() => shots.value.filter((item) => item.prepared).length);
const imageApprovedCount = computed(() => shots.value.filter((item) => item.imageApproved).length);
const totalDuration = computed(() => Math.round(shots.value.reduce((sum, item) => sum + item.duration, 0)));
const readyForStaticCompose = computed(() => shots.value.length > 0 && imageApprovedCount.value === shots.value.length);
const currentAssetList = computed(() => {
  if (activeAssetTab.value === 'scenes') return scenes.value;
  if (activeAssetTab.value === 'props') return props.value;
  if (activeAssetTab.value === 'costumes') return costumes.value;
  return [];
});
const tagsList = computed(() =>
  tags.value
    .split(/[,，\s]+/)
    .map((item) => item.trim())
    .filter(Boolean),
);

function stageStatus(key: StageKey) {
  if (key === 'script') return shots.value.length > 0 ? '已拆解' : '待拆解';
  if (key === 'assets') return styleAnchor.value.trim() && characters.value.length > 0 ? '已配置' : '待配置';
  if (key === 'shots') return preparedCount.value === shots.value.length && shots.value.length > 0 ? '已确认' : `${preparedCount.value}/${shots.value.length || 0}`;
  if (key === 'studio') return imageApprovedCount.value === shots.value.length && shots.value.length > 0 ? '已确认' : `${imageApprovedCount.value}/${shots.value.length || 0}`;
  if (key === 'audio') return bgmStoredUrl.value || bgmFile.value ? '有 BGM' : '可选';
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
  const lines = text
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter(Boolean);

  if (lines.length > 1) return lines;

  return text
    .split(/(?<=[.!?。！？])\s+/)
    .map((line) => line.trim())
    .filter(Boolean);
}

function estimateDuration(text: string, kind: Shot['kind']) {
  if (kind === 'opening' || kind === 'ending') return 3.5;
  return Math.max(2.8, Math.min(5.5, text.replace(/[^\w]/g, '').length / 8 + 1.3));
}

function inferScene(line: string, index: number) {
  const lower = line.toLowerCase();
  if (lower.includes('tired')) return '小狐狸站在温暖森林小路上，低着头，眼睛有点困，像刚刚帮完很多忙。角色主体占画面较大，表情清楚。';
  if (lower.includes('what') || lower.includes('bird asked')) return '小鸟停在树枝上，轻轻低头看向小狐狸，小狐狸抬头回应，画面温柔安静。';
  if (lower.includes('everyone')) return '小狐狸摊开小手，身边浮现几个淡淡的回忆画面，表达它一直在帮朋友。';
  if (lower.includes('bunny') && lower.includes('cart')) return '小狐狸用力推着小兔的小推车，小兔在旁边挥手感谢，动作自然，不夸张。';
  if (lower.includes('letter')) return '小狐狸弯腰捡起一封落在草地上的信，小鸟在旁边焦急又感激。';
  if (lower.includes('monkey') && lower.includes('basket')) return '小狐狸抱着比自己还大的篮子，远处小猴有点不好意思。';
  if (lower.includes('help and help')) return '小狐狸坐在树桩旁揉眼睛，肩膀放松下来，明显累坏了。';
  if (lower.includes('helping is kind')) return '小鸟靠近小狐狸，画面像朋友之间认真说话，森林光线柔和。';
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

function inferLinkedAssets(line: string, kind: Shot['kind']) {
  const lower = line.toLowerCase();
  const linked = ['Little Fox', '温暖森林小路', '小狐狸固定服装'];
  if (kind === 'opening' || kind === 'ending') linked.push('Bird', 'Bunny');
  if (lower.includes('bird') || lower.includes('letter')) linked.push('Bird', '小鸟的信');
  if (lower.includes('bunny') || lower.includes('cart') || lower.includes('toy box')) linked.push('Bunny', '小推车 / 玩具箱', '小兔固定服装');
  if (lower.includes('basket') || lower.includes('monkey')) linked.push('小猴的篮子');
  if (lower.includes('tired') || lower.includes('help and help')) linked.push('树桩休息区');
  return Array.from(new Set(linked)).join('、');
}

function buildPrompt(line: string, scene: string, emotion: string, linkedAssets: string, kind: Shot['kind']) {
  const kindText = kind === 'opening' ? '片头镜头' : kind === 'ending' ? '片尾镜头' : '故事分镜';
  return `${kindText}
画面描述：${scene}
情绪：${emotion}
关联资产：${linkedAssets}

${assetSummary()}

画面风格：${styleAnchor.value}
本镜头台词：${line}

生成要求：只生成画面，不要在图片中添加任何文字、字幕、logo、水印或乱码。横屏构图，主体清楚，后续会统一添加字幕。`;
}

function createShot(id: number, kind: Shot['kind'], english: string, chinese: string, index: number): Shot {
  const scene = kind === 'opening'
    ? '片头画面，小狐狸站在森林入口，画面留出干净区域用于后期放标题，整体可爱且有故事感。'
    : kind === 'ending'
      ? '片尾画面，小狐狸和朋友们在森林小路上微笑挥手，画面温柔收束，适合提出互动问题。'
      : inferScene(english, index);
  const emotion = kind === 'opening' ? '好奇、温暖、引出故事' : kind === 'ending' ? '治愈、鼓励、轻松' : inferEmotion(english);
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
    duration: estimateDuration(english, kind),
  };
}

function shotStateKey(shot: Pick<Shot, 'kind' | 'english' | 'chinese'>) {
  return `${shot.kind}|${shot.english.trim()}|${shot.chinese.trim()}`;
}

function mergePreviousShotState(nextShot: Shot, previous?: Shot): Shot {
  if (!previous) return nextShot;

  return {
    ...nextShot,
    scene: previous.scene || nextShot.scene,
    emotion: previous.emotion || nextShot.emotion,
    linkedAssets: previous.linkedAssets || nextShot.linkedAssets,
    prompt: previous.prompt || nextShot.prompt,
    imageUrl: previous.imageUrl || '',
    prepared: Boolean(previous.prepared),
    imageApproved: Boolean(previous.imageUrl && previous.imageApproved),
    imageRequestId: previous.imageRequestId,
    imageBilledAmount: previous.imageBilledAmount,
    duration: previous.duration || nextShot.duration,
  };
}

function rebuildShots() {
  const previousByKey = new Map(shots.value.map((shot) => [shotStateKey(shot), shot]));
  const previousById = new Map(shots.value.map((shot) => [shot.id, shot]));
  const storyLines = splitScript(scriptText.value);
  const nextShots: Shot[] = [
    createShot(1, 'opening', openingTitleEn.value, openingTitleCn.value, 0),
    ...storyLines.map((line, index) => createShot(index + 2, 'story', line, translationMap[line] || '', index)),
  ].map((shot) => mergePreviousShotState(shot, previousByKey.get(shotStateKey(shot)) || previousById.get(shot.id)));

  openingTitleText.value = openingTitleEn.value;
  openingTitleSubtext.value = openingTitleCn.value;
  shots.value = nextShots;
  selectedShotId.value = nextShots[0]?.id || 1;
  saveDraft(false);
  showNotice('已重新拆解分镜');
}

function refreshSelectedPrompt() {
  const shot = selectedShot.value;
  if (!shot) return;
  refreshShotPrompt(shot);
}

function refreshShotPrompt(shot: Shot) {
  shot.linkedAssets = inferLinkedAssets(shot.english, shot.kind);
  shot.prompt = buildPrompt(shot.english, shot.scene, shot.emotion, shot.linkedAssets, shot.kind);
  shot.prepared = false;
  shot.imageApproved = false;
  saveDraft(false);
  showNotice('镜头提示词已刷新');
}

function approvePreparation(shot: Shot) {
  shot.prepared = true;
  saveDraft(false);
  showNotice(`镜头 ${shot.id} 提示词已确认`);
}

function approveAllPreparation() {
  shots.value.forEach((shot) => {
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
  saveDraft(false);
  showNotice(`镜头 ${shot.id} 图片已确认`);
}

async function generateShotImage(shot: Shot) {
  if (!shot.prompt.trim()) return;

  shot.imageLoading = true;
  shot.imageError = '';
  shot.imageApproved = false;

  try {
    const response = await fetch('/user/image-studio/generate', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify({
        prompt: shot.prompt,
        model: imageModel.value,
        size: imageSize.value,
        quality: imageQuality.value === 'auto' ? '' : imageQuality.value,
        response_format: 'url',
      }),
    });

    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) {
      throw new Error(data.msg || '图片生成失败，请稍后重试');
    }

    const image = data.data?.images?.[0];
    if (!image?.url) throw new Error('图片生成结果为空');

    shot.imageUrl = image.url;
    shot.imageRequestId = data.data?.request_id || '';
    shot.imageBilledAmount = data.data?.billed_amount;
    saveDraft(false);
    showNotice(`镜头 ${shot.id} 图片已生成`);
  } catch (error: any) {
    shot.imageError = error?.message || '图片生成失败，请稍后重试';
  } finally {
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
  if (!readyForStaticCompose.value || assembling.value) return;

  assembling.value = true;
  assembleError.value = '';
  videoUrl.value = '';

  const form = new FormData();
  form.append('payload', JSON.stringify({
    voice_id: voiceId.value,
    use_tts: useTts.value,
    bgm_volume: bgmVolume.value,
    bgm_expected: Boolean(bgmStoredUrl.value || bgmFile.value),
    bgm_url: bgmStoredUrl.value,
    title_pause: titlePause.value,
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
      duration: shot.duration,
      image_url: shot.imageUrl,
    })),
  }));

  if (bgmFile.value) form.append('bgm', bgmFile.value);

  try {
    const response = await fetch('/user/storybook-video/assemble', {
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
    `- 片头停顿：${titlePause.value}s`,
    `- 句间停顿：${sentencePause.value}s`,
    `- 字幕框透明度：${subtitleOpacity.value}%`,
    '',
    '## 分镜',
    ...shots.value.map(
      (shot) =>
        `${shot.id}. [${shot.kind}] ${shot.english} / ${shot.chinese}\n   提示词确认：${shot.prepared ? 'ready' : 'pending'}；图片确认：${shot.imageApproved ? 'approved' : 'pending'}\n   画面：${shot.scene}\n   图片：${shot.imageUrl || '待生成'}`,
    ),
  ].join('\n');
}

function saveDraft(withNotice = true) {
  localStorage.setItem(
    storageKey,
    JSON.stringify({
      columnName: columnName.value,
      aspectRatio: aspectRatio.value,
      productionMode: productionMode.value,
      outputPlatform: outputPlatform.value,
      styleAnchor: styleAnchor.value,
      scriptText: scriptText.value,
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
      characters: characters.value,
      scenes: scenes.value,
      props: props.value,
      costumes: costumes.value,
      shots: shots.value,
    }),
  );

  if (withNotice) showNotice('草稿已保存');
}

function hydrateShot(item: any): Shot {
  return {
    id: Number(item.id || 1),
    kind: item.kind || 'story',
    english: String(item.english || ''),
    chinese: String(item.chinese || ''),
    scene: String(item.scene || ''),
    emotion: String(item.emotion || ''),
    linkedAssets: String(item.linkedAssets || ''),
    prompt: String(item.prompt || ''),
    imageUrl: String(item.imageUrl || ''),
    prepared: Boolean(item.prepared),
    imageApproved: Boolean(item.imageApproved),
    imageLoading: false,
    imageError: '',
    imageRequestId: item.imageRequestId || '',
    imageBilledAmount: item.imageBilledAmount,
    duration: Number(item.duration || 4),
  };
}

function loadDraft() {
  const raw = localStorage.getItem(storageKey);
  if (!raw) {
    rebuildShots();
    draftReady.value = true;
    return;
  }

  try {
    const data = JSON.parse(raw);
    columnName.value = data.columnName ?? columnName.value;
    aspectRatio.value = data.aspectRatio ?? aspectRatio.value;
    productionMode.value = data.productionMode ?? productionMode.value;
    outputPlatform.value = data.outputPlatform ?? outputPlatform.value;
    const savedStyleAnchor = String(data.styleAnchor || '').trim();
    styleAnchor.value = savedStyleAnchor === '' || savedStyleAnchor === legacyStyleAnchor || savedStyleAnchor === digitalComicStyleAnchor ? defaultStyleAnchor : savedStyleAnchor;
    scriptText.value = data.scriptText ?? scriptText.value;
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
    imageModel.value = data.imageModel ?? imageModel.value;
    imageSize.value = data.imageSize ?? imageSize.value;
    imageQuality.value = data.imageQuality ?? imageQuality.value;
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
    characters.value = data.characters ?? characters.value;
    scenes.value = data.scenes ?? scenes.value;
    props.value = data.props ?? props.value;
    costumes.value = data.costumes ?? costumes.value;
    shots.value = Array.isArray(data.shots) ? data.shots.map(hydrateShot) : [];
    selectedShotId.value = shots.value[0]?.id || 1;
    if (shots.value.length === 0) rebuildShots();
  } catch {
    rebuildShots();
  } finally {
    draftReady.value = true;
  }
}

onMounted(loadDraft);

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
</script>

<template>
  <div class="min-h-screen bg-slate-50 p-6 text-slate-900 md:p-10">
    <div class="mx-auto max-w-[1500px] space-y-6">
      <header class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
          <div class="inline-flex items-center gap-2 rounded-full bg-cyan-50 px-3 py-1 text-xs font-black text-cyan-700">
            <BookOpen :size="14" />
            绘本生成
          </div>
          <h1 class="mt-3 text-3xl font-black tracking-tight">绘本视频工作台</h1>
          <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">
            在同一个页面完成脚本拆分、资产确认、分镜提示词确认、GPT 图片生成、图片确认和 MP4 组装。
          </p>
        </div>
        <div class="flex flex-wrap gap-2">
          <button class="inline-flex items-center gap-2 rounded-2xl border border-slate-200 bg-white px-5 py-3 text-sm font-black text-slate-700" @click="saveDraft()">
            <Save :size="18" />
            保存草稿
          </button>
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
            <div class="mb-4 text-sm font-black text-slate-950">绘本 SOP</div>
            <div class="space-y-2">
              <button
                v-for="item in stageItems"
                :key="item.key"
                class="w-full rounded-2xl border p-3 text-left transition"
                :class="activeStage === item.key ? 'border-cyan-300 bg-cyan-50 shadow-sm' : 'border-slate-100 bg-white hover:bg-slate-50'"
                @click="activeStage = item.key"
              >
                <div class="flex items-center justify-between gap-2">
                  <div class="flex items-center gap-2">
                    <component :is="item.icon" class="text-cyan-600" :size="17" />
                    <span class="text-sm font-black text-slate-900">{{ item.label }}</span>
                  </div>
                  <span class="rounded-full bg-slate-100 px-2 py-1 text-[10px] font-black text-slate-500">{{ stageStatus(item.key) }}</span>
                </div>
                <div class="mt-1 pl-7 text-xs text-slate-400">{{ item.desc }}</div>
              </button>
            </div>
          </section>

          <section class="rounded-[1.5rem] border border-slate-100 bg-white p-4 shadow-sm">
            <div class="mb-3 text-sm font-black">流程状态</div>
            <div class="space-y-3 text-xs leading-6 text-slate-500">
              <div class="rounded-2xl bg-emerald-50 p-3 text-emerald-700">
                <div class="font-black">提示词</div>
                <p>{{ preparedCount }}/{{ shots.length }} 已确认。</p>
              </div>
              <div class="rounded-2xl bg-cyan-50 p-3 text-cyan-700">
                <div class="font-black">图片</div>
                <p>{{ imageApprovedCount }}/{{ shots.length }} 已确认。</p>
              </div>
              <div class="rounded-2xl bg-slate-50 p-3 text-slate-600">
                <div class="font-black">合成</div>
                <p>片头图不叠字、不配音；字幕底板按透明度渲染。</p>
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
                <h2 class="font-black text-slate-950">01 脚本输入与分镜拆解</h2>
                <p class="mt-1 text-xs text-slate-400">标题单独作为第一个画面，不参与朗读；正文一行一句最稳定。</p>
              </div>
            </div>
            <div class="grid gap-4 lg:grid-cols-[1fr_320px]">
              <label class="block">
                <span class="text-xs font-black text-slate-400">正文脚本</span>
                <textarea v-model="scriptText" rows="12" class="mt-2 w-full resize-none rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm leading-7 outline-none focus:border-cyan-300 focus:bg-white"></textarea>
              </label>
              <div class="space-y-3">
                <label class="block">
                  <span class="text-xs font-black text-slate-400">标题英文</span>
                  <input v-model="openingTitleEn" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" />
                </label>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">标题中文</span>
                  <input v-model="openingTitleCn" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" />
                </label>
                <button class="flex w-full items-center justify-center gap-2 rounded-xl bg-cyan-600 px-4 py-3 text-sm font-black text-white hover:bg-cyan-700" @click="rebuildShots">
                  <Wand2 :size="17" />
                  拆解分镜
                </button>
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
              <textarea v-model="styleAnchor" rows="4" class="mt-2 w-full resize-none rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm leading-7 outline-none focus:border-cyan-300 focus:bg-white"></textarea>
            </label>

            <div class="mt-5 flex flex-wrap gap-2">
              <button v-for="tab in assetTabs" :key="tab.key" class="rounded-xl px-4 py-2 text-sm font-black transition" :class="activeAssetTab === tab.key ? 'bg-slate-950 text-white' : 'bg-slate-100 text-slate-500'" @click="activeAssetTab = tab.key">
                {{ tab.label }}
              </button>
            </div>

            <div v-if="activeAssetTab === 'characters'" class="mt-4 grid gap-4 lg:grid-cols-3">
              <article v-for="item in characters" :key="item.id" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <input v-model="item.name" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-black outline-none" />
                <textarea v-model="item.visual" rows="3" class="mt-3 w-full resize-none rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs leading-5 outline-none"></textarea>
                <textarea v-model="item.personality" rows="2" class="mt-3 w-full resize-none rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs leading-5 outline-none"></textarea>
              </article>
            </div>

            <div v-else class="mt-4 grid gap-4 lg:grid-cols-3">
              <article v-for="item in currentAssetList" :key="item.id" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <input v-model="item.name" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-black outline-none" />
                <textarea v-model="item.visual" rows="3" class="mt-3 w-full resize-none rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs leading-5 outline-none"></textarea>
                <input v-model="item.usage" class="mt-3 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-none" />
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
                  <h2 class="font-black text-slate-950">03 分镜列表</h2>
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
                    <div class="grid gap-3 md:grid-cols-2">
                      <label>
                        <span class="text-xs font-black text-slate-400">{{ shot.kind === 'opening' ? '英文标题 / 不朗读' : '英文 / 配音' }}</span>
                        <input v-model="shot.english" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-bold outline-none focus:border-cyan-300" />
                      </label>
                      <label>
                        <span class="text-xs font-black text-slate-400">中文字幕</span>
                        <input v-model="shot.chinese" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-bold outline-none focus:border-cyan-300" />
                      </label>
                    </div>
                    <label class="block">
                      <span class="text-xs font-black text-slate-400">画面描述</span>
                      <textarea v-model="shot.scene" rows="2" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm leading-6 outline-none focus:border-cyan-300"></textarea>
                    </label>
                    <div class="grid gap-3 md:grid-cols-2">
                      <label>
                        <span class="text-xs font-black text-slate-400">情绪</span>
                        <input v-model="shot.emotion" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                      </label>
                      <label>
                        <span class="text-xs font-black text-slate-400">关联资产</span>
                        <input v-model="shot.linkedAssets" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-cyan-300" />
                      </label>
                    </div>
                    <label class="block">
                      <span class="text-xs font-black text-slate-400">图片提示词</span>
                      <textarea v-model="shot.prompt" rows="5" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm leading-6 outline-none focus:border-cyan-300 focus:bg-white"></textarea>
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
                      <button class="inline-flex items-center gap-2 rounded-xl bg-slate-950 px-3 py-2 text-xs font-black text-white disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="shot.imageLoading" @click="generateShotImage(shot)">
                        <Loader2 v-if="shot.imageLoading" :size="14" class="animate-spin" />
                        <Sparkles v-else :size="14" />
                        {{ shot.imageUrl ? '重生本图' : '生成图片' }}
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
                    <div class="relative aspect-video overflow-hidden rounded-2xl bg-slate-100">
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
                      上传本地图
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
                  <option value="gpt-image-2">gpt-image-2</option>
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
                    <span class="text-xs font-black text-slate-400">{{ selectedShot.kind === 'opening' ? '英文标题 / 不朗读' : '英文字幕 / 朗读文本' }}</span>
                    <input v-model="selectedShot.english" class="mt-1 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" />
                  </label>
                  <label>
                    <span class="text-xs font-black text-slate-400">中文字幕</span>
                    <input v-model="selectedShot.chinese" class="mt-1 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" />
                  </label>
                </div>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">画面描述</span>
                  <textarea v-model="selectedShot.scene" rows="3" class="mt-1 w-full resize-none rounded-xl border border-slate-200 p-4 text-sm leading-7 outline-none focus:border-cyan-300"></textarea>
                </label>
                <div class="grid gap-3 md:grid-cols-2">
                  <label class="block">
                    <span class="text-xs font-black text-slate-400">情绪</span>
                    <input v-model="selectedShot.emotion" class="mt-1 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" />
                  </label>
                  <label class="block">
                    <span class="text-xs font-black text-slate-400">关联资产</span>
                    <input v-model="selectedShot.linkedAssets" class="mt-1 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold outline-none focus:border-cyan-300" />
                  </label>
                </div>
                <label class="block">
                  <span class="text-xs font-black text-slate-400">图片提示词</span>
                  <textarea v-model="selectedShot.prompt" rows="9" class="mt-1 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm leading-7 outline-none focus:border-cyan-300 focus:bg-white"></textarea>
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
                  <button class="inline-flex items-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-black text-white disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="selectedShot.imageLoading" @click="generateShotImage(selectedShot)">
                    <Loader2 v-if="selectedShot.imageLoading" :size="16" class="animate-spin" />
                    <Sparkles v-else :size="16" />
                    {{ selectedShot.imageUrl ? '重新生成本图' : '生成本镜头图片' }}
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
                    上传本地图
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

          <section v-if="activeStage === 'audio'" class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm md:p-6">
            <div class="mb-5 flex items-center gap-3">
              <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-blue-50 text-blue-600">
                <Volume2 :size="22" />
              </div>
              <div>
                <h2 class="font-black text-slate-950">05 声音、BGM 与字幕</h2>
                <p class="mt-1 text-xs text-slate-400">组装视频时使用这些参数。音色生成依赖当前服务器 Fish Audio 连通性。</p>
              </div>
            </div>
            <div class="mb-5 rounded-2xl border border-cyan-100 bg-cyan-50 p-4 text-sm leading-6 text-cyan-800">
              <div class="font-black">片头规则</div>
              <p class="mt-1">第 1 张图作为标题图参与视频，但最终合成时不叠加任何文字，也不生成片头配音；该段只保留背景音乐。标题文字后续在剪映里手动添加。</p>
            </div>

            <div class="grid gap-4 md:grid-cols-3">
              <label>
                <span class="text-xs font-black text-slate-400">朗读音色 ID</span>
                <input v-model="voiceId" class="mt-2 w-full rounded-2xl border border-slate-200 px-4 py-3 font-mono text-sm outline-none focus:border-cyan-300" />
              </label>
              <label class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                <span class="text-sm font-black text-slate-700">使用音色朗读</span>
                <div class="mt-3 flex items-center gap-3">
                  <input v-model="useTts" type="checkbox" class="h-5 w-5 accent-cyan-600" />
                  <span class="text-xs text-slate-500">片头图固定不配音；正文镜头按此开关处理。</span>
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
                <h2 class="font-black text-slate-950">06 组装输出</h2>
                <p class="mt-1 text-xs text-slate-400">所有图片确认后，点击按钮在网站内生成 MP4。</p>
              </div>
            </div>
            <div class="grid gap-4 md:grid-cols-3">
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
            </div>

            <div class="mt-5 flex flex-wrap gap-2">
              <button class="inline-flex items-center gap-2 rounded-xl bg-cyan-600 px-5 py-3 text-sm font-black text-white disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="!readyForStaticCompose || assembling" @click="assembleVideo">
                <Loader2 v-if="assembling" :size="16" class="animate-spin" />
                <PlayCircle v-else :size="16" />
                {{ assembling ? '组装中...' : '组装成视频' }}
              </button>
              <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700" @click="copyText(productionPackage(), '生产包已复制')">
                <Copy :size="16" />
                复制生产包
              </button>
            </div>

            <div v-if="assembleError" class="mt-4 rounded-xl border border-red-100 bg-red-50 p-4 text-sm font-bold text-red-600">
              {{ assembleError }}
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
                <h2 class="font-black text-slate-950">07 发布素材</h2>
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
            <div class="relative aspect-video overflow-hidden rounded-2xl bg-slate-100">
              <div v-if="selectedShot?.imageApproved" class="absolute right-2 top-2 z-10 rounded-full bg-cyan-600 px-3 py-1 text-[10px] font-black text-white shadow">
                已确认
              </div>
              <div v-else-if="selectedShot?.imageUrl" class="absolute right-2 top-2 z-10 rounded-full bg-amber-500 px-3 py-1 text-[10px] font-black text-white shadow">
                待确认
              </div>
              <img v-if="selectedShot?.imageUrl" :src="selectedShot.imageUrl" class="h-full w-full object-cover" />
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
    </div>
  </div>
</template>
