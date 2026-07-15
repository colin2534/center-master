import test from 'node:test';
import assert from 'node:assert/strict';

import {
  classifyAnimationRisk,
  createSafeAnimationPlan,
} from '../../resources/js/user/lib/animation-risk.mjs';

test('marks vehicle entry and exit as high-risk state changes', () => {
  const result = classifyAnimationRisk({
    storyFact: '小狐狸收好文具，远处校车驶出画面。',
    animationBeats: '校车逐渐驶远并离开。',
    scene: '校车站和远处道路。',
  });

  assert.equal(result.level, 'high');
});

test('keeps simple character performance as low risk', () => {
  const result = classifyAnimationRisk({
    storyFact: '小狐狸听见朋友的话，心里轻松了一些。',
    animationBeats: '小狐狸眨眼，轻轻点头，露出微笑。',
    scene: '小狐狸站在森林小路上。',
  });

  assert.equal(result.level, 'low');
});

test('downgrades a high-risk shot to visible character performance only', () => {
  const plan = createSafeAnimationPlan({
    emotion: '着急转为失落',
    visibleSubject: '小狐狸',
  });

  assert.match(plan, /只让小狐狸表演/);
  assert.match(plan, /背景和车辆保持首帧状态/);
  assert.doesNotMatch(plan, /驶出|折返|第二辆|重新出现/);
});
