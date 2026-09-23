export const localStorybookStages = [
  { key: 'script', label: '01 脚本拆解', desc: '正文、台词、分镜' },
  { key: 'assets', label: '02 风格资产', desc: '角色、场景、道具' },
  { key: 'shots', label: '03 分镜首帧图', desc: '起始画面、参考生图与确认' },
  { key: 'audio', label: '04 分镜音频', desc: '情绪配音与真实时长' },
  { key: 'animation', label: '05 本机 H3', desc: '按音频时长生成视频' },
  { key: 'upscale', label: '06 分镜超分', desc: '审核后增强至 2K' },
  { key: 'output', label: '07 素材输出', desc: '分镜与音频打包' },
  { key: 'publish', label: '08 发布素材', desc: '标题、简介、标签' },
];

export function videoDurationForAudio(audioDuration) {
  const seconds = Number(audioDuration);
  if (!Number.isFinite(seconds) || seconds <= 0) return 4;
  return Math.max(4, Math.min(15, Math.ceil(seconds + 0.25)));
}

export function storybookVoiceText(text, emotion = '') {
  let line = String(text || '').trim();
  if (!line || /^\[[a-z][a-z ]*\]/i.test(line)) return line;
  const cues = [
    [/[（(](?:叹气|轻叹|sighs?|sighing)[）)]/giu, '[sighing]'],
    [/[（(](?:轻笑|chuckles?|chuckling)[）)]/giu, '[chuckling]'],
    [/[（(](?:笑|大笑|laughs?|laughing)[）)]/giu, '[laughing]'],
    [/[（(](?:抽泣|哭泣|sobs?|sobbing|cries|crying)[）)]/giu, '[sobbing]'],
    [/[（(](?:喘气|气喘吁吁|pants?|panting)[）)]/giu, '[panting]'],
  ];
  for (const [pattern, tag] of cues) line = line.replace(pattern, ` ${tag} `);
  line = line.replace(/\s*(?:\.{3,}|…+)\s*/gu, ' [pause] ').replace(/\s+/gu, ' ').trim();
  const value = String(emotion || '').toLowerCase();
  const rules = [
    ['angry', ['生气', '愤怒', '恼火', 'angry']],
    ['sad', ['难过', '悲伤', '失落', '伤心', '沮丧', '失望', 'sad']],
    ['whispering', ['耳语', '低声', '小声', '悄悄', 'whisper']],
    ['excited', ['开心', '兴奋', '惊喜', '激动', '自豪', '欢快', 'excited']],
    ['soft', ['温柔', '亲切', '安慰', '治愈', '温暖', 'soft']],
    ['breathy', ['紧张', '疲惫', '虚弱', '气喘', 'breathy']],
    ['emphasis', ['强调', '坚定', '严肃', '郑重', 'emphasis']],
  ];
  const matched = rules.find(([, words]) => words.some((word) => value.includes(word)));
  return matched ? `[${matched[0]}] ${line}` : line;
}
