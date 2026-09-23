export function newDirectorPlan() {
  return {
    version: 1, revision: 0, stage: 'script', projectName: '', script: '', style: '', ratio: '16:9', targetDuration: null,
    contentMode: 'english-storybook', dialogueMode: 'voiceover', promptTarget: 'h3',
    bibles: { characters: [], scenes: [], props: [] }, audioLedger: [], assets: [], shots: [],
    review: { reports: [], synthesis: '', verdict: 'pending', revision: 0 }, warnings: [], validation: {},
    confirmed: { script: false, bible: false, audio: false, shots: false, review: false, assets: false, prompts: false },
  };
}

export function invalidateDirectorPlan(plan, stage) {
  plan.confirmed ||= newDirectorPlan().confirmed;
  const order = ['script','bible','audio','shots','review','assets','prompts'];
  const start = order.indexOf(stage);
  if (start < 0) return plan;
  for (let i = start; i < order.length; i += 1) plan.confirmed[order[i]] = false;
  if (start <= order.indexOf('shots')) for (const shot of plan.shots || []) shot.prompt = '';
  if (start <= order.indexOf('review')) plan.review = { reports: [], synthesis: '', verdict: 'pending', revision: Number(plan.review?.revision || 0) };
  return plan;
}

export function validateDirectorPlan(plan, stage = 'ready') {
  if (!String(plan.script || '').trim()) throw new Error('请先填写故事脚本。');
  if (['bible','audio','shots','review','assets','prompts','ready'].includes(stage) && !plan.confirmed?.script) throw new Error('请先确认故事与脚本。');
  if (['audio','shots','review','assets','prompts','ready'].includes(stage) && !plan.confirmed?.bible) throw new Error('请先确认角色与场景规范。');
  if (['shots','review','assets','prompts','ready'].includes(stage) && !(plan.audioLedger || []).length && plan.dialogueMode !== 'silent') throw new Error('请先建立音频账本。');
  if (['assets','prompts','ready'].includes(stage) && !plan.confirmed?.review) throw new Error('请先完成分镜专业复核。');
  if (['prompts','ready'].includes(stage) && !(plan.assets || []).length) throw new Error('请先准备资产。');
  const assetIds = new Set((plan.assets || []).map(asset => asset.id));
  const audioIds = new Set((plan.audioLedger || []).map(line => line.id));
  for (const shot of plan.shots || []) {
    if (Number(shot.duration) <= 0 || Number(shot.duration) > 15) throw new Error(`${shot.id}时长必须在模型支持范围内。`);
    if ((shot.assetIds || []).some(id => !assetIds.has(id))) throw new Error(`${shot.id}引用了不存在的资产。`);
    if ((shot.audioIds || []).some(id => !audioIds.has(id))) throw new Error(`${shot.id}引用了不存在的音频。`);
    if (stage === 'ready' && !String(shot.prompt || '').trim()) throw new Error(`${shot.id}缺少最终提示词。`);
  }
  if (stage === 'ready' && (plan.assets || []).some(asset => !asset.url)) throw new Error('仍有资产没有确认图片。');
  return true;
}

export function materializeDirectorPlan(plan, origin = {x:0,y:0}, stamp = Date.now()) {
  validateDirectorPlan(plan, 'ready');
  const prefix = `director-${stamp}-`, nodes = [], edges = [];
  const assetNodeIds = new Map();
  plan.assets.forEach((asset, index) => {
    const id = `${prefix}asset-${asset.id}`; assetNodeIds.set(asset.id, id);
    nodes.push({id,type:'creative',position:{x:origin.x,y:origin.y+index*310},data:{kind:'image',title:asset.name,role:asset.kind,url:asset.url,text:asset.prompt||'',confirmed:true,directorAssetId:asset.id}});
  });
  const audioNodeIds = new Map();
  (plan.audioLedger || []).filter(line => line.url).forEach((line, index) => {
    const id = `${prefix}audio-${line.id}`; audioNodeIds.set(line.id,id);
    nodes.push({id,type:'creative',position:{x:origin.x+420,y:origin.y+index*260},data:{kind:'audio',title:`${line.speaker} · ${line.id}`,url:line.url,voiceId:line.voiceId||'',text:line.content,role:line.type}});
  });
  plan.shots.forEach((shot,index) => {
    const promptId=`${prefix}prompt-${shot.id}`, videoId=`${prefix}video-${shot.id}`;
    nodes.push({id:promptId,type:'creative',position:{x:origin.x+840,y:origin.y+index*390},data:{kind:'text',title:`${shot.id} 最终提示词`,text:shot.prompt,role:'视频提示词'}});
    nodes.push({id:videoId,type:'creative',position:{x:origin.x+1280,y:origin.y+index*390},data:{kind:'videoGen',title:`${shot.id} ${plan.promptTarget==='h3'?'H3':'Seedance'} ${shot.duration}秒`,text:'',model:plan.promptTarget==='h3'?'minimax-h3-comfy':'seedance2.0特惠版',duration:Number(shot.duration),ratio:plan.ratio||'16:9',resolution:'720p',megapixels:0.3,confirmed:true,directorShotId:shot.id}});
    edges.push({id:`${prefix}prompt-edge-${shot.id}`,source:promptId,target:videoId,sourceHandle:null,targetHandle:null});
    (shot.assetIds||[]).forEach((id,order)=>edges.push({id:`${prefix}asset-edge-${shot.id}-${order}`,source:assetNodeIds.get(id),target:videoId,sourceHandle:null,targetHandle:null}));
    (shot.audioIds||[]).filter(id=>audioNodeIds.has(id)).forEach((id,order)=>edges.push({id:`${prefix}audio-edge-${shot.id}-${order}`,source:audioNodeIds.get(id),target:videoId,sourceHandle:null,targetHandle:null}));
  });
  return {nodes,edges};
}
