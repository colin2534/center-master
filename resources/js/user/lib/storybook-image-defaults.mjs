const legacyAnimatedStyleAnchor =
  '16:9 横屏儿童英语绘本画面。角色主体偏大，轮廓线条清晰，表情明确，色彩明亮温暖，有手绘纸感和轻水彩质感，但不要泥版画质感。小狐狸固定形象：橙色毛发、白色脸颊和白尾尖、黄色上衣、蓝色背带裤、红白格围巾、棕色小鞋。画面干净、可爱、适合短视频竖屏中展示横屏画面。不要文字、不要水印、不要乱码。';

const previousClearStyleAnchor =
  '高清横屏 16:9 儿童英语绘本动画风格。主体角色必须清晰突出，使用干净明确的深棕色或深灰色轮廓线，边缘清楚，五官大而可爱，表情明确，角色站在前景。背景保持温馨森林绘本感，但降低细节密度，背景略柔和、低对比，不抢主体。角色颜色鲜明，背景比角色更暗、更柔和，避免角色和背景同色系融合。小狐狸固定形象：橙色毛发、白色脸颊和白尾尖、黄色上衣、蓝色背带裤、红白格围巾、棕色小鞋。角色占画面高度 45%-60%，主体完整，不被字幕遮挡。整体明亮、童真、治愈，但主体必须第一眼被看到。关键词：children storybook animation, clear character silhouette, clean outline, cute expressive eyes, soft painted background, subject separation, gentle cinematic lighting。禁止文字、水印、乱码。';

const previousAnimationIpStyleAnchor =
  '16:9 横屏高清儿童动画 IP 风格，适合短视频观看。角色必须是第一视觉焦点，位于前景或中前景，占画面高度约 50%-65%；轮廓简洁、圆润、清楚，头身比例可爱，不能与背景粘连。五官大而有表现力，大眼睛具有清楚的眼白、瞳孔和高光，嘴型、情绪和视线方向一眼可读；姿态具有明确的动作意图，即使是静帧也有马上要动起来的生命感。材质服从角色资产：动物毛发、羽毛、皮肤、服装布料或光滑卡通表面均可，不强制毛绒；质感细腻统一，但不要廉价塑料感、过度写实或杂乱纹理。采用精致的儿童动画电影级 2.5D 或 3D 卡通渲染，光线明亮温暖，使用自然投影、轻微边缘光和明确的明暗色彩分离突出主体。背景采用简化绘本场景，只保留当前剧情必要的场景、道具和空间关系，仍有前中后景层次，但细节密度、饱和度和对比度明显低于角色；不要大面积虚化、空白背景，也不要让角色孤立漂浮。构图干净，主体清晰抓眼，具有稳定、易识别的儿童动画 IP 感。禁止主体过小、表情平淡、五官模糊、背景过满、角色与背景同色同明度、文字、字幕、logo、水印或乱码。关键词：high-quality children animation IP, clear character silhouette, big expressive eyes, readable emotion, polished cartoon rendering, simplified storybook background, strong subject separation, warm cinematic lighting, playful pose。';

export const defaultAnimatedStyleAnchor = `16:9 横屏儿童绘本画面。角色主体偏大，轮廓线条清晰，表情明确，色彩明亮温暖，保留自然的手绘纸感和轻水彩质感，但不要泥版画质感，也不要塑料感 3D 渲染。
画面必须有明确的视觉主次：主角位于前景或中前景，占画面高度约 45%-60%，轮廓使用干净、自然的深棕色或深灰色手绘线条，五官大而有表现力，表情、视线和动作清楚，边缘清晰但不生硬。角色的服装、毛发或肤色与背景形成明显的明度和色彩区分，第一眼就能看清主体。
背景是有故事感的手绘绘本环境，保留前景、中景、远景层次，例如树木、草地、小路、天空、花朵等，但背景细节密度和对比度低于主角；远景更柔和，饱和度略低，避免与角色同色同明度而融合。使用温暖自然光影和轻微边缘光，让角色融入环境但始终成为画面焦点，不要把背景处理成大面积模糊或空白。
构图完整、舒展，富有儿童绘本的叙事感与温暖治愈感；画面干净，没有文字、字幕、logo、水印或乱码。关键词：children storybook illustration, expressive character, clean natural hand-drawn outline, layered painted background, visual hierarchy, subject separation, warm natural lighting, hand-painted paper texture, light watercolor texture。`;

export const defaultStaticPortraitStyleAnchor =
  '9:16 竖版儿童英语绘本插画风格，适合抖音与小红书。主体角色占画面高度 55%-70%，轮廓清晰、五官可爱、表情明确，保持手绘纸感和温暖轻水彩质感。背景要有真实的故事氛围和前中后景层次，但降低细节密度与对比度，不抢主体；角色与背景要有清楚的明暗和色彩分离。画面留出上方或下方干净区域给后期字幕使用。不要文字、字幕、logo、水印或乱码。';

export const defaultStorybookImageModel = 'gpt-image-2';
export const defaultStorybookImageQuality = 'medium';

function isFormerWatercolorHierarchyTemplate(styleAnchor) {
  return styleAnchor.startsWith('16:9 横屏儿童绘本画面。角色主体偏大')
    && styleAnchor.includes('有水彩纸感但不要泥版画质感')
    && styleAnchor.includes('children storybook illustration')
    && styleAnchor.includes('hand-painted watercolor texture');
}

export function resolveStorybookStyleAnchor(savedStyleAnchor, staticMode = false) {
  const saved = String(savedStyleAnchor || '').trim();
  if (
    saved === ''
    || saved === legacyAnimatedStyleAnchor
    || saved === previousClearStyleAnchor
    || saved === previousAnimationIpStyleAnchor
    || isFormerWatercolorHierarchyTemplate(saved)
  ) {
    return staticMode ? defaultStaticPortraitStyleAnchor : defaultAnimatedStyleAnchor;
  }

  return saved;
}

export function resolveStorybookImageModel(savedModel) {
  const model = String(savedModel || '').trim();
  if (model === '' || model === 'gpt-image-2' || model === 'gpt-image-2-official') {
    return defaultStorybookImageModel;
  }

  return model;
}

export function resolveStorybookImageQuality(savedQuality, savedModel) {
  const model = String(savedModel || '').trim();
  if (model === '' || model === 'gpt-image-2' || model === 'gpt-image-2-official') {
    return defaultStorybookImageQuality;
  }

  return String(savedQuality || '').trim() || defaultStorybookImageQuality;
}
