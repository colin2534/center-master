import assert from 'node:assert/strict';
import fs from 'node:fs';
import test from 'node:test';

const source = fs.readFileSync(
  new URL('../../resources/js/user/views/tools/ShortDramaVideo.vue', import.meta.url),
  'utf8',
);

test('lead video planning uses the server AI result instead of fixed local assets', () => {
  assert.match(source, /axios\.post\('\/user\/video-workbench\/plan'/);
  assert.match(source, /characters\.value = mapAssets\(data\.assets\?\.characters/);
  assert.doesNotMatch(source, /name: '妈妈'/);
  assert.doesNotMatch(source, /function extractCandidates/);
});

test('lead video uses a production SOP instead of infrastructure menus', () => {
  for (const number of ['01', '02', '03', '04', '05', '06', '07']) {
    assert.match(source, new RegExp(`number: '${number}'`));
  }
  for (const label of ['脚本拆解', '角色场景资产', '镜头导演表', '配音音效', '画面参考', 'H3 成片生成', '组装输出']) {
    assert.match(source, new RegExp(label));
  }
  assert.match(source, /v-for="item in stageItems"/);
  assert.match(source, /isLeadVideo\.value \?/);
  const leadStages = source.match(/const stageItems[\s\S]*?isLeadVideo\.value\s*\?\s*\[([\s\S]*?)\]\s*:\s*\[/)?.[1] || '';
  assert.doesNotMatch(leadStages, /任务中心/);
  assert.doesNotMatch(leadStages, /模型与提示词/);
  assert.doesNotMatch(leadStages, /口型同步/);
});

test('opening the page does not automatically submit an AI planning request', () => {
  const loadDraft = source.slice(source.indexOf('function loadDraft()'), source.indexOf('watch('));
  assert.doesNotMatch(loadDraft, /runBreakdown\(\)/);
});

test('lead video exposes only official domestic models for script breakdown', () => {
  const textOptions = source.match(/const textModelOptions = \[([\s\S]*?)\] as const;/)?.[1] || '';
  assert.match(textOptions, /deepseek-chat/);
  assert.match(textOptions, /deepseek-reasoner/);
  assert.match(textOptions, /MiniMax-M2\.7/);
  assert.doesNotMatch(textOptions, /云雾/);
  assert.doesNotMatch(textOptions, /gpt-5\.5/);
  assert.doesNotMatch(textOptions, /gemini-2\.5-pro/);
  assert.match(source, /当前拆解大模型/);
  assert.match(source, /可切换 DeepSeek Reasoner 或 MiniMax/);
});

test('dialogue shots feed audio into H3 all-reference generation', () => {
  for (const field of ['shotType', 'speaker', 'emotion', 'cameraMovement', 'transitionDesign', 'voiceId', 'voiceText', 'voiceUrl', 'lipSyncRequired', 'lipSyncVideoUrl']) {
    assert.match(source, new RegExp(field));
  }
  assert.match(source, /const roleVoiceMap/);
  assert.match(source, /const dialogueShots = computed/);
  assert.match(source, /item\.shotType === 'dialogue'/);
  assert.match(source, /function setRoleVoice/);
  assert.match(source, /voiceIdForDialogueLine\(line,\s*shot\)/);
  assert.match(source, /h3_mode:\s*modelRoute\.model === H3_COMFY_MODEL \? 'reference'/);
  assert.match(source, /reference_audios:\s*audioReferenceForShot\(shot\)/);
  assert.match(source, /audio:\s*audioReferenceForShot\(shot\)\.length > 0/);
  assert.match(source, /type DialogueLine/);
  assert.match(source, /dialogueLinesForShot/);
  assert.match(source, /generateDialogueLineVoice/);
  assert.match(source, /function splitInlineSpeakerDialogue/);
  assert.match(source, /resolveDialogueSpeaker\(match\[1\]/);
  assert.match(source, /最多支持 3 段音频/);
  assert.match(source, /\.slice\(0,\s*3\)/);
  assert.match(source, /\/user\/voice-clone\/tts/);
  assert.match(source, /H3 全能参考/);
  assert.match(source, /`<Picture \$\{imageIndex \+ 1\}>`/);
  assert.match(source, /所有 <Picture>、<Video>、<Audio> 都是本镜头实际上传给模型的参考素材/);
  assert.match(source, /<Audio 1>/);
  assert.match(source, /<Audio 2>/);
  assert.match(source, /按角色统一选择音色/);
  assert.match(source, /原始台词/);
  assert.match(source, /情绪标签台词/);
  assert.match(source, /function taggedVoiceTextFromDialogue/);
  assert.match(source, /function inferredChineseVoiceTag/);
  assert.match(source, /shot\.emotion/);
  assert.match(source, /function initializeTaggedVoiceTexts/);
  assert.match(source, /applyAutomaticChineseTags/);
  assert.match(source, /compileFishAudioTags\(line\.voiceText\.trim\(\)\)/);
  assert.match(source, /这里只处理对白配音/);
  assert.match(source, /必须先在第 04 步生成或上传带情绪标签的配音/);
  assert.match(source, /对白镜头请先在 04 生成或上传情绪配音/);
  assert.doesNotMatch(source, /对白镜头请先确认本镜头配音/);
  assert.doesNotMatch(source, /声音设计 \/ 音效备注/);
  assert.doesNotMatch(source, /情绪标签 \/ 语气备注/);
  assert.doesNotMatch(source, /情绪化台词/);
  assert.doesNotMatch(source, /可写中文标签如/);
  assert.doesNotMatch(source, /补齐空白标签台词/);
  assert.doesNotMatch(source, /重新生成全部标签台词/);
  assert.doesNotMatch(source, /对白镜头最终组装会优先采用外部精修成片/);
  assert.doesNotMatch(source, /有外部精修版时优先采用/);
});

test('lead video can generate from asset references without a dedicated first frame', () => {
  assert.match(source, /function firstFrameImageForShot/);
  assert.match(source, /function mediaUrl/);
  assert.match(source, /window\.location\.origin/);
  assert.match(source, /window\.location\.hostname/);
  assert.match(source, /parsed\.port = '8000'/);
  assert.match(source, /function normalizeUrlListInput/);
  assert.match(source, /function characterIdentityUrl/);
  assert.match(source, /function uploadCharacterIdentityImage/);
  assert.match(source, /\/user\/attachment\/upload/);
  assert.match(source, /上传本地图片/);
  assert.match(source, /identitySheetUploading/);
  assert.match(source, /asset\.identitySheetUrl \|\| asset\.imageUrl/);
  assert.match(source, /videoReferenceImagesForShot\(shot\)\[0\]/);
  assert.doesNotMatch(source, /普通镜头走资产直出/);
  assert.match(source, /请先在 02 确认角色四视图/);
});

test('lead video shows current shot H3 task status inside step 06', () => {
  assert.match(source, /const selectedShotVideoTasks = computed/);
  assert.match(source, /本镜头生成任务/);
  assert.match(source, /任务号：/);
  assert.match(source, /阶段：/);
  assert.match(source, /refreshVideoTask\(task,\s*selectedShot\)/);
});

test('lead video storyboard exposes director fields for each shot', () => {
  for (const field of ['shotFunction', 'storyTurn', 'shotSize', 'cameraAngle', 'performanceAction', 'soundDesign', 'generationRisk']) {
    assert.match(source, new RegExp(field));
  }
  for (const label of ['镜头功能', '剧情转折', '景别', '机位', '表演动作', '声音设计', '生成风险']) {
    assert.match(source, new RegExp(label));
  }
});
