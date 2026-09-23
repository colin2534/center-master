export async function generatePendingPrompts(d, request, save, progress = () => {}, force = false) {
  if (!readyForPrompts(d)) throw new Error('请先确认资产、旁白与时长');
  if (!await save()) throw new Error('草稿保存失败，已停止提交');
  for (const [i,s] of d.shots.entries()) {
    if (!force && s.h3_prompt?.trim()) continue;
    progress(`正在生成 ${s.id}（${i+1}/${d.shots.length}），成功后自动保存`);
    try {
      const {id,narration,duration,audio_ids,refs,start_state,action,end_state,split_reason}=s;
      const result=await request({script:d.script,style:d.style,assets:d.assets,audio_ledger:d.audio_ledger||[],confirmed:d.confirmed,stage:'prompts',shots:[{id,narration,duration,audio_ids,refs,start_state,action,end_state,split_reason}]});
      const shot=result.shots?.[0];
      if(result.shots?.length!==1 || shot.id!==id || !shot.timeline?.length) throw new Error('返回镜头与请求不一致');
      s.timeline=shot.timeline;
      s.h3_prompt=h3Prompt(d,s);
      if (!await save()) throw new Error('本镜结果尚未保存，请保存草稿或导出后再继续');
    } catch(e) { throw new Error(`${s.id} 已停止：${e.message}。已完成镜头不会重复生成。`); }
  }
  progress('全部镜头提示词已生成并保存');
}
export function invalidate(d, stage) {
  d.confirmed ||= {};
  if (stage === 'assets') { d.confirmed.assets = false; d.audio_ledger = []; }
  d.confirmed.shots = false;
  for (const s of d.shots || []) { s.h3_prompt = ''; s.timeline = []; }
}
export function readyForPrompts(d) {
  return !!(d.confirmed?.assets && d.confirmed?.shots && d.shots?.length && d.shots.every(s => Number(s.duration) >= 5 && Number(s.duration) <= 15 && s.refs?.length));
}
export function h3Prompt(d, s) {
  const assets = s.refs.map(id => d.assets.find(a => a.id === id));
  if (assets.some(a => !a)) throw new Error('引用资产不存在，请重新确认分镜');
  const isStage = a => a.kind !== 'character' && /(同一.{0,16}(场景|餐厅|房间)|变化后|变形后|阶段状态|仅.{0,24}(变化|变成))/u.test(`${a.name} ${a.visual || ''}`);
  const baseSceneIndex = assets.findIndex(a => a.kind === 'scene' && !isStage(a));
  const subjects = assets.map((a,i) => {
    if (a.kind === 'character') return `<Subject ${i+1}> 是<Picture ${i+1}>中的角色四视图，定义并锁定同一个${a.name}；四视图不代表多个角色，也不作为成片排版。`;
    if (isStage(a)) {
      const base = baseSceneIndex >= 0 ? `<Picture ${baseSceneIndex+1}>` : '本镜场景基准';
      return `<Subject ${i+1}> 是<Picture ${i+1}>中的同一场景阶段状态图，定义${a.name}；与${base}属于同一空间，仅作为对应变化完成后的目标状态，开场不生效。`;
    }
    if (a.kind === 'scene') return `<Subject ${i+1}> 是<Picture ${i+1}>中的场景基准图，定义并锁定${a.name}的同一空间与初始状态。`;
    return `<Subject ${i+1}> 是<Picture ${i+1}>中的独立道具参考图，定义${a.name}的外观参考。`;
  });
  const retention=assets.map((a,i)=>{
    if (a.kind === 'character') return `<Subject ${i+1}> (appears in [Shot 1]): fully_preserved - 角色身份完全保留，仅动作和表情按时间线变化。`;
    if (isStage(a)) return `<Subject ${i+1}> (appears in [Shot 1]): partially_preserved - 仅在对应变化完成后生效，其余场景保持基准状态。`;
    if (a.kind === 'scene') return `<Subject ${i+1}> (appears in [Shot 1]): partially_preserved - 空间身份与未变化部分保留，局部状态按时间线变化。`;
    return `<Subject ${i+1}> (appears in [Shot 1]): fully_preserved - 道具身份保留，位置和状态按时间线变化。`;
  }).join('\n');
  const hasStage = assets.some(isStage);
  const stageRule = hasStage ? '同一场景的多张图片是先后阶段状态，不是多个房间或新增物体；变化后阶段参考仅在对应动作完成后生效，开场不得提前出现终态。' : '';
  return `subject_definitions:\n${subjects.join('\n')}\n\nsummary:\n[reference generation] ${s.duration}秒，16:9旁白绘本动画。${s.action}。严格参照参考图片提供的同一角色、同一场景、道具外观与整体画风。\n\nretention_analysis:\n${retention}\n\ndetailed_description:\n${d.style}。以角色为主体，中景或中近景，保持角色比例、背景结构和光照稳定。${stageRule}\n[Shot 1] ${assets.map((a,i)=>`<Subject ${i+1}>对应${a.name}`).join('；')}。开始状态：${s.start_state}。开场只呈现此开始状态，不提前出现本镜动作结果。\n${(s.timeline||[]).map(t=>`${t.start}–${t.end}秒：${t.action}。运镜：${t.camera}。`).join('\n')}\n结束状态：${s.end_state}。结束位置与状态严格以此为准，不额外安排走位，不提前演下一镜。不生成文字、字幕、水印或额外角色。不做说话口型，嘴部仅在进食喝水时自然活动。\n\noverall_soundscape:\n轻微环境声和动作声，不生成人声、旁白、对白或哼唱，不引用音频。\n\nnon_diegetic_music:\nN/A`.replace(/。{2,}/g,'。');
}
export function agentGraph(d) {
  const nodes=[],edges=[];
  d.assets.forEach((a,i)=>{
    nodes.push({id:`asset-${a.id}`,type:'creative',position:{x:0,y:i*330},data:{kind:'image',title:a.name,role:a.kind,url:a.url||'',text:a.visual||'',confirmed:!!a.url}});
    nodes.push({id:`asset-prompt-${a.id}`,type:'creative',position:{x:400,y:i*330},data:{kind:'text',title:`${a.name} 生图提示词`,text:a.prompt}});
  });
  d.shots.forEach((s,i)=>{
    if(!s.h3_prompt) throw new Error('请先完成并确认全部H3提示词');
    const mapping=s.refs.map((id,j)=>`Picture ${j+1} = ${d.assets.find(a=>a.id===id)?.name || id}`).join('\n');
    nodes.push({id:`shot-${s.id}`,type:'creative',position:{x:850,y:i*330},data:{kind:'text',title:`${s.id} H3多参考 ${s.duration}秒`,text:`参考输入顺序（上传到H3时保持一致）\n${mapping}\n\n${s.h3_prompt}`,reference_ids:s.refs,duration:s.duration}});
    s.refs.forEach((id,j)=>edges.push({id:`ref-${s.id}-${j}`,source:`asset-${id}`,target:`shot-${s.id}`}));
  });
  return {nodes,edges,viewport:{x:30,y:30,zoom:0.6}};
}
