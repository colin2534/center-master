import assert from 'node:assert/strict';
import { currentShotAssetSource, stripStorybookAssetBlocks } from '../../resources/js/user/lib/storybook-asset-blocks.mjs';

const pollutedPrompt = `故事分镜
画面描述：小狐狸抬头看彩虹。

当前镜头角色资产:
Little Fox: 橙色小狐狸

当前镜头场景资产:
彩虹草地: 明亮草地
雨中草地: 阴雨草地

当前镜头道具资产:
彩虹: 天空中的彩虹
颜料: 后续使用

当前镜头服装资产:
固定服装: 黄色上衣

画面风格：儿童动画风格
本镜头台词：Little Fox saw a rainbow.`;

const cleaned = stripStorybookAssetBlocks(pollutedPrompt);
assert.equal(cleaned.includes('当前镜头角色资产'), false);
assert.equal(cleaned.includes('雨中草地'), false);
assert.equal(cleaned.includes('颜料'), false);
assert.equal(cleaned.includes('画面风格：儿童动画风格'), true);

const animationPrompt = `当前画面描述：小狐狸抬头看彩虹。
当前镜头场景资产:
彩虹草地: 明亮草地
雨中草地: 后续场景
当前情绪：惊喜
当前关联资产：小狐狸、彩虹草地`;
const cleanedAnimation = stripStorybookAssetBlocks(animationPrompt);
assert.equal(cleanedAnimation.includes('雨中草地'), false);
assert.equal(cleanedAnimation.includes('当前情绪：惊喜'), true);

const source = currentShotAssetSource({
  linkedAssets: '小狐狸、固定服装、彩虹、彩虹草地',
  english: 'Little Fox saw a rainbow.',
  scene: '明亮的彩虹草地。',
  prompt: pollutedPrompt,
  storyFact: '只看见彩虹。',
});
assert.equal(source.includes('雨中草地'), false);
assert.equal(source.includes('颜料'), false);
assert.equal(source.includes('彩虹草地'), true);

console.log('storybook asset block tests passed');
