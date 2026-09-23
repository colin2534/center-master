import test from 'node:test';
import assert from 'node:assert/strict';
import { resolveShotReferences } from '../../resources/js/user/lib/storybook-shot-references.mjs';

const scene = { name: '餐厅', kind: '场景', url: 'scene.png', approved: true };
const props = ['餐桌', '餐盘', '西兰花', '胡萝卜片'].map((name) => ({ name, kind: '道具' }));

test('scene supplies embedded props without duplicate or empty image inputs', () => {
  const result = resolveShotReferences([scene, ...props]);
  assert.deepEqual(result.references, [scene]);
  assert.deepEqual(result.describedAssets, props);
});

test('missing or unconfirmed images stay as descriptions without blocking', () => {
  assert.deepEqual(resolveShotReferences(props).references, []);
  assert.equal(resolveShotReferences([{ ...scene, approved: false }, ...props]).describedAssets.length, 5);
});

test('unconfirmed image is omitted and confirmed standalone prop is included', () => {
  const prop = { ...props[0], url: 'table.png', approved: false };
  const result = resolveShotReferences([scene, prop]);
  assert.deepEqual(result.references, [scene]);
  assert.deepEqual(result.describedAssets, [prop]);
  assert.equal(resolveShotReferences([scene, { ...prop, approved: true }]).references.length, 2);
});

test('unpictured characters can use descriptions as well', () => {
  const character = { name: '孩子', kind: '角色' };
  assert.deepEqual(resolveShotReferences([scene, character, ...props]).describedAssets, [character, ...props]);
});
