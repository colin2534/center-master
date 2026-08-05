const nextSection = '(?:画面风格：|本镜头台词：|生成要求：|当前剧情事实：|动作拆解|当前画面描述|当前情绪：|当前关联资产：|执行规则：)';

export function stripStorybookAssetBlocks(prompt) {
  return ['角色', '场景', '道具', '服装'].reduce((text, kind) => {
    const pattern = new RegExp(`\\n*(?:当前镜头)?${kind}资产:\\n[\\s\\S]*?(?=\\n\\n${nextSection}|$)`, 'g');
    return text.replace(pattern, '\n');
  }, String(prompt || ''))
    .replace(/\n{3,}/g, '\n\n')
    .trim();
}

export function currentShotAssetSource(shot) {
  return [
    shot?.linkedAssets,
    shot?.english,
    shot?.scene,
    shot?.storyFact,
  ].map((item) => String(item || '')).join('\n');
}
