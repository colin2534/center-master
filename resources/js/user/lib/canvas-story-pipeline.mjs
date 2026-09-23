export function newStoryPlan() {
  return {
    script: '', style: '', stage: 'shots', promptTarget: 'seedance', assetCandidates: [], assets: [], shots: [],
    confirmed: { shots: false, assets: false, prompts: false },
  };
}

export function invalidateStoryPlan(plan, stage) {
  plan.confirmed ||= { shots: false, assets: false, prompts: false };
  if (stage === 'script' || stage === 'shots') {
    plan.confirmed.shots = false;
    plan.confirmed.assets = false;
    plan.assetCandidates = [];
  }
  if (stage === 'script' || stage === 'shots' || stage === 'assets') {
    plan.confirmed.prompts = false;
    for (const shot of plan.shots || []) shot.prompt = '';
  }
}

export function validateStoryStage(plan, nextStage) {
  if (!String(plan.script || '').trim()) throw new Error('请先填写完整故事脚本。');
  if (nextStage === 'assets' || nextStage === 'prompts' || nextStage === 'ready') {
    if (!(plan.shots || []).length) throw new Error('请先生成并确认镜头。');
    for (const shot of plan.shots) {
      const duration = Number(shot.duration);
      if (duration < 4 || duration > 15) throw new Error('每个镜头必须为4至15秒。');
      if (!String(shot.description || '').trim()) throw new Error(`${shot.id || '镜头'}缺少画面描述。`);
      for (const line of shot.speechLines || []) {
        if (!['voiceover', 'dialogue'].includes(line.type) || !String(line.speaker || '').trim() || !String(line.content || '').trim()) {
          throw new Error(`${shot.id || '镜头'}存在未填写完整的旁白或对白。`);
        }
      }
    }
  }
  if (nextStage === 'prompts' || nextStage === 'ready') {
    if (!(plan.assets || []).length) throw new Error('请先准备镜头资产。');
    const ids = new Set(plan.assets.map(asset => asset.id));
    for (const shot of plan.shots) {
      if (!(shot.assetIds || []).length || shot.assetIds.some(id => !ids.has(id))) throw new Error(`${shot.id}引用了不存在的资产。`);
      if (shot.assetIds.length > 9) throw new Error(`${shot.id}最多引用9张图片。`);
    }
  }
  if (nextStage === 'ready') {
    if (plan.assets.some(asset => !asset.url)) throw new Error('仍有必需资产没有图片。');
    if (plan.shots.some(shot => !shot.confirmed || !String(shot.prompt || '').trim())) throw new Error('仍有镜头提示词未确认。');
  }
  return true;
}

export function materializeStoryPlan(plan, origin = { x: 0, y: 0 }) {
  validateStoryStage(plan, 'ready');
  const prefix = `story-${Date.now()}-`;
  const nodes = [], edges = [];
  const promptTarget = plan.promptTarget === 'h3' ? 'h3' : 'seedance';
  plan.assets.forEach((asset, index) => nodes.push({
    id: `${prefix}asset-${asset.id}`, type: 'creative',
    position: { x: origin.x, y: origin.y + index * 310 },
    data: { kind: 'image', title: asset.name, role: asset.role || asset.kind, url: asset.url, text: asset.description || '', confirmed: true },
  }));
  plan.shots.forEach((shot, index) => {
    const id = `${prefix}shot-${shot.id}`;
    nodes.push({
      id, type: 'creative', position: { x: origin.x + 520, y: origin.y + index * 370 },
      data: {
        kind: 'videoGen', title: `${shot.id} ${promptTarget === 'h3' ? 'H3' : 'Seedance'} ${shot.duration}秒`, text: shot.prompt,
        model: promptTarget === 'h3' ? 'minimax-h3-comfy' : 'seedance2.0特惠版',
        duration: Number(shot.duration), ratio: shot.ratio || '16:9',
        resolution: '720p', megapixels: 0.3, confirmed: true, storyShotId: shot.id,
      },
    });
    shot.assetIds.forEach((assetId, order) => edges.push({
      id: `${prefix}ref-${shot.id}-${order}`, source: `${prefix}asset-${assetId}`, target: id,
      sourceHandle: null, targetHandle: null,
    }));
  });
  return { nodes, edges };
}
