export const WAN_FLASH_MODEL = 'wan2.6-flash';
export const GEMINI_OMNI_FLASH_MODEL = 'gemini_omni_flash';
export const H3_COMFY_MODEL = 'minimax-h3-comfy';

export const animationModelOptions = [
  { value: WAN_FLASH_MODEL, label: '普通 Wan 2.6 Flash（5S）' },
  { value: GEMINI_OMNI_FLASH_MODEL, label: '精修 Gemini Omni Flash（6S）' },
  { value: H3_COMFY_MODEL, label: 'MiniMax H3（5S）' },
];

const strongEmotionTerms = [
  '难过', '失落', '害怕', '紧张', '着急', '开心', '惊喜', '委屈', '哭', '笑', '温柔', '感动',
  'sad', 'worried', 'afraid', 'nervous', 'happy', 'surprised', 'smile', 'cry',
];

const performanceTerms = [
  '看眼', '抬头', '低头', '转头', '点头', '摇头', '微笑', '表情', '眼神', '耳朵', '尾巴', '呼吸',
  'blink', 'look up', 'look down', 'turn', 'nod', 'smile', 'expression', 'eyes', 'ear', 'tail',
];

function includesAny(text, terms) {
  const normalized = String(text || '').toLowerCase();
  return terms.some((term) => normalized.includes(String(term).toLowerCase()));
}

export function isRefinementRecommended(shot = {}) {
  const id = Number(shot.id || 0);
  if (id === 1) return true;

  const emotion = String(shot.emotion || '');
  const beats = String(shot.animationBeats || shot.animation_beats || shot.animationPrompt || '');
  const fact = String(shot.storyFact || shot.story_fact || '');
  const text = `${emotion}\n${beats}\n${fact}`;

  return includesAny(text, strongEmotionTerms) || includesAny(text, performanceTerms);
}

export function recommendedAnimationModel(shot = {}) {
  return isRefinementRecommended(shot) ? GEMINI_OMNI_FLASH_MODEL : WAN_FLASH_MODEL;
}

export function defaultAnimationModel() {
  return H3_COMFY_MODEL;
}

export function normalizeAnimationModel(value) {
  const model = String(value || '').trim();
  return animationModelOptions.some((item) => item.value === model) ? model : H3_COMFY_MODEL;
}

export function animationModelLabel(value) {
  const model = normalizeAnimationModel(value);
  return animationModelOptions.find((item) => item.value === model)?.label || animationModelOptions[0].label;
}

export function animationModelCost(value, resolution = '720p') {
  const model = normalizeAnimationModel(value);
  const is1080p = String(resolution || '').toLowerCase() === '1080p';

  if (model === H3_COMFY_MODEL) {
    return is1080p ? 0.8 : 0.5;
  }

  if (model === GEMINI_OMNI_FLASH_MODEL) {
    return is1080p ? 1.6 : 1.0;
  }

  return is1080p ? 1.4 : 0.8;
}

export function buildShotVideoModelConfig(value, options = {}) {
  const model = normalizeAnimationModel(value);
  const isGemini = model === GEMINI_OMNI_FLASH_MODEL;
  const isH3 = model === H3_COMFY_MODEL;
  const requestedResolution = String(options.resolution || '720p').trim() || '720p';
  const requestedDuration = Number(options.duration || 0);
  const defaultDuration = isH3 ? 5 : isGemini ? 6 : 5;

  return {
    model,
    duration: requestedDuration >= 2 && requestedDuration <= 15 ? Math.round(requestedDuration) : defaultDuration,
    resolution: requestedResolution,
    config: isH3 ? {
      name: 'MiniMax H3 ComfyUI',
      provider: 'h3_comfy',
      base_url: '',
      api_key: '',
      auth_type: 'none',
      api_key_header: 'Authorization',
      model,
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
    } : {
      name: isGemini ? 'Gemini Omni Flash' : 'ToAPIs Wan 2.6 Flash',
      provider: 'toapis',
      base_url: '',
      api_key: '',
      auth_type: 'bearer',
      api_key_header: 'Authorization',
      model,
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
    },
  };
}
