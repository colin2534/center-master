import test from 'node:test';
import assert from 'node:assert/strict';

import {
  animationModelCost,
  animationModelLabel,
  animationModelOptions,
  buildShotVideoModelConfig,
  defaultAnimationModel,
  isRefinementRecommended,
  recommendedAnimationModel,
} from '../../resources/js/user/lib/video-model-routing.mjs';

test('recommends refinement for opening, strong emotion, and performance shots', () => {
  assert.equal(isRefinementRecommended({ id: 1, emotion: '自然', animationBeats: '小狐狸眨眼。' }), true);
  assert.equal(isRefinementRecommended({ id: 3, emotion: '难过、失落', animationBeats: '小狐狸低头。' }), true);
  assert.equal(isRefinementRecommended({ id: 4, emotion: '自然', animationBeats: '小狐狸慢慢抬头，表情从好奇变开心。' }), true);
});

test('keeps H3 as the workbench default while retaining wan recommendations', () => {
  const shot = { id: 5, emotion: '自然', animationBeats: '树叶轻轻摆动，画面保持安静。' };

  assert.equal(isRefinementRecommended(shot), false);
  assert.equal(recommendedAnimationModel(shot), 'wan2.6-flash');
  assert.equal(defaultAnimationModel(), 'minimax-h3-comfy');
});

test('builds gemini omni flash config with six second duration', () => {
  const config = buildShotVideoModelConfig('gemini_omni_flash');

  assert.equal(config.model, 'gemini_omni_flash');
  assert.equal(config.duration, 6);
  assert.equal(config.config.provider, 'toapis');
  assert.equal(config.config.image_field, 'image_urls');
  assert.match(config.config.extra_payload_json, /watermark/);
});

test('honors the selectable four, five, and six second H3 durations', () => {
  for (const duration of [4, 5, 6]) {
    const config = buildShotVideoModelConfig('minimax-h3-comfy', { duration });
    assert.equal(config.duration, duration);
  }
});

test('honors requested resolution for both wan and gemini', () => {
  assert.equal(buildShotVideoModelConfig('wan2.6-flash', { resolution: '1080p' }).resolution, '1080p');
  assert.equal(buildShotVideoModelConfig('gemini_omni_flash', { resolution: '1080p' }).resolution, '1080p');
});

test('exposes human labels for model choices', () => {
  assert.deepEqual(animationModelOptions.map((item) => item.value), ['wan2.6-flash', 'gemini_omni_flash', 'minimax-h3-comfy']);
  assert.equal(animationModelLabel('gemini_omni_flash'), '精修 Gemini Omni Flash（6S）');
});

test('calculates animation model costs by model and resolution', () => {
  assert.equal(animationModelCost('wan2.6-flash', '720p'), 0.8);
  assert.equal(animationModelCost('wan2.6-flash', '1080p'), 1.4);
  assert.equal(animationModelCost('gemini_omni_flash', '720p'), 1);
  assert.equal(animationModelCost('gemini_omni_flash', '1080p'), 1.6);
});
