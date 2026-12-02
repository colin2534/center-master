/** @type {Record<string, string>} */
export const nodeLabels = { directorConsole: '导演台', storyScript: '脚本分析', text: '文本 / 提示词', image: '参考图片', video: '视频素材', audio: '音频素材', imageGen: '首帧 / 图片生成', videoGen: '首帧转视频', upscaleGen: '本地视频超分' };

export function videoResolutionOptions(model) {
  if (model === 'seedance-2.5') return ['480p', '720p', '1080p'];
  if (model === 'seedance2.0特惠版') return ['720p'];
  if (['hailuo-h3-cankaosheng-fast', 'hailuo-h3-cankaosheng-night'].includes(model)) return ['768P', '1080P', '2K', '4K'];
  return [];
}

export function inputManifest(nodeId, nodes, edges) {
  return edges.filter(e => e.target === nodeId).map(e => nodes.find(n => n.id === e.source)).filter(Boolean);
}

export function generationInput(node, nodes, edges) {
  const inputs = inputManifest(node.id, nodes, edges);
  const pictures = inputs.filter(n => n.data.kind === 'image' && n.data.url);
  const audios = inputs.filter(n => n.data.kind === 'audio' && n.data.url);
  const prompt = [...inputs.filter(n => n.data.kind === 'text').map(n => n.data.text), node.data.text].filter(Boolean).join('\n\n').trim();
  if (prompt.length < 5) throw new Error('请填写至少5个字的提示词，或连接文本节点。');
  if (inputs.some(n => !['text', 'image', 'audio'].includes(n.data.kind))) throw new Error('当前生成只接收文本、图片和音频素材。');
  if (node.data.kind !== 'videoGen' && audios.length) throw new Error('音频素材只能连接视频生成节点。');
  if (node.data.kind === 'videoGen' && node.data.model === 'minimax-h3-comfy' && audios.length) throw new Error('本地 H3 暂不传入音频，请改用云端 Seedance。');
  if (pictures.length > 10) throw new Error('参考图片最多10张。');
  if (audios.length > 3) throw new Error('参考音频最多3段。');
  if (inputs.some(n => n.data.kind === 'image' && !n.data.url)) throw new Error('已连接的图片尚未上传。');
  if (inputs.some(n => n.data.kind === 'audio' && !n.data.url)) throw new Error('已连接的音频尚未上传或解析 Fish Audio 示例。');
  if (node.data.kind === 'videoGen' && ['minimax-h3-comfy', 'seedance-2.5', 'seedance2.0特惠版', 'hailuo-h3-cankaosheng-fast', 'hailuo-h3-cankaosheng-night'].includes(node.data.model)) {
    if(pictures.length<1 || pictures.length>9) throw new Error('H3 R2V请连接1至9张参考图片，连线顺序对应Picture编号。');
  } else if (node.data.kind === 'videoGen' && pictures.length !== 1) throw new Error('首帧转视频请连接且仅连接一张已确认首帧。角色和场景先连接到生图节点。');
  return {
    prompt,
    pictures: pictures.map(n => ({ id: n.id, title: n.data.title, role: n.data.role || '参考', url: n.data.url })),
    audios: audios.map(n => ({ id: n.id, title: n.data.title, role: n.data.role || '音色参考', url: n.data.url, voiceId: n.data.voiceId || '' })),
  };
}

export function upscaleInput(node, nodes, edges) {
  const inputs = inputManifest(node.id, nodes, edges);
  const videos = inputs.filter(n => n.data.kind === 'video' && n.data.url);
  if (videos.length === 0) throw new Error('请连接一个已完成的视频。');
  if (inputs.length !== 1 || videos.length !== 1) throw new Error('超分节点只能连接一个视频。');
  return { id: videos[0].id, title: videos[0].data.title, url: videos[0].data.url };
}

export function canConnect(connection, edges) {
  if (!connection.source || !connection.target || connection.source === connection.target) return false;
  if (edges.some(e => e.source === connection.source && e.target === connection.target)) return false;
  const pending = [connection.target], seen = new Set();
  while (pending.length) {
    const id = pending.pop();
    if (id === connection.source) return false;
    if (seen.has(id)) continue;
    seen.add(id);
    pending.push(...edges.filter(e => e.source === id).map(e => e.target));
  }
  return true;
}

export function serializeGraph(nodes, edges, viewport) {
  return JSON.parse(JSON.stringify({
    nodes: nodes.map(n => ({ id: n.id, type: 'creative', position: { x: n.position.x, y: n.position.y }, data: n.data })),
    edges: edges.map(e => ({ id: e.id, source: e.source, target: e.target, sourceHandle: e.sourceHandle, targetHandle: e.targetHandle })),
    viewport: { x: viewport.x, y: viewport.y, zoom: viewport.zoom },
  }));
}
