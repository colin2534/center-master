import test from 'node:test';
import assert from 'node:assert/strict';

import {
  defaultAnimatedStyleAnchor,
  defaultStorybookImageQuality,
  defaultStorybookImageModel,
  resolveStorybookImageQuality,
  resolveStorybookImageModel,
  resolveStorybookStyleAnchor,
} from '../../resources/js/user/lib/storybook-image-defaults.mjs';

test('uses the proven hand-painted watercolor storybook style as the animated default', () => {
  assert.match(defaultAnimatedStyleAnchor, /手绘纸感/);
  assert.match(defaultAnimatedStyleAnchor, /轻水彩质感/);
  assert.match(defaultAnimatedStyleAnchor, /45%-60%/);
  assert.match(defaultAnimatedStyleAnchor, /手绘绘本环境/);
  assert.match(defaultAnimatedStyleAnchor, /hand-painted paper texture/);
  assert.doesNotMatch(defaultAnimatedStyleAnchor, /儿童动画 IP/);
  assert.doesNotMatch(defaultAnimatedStyleAnchor, /小狐狸固定形象/);
});

test('keeps custom style anchors while migrating old system defaults', () => {
  assert.equal(resolveStorybookStyleAnchor('我的自定义角色与场景风格', false), '我的自定义角色与场景风格');
  assert.equal(resolveStorybookStyleAnchor('', false), defaultAnimatedStyleAnchor);
  assert.equal(
    resolveStorybookStyleAnchor(
      '16:9 横屏儿童英语绘本画面。角色主体偏大，轮廓线条清晰，表情明确，色彩明亮温暖，有手绘纸感和轻水彩质感，但不要泥版画质感。小狐狸固定形象：橙色毛发、白色脸颊和白尾尖、黄色上衣、蓝色背带裤、红白格围巾、棕色小鞋。画面干净、可爱、适合短视频竖屏中展示横屏画面。不要文字、不要水印、不要乱码。',
      false,
    ),
    defaultAnimatedStyleAnchor,
  );
});

test('migrates the former watercolor hierarchy template saved in local drafts', () => {
  const formerWatercolorTemplate = `16:9 横屏儿童绘本画面。角色主体偏大，轮廓线条清晰，表情明确，色彩明亮温暖，有水彩纸感但不要泥版画质感。
画面必须有明确的视觉主次：主角位于前景或中前景，占画面高度约45%-60%，轮廓使用干净、自然的深棕色或深灰色线条，五官大而有表现力，表情和动作清楚，边缘锐利但不生硬。主角的服装、毛发或肤色与背景形成明显的明度和色彩区分，第一眼就能看清主体。
背景是有故事感的绘本环境，保留前景、中景、远景层次，例如树木、草地、小路、天空、花朵等，但背景细节密度和对比度低于主角；远景更柔和，饱和度略低，避免与角色同色同明度而融合。使用自然光影和轻微的边缘光，让主角融入环境但始终成为画面焦点，不要把背景处理成大面积模糊或空白。
构图完整、舒展、富有儿童绘本的叙事感；画面干净，没有文字、字幕、logo、水印或乱码。关键词：children storybook illustration, clear character silhouette, expressive character, clean natural outline, layered painted background, visual hierarchy, subject separation, warm cinematic lighting, hand-painted watercolor texture.`;

  assert.equal(resolveStorybookStyleAnchor(formerWatercolorTemplate, false), defaultAnimatedStyleAnchor);
});

test('defaults animation storybook image generation to the queryable toapis route', () => {
  assert.equal(defaultStorybookImageModel, 'gpt-image-2');
  assert.equal(defaultStorybookImageQuality, 'medium');
  assert.equal(resolveStorybookImageModel(undefined), 'gpt-image-2');
  assert.equal(resolveStorybookImageModel('gpt-image-2-official'), 'gpt-image-2');
  assert.equal(resolveStorybookImageModel('gpt-image-1'), 'gpt-image-1');
  assert.equal(resolveStorybookImageQuality('auto', 'gpt-image-2'), 'medium');
  assert.equal(resolveStorybookImageQuality('high', 'gpt-image-2-official'), 'medium');
});
