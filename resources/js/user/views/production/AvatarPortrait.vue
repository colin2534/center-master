<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import {
  Check,
  CircleAlert,
  CircleCheck,
  Download,
  Image as ImageIcon,
  ImagePlus,
  LoaderCircle,
  RefreshCw,
  Sparkles,
  Upload,
} from 'lucide-vue-next';
import ImageModelSelect from '../ImageModelSelect.vue';

const props = defineProps<{ busy: boolean; ratio?: string }>();
const emit = defineEmits<{ pick: [file: File | null]; ratio: [value: string] }>();
const imageModel = ref('');
const original = ref<File>();
const source = ref('');
const result = ref('');
const selected = ref<File>();
const working = ref(false);
const error = ref('');
const scene = ref('');
const controller = new AbortController();
const storageKey = 'avatar.portrait.pending';
const pending = ref(sessionStorage.getItem(storageKey) || '');
const checking = ref(false);
const candidate = ref<File>();

const selectedLabel = computed(() => {
  if (result.value && selected.value === candidate.value) return '已选用 AI 定妆照';
  if (selected.value) return '已选用原始照片';
  return original.value ? '请选择口播首帧' : '等待上传照片';
});
const statusMessage = computed(() => {
  if (selected.value === candidate.value && result.value) return '将使用 AI 定妆照生成口播视频，请先确认五官与肤质自然。';
  if (selected.value) return '将直接使用原照作为视频首帧，适合光线与构图已经满意的照片。';
  if (!original.value) return '选择一张清晰、无遮挡的正脸照片，作为定妆照的起点。';
  return '请直接使用原照，或先生成一张定妆照并选用。';
});
const busyLabel = computed(() => {
  if (!working.value) return '';
  if (pending.value && !checking.value) return '正在提交定妆照…';
  return checking.value ? '正在查询结果…' : '正在生成定妆照…';
});

function release() {
  for (const url of [source.value, result.value]) if (url) URL.revokeObjectURL(url);
}
onBeforeUnmount(() => {
  controller.abort();
  release();
});
function choose(file?: File) {
  selected.value = file;
  emit('pick', file ?? null);
}
function upload(event: Event) {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  input.value = '';
  if (!file) return;
  if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 10485760) {
    error.value = '请选择 10 MB 以内的 JPG、PNG 或 WebP 照片。';
    return;
  }
  release();
  original.value = file;
  source.value = URL.createObjectURL(file);
  result.value = '';
  candidate.value = undefined;
  error.value = '';
  choose();
}
function remember(id: string) {
  pending.value = id;
  if (id) sessionStorage.setItem(storageKey, id);
  else sessionStorage.removeItem(storageKey);
}
async function refresh() {
  if (!pending.value || working.value) return;
  working.value = checking.value = true;
  error.value = '';
  try {
    const response = await fetch('/user/image-studio/results/' + encodeURIComponent(pending.value), {
      signal: controller.signal,
      headers: { Accept: 'application/json' },
      cache: 'no-store',
    });
    await readResult(response);
  } catch (e) {
    error.value = e instanceof TypeError ? '查询中断，请再刷新结果。' : (e as Error).message;
  } finally {
    working.value = checking.value = false;
  }
}
async function generate() {
  if (pending.value || !original.value || working.value || props.busy) return;
  working.value = true;
  error.value = '';
  const vertical = props.ratio !== 'landscape';
  const ratio = vertical ? '9:16' : '16:9';
  const prompt = JSON.stringify({
    goal: 'Retouch the supplied photograph in place for the first frame of a talking video. Do not generate a new shot. Only refine skin texture and lip expression unless a scene or outfit change is explicitly requested.',
    framing: 'Preserve the original shot scale, camera distance, angle, perspective and subject position. Match the head size relative to the frame, eye line, headroom, side margins and visible body boundaries. No zoom, recentering, cropping or reframing.',
    canvas: ratio + ' output. If the aspect ratio differs, fit the complete source photo proportionally and extend only the missing background at the edges. Never stretch the person, crop the source or invent additional body parts.',
    pose: 'Keep the exact head tilt, gaze, shoulder angle, torso, arms, wrists, hands and fingers in their original positions. Preserve every visible gesture and keep originally hidden parts hidden.',
    identity: 'Preserve identity, age, facial geometry, body proportions, eyes, nose, lip shape, hair, glasses, accessories, skin tone and distinguishing marks.',
    expression: 'Make the smallest local adjustment needed for a gentle closed-lip smile, lips lightly touching, no visible teeth. Preserve the jawline and natural expression around the eyes.',
    skin: 'Retain natural pores, fine texture, subtle tonal variation and soft shadows. Respect the original lighting direction, exposure and color balance.',
    setting: 'Keep the original clothing, background objects, layout, perspective and depth of field. Apply only explicitly requested scene or clothing changes without changing framing or pose.',
    scene_or_outfit_request: scene.value.trim() || undefined,
    avoid: 'Beauty filters, face reshaping, waxy skin, smoothing, exaggerated wrinkles, HDR, excessive sharpening, new props, added text, watermarks or UI.',
  });
  try {
    const reference = await new Promise<string>((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(String(reader.result));
      reader.onerror = () => reject(new Error('照片读取失败，请重新选择。'));
      reader.readAsDataURL(original.value!);
    });
    remember(crypto.randomUUID());
    const response = await fetch('/user/image-studio/generate', {
      method: 'POST',
      signal: controller.signal,
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        prompt,
        reference_urls: [reference],
        reference_mode: 'separate',
        client_request_id: pending.value,
        purpose: 'avatar_portrait',
        model: imageModel.value,
        size: vertical ? '864x1536' : '1536x864',
        aspect_ratio: ratio,
        quality: 'auto',
        response_format: 'url',
      }),
    });
    await readResult(response);
  } catch (e) {
    error.value = e instanceof TypeError ? '连接中断，请先查看图片生成记录，避免重复扣费。' : (e as Error).message;
  } finally {
    working.value = false;
  }
}
async function readResult(response: Response) {
  const body = await response.json().catch(() => ({}));
  const status = body.data?.result_status || body.data?.status;
  if (status === 'failed' || [401, 403, 413, 419, 422, 429].includes(response.status)) remember('');
  const image = body.data?.images?.[0];
  if (!response.ok || body.code !== 200 || !image?.url) throw new Error(body.msg || body.message || '未收到定妆照，请先查看图片生成记录。');
  const download = await fetch(image.path || image.url, { signal: controller.signal });
  const blob = await download.blob();
  if (!download.ok || !['image/jpeg', 'image/png', 'image/webp'].includes(blob.type) || blob.size > 10485760) {
    throw new Error('无法直接使用结果，请到图片生成记录下载后重新上传。');
  }
  const file = new File([blob], 'portrait.' + blob.type.split('/')[1], { type: blob.type });
  const preview = new Image();
  preview.src = URL.createObjectURL(file);
  try {
    await preview.decode();
  } catch {
    URL.revokeObjectURL(preview.src);
    throw new Error('定妆照无法打开，请检查图片生成记录。');
  }
  if (controller.signal.aborted) {
    URL.revokeObjectURL(preview.src);
    return;
  }
  if (result.value) URL.revokeObjectURL(result.value);
  result.value = preview.src;
  candidate.value = file;
  choose(file);
  remember('');
}
</script>

<template>
  <section class="portrait" aria-labelledby="portrait-title">
    <header class="card-heading">
      <div class="heading-copy">
        <span class="step"><ImagePlus /> 步骤 1</span>
        <h2 id="portrait-title">准备定妆照</h2>
        <p>上传正脸照，保留真实五官和皮肤纹理，用自然的闭唇浅笑准备口播首帧。</p>
      </div>
      <span class="status-dot" :class="{ ready: !!selected }">{{ selected ? '形象已准备' : '待准备' }}</span>
    </header>

    <div class="photos" :class="{ single: !source || !result }">
      <label class="photo upload" :class="{ 'selected-photo': selected === original && !!original }">
        <input
          type="file"
          aria-label="上传正脸照片"
          accept="image/jpeg,image/png,image/webp"
          :disabled="working || busy || !!pending"
          @change="upload"
        >
        <template v-if="source">
          <img :src="source" alt="原始正脸照片">
          <span class="photo-kind">原始照片</span>
          <span v-if="selected === original" class="chosen-badge"><Check /> 已选用</span>
          <span class="replace"><Upload /> 更换照片</span>
        </template>
        <span v-else class="upload-empty">
          <span class="upload-icon"><Upload /></span>
          <strong>上传正脸照片</strong>
          <small>点击选择 JPG / PNG / WebP · 最大 10 MB</small>
        </span>
      </label>

      <button
        v-if="source && result"
        type="button"
        class="photo result-photo"
        :class="{ 'selected-photo': selected === candidate }"
        aria-label="选用 AI 定妆照"
        @click="choose(candidate)"
      >
        <img :src="result" alt="AI 定妆照">
        <span class="photo-kind"><Sparkles /> AI 定妆照</span>
        <span v-if="selected === candidate" class="chosen-badge"><Check /> 已选用</span>
      </button>
    </div>

    <div class="portrait-state" :class="{ ready: !!selected }">
      <span class="state-icon"><CircleCheck v-if="selected" /><ImageIcon v-else /></span>
      <div>
        <strong>{{ selectedLabel }}</strong>
        <p>{{ statusMessage }}</p>
      </div>
      <a v-if="result" class="download-result" :href="result" download="定妆照"><Download /> 下载</a>
    </div>

    <div class="form-grid">
      <label class="field">
        <span>图片模型</span>
        <ImageModelSelect v-model="imageModel" :disabled="working || busy" />
      </label>
      <label class="field">
        <span>画面比例</span>
        <select
          aria-label="画面比例"
          :value="ratio"
          :disabled="working || busy"
          @change="emit('ratio', ($event.target as HTMLSelectElement).value)"
        >
          <option value="portrait">竖屏 9:16</option>
          <option value="landscape">横屏 16:9</option>
        </select>
      </label>
    </div>
    <label class="field scene">
      <span>场景与服装 <small>可选</small></span>
      <input
        v-model="scene"
        aria-label="场景和服装"
        maxlength="200"
        :disabled="working || busy"
        placeholder="例如：明亮简洁的办公室，保留原有服装"
      >
    </label>

    <div class="portrait-actions">
      <button
        v-if="result"
        type="button"
        class="btn primary"
        :class="{ quiet: selected === candidate }"
        :disabled="working || busy"
        @click="choose(candidate)"
      >
        <Check /> {{ selected === candidate ? '已选定妆照' : '使用定妆照' }}
      </button>
      <button
        v-if="!pending"
        type="button"
        class="btn primary"
        :class="{ quiet: !!result && selected !== candidate }"
        :disabled="!source || working || busy"
        @click="generate"
      >
        <LoaderCircle v-if="working" class="spin" /><Sparkles v-else />
        {{ working ? '正在生成定妆照…' : result ? '重新生成' : '生成定妆照' }}
      </button>
      <button v-if="pending" type="button" class="btn primary" :disabled="working || busy" @click="refresh">
        <LoaderCircle v-if="working" class="spin" /><RefreshCw v-else />
        {{ working ? busyLabel : '刷新上次结果' }}
      </button>
      <button
        v-if="source"
        type="button"
        class="btn"
        :class="{ selected: selected === original }"
        :disabled="working || busy"
        @click="choose(original)"
      >
        <ImageIcon /> {{ selected === original ? '已选原照' : '直接用原照' }}
      </button>
    </div>

    <p v-if="pending && !working" class="pending-note">
      刷新只查询上次结果，不会再次生成或扣费。
      <button type="button" :disabled="busy" @click="remember(''); error = ''">结束查询</button>
    </p>
    <p v-if="error" class="portrait-error" role="alert"><CircleAlert /> <span>{{ error }}</span></p>
    <p class="fine-print">
      <Sparkles /> 生成定妆照会按所选图片模型计费，结果也会保存到图片生成记录。仅选用原照不会产生图片生成费用。
    </p>
  </section>
</template>

<style scoped>
.portrait,
.portrait * {
  box-sizing: border-box;
}
.portrait {
  --p: #d43278;
  --p-dark: #b72c67;
  --s: #6556bb;
  --ink: #29273e;
  --muted: #777387;
  --line: #e5e4ec;
  position: relative;
  display: flex;
  flex-direction: column;
  min-width: 0;
  padding: 24px;
  overflow: hidden;
  color: var(--ink);
  font: 14px Inter, "Microsoft YaHei", sans-serif;
  background: #fff;
  border: 1px solid var(--line);
  border-radius: 8px;
  box-shadow: 0 2px 6px rgb(41 39 62 / 3%);
}
.portrait::before {
  position: absolute;
  inset: 0 0 auto;
  height: 3px;
  background: linear-gradient(90deg, var(--p), var(--s));
  content: "";
  opacity: .85;
}
.card-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14px;
  margin-bottom: 18px;
}
.heading-copy {
  min-width: 0;
}
.step {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-bottom: 8px;
  color: var(--p-dark);
  font-size: 12px;
  font-weight: 700;
  letter-spacing: .04em;
}
.step svg {
  width: 15px;
  height: 15px;
}
h2 {
  margin: 0;
  font-size: 19px;
  font-weight: 650;
  line-height: 1.35;
}
.heading-copy p {
  max-width: 540px;
  margin: 6px 0 0;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.65;
}
.status-dot {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 6px;
  padding: 5px 9px;
  color: #777387;
  font-size: 12px;
  font-weight: 600;
  background: #f4f3f7;
  border-radius: 999px;
}
.status-dot::before {
  width: 6px;
  height: 6px;
  background: #aaa6b6;
  border-radius: 50%;
  content: "";
}
.status-dot.ready {
  color: #16805f;
  background: #e9f7f1;
}
.status-dot.ready::before {
  background: #16805f;
}
.photos {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}
.photos.single {
  grid-template-columns: 1fr;
}
.photo {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  min-width: 0;
  height: 220px;
  padding: 0;
  overflow: hidden;
  color: var(--ink);
  font: inherit;
  text-align: center;
  background: #f7f6fa;
  border: 1px dashed #c9c6d5;
  border-radius: 8px;
  cursor: pointer;
  transition: border-color .16s, box-shadow .16s;
}
.photo:hover {
  border-color: #cb76a0;
}
.photo.selected-photo {
  border: 1px solid var(--p);
  box-shadow: 0 0 0 2px #fce9f1;
}
.upload input {
  position: absolute;
  inset: 0;
  z-index: 2;
  width: 100%;
  height: 100%;
  opacity: 0;
  cursor: pointer;
}
.photo img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  background: #f2f0f6;
}
.upload-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 7px;
  padding: 18px;
}
.upload-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 44px;
  height: 44px;
  margin-bottom: 2px;
  color: var(--s);
  background: #eeebfb;
  border-radius: 50%;
}
.upload-icon svg {
  width: 21px;
  height: 21px;
}
.upload-empty strong {
  font-size: 14px;
  font-weight: 650;
}
.upload-empty small {
  color: var(--muted);
  font-size: 12px;
  line-height: 1.5;
}
.photo-kind,
.chosen-badge,
.replace {
  position: absolute;
  z-index: 1;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 4px 7px;
  color: #fff;
  font-size: 11px;
  font-weight: 600;
  line-height: 1;
  background: rgb(32 30 46 / 72%);
  border-radius: 4px;
  backdrop-filter: blur(6px);
}
.photo-kind {
  bottom: 9px;
  left: 9px;
}
.photo-kind svg,
.chosen-badge svg,
.replace svg {
  width: 12px;
  height: 12px;
}
.chosen-badge {
  top: 9px;
  right: 9px;
  background: var(--p);
}
.replace {
  right: 9px;
  bottom: 9px;
  margin: 0;
}
.result-photo {
  font: inherit;
}
.portrait-state {
  display: flex;
  align-items: center;
  gap: 11px;
  padding: 12px;
  margin-top: 12px;
  color: var(--ink);
  background: #f8f7fb;
  border: 1px solid #eceaf2;
  border-radius: 8px;
}
.portrait-state.ready {
  background: #f4fbf7;
  border-color: #d9eee5;
}
.state-icon {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  width: 32px;
  height: 32px;
  color: var(--s);
  background: #ece9fa;
  border-radius: 7px;
}
.portrait-state.ready .state-icon {
  color: #16805f;
  background: #e3f4ec;
}
.state-icon svg {
  width: 17px;
  height: 17px;
}
.portrait-state strong {
  display: block;
  font-size: 13px;
  font-weight: 650;
}
.portrait-state p {
  margin: 2px 0 0;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.5;
}
.download-result {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 4px;
  margin-left: auto;
  padding: 6px 8px;
  color: var(--s);
  font-size: 12px;
  font-weight: 600;
  text-decoration: none;
  border-radius: 6px;
}
.download-result:hover {
  color: #5142a6;
  background: #eeebfb;
}
.download-result svg {
  width: 14px;
  height: 14px;
}
.form-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  margin-top: 15px;
}
.field {
  display: grid;
  gap: 6px;
  min-width: 0;
  color: #4f4b61;
  font-size: 12px;
  font-weight: 600;
}
.field span {
  display: flex;
  align-items: center;
  gap: 5px;
}
.field small {
  color: #9995a8;
  font-weight: 400;
}
.field :deep(select),
.field input {
  width: 100%;
  min-width: 0;
  height: 38px;
  padding: 0 10px;
  color: #343143;
  font: 13px Inter, "Microsoft YaHei", sans-serif;
  background-color: #fff;
  border: 1px solid #dddbe5;
  border-radius: 6px;
  outline: none;
  transition: border-color .16s, box-shadow .16s;
}
.field input::placeholder {
  color: #a09cab;
}
.field :deep(select:focus),
.field input:focus {
  border-color: var(--s);
  box-shadow: 0 0 0 3px rgb(101 86 187 / 11%);
}
.scene {
  margin-top: 12px;
}
.portrait-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 16px;
}
.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 36px;
  padding: 8px 12px;
  color: #48445a;
  font: 600 13px Inter, "Microsoft YaHei", sans-serif;
  background: #fff;
  border: 1px solid #dfdde7;
  border-radius: 6px;
  cursor: pointer;
  transition: color .16s, background .16s, border-color .16s, box-shadow .16s;
}
.btn svg {
  width: 15px;
  height: 15px;
}
.btn:hover:not(:disabled) {
  color: var(--s);
  background: #f7f5fd;
  border-color: #c9c1e7;
}
.btn.primary {
  color: #fff;
  background: var(--p);
  border-color: var(--p);
  box-shadow: 0 3px 8px rgb(212 50 120 / 16%);
}
.btn.primary:hover:not(:disabled) {
  color: #fff;
  background: var(--p-dark);
  border-color: var(--p-dark);
}
.btn.primary.quiet {
  color: var(--p-dark);
  background: #fff5f9;
  border-color: #f3c4d7;
  box-shadow: none;
}
.btn.selected {
  color: var(--s);
  background: #f3f0fd;
  border-color: #cfc7ee;
}
.btn:disabled {
  cursor: not-allowed;
  opacity: .48;
}
.btn:focus-visible,
.photo:focus-visible {
  outline: 2px solid var(--s);
  outline-offset: 2px;
}
.pending-note,
.portrait-error,
.fine-print {
  margin: 11px 0 0;
  font-size: 12px;
  line-height: 1.6;
}
.pending-note {
  color: #75521b;
}
.pending-note button {
  padding: 2px 4px;
  color: var(--p-dark);
  font: inherit;
  font-weight: 600;
  background: none;
  border: 0;
  cursor: pointer;
}
.portrait-error {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  padding: 9px 10px;
  color: #a6293b;
  background: #fff1f3;
  border-radius: 6px;
}
.portrait-error svg {
  flex: none;
  width: 15px;
  height: 15px;
  margin-top: 2px;
}
.fine-print {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  padding-top: 12px;
  margin-top: auto;
  color: var(--muted);
  border-top: 1px solid #f0eef4;
}
.portrait-actions + .fine-print {
  margin-top: 16px;
}
.fine-print svg {
  flex: none;
  width: 14px;
  height: 14px;
  margin-top: 2px;
  color: var(--s);
}
.spin {
  animation: spin .9s linear infinite;
}
@keyframes spin {
  to { transform: rotate(360deg); }
}
@media (max-width: 480px) {
  .portrait {
    padding: 18px 16px;
  }
  .card-heading {
    gap: 8px;
  }
  .status-dot {
    padding: 5px 7px;
    font-size: 11px;
  }
  .photo {
    height: 196px;
  }
  .form-grid {
    grid-template-columns: 1fr;
  }
  .portrait-actions .btn {
    flex: 1 1 calc(50% - 4px);
  }
  .portrait-actions .btn.primary {
    flex-basis: 100%;
  }
}
@media (prefers-reduced-motion: reduce) {
  .photo,
  .btn,
  .field :deep(select),
  .field input {
    transition: none;
  }
  .spin {
    animation: none;
  }
}
</style>
