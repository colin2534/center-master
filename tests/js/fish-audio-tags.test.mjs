import assert from 'node:assert/strict';
import test from 'node:test';

import {
  applyAutomaticChineseTags,
  compileFishAudioTags,
  insertTagAtSelection,
} from '../../resources/js/user/lib/fish-audio-tags.mjs';

test('inserts a Chinese display tag at the current selection', () => {
  assert.deepEqual(insertTagAtSelection('亲爱的起床啦', '[轻柔]', 3, 3), {
    text: '亲爱的 [轻柔] 起床啦',
    selectionStart: 9,
    selectionEnd: 9,
  });
});

test('converts Chinese display tags to Fish Audio protocol tags', () => {
  assert.equal(
    compileFishAudioTags('[轻柔] 亲爱的 [短停顿] 起床 [强调] 啦'),
    '[soft] 亲爱的 [short pause] 起床 [emphasis] 啦',
  );
});

test('keeps official English Fish Audio tags compatible', () => {
  const source = '[soft] sweetie [short pause] wake [emphasis] up';
  assert.equal(compileFishAudioTags(source), source);
});

test('automatic tagging only converts explicit performance cues and pauses', () => {
  assert.equal(
    applyAutomaticChineseTags('（轻声）亲爱的……起床啦！（叹气）'),
    '[轻柔] 亲爱的 [长停顿] 起床啦！ [叹气]',
  );
});

test('automatic tagging never rewrites ordinary dialogue', () => {
  const source = '今天我们一起去森林里看看吧。';
  assert.equal(applyAutomaticChineseTags(source), source);
});

test('automatic tagging adds a restrained emotion without changing dialogue', () => {
  assert.equal(
    applyAutomaticChineseTags('Sweetie, wake up.'),
    '[轻柔] Sweetie, wake up.',
  );
  assert.equal(
    applyAutomaticChineseTags('太好了，我们成功了！'),
    '[兴奋] 太好了，我们成功了！',
  );
});
