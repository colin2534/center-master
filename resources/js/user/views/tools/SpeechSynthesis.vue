<script setup lang="ts">
import axios from 'axios';
import {
  Check,
  ChevronDown,
  Copy,
  Download,
  PlayCircle,
  RefreshCw,
  Search,
  Sparkles,
  Tags,
  X,
} from 'lucide-vue-next';
import { computed, nextTick, onMounted, ref } from 'vue';
import {
  applyAutomaticChineseTags,
  compileFishAudioTags,
  FISH_AUDIO_TAG_GROUPS,
  insertTagAtSelection,
} from '../../lib/fish-audio-tags.mjs';

type Voice = { id: string; title: string; description?: string };
type GalleryVoice = { id: number; name: string; voice_id: string; favorite: boolean; category: string };
type TagGroup = { id: string; label: string; tags: [string, string][] };

const mine = ref<Voice[]>([]);
const favorites = ref<GalleryVoice[]>([]);
const selected = ref('');
const pasted = ref('');
const text = ref('');
const speed = ref(1);
const format = ref('mp3');
const generating = ref(false);
const autoTagging = ref(false);
const url = ref('');
const error = ref('');
const notice = ref('');
const tagPanelOpen = ref(false);
const tagSearch = ref('');
const textarea = ref<HTMLTextAreaElement | null>(null);

const activeVoice = computed(() => pasted.value.trim() || selected.value);
const canGenerate = computed(() => Boolean(activeVoice.value && text.value.trim()) && !generating.value);
const selectedVoiceName = computed(() => {
  if (pasted.value.trim()) return '粘贴的音色 ID';
  const ownVoice = mine.value.find((voice) => voice.id === selected.value);
  if (ownVoice) return ownVoice.title;
  return favorites.value.find((voice) => voice.voice_id === selected.value)?.name || '尚未选择音色';
});
const filteredGroups = computed<TagGroup[]>(() => {
  const keyword = tagSearch.value.trim().toLowerCase();
  if (!keyword) return FISH_AUDIO_TAG_GROUPS as TagGroup[];
  return (FISH_AUDIO_TAG_GROUPS as TagGroup[])
    .map((group) => ({
      ...group,
      tags: group.tags.filter(([label, value]) => label.includes(keyword) || value.includes(keyword)),
    }))
    .filter((group) => group.tags.length > 0);
});

function showNotice(message: string) {
  notice.value = message;
  window.setTimeout(() => {
    if (notice.value === message) notice.value = '';
  }, 2200);
}

async function loadVoices() {
  error.value = '';
  try {
    const [ownResponse, galleryResponse] = await Promise.all([
      axios.get('/user/voice-clone/voices'),
      axios.get('/user/voice-gallery'),
    ]);
    mine.value = ownResponse.data?.data?.voices || [];
    favorites.value = (galleryResponse.data?.data?.voices || []).filter(
      (voice: GalleryVoice) => voice.favorite,
    );
  } catch (exception: any) {
    error.value = exception?.response?.data?.msg || '音色读取失败';
  }
}

function useVoice(id: string) {
  selected.value = id;
  pasted.value = '';
}

async function insertTag(label: string) {
  const element = textarea.value;
  const start = element?.selectionStart ?? text.value.length;
  const end = element?.selectionEnd ?? start;
  const result = insertTagAtSelection(text.value, `[${label}]`, start, end);
  text.value = result.text;
  tagPanelOpen.value = false;
  await nextTick();
  textarea.value?.focus();
  textarea.value?.setSelectionRange(result.selectionStart, result.selectionEnd);
}

async function autoAddTags() {
  if (!text.value.trim() || autoTagging.value) return;
  autoTagging.value = true;
  const tagged = applyAutomaticChineseTags(text.value);
  await new Promise((resolve) => window.setTimeout(resolve, 180));
  autoTagging.value = false;
  if (tagged === text.value.trim()) {
    showNotice('未发现明确的情绪、音效或停顿提示');
    return;
  }
  text.value = tagged;
  showNotice('已添加可确认的中文标签');
}

function clearTags() {
  text.value = text.value.replace(/\[[^\]\n]{1,24}\]\s*/gu, '').trim();
  showNotice('标签已清除');
}

async function synthesize() {
  generating.value = true;
  error.value = '';
  url.value = '';
  try {
    const response = await axios.post('/user/voice-clone/tts', {
      voice_id: activeVoice.value,
      text: compileFishAudioTags(text.value),
      format: format.value,
      speed: speed.value,
      latency: 'normal',
    });
    url.value = response.data?.data?.url || '';
    showNotice('语音已生成');
  } catch (exception: any) {
    error.value = exception?.response?.data?.msg || exception?.message || '语音生成失败';
  } finally {
    generating.value = false;
  }
}

async function copyUrl() {
  await navigator.clipboard.writeText(url.value);
  showNotice('音频链接已复制');
}

onMounted(loadVoices);
</script>

<template>
  <main class="voice-page">
    <div v-if="notice" class="notice">{{ notice }}</div>

    <header class="page-header">
      <div>
        <p class="eyebrow">AI+新媒体 · 声音克隆</p>
        <h1>语音合成</h1>
        <p>选择音色，使用中文情绪与音效标签，让对话、旁白和角色语气更自然。</p>
      </div>
      <button class="secondary-button" type="button" @click="loadVoices">
        <RefreshCw :size="16" />
        刷新音色
      </button>
    </header>

    <p v-if="error" class="error-message">{{ error }}</p>

    <div class="workspace-grid">
      <aside class="voice-panel">
        <section>
          <div class="section-heading">
            <div>
              <span class="step">01</span>
              <h2>选择音色</h2>
            </div>
            <span class="voice-status">{{ selectedVoiceName }}</span>
          </div>

          <label class="field-label">
            粘贴音色 ID
            <input v-model="pasted" class="field-control mono" placeholder="reference_id" />
          </label>
        </section>

        <section class="voice-list-section">
          <h3>我的音色</h3>
          <div class="voice-list">
            <button
              v-for="voice in mine"
              :key="voice.id"
              class="voice-option"
              :class="{ active: selected === voice.id && !pasted }"
              type="button"
              @click="useVoice(voice.id)"
            >
              <span>
                <b>{{ voice.title }}</b>
                <small>{{ voice.id }}</small>
              </span>
              <Check v-if="selected === voice.id && !pasted" :size="16" />
            </button>
            <p v-if="!mine.length" class="empty-text">暂无自建音色</p>
          </div>
        </section>

        <section class="voice-list-section">
          <h3>我的收藏</h3>
          <div class="voice-list">
            <button
              v-for="voice in favorites"
              :key="voice.id"
              class="voice-option"
              :class="{ active: selected === voice.voice_id && !pasted }"
              type="button"
              @click="useVoice(voice.voice_id)"
            >
              <span>
                <b>{{ voice.name }}</b>
                <small>{{ voice.voice_id }}</small>
              </span>
              <Check v-if="selected === voice.voice_id && !pasted" :size="16" />
            </button>
            <p v-if="!favorites.length" class="empty-text">请先到声音广场收藏音色</p>
          </div>
        </section>
      </aside>

      <section class="synthesis-panel">
        <div class="section-heading editor-heading">
          <div>
            <span class="step">02</span>
            <h2>编辑朗读文本</h2>
          </div>
          <span class="character-count">{{ text.length }} / 5000</span>
        </div>

        <div class="editor-toolbar">
          <div class="tag-menu-wrap">
            <button
              class="toolbar-button"
              :class="{ active: tagPanelOpen }"
              type="button"
              @click="tagPanelOpen = !tagPanelOpen"
            >
              <Tags :size="16" />
              标签
              <ChevronDown :size="14" />
            </button>

            <div v-if="tagPanelOpen" class="tag-popover">
              <div class="tag-popover-header">
                <label class="tag-search">
                  <Search :size="15" />
                  <input v-model="tagSearch" placeholder="搜索中文标签" />
                </label>
                <button class="icon-button" title="关闭标签面板" type="button" @click="tagPanelOpen = false">
                  <X :size="17" />
                </button>
              </div>

              <div v-for="group in filteredGroups" :key="group.id" class="tag-group">
                <h3>{{ group.label }}</h3>
                <div class="tag-list">
                  <button
                    v-for="([label, value]) in group.tags"
                    :key="value"
                    type="button"
                    :title="`合成时转换为 [${value}]`"
                    @click="insertTag(label)"
                  >
                    [{{ label }}]
                  </button>
                </div>
              </div>
              <p v-if="!filteredGroups.length" class="empty-text">没有匹配的标签</p>
            </div>
          </div>

          <button class="toolbar-button" type="button" :disabled="autoTagging || !text.trim()" @click="autoAddTags">
            <Sparkles :size="16" />
            {{ autoTagging ? '标注中' : '自动加标签' }}
          </button>
          <button class="toolbar-button subtle" type="button" :disabled="!text.includes('[')" @click="clearTags">
            清除标签
          </button>
        </div>

        <textarea
          ref="textarea"
          v-model="text"
          class="script-editor"
          maxlength="5000"
          placeholder="输入需要朗读的文案，例如：[轻柔] 亲爱的 [短停顿] 起床啦"
        />

        <div class="settings-grid">
          <label class="field-label">
            音频格式
            <select v-model="format" class="field-control">
              <option>mp3</option>
              <option>wav</option>
              <option>opus</option>
            </select>
          </label>
          <label class="field-label speed-field">
            <span>语速 <b>{{ speed.toFixed(2) }}x</b></span>
            <input v-model.number="speed" type="range" min="0.7" max="1.3" step="0.05" />
          </label>
        </div>

        <button class="primary-button" type="button" :disabled="!canGenerate" @click="synthesize">
          <PlayCircle :size="19" />
          {{ generating ? '生成中...' : '生成语音' }}
        </button>

        <div v-if="url" class="audio-result">
          <div class="result-heading">
            <div>
              <span class="step">03</span>
              <h2>试听与下载</h2>
            </div>
          </div>
          <audio :src="url" controls class="audio-player" />
          <div class="result-actions">
            <a :href="url" download class="download-button">
              <Download :size="15" />
              下载音频
            </a>
            <button class="secondary-button compact" type="button" @click="copyUrl">
              <Copy :size="15" />
              复制链接
            </button>
          </div>
        </div>
      </section>
    </div>
  </main>
</template>

<style scoped>
.voice-page {
  min-height: 100%;
  padding: 28px clamp(18px, 3vw, 42px) 48px;
  background: #f5f7fa;
  color: #101828;
}

.notice {
  position: fixed;
  z-index: 80;
  top: 24px;
  right: 24px;
  padding: 11px 16px;
  border-radius: 8px;
  background: #101828;
  color: white;
  font-size: 13px;
  font-weight: 700;
  box-shadow: 0 10px 30px rgb(16 24 40 / 18%);
}

.page-header {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 20px;
  max-width: 1440px;
  margin: 0 auto 22px;
}

.page-header h1 {
  margin: 5px 0 0;
  font-size: 28px;
  line-height: 1.25;
}

.page-header p:last-child {
  margin: 7px 0 0;
  color: #667085;
  font-size: 14px;
}

.eyebrow {
  margin: 0;
  color: #087f8c;
  font-size: 12px;
  font-weight: 800;
}

.error-message {
  max-width: 1440px;
  margin: 0 auto 16px;
  padding: 12px 14px;
  border: 1px solid #fecdd3;
  border-radius: 8px;
  background: #fff1f2;
  color: #be123c;
  font-size: 13px;
  font-weight: 700;
}

.workspace-grid {
  display: grid;
  grid-template-columns: minmax(260px, 340px) minmax(0, 1fr);
  gap: 18px;
  max-width: 1440px;
  margin: 0 auto;
}

.voice-panel,
.synthesis-panel {
  border: 1px solid #dfe5ec;
  border-radius: 8px;
  background: white;
  box-shadow: 0 4px 16px rgb(16 24 40 / 4%);
}

.voice-panel {
  padding: 20px;
}

.voice-list-section {
  margin-top: 22px;
  padding-top: 20px;
  border-top: 1px solid #edf0f3;
}

.voice-list-section h3,
.tag-group h3 {
  margin: 0;
  color: #344054;
  font-size: 13px;
  font-weight: 800;
}

.section-heading,
.result-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.section-heading > div,
.result-heading > div {
  display: flex;
  align-items: center;
  gap: 9px;
}

.section-heading h2,
.result-heading h2 {
  margin: 0;
  font-size: 16px;
}

.step {
  color: #0891a6;
  font-size: 12px;
  font-weight: 900;
}

.voice-status,
.character-count {
  max-width: 160px;
  overflow: hidden;
  color: #667085;
  font-size: 12px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.field-label {
  display: block;
  margin-top: 17px;
  color: #344054;
  font-size: 13px;
  font-weight: 700;
}

.field-control {
  width: 100%;
  margin-top: 7px;
  padding: 11px 12px;
  border: 1px solid #d0d5dd;
  border-radius: 6px;
  outline: none;
  background: white;
  color: #101828;
}

.field-control:focus,
.script-editor:focus,
.tag-search:focus-within {
  border-color: #0e9caf;
  box-shadow: 0 0 0 3px rgb(14 156 175 / 12%);
}

.mono {
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: 12px;
}

.voice-list {
  display: grid;
  gap: 8px;
  margin-top: 10px;
}

.voice-option {
  display: flex;
  align-items: center;
  justify-content: space-between;
  width: 100%;
  min-height: 58px;
  padding: 10px 12px;
  border: 1px solid #e4e7ec;
  border-radius: 6px;
  background: white;
  color: #344054;
  text-align: left;
  cursor: pointer;
}

.voice-option:hover,
.voice-option.active {
  border-color: #19a6b8;
  background: #f0fbfc;
  color: #087f8c;
}

.voice-option span {
  min-width: 0;
}

.voice-option b,
.voice-option small {
  display: block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.voice-option small {
  margin-top: 4px;
  color: #98a2b3;
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: 11px;
}

.empty-text {
  margin: 8px 0 0;
  color: #98a2b3;
  font-size: 12px;
}

.synthesis-panel {
  min-width: 0;
  padding: 22px;
}

.editor-toolbar {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 18px;
}

.tag-menu-wrap {
  position: relative;
}

.toolbar-button,
.secondary-button,
.icon-button,
.primary-button,
.download-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  border: 0;
  border-radius: 6px;
  font-weight: 750;
  cursor: pointer;
}

.toolbar-button,
.secondary-button {
  min-height: 38px;
  padding: 0 12px;
  border: 1px solid #d0d5dd;
  background: white;
  color: #344054;
  font-size: 13px;
}

.toolbar-button:hover,
.toolbar-button.active,
.secondary-button:hover {
  border-color: #17a2b4;
  color: #087f8c;
  background: #f0fbfc;
}

.toolbar-button.subtle {
  margin-left: auto;
  color: #667085;
}

button:disabled {
  cursor: not-allowed;
  opacity: 0.5;
}

.tag-popover {
  position: absolute;
  z-index: 50;
  top: 46px;
  left: 0;
  width: min(620px, calc(100vw - 410px));
  min-width: 430px;
  max-height: 430px;
  overflow-y: auto;
  padding: 14px;
  border: 1px solid #d0d5dd;
  border-radius: 8px;
  background: white;
  box-shadow: 0 18px 45px rgb(16 24 40 / 16%);
}

.tag-popover-header {
  display: flex;
  align-items: center;
  gap: 8px;
}

.tag-search {
  display: flex;
  flex: 1;
  align-items: center;
  gap: 8px;
  height: 38px;
  padding: 0 10px;
  border: 1px solid #e4e7ec;
  border-radius: 6px;
  color: #98a2b3;
}

.tag-search input {
  width: 100%;
  border: 0;
  outline: 0;
  color: #344054;
}

.icon-button {
  width: 38px;
  height: 38px;
  background: #f2f4f7;
  color: #667085;
}

.tag-group {
  margin-top: 16px;
}

.tag-list {
  display: flex;
  flex-wrap: wrap;
  gap: 7px;
  margin-top: 8px;
}

.tag-list button {
  min-height: 32px;
  padding: 0 9px;
  border: 1px solid #e4e7ec;
  border-radius: 5px;
  background: #f8fafc;
  color: #344054;
  font-size: 12px;
  cursor: pointer;
}

.tag-list button:hover {
  border-color: #18a2b5;
  background: #edfafa;
  color: #087f8c;
}

.script-editor {
  width: 100%;
  min-height: 300px;
  margin-top: 12px;
  padding: 16px;
  resize: vertical;
  border: 1px solid #d0d5dd;
  border-radius: 8px;
  outline: none;
  color: #1d2939;
  font-size: 15px;
  line-height: 1.9;
}

.settings-grid {
  display: grid;
  grid-template-columns: 180px minmax(220px, 1fr);
  gap: 18px;
  margin-top: 2px;
}

.speed-field > span {
  display: flex;
  justify-content: space-between;
}

.speed-field input {
  width: 100%;
  margin-top: 19px;
  accent-color: #0996a8;
}

.primary-button {
  width: 100%;
  min-height: 46px;
  margin-top: 22px;
  background: #07899c;
  color: white;
  font-size: 14px;
}

.primary-button:hover:not(:disabled) {
  background: #057688;
}

.audio-result {
  margin-top: 22px;
  padding-top: 20px;
  border-top: 1px solid #e4e7ec;
}

.audio-player {
  width: 100%;
  margin-top: 14px;
}

.result-actions {
  display: flex;
  gap: 9px;
  margin-top: 12px;
}

.download-button {
  min-height: 38px;
  padding: 0 13px;
  background: #07899c;
  color: white;
  font-size: 13px;
  text-decoration: none;
}

.secondary-button.compact {
  min-height: 38px;
}

@media (max-width: 900px) {
  .workspace-grid {
    grid-template-columns: 1fr;
  }

  .voice-panel {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
  }

  .voice-panel > section:first-child {
    grid-column: 1 / -1;
  }

  .voice-list-section {
    margin-top: 0;
    padding-top: 0;
    border-top: 0;
  }

  .tag-popover {
    width: min(620px, calc(100vw - 70px));
  }
}

@media (max-width: 620px) {
  .voice-page {
    padding: 20px 12px 36px;
  }

  .page-header {
    align-items: flex-start;
    flex-direction: column;
  }

  .voice-panel {
    grid-template-columns: 1fr;
  }

  .voice-panel > section:first-child {
    grid-column: auto;
  }

  .synthesis-panel,
  .voice-panel {
    padding: 16px;
  }

  .tag-popover {
    position: fixed;
    top: auto;
    right: 12px;
    bottom: 12px;
    left: 12px;
    width: auto;
    min-width: 0;
    max-height: 70vh;
  }

  .settings-grid {
    grid-template-columns: 1fr;
    gap: 4px;
  }

  .toolbar-button.subtle {
    margin-left: 0;
  }
}
</style>
