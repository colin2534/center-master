const highRiskStateChanges = [
  '驶出', '驶入', '驶离', '离开画面', '进入画面', '折返', '返回', '再次到站', '再次出现',
  '消失', '突然出现', '掉落', '落下', '放进', '取出', '递给', '交给', '接住', '穿过',
  '上车', '下车', '追赶', '变成', '切换场景', '从画面外',
  'exit the frame', 'enter the frame', 'drive away', 'drive into', 'return', 'reappear',
  'disappear', 'drop', 'fall', 'put into', 'take out', 'hand over', 'get on', 'get off',
];

const vehicleTerms = ['校车', '汽车', '车辆', '巴士', '公交车', '卡车', '火车', 'bus', 'car', 'truck', 'train'];
const vehicleMotionTerms = ['驶远', '开走', '驶向', '驶过', '移动', '远去', 'drive', 'move', 'leave', 'depart'];
const mediumRiskActions = [
  '捡起', '拿起', '站起', '坐下', '转身', '跑', '走', '挥手', '张嘴', '低头', '抬头',
  'pick up', 'stand up', 'sit down', 'turn around', 'run', 'walk', 'wave', 'open mouth',
];

function includesAny(text, terms) {
  const normalized = String(text || '').toLowerCase();
  return terms.some((term) => normalized.includes(term.toLowerCase()));
}

export function classifyAnimationRisk({ storyFact = '', animationBeats = '', scene = '' } = {}) {
  const actionText = `${storyFact}\n${animationBeats}`;
  const fullText = `${actionText}\n${scene}`;
  const hasStateChange = includesAny(actionText, highRiskStateChanges);
  const hasMovingVehicle = includesAny(fullText, vehicleTerms) && includesAny(actionText, vehicleMotionTerms);

  if (hasStateChange || hasMovingVehicle) {
    return {
      level: 'high',
      reason: hasMovingVehicle ? '车辆进出或远近状态变化' : '对象出现、消失、转移或遮挡状态变化',
    };
  }

  if (includesAny(actionText, mediumRiskActions)) {
    return { level: 'medium', reason: '单一角色动作或小幅位移' };
  }

  return { level: 'low', reason: '表情、姿态或轻微动作' };
}

export function createSafeAnimationPlan({ emotion = '自然', visibleSubject = '角色' } = {}) {
  return [
    `高风险剧情由已确认首帧和旁白表达，本镜只让${visibleSubject || '角色'}表演。`,
    `0-1.5秒：${visibleSubject || '角色'}保持首帧姿态，做轻微呼吸和一次自然眨眼。`,
    `1.5-3秒：${visibleSubject || '角色'}小幅调整眼神或头部角度，情绪逐渐转为${emotion || '自然'}。`,
    `3-5秒：${visibleSubject || '角色'}用耳朵、肩膀或表情自然收住动作，并保持到结尾。`,
    '背景和车辆保持首帧状态，画面中的对象数量、位置关系和遮挡关系保持稳定。',
  ].join('\n');
}
