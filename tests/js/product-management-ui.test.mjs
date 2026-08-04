import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const source = readFileSync(
  new URL('../../resources/js/user/views/assets/ProductManagement.vue', import.meta.url),
  'utf8',
);

test('product editor follows the shared responsive dialog treatment', () => {
  assert.match(source, /role="dialog"/);
  assert.match(source, /aria-modal="true"/);
  assert.match(source, /items-end justify-center[^\"]*sm:items-center/);
  assert.match(source, /rounded-t-lg[^\"]*sm:rounded-lg/);
  assert.match(source, /sticky bottom-0/);
});

test('product editor groups fields and displays errors inside the dialog', () => {
  assert.match(source, /基础信息/);
  assert.match(source, /转化信息/);
  assert.match(source, /formError/);
  assert.match(source, /商品名称不能为空/);
});
