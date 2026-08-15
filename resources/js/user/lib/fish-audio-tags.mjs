export const FISH_AUDIO_TAG_GROUPS = [
  {
    id: 'emotion',
    label: '情感语调',
    tags: [
      ['生气', 'angry'],
      ['悲伤', 'sad'],
      ['尴尬', 'embarrassed'],
      ['强调', 'emphasis'],
      ['耳语', 'whispering'],
      ['轻柔', 'soft'],
      ['气声', 'breathy'],
      ['兴奋', 'excited'],
    ],
  },
  {
    id: 'sound',
    label: '音效',
    tags: [
      ['笑声', 'laughing'],
      ['轻笑', 'chuckling'],
      ['呻吟', 'moaning'],
      ['清嗓', 'clear throat'],
      ['抽泣', 'sobbing'],
      ['大哭', 'crying loudly'],
      ['叹气', 'sighing'],
      ['喘气', 'panting'],
      ['低吟', 'groaning'],
      ['人群笑声', 'crowd laughing'],
      ['背景笑声', 'background laughter'],
      ['观众笑声', 'audience laughing'],
    ],
  },
  {
    id: 'pause',
    label: '停顿',
    tags: [
      ['停顿', 'pause'],
      ['短停顿', 'short pause'],
      ['长停顿', 'long pause'],
    ],
  },
];

const tagPairs = FISH_AUDIO_TAG_GROUPS.flatMap((group) => group.tags);
const chineseToFish = new Map(tagPairs.map(([label, value]) => [`[${label}]`, `[${value}]`]));

const automaticCues = new Map([
  ['轻声', '轻柔'],
  ['轻柔', '轻柔'],
  ['小声', '耳语'],
  ['耳语', '耳语'],
  ['生气', '生气'],
  ['愤怒', '生气'],
  ['悲伤', '悲伤'],
  ['难过', '悲伤'],
  ['兴奋', '兴奋'],
  ['激动', '兴奋'],
  ['强调', '强调'],
  ['叹气', '叹气'],
  ['轻笑', '轻笑'],
  ['大笑', '笑声'],
  ['笑', '笑声'],
  ['抽泣', '抽泣'],
  ['哭泣', '抽泣'],
  ['清嗓', '清嗓'],
  ['喘气', '喘气'],
]);

export function compileFishAudioTags(text) {
  let result = String(text || '');
  for (const [chineseTag, fishTag] of chineseToFish) {
    result = result.split(chineseTag).join(fishTag);
  }
  return normalizeTagSpacing(result);
}

export function insertTagAtSelection(text, tag, selectionStart, selectionEnd) {
  const source = String(text || '');
  const start = Math.max(0, Number(selectionStart) || 0);
  const end = Math.max(start, Number(selectionEnd) || start);
  const before = source.slice(0, start);
  const after = source.slice(end);
  const prefix = before && !/\s$/.test(before) ? ' ' : '';
  const suffix = after && !/^\s/.test(after) ? ' ' : '';
  const inserted = `${prefix}${tag}${suffix}`;
  const caret = start + inserted.length;

  return {
    text: before + inserted + after,
    selectionStart: caret,
    selectionEnd: caret,
  };
}

export function applyAutomaticChineseTags(text) {
  let result = String(text || '');
  result = result.replace(/[（(]([^（）()]{1,12})[）)]/gu, (match, cue) => {
    const normalized = String(cue).trim();
    const tag = automaticCues.get(normalized);
    return tag ? ` [${tag}] ` : match;
  });
  result = result.replace(/\s*(?:……+|\.{3,}|…{2,})\s*/gu, ' [长停顿] ');
  result = normalizeTagSpacing(result);
  if (!hasEmotionTag(result)) {
    const inferredEmotion = inferEmotion(result);
    if (inferredEmotion) result = `[${inferredEmotion}] ${result}`;
  }
  return normalizeTagSpacing(result);
}

function hasEmotionTag(text) {
  const emotionLabels = FISH_AUDIO_TAG_GROUPS.find((group) => group.id === 'emotion')?.tags || [];
  return emotionLabels.some(([label, value]) => text.includes(`[${label}]`) || text.includes(`[${value}]`));
}

function inferEmotion(text) {
  const normalized = String(text || '').toLowerCase();
  const rules = [
    ['耳语', ['悄悄', '小声说', '低声说', 'whisper']],
    ['轻柔', ['亲爱的', '宝贝', '乖孩子', '别害怕', 'sweetie', 'my dear', 'dear child']],
    ['生气', ['气死', '太过分', '闭嘴', '我讨厌', '可恶', 'how dare', 'shut up']],
    ['悲伤', ['对不起', '好难过', '伤心', '失去了', '再也见不到', "i'm sorry", 'so sad']],
    ['兴奋', ['太好了', '成功了', '做到了', '真棒', '好开心', 'wow', 'hooray', 'we did it']],
  ];
  for (const [label, keywords] of rules) {
    if (keywords.some((keyword) => normalized.includes(keyword))) return label;
  }
  return '';
}

function normalizeTagSpacing(text) {
  return String(text || '')
    .replace(/[ \t]+/gu, ' ')
    .replace(/ *\n */gu, '\n')
    .trim();
}
