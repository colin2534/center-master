<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import {
  AudioLines,
  Check,
  ChevronDown,
  LibraryBig,
  LoaderCircle,
  MessageSquareText,
  Mic,
  Plus,
  Search,
  SlidersHorizontal,
  Sparkles,
  X,
} from 'lucide-vue-next';
import AvatarPortrait from './AvatarPortrait.vue';

type Voice = { id: number; name: string; model: string; kind: string; has_preview?: boolean };
type Form = { voice_id: string; text: string; rate: number; volume: number; instruction: string; ratio?: string };

const props = defineProps<{ avatar?: boolean; voices: Voice[]; form: Form; busy: boolean; configured: boolean }>();
const emit = defineEmits<{ submit: []; image: [File | null] }>();
const library = ref(false);
const instructions = ref(false);
const controls = ref(false);
const crop = ref(false);
const search = ref('');
const kind = ref('all');
const model = ref('');
const draft = ref('');
const instructionDraft = ref('');
const imageUrl = ref('');
const kinds = [
  { id: 'all', name: '全部' },
  { id: 'designed', name: '我的设计' },
  { id: 'cloned', name: '我的复刻' },
  { id: 'existing', name: '已导入' },
];

const selected = computed(() => props.voices.find((voice) => String(voice.id) === props.form.voice_id));
const filtered = computed(() => props.voices.filter((voice) =>
  (kind.value === 'all' || voice.kind === kind.value)
  && (!model.value || voice.model === model.value)
  && voice.name.toLowerCase().includes(search.value.trim().toLowerCase()),
));
const models = computed(() => [...new Set(props.voices.map((voice) => voice.model))]);
const canSubmit = computed(() => !props.busy && props.configured && !!selected.value && (!props.avatar || !!imageUrl.value));

function selectImage(file: File | null) {
  if (imageUrl.value) URL.revokeObjectURL(imageUrl.value);
  imageUrl.value = file ? URL.createObjectURL(file) : '';
  emit('image', file);
}
function openLibrary() {
  draft.value = props.form.voice_id;
  kind.value = 'all';
  model.value = '';
  search.value = '';
  library.value = true;
}
function openInstructions() {
  instructionDraft.value = props.form.instruction;
  instructions.value = true;
}
function closeModals() {
  library.value = false;
  instructions.value = false;
  crop.value = false;
}
function handleKey(event: KeyboardEvent) {
  if (event.key === 'Escape') closeModals();
}
window.addEventListener('keydown', handleKey);
onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKey);
  if (imageUrl.value) URL.revokeObjectURL(imageUrl.value);
});
</script>

<template>
  <section class="studio" :class="{ avatar }">
    <h1 v-if="!avatar">欢迎体验语音合成，今天想合成什么？</h1>
    <AvatarPortrait v-if="avatar" :busy="busy" :ratio="form.ratio" @ratio="form.ratio = $event" @pick="selectImage" />

    <form class="composer" @submit.prevent="emit('submit')">
      <template v-if="avatar">
        <header class="section-heading">
          <div>
            <span class="step"><MessageSquareText /> 步骤 2</span>
            <h2>文案与配音</h2>
            <p>输入想让数字人讲述的内容，再挑选音色并调整语速和音量。</p>
          </div>
          <span class="char-count">{{ form.text.length }} / 600</span>
        </header>
        <div class="body avatar-body">
          <textarea
            v-model="form.text"
            aria-label="输入口播文案"
            placeholder="输入口播文案，让你的数字人开口说话…"
            :maxlength="600"
            required
            :disabled="busy"
          />
        </div>
      </template>
      <div v-else class="body">
        <textarea
          v-model="form.text"
          aria-label="输入合成文案"
          placeholder="在这里输入你想说的话…"
          :maxlength="3000"
          required
          :disabled="busy"
        />
      </div>

      <div class="toolbar">
        <button type="button" class="tool voice" :title="selected?.name || '选择音色'" @click="openLibrary">
          <span class="voice-icon"><Mic /></span>
          <span class="voice-copy">
            <small>音色</small>
            <strong>{{ selected?.name || '选择音色' }}</strong>
          </span>
          <ChevronDown class="chevron" />
        </button>

        <div class="control-wrap">
          <button type="button" class="tool" :aria-expanded="controls" @click="controls = !controls">
            <SlidersHorizontal />
            <span>音量 {{ form.volume }} · 语速 {{ form.rate }}×</span>
          </button>
          <div v-if="controls" class="controls">
            <label>
              <span>音量 <b>{{ form.volume }}</b></span>
              <input v-model.number="form.volume" type="range" min="0" max="100" aria-label="音量">
            </label>
            <label>
              <span>语速 <b>{{ form.rate }}×</b></span>
              <input v-model.number="form.rate" type="range" min="0.5" max="2" step="0.1" aria-label="语速">
            </label>
          </div>
        </div>

        <button type="button" class="tool instruction" @click="openInstructions">
          <MessageSquareText />
          <span>指令控制</span>
          <em v-if="form.instruction">已设置</em>
        </button>

        <button
          type="submit"
          class="submit"
          :disabled="!canSubmit"
          :aria-label="avatar ? '生成数字人口播视频' : '生成配音'"
          :title="avatar ? '生成数字人口播视频' : '生成配音'"
        >
          <LoaderCircle v-if="busy" class="spin" />
          <Sparkles v-else-if="avatar" />
          <span>{{ busy ? (avatar ? '提交中…' : '生成中…') : avatar ? '生成数字人口播' : '生成配音' }}</span>
          <AudioLines v-if="!avatar && !busy" />
        </button>
      </div>

      <div v-if="avatar" class="composer-notes">
        <p><Sparkles /> 视频生成任务提交后可在下方查看进度，不扣工作台余额。</p>
        <p v-if="!selected">请先打开音色库选择音色。</p>
        <p v-else-if="!configured">数字人生成服务尚未就绪，当前无法提交。</p>
      </div>
      <p v-else class="hint">生成结果将在下方显示，不扣工作台余额。</p>
    </form>

    <div v-if="library" class="overlay" @click.self="library = false">
      <section class="dialog voice-dialog" role="dialog" aria-modal="true" aria-labelledby="library-title">
        <header>
          <div>
            <span class="dialog-kicker"><LibraryBig /> 配音设置</span>
            <h2 id="library-title">选择音色</h2>
            <p>试听并挑选适合这条口播的声音。</p>
          </div>
          <button type="button" class="icon-button" aria-label="关闭音色库" @click="library = false"><X /></button>
        </header>
        <div class="tabs">
          <button
            v-for="item in kinds"
            :key="item.id"
            type="button"
            :class="{ active: kind === item.id }"
            @click="kind = item.id"
          >
            {{ item.name }}
          </button>
        </div>
        <div class="filters">
          <label class="search-box">
            <Search />
            <input v-model="search" aria-label="搜索音色名" placeholder="搜索音色名">
          </label>
          <select v-model="model" aria-label="筛选音色模型">
            <option value="">全部模型</option>
            <option v-for="item in models" :key="item">{{ item }}</option>
          </select>
          <router-link class="create-link" to="/ai/production/voices"><Plus /> 创建音色</router-link>
        </div>
        <div class="voice-grid">
          <article v-for="voice in filtered" :key="voice.id" :class="{ chosen: draft === String(voice.id) }">
            <button type="button" class="voice-option" @click="draft = String(voice.id)">
              <span class="voice-avatar"><Mic /></span>
              <span class="voice-meta">
                <strong>{{ voice.name }}</strong>
                <small>{{ voice.model }}</small>
              </span>
              <span v-if="draft === String(voice.id)" class="voice-check"><Check /></span>
            </button>
            <audio v-if="voice.has_preview" controls preload="none" :src="`/user/production/voices/${voice.id}/preview`" />
          </article>
          <div v-if="!filtered.length" class="voice-empty">
            <LibraryBig />
            <strong>没有找到匹配的音色</strong>
            <span>切换分类、清除搜索条件，或创建一个新音色。</span>
          </div>
        </div>
        <footer>
          <button type="button" class="btn-quiet" @click="library = false">取消</button>
          <button type="button" class="primary" :disabled="!draft" @click="form.voice_id = draft; library = false">
            <Check /> 使用此音色
          </button>
        </footer>
      </section>
    </div>

    <div v-if="instructions" class="overlay" @click.self="instructions = false">
      <section class="dialog small-dialog" role="dialog" aria-modal="true" aria-labelledby="instruction-title">
        <header>
          <div>
            <span class="dialog-kicker"><MessageSquareText /> 声音表现</span>
            <h2 id="instruction-title">指令描述</h2>
            <p>用一句简短的话告诉声音应该如何表达。</p>
          </div>
          <button type="button" class="icon-button" aria-label="关闭指令描述" @click="instructions = false"><X /></button>
        </header>
        <textarea
          v-model="instructionDraft"
          maxlength="100"
          aria-label="语音指令"
          placeholder="例如：温柔亲切地讲述，语速从容，重点句稍作停顿。"
        />
        <footer>
          <small>{{ instructionDraft.length }}/100</small>
          <span class="footer-spacer" />
          <button type="button" class="btn-quiet" @click="instructions = false">取消</button>
          <button
            type="button"
            class="primary"
            @click="form.instruction = instructionDraft.trim(); instructions = false"
          >
            <Check /> 应用指令
          </button>
        </footer>
      </section>
    </div>

    <div v-if="crop" class="overlay" @click.self="crop = false">
      <section class="dialog small-dialog crop-dialog" role="dialog" aria-modal="true" aria-labelledby="crop-title">
        <header>
          <div>
            <span class="dialog-kicker"><Sparkles /> 构图预览</span>
            <h2 id="crop-title">居中裁切预览</h2>
          </div>
          <button type="button" class="icon-button" aria-label="关闭裁切预览" @click="crop = false"><X /></button>
        </header>
        <div class="crop" :style="{ aspectRatio: form.ratio === 'portrait' ? '480/832' : '832/480' }">
          <img :src="imageUrl" alt="居中裁切人物预览">
        </div>
        <p class="crop-note">预览与提交时的居中裁切一致。</p>
      </section>
    </div>
  </section>
</template>

<style scoped>
.studio,
.studio * {
  box-sizing: border-box;
}
.studio {
  --p: #d43278;
  --p-dark: #b72c67;
  --s: #6556bb;
  --ink: #29273e;
  --muted: #777387;
  --line: #e5e4ec;
  position: relative;
  color: var(--ink);
  font: 14px Inter, "Microsoft YaHei", sans-serif;
}
.studio.avatar {
  display: grid;
  grid-template-columns: minmax(0, .94fr) minmax(0, 1.16fr);
  gap: 18px;
  align-items: stretch;
  width: 100%;
  padding: 0;
}
.studio:not(.avatar) {
  width: 100%;
  max-width: 1060px;
  padding: 26px 0 34px;
  margin: 0 auto;
}
.studio:not(.avatar) > h1 {
  margin: 0 0 24px;
  font-size: 24px;
  font-weight: 600;
  text-align: center;
}
.composer {
  min-width: 0;
  background: #fff;
  border: 1px solid var(--line);
  border-radius: 8px;
  box-shadow: 0 2px 6px rgb(41 39 62 / 3%);
}
.avatar .composer {
  position: relative;
  display: flex;
  flex-direction: column;
  padding: 24px;
  overflow: hidden;
}
.avatar .composer::before {
  position: absolute;
  inset: 0 0 auto;
  height: 3px;
  background: linear-gradient(90deg, var(--s), var(--p));
  content: "";
  opacity: .85;
}
.studio:not(.avatar) .composer {
  max-width: 900px;
  padding: 18px;
  margin: 0 auto;
  box-shadow: 0 5px 24px rgb(25 40 65 / 4%);
}
.section-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14px;
}
.step {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-bottom: 8px;
  color: var(--s);
  font-size: 12px;
  font-weight: 700;
  letter-spacing: .04em;
}
.step svg {
  width: 15px;
  height: 15px;
}
.section-heading h2 {
  margin: 0;
  font-size: 19px;
  font-weight: 650;
  line-height: 1.35;
}
.section-heading p {
  margin: 6px 0 0;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.65;
}
.char-count {
  flex: none;
  padding: 5px 9px;
  color: var(--muted);
  font-size: 12px;
  font-variant-numeric: tabular-nums;
  background: #f4f3f8;
  border-radius: 999px;
}
.body {
  margin-top: 18px;
}
.avatar-body {
  display: flex;
  flex: 1;
  flex-direction: column;
}
.body textarea {
  width: 100%;
  padding: 13px 14px;
  color: var(--ink);
  font: 14px/1.8 Inter, "Microsoft YaHei", sans-serif;
  resize: vertical;
  background: #faf9fc;
  border: 1px solid #e7e5ef;
  border-radius: 6px;
  outline: none;
  transition: border-color .16s, box-shadow .16s, background .16s;
}
.body textarea::placeholder {
  color: #9a96a8;
}
.body textarea:focus {
  background: #fff;
  border-color: var(--s);
  box-shadow: 0 0 0 3px rgb(101 86 187 / 11%);
}
.studio:not(.avatar) .body textarea {
  min-height: 100px;
  background: transparent;
  border-color: transparent;
}
.avatar-body textarea {
  flex: 1;
  min-height: 258px;
  resize: none;
}
.toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 9px;
  padding-top: 15px;
  margin-top: 16px;
  border-top: 1px solid #efedf4;
}
.tool {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  min-height: 38px;
  padding: 8px 11px;
  color: #4d495f;
  font: 600 13px Inter, "Microsoft YaHei", sans-serif;
  background: #f7f6fa;
  border: 1px solid transparent;
  border-radius: 6px;
  cursor: pointer;
  transition: color .16s, background .16s, border-color .16s;
}
.tool:hover {
  color: var(--s);
  background: #f1eefb;
  border-color: #e2dcf5;
}
.tool > svg {
  width: 16px;
  height: 16px;
}
.tool:focus-visible,
.submit:focus-visible,
.voice-option:focus-visible,
.icon-button:focus-visible,
.primary:focus-visible,
.btn-quiet:focus-visible,
.create-link:focus-visible {
  outline: 2px solid var(--s);
  outline-offset: 2px;
}
.voice {
  justify-content: flex-start;
  max-width: 100%;
  padding: 4px 10px 4px 5px;
  text-align: left;
  background: #f5f2fc;
  border-color: #e7e1f7;
}
.voice-icon {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  width: 29px;
  height: 29px;
  color: var(--s);
  background: #fff;
  border-radius: 5px;
  box-shadow: 0 1px 3px rgb(41 39 62 / 8%);
}
.voice-icon svg {
  width: 15px;
  height: 15px;
}
.voice-copy {
  display: grid;
  gap: 1px;
  min-width: 0;
  max-width: 150px;
}
.voice-copy small {
  color: #8b869b;
  font-size: 10px;
  font-weight: 500;
  line-height: 1.2;
}
.voice-copy strong {
  overflow: hidden;
  color: #3e3858;
  font-size: 12px;
  font-weight: 650;
  line-height: 1.4;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.chevron {
  width: 14px !important;
  height: 14px !important;
  color: #8c859f;
}
.control-wrap {
  position: relative;
}
.controls {
  position: absolute;
  bottom: calc(100% + 8px);
  left: 0;
  z-index: 20;
  width: 264px;
  padding: 14px 15px;
  background: #fff;
  border: 1px solid var(--line);
  border-radius: 8px;
  box-shadow: 0 12px 32px rgb(41 39 62 / 16%);
}
.controls label {
  display: grid;
  gap: 8px;
  color: #4d495f;
  font-size: 12px;
  font-weight: 600;
}
.controls label + label {
  margin-top: 13px;
}
.controls label > span {
  display: flex;
  justify-content: space-between;
}
.controls b {
  color: var(--s);
  font-variant-numeric: tabular-nums;
}
.controls input {
  width: 100%;
  accent-color: var(--p);
}
.instruction em {
  padding: 2px 5px;
  color: var(--p-dark);
  font-size: 10px;
  font-style: normal;
  background: #fce9f1;
  border-radius: 4px;
}
.submit {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  min-height: 38px;
  padding: 8px 14px;
  margin-left: auto;
  color: #fff;
  font: 650 13px Inter, "Microsoft YaHei", sans-serif;
  background: var(--p);
  border: 1px solid var(--p);
  border-radius: 6px;
  box-shadow: 0 3px 8px rgb(212 50 120 / 18%);
  cursor: pointer;
  transition: background .16s, border-color .16s, box-shadow .16s;
}
.submit svg {
  width: 15px;
  height: 15px;
}
.submit:hover:not(:disabled) {
  background: var(--p-dark);
  border-color: var(--p-dark);
}
.submit:disabled,
.primary:disabled {
  cursor: not-allowed;
  opacity: .45;
  box-shadow: none;
}
.composer-notes {
  display: grid;
  gap: 5px;
  padding-top: 13px;
  margin-top: auto;
}
.composer-notes p {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  margin: 0;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.6;
}
.composer-notes p:first-child {
  padding-top: 13px;
  margin-top: 16px;
  border-top: 1px solid #f0eef4;
}
.composer-notes svg {
  flex: none;
  width: 14px;
  height: 14px;
  margin-top: 3px;
  color: var(--p);
}
.hint {
  margin: 12px 0 0;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.6;
  text-align: center;
}
.overlay {
  position: fixed;
  inset: 0;
  z-index: 9999;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 18px;
  background: rgb(26 24 43 / 48%);
  backdrop-filter: blur(3px);
}
.dialog {
  width: min(840px, 100%);
  max-height: calc(100dvh - 36px);
  padding: 22px;
  overflow: auto;
  background: #fff;
  border: 1px solid rgb(255 255 255 / 55%);
  border-radius: 8px;
  box-shadow: 0 24px 64px rgb(26 24 43 / 24%);
}
.small-dialog {
  width: min(540px, 100%);
}
.dialog > header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 18px;
}
.dialog header h2 {
  margin: 4px 0 0;
  color: var(--ink);
  font-size: 19px;
  font-weight: 650;
}
.dialog header p {
  margin: 5px 0 0;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.55;
}
.dialog-kicker {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  color: var(--s);
  font-size: 11px;
  font-weight: 700;
  letter-spacing: .04em;
}
.dialog-kicker svg {
  width: 14px;
  height: 14px;
}
.icon-button {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  width: 32px;
  height: 32px;
  color: #6f6a82;
  background: #f6f5f9;
  border: 0;
  border-radius: 6px;
  cursor: pointer;
}
.icon-button:hover {
  color: var(--p-dark);
  background: #fceaf2;
}
.icon-button svg {
  width: 17px;
  height: 17px;
}
.tabs {
  display: inline-flex;
  gap: 2px;
  padding: 3px;
  margin-top: 18px;
  background: #f3f1f7;
  border-radius: 7px;
}
.tabs button {
  padding: 7px 13px;
  color: #716d81;
  font: 600 12px Inter, "Microsoft YaHei", sans-serif;
  background: transparent;
  border: 0;
  border-radius: 5px;
  cursor: pointer;
}
.tabs button.active {
  color: var(--p-dark);
  background: #fff;
  box-shadow: 0 1px 4px rgb(41 39 62 / 10%);
}
.filters {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 13px;
}
.search-box {
  position: relative;
  flex: 1 1 180px;
  min-width: 0;
}
.search-box svg {
  position: absolute;
  top: 50%;
  left: 10px;
  width: 15px;
  height: 15px;
  color: #9691a5;
  transform: translateY(-50%);
  pointer-events: none;
}
.search-box input,
.filters select {
  height: 36px;
  color: #403c51;
  font: 13px Inter, "Microsoft YaHei", sans-serif;
  background: #fff;
  border: 1px solid #dfdde7;
  border-radius: 6px;
  outline: none;
}
.search-box input {
  width: 100%;
  padding: 0 10px 0 32px;
}
.filters select {
  max-width: 190px;
  padding: 0 28px 0 10px;
}
.search-box input:focus,
.filters select:focus,
.small-dialog textarea:focus {
  border-color: var(--s);
  box-shadow: 0 0 0 3px rgb(101 86 187 / 11%);
}
.create-link {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  height: 36px;
  padding: 0 12px;
  color: var(--p-dark);
  font-size: 12px;
  font-weight: 650;
  text-decoration: none;
  background: #fff5f9;
  border: 1px solid #f4cbdc;
  border-radius: 6px;
}
.create-link:hover {
  background: #fce9f1;
}
.create-link svg {
  width: 14px;
  height: 14px;
}
.voice-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
  min-height: 150px;
  margin-top: 15px;
}
.voice-grid article {
  min-width: 0;
  padding: 6px;
  background: #fff;
  border: 1px solid #e4e2ea;
  border-radius: 8px;
  transition: border-color .16s, background .16s, box-shadow .16s;
}
.voice-grid article:hover {
  border-color: #cfc7e9;
}
.voice-grid article.chosen {
  background: #fff7fa;
  border-color: var(--p);
  box-shadow: 0 0 0 2px #fce9f1;
}
.voice-option {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 8px;
  color: var(--ink);
  text-align: left;
  background: transparent;
  border: 0;
  border-radius: 6px;
  cursor: pointer;
}
.voice-avatar {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  color: var(--s);
  background: #eeeafb;
  border-radius: 7px;
}
.chosen .voice-avatar {
  color: var(--p-dark);
  background: #fce9f1;
}
.voice-avatar svg {
  width: 17px;
  height: 17px;
}
.voice-meta {
  display: grid;
  gap: 3px;
  min-width: 0;
}
.voice-meta strong,
.voice-meta small {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.voice-meta strong {
  font-size: 13px;
  font-weight: 650;
}
.voice-meta small {
  color: var(--muted);
  font-size: 11px;
}
.voice-check {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  width: 20px;
  height: 20px;
  margin-left: auto;
  color: #fff;
  background: var(--p);
  border-radius: 50%;
}
.voice-check svg {
  width: 12px;
  height: 12px;
}
.voice-grid audio {
  display: block;
  width: calc(100% - 8px);
  height: 30px;
  margin: 0 4px 4px;
}
.voice-empty {
  grid-column: 1 / -1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 5px;
  min-height: 170px;
  padding: 24px;
  color: var(--muted);
  text-align: center;
  background: #faf9fc;
  border: 1px dashed #ddd9e8;
  border-radius: 8px;
}
.voice-empty svg {
  width: 24px;
  height: 24px;
  margin-bottom: 4px;
  color: var(--s);
}
.voice-empty strong {
  color: #4a465d;
  font-size: 13px;
}
.voice-empty span {
  font-size: 12px;
}
.dialog > footer {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  padding-top: 15px;
  margin-top: 17px;
  border-top: 1px solid #efedf4;
}
.dialog footer small {
  color: var(--muted);
  font-size: 12px;
}
.footer-spacer {
  flex: 1;
}
.btn-quiet,
.primary {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 36px;
  padding: 8px 13px;
  font: 650 13px Inter, "Microsoft YaHei", sans-serif;
  border-radius: 6px;
  cursor: pointer;
}
.btn-quiet {
  color: #554f68;
  background: #fff;
  border: 1px solid #dedbe7;
}
.btn-quiet:hover {
  color: var(--s);
  background: #f7f5fd;
}
.primary {
  color: #fff;
  background: var(--p);
  border: 1px solid var(--p);
  box-shadow: 0 3px 8px rgb(212 50 120 / 16%);
}
.primary:hover:not(:disabled) {
  background: var(--p-dark);
  border-color: var(--p-dark);
}
.primary svg {
  width: 15px;
  height: 15px;
}
.small-dialog textarea {
  width: 100%;
  min-height: 128px;
  padding: 12px 13px;
  margin-top: 16px;
  color: var(--ink);
  font: 14px/1.7 Inter, "Microsoft YaHei", sans-serif;
  resize: vertical;
  background: #faf9fc;
  border: 1px solid #dfdde7;
  border-radius: 6px;
  outline: none;
}
.crop {
  width: min(100%, 278px);
  max-height: 58dvh;
  margin: 18px auto 0;
  overflow: hidden;
  background: #f2f0f6;
  border: 1px solid var(--line);
  border-radius: 8px;
}
.crop img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.crop-note {
  margin: 10px 0 0;
  color: var(--muted);
  font-size: 12px;
  text-align: center;
}
.spin {
  animation: spin .9s linear infinite;
}
@keyframes spin {
  to { transform: rotate(360deg); }
}
@media (max-width: 1180px) {
  .studio.avatar {
    grid-template-columns: minmax(0, 1fr);
  }
}
@media (max-width: 720px) {
  .voice-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 520px) {
  .studio:not(.avatar) {
    padding: 20px 0 28px;
  }
  .studio:not(.avatar) > h1 {
    margin-bottom: 18px;
    font-size: 21px;
  }
  .avatar .composer {
    padding: 20px 16px 18px;
  }
  .section-heading p {
    font-size: 12px;
  }
  .avatar-body textarea {
    min-height: 210px;
  }
  .toolbar {
    gap: 8px;
  }
  .avatar .voice {
    flex: 1 1 100%;
    max-width: none;
  }
  .voice-copy {
    flex: 1;
    max-width: none;
  }
  .avatar .control-wrap,
  .avatar .instruction {
    flex: 1 1 calc(50% - 4px);
  }
  .avatar .instruction {
    white-space: nowrap;
  }
  .controls {
    right: auto;
    left: -60px;
    width: min(260px, calc(100vw - 48px));
  }
  .avatar .submit {
    flex: 1 1 100%;
    width: 100%;
  }
  .overlay {
    align-items: flex-end;
    padding: 10px;
  }
  .dialog {
    max-height: calc(100dvh - 20px);
    padding: 18px 16px;
  }
  .tabs {
    display: flex;
    width: 100%;
  }
  .tabs button {
    flex: 1;
    padding: 7px 5px;
    white-space: nowrap;
  }
  .search-box {
    flex-basis: 100%;
  }
  .filters select {
    flex: 1;
    max-width: none;
  }
  .voice-grid {
    grid-template-columns: 1fr;
  }
  .dialog > footer {
    flex-wrap: wrap;
  }
}
@media (prefers-reduced-motion: reduce) {
  .tool,
  .submit,
  .voice-grid article,
  .body textarea {
    transition: none;
  }
  .spin {
    animation: none;
  }
}
</style>
