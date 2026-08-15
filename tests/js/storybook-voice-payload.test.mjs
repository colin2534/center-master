import assert from 'node:assert/strict';
import fs from 'node:fs';
import test from 'node:test';

const source = fs.readFileSync(
  new URL('../../resources/js/user/views/tools/AnimatedStorybookVideo.vue', import.meta.url),
  'utf8',
);

test('storybook output payload keeps the approved shot emotion for TTS', () => {
  const payloadBuilder = source.match(/function animatedOutputPayload\(\)[\s\S]*?async function packageAssets/)?.[0] || '';

  assert.match(payloadBuilder, /emotion:\s*shot\.emotion/);
});

