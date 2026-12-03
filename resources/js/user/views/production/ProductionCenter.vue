<script setup lang="ts">
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import SpeechComposer from './SpeechComposer.vue';

type Voice = { id: number; name: string; voice_id: string; model: string; kind: string; has_preview: boolean };
type Task = { id: number; status: string; text: string; error?: string; created_at: string };
const route = useRoute();
const isSpeech = computed(() => route.name === 'ProductionSpeech');
const voices = ref<Voice[]>([]), tasks = ref<Task[]>([]), models = ref<string[]>([]);
const configured = ref(false), loading = ref(false), message = ref(''), error = ref('');
const mode = ref('designed');
const audioSource = ref<'file' | 'url'>('file');
const audioFile = ref<File | null>(null);
const fileInputKey = ref(0);
const form = ref({ name: '', description: '', voice_id: '', model: '', audio_url: '', consent: false });
const speech = ref({ voice_id: '', text: '', rate: 1, volume: 50, instruction: '' });
let timer: ReturnType<typeof setTimeout> | undefined;

function fail(e: any, fallback: string) { error.value = e?.response?.data?.message || e?.message || fallback; }
async function refresh() {
  try {
    const [v, t] = await Promise.all([axios.get('/user/production/voices'), axios.get('/user/production/tasks')]);
    voices.value = v.data.data.items; models.value = v.data.data.models; configured.value = v.data.data.configured;
    tasks.value = t.data.data.items;
    if (!speech.value.voice_id && voices.value.length) speech.value.voice_id = String(voices.value[0].id);
    if (!form.value.model && models.value.length) form.value.model = models.value[0];
    clearTimeout(timer);
    if (tasks.value.some(t => ['queued', 'processing'].includes(t.status))) timer = setTimeout(refresh, 5000);
  } catch (e) { fail(e, '读取数据失败，请刷新重试。'); }
}
async function createVoice() {
  if (loading.value) return; loading.value = true; error.value = ''; message.value = '';
  try {
    let payload: FormData | Record<string, unknown> = { ...form.value, mode: mode.value };
    if (mode.value === 'cloned' && audioSource.value === 'file') {
      if (!audioFile.value) throw new Error('请选择参考音频文件。');
      if (audioFile.value.size > 10 * 1024 * 1024) throw new Error('参考音频不能超过 10 MB。');
      const data = new FormData();
      data.append('name', form.value.name); data.append('mode', 'cloned');
      data.append('audio_file', audioFile.value); data.append('consent', form.value.consent ? '1' : '0');
      payload = data;
    }
    const r = await axios.post('/user/production/voices', payload);
    if (r.data.status !== 'success') throw new Error(r.data.message);
    message.value = '音色已保存。'; form.value.name = ''; form.value.description = ''; form.value.voice_id = ''; form.value.audio_url = ''; form.value.consent = false; audioFile.value = null; fileInputKey.value++;
    await refresh();
  } catch (e) { fail(e, '保存失败，请检查服务商记录后再试。'); } finally { loading.value = false; }
}
async function archiveVoice(voice: Voice) {
  if (!confirm(`确定移除音色“${voice.name}”吗？`)) return;
  try { await axios.patch(`/user/production/voices/${voice.id}`, { active: false }); await refresh(); }
  catch (e) { fail(e, '移除失败。'); }
}
async function renameVoice(voice: Voice) {
  const name = prompt('音色名称', voice.name)?.trim();
  if (!name || name === voice.name) return;
  try { await axios.patch(`/user/production/voices/${voice.id}`, { name }); await refresh(); }
  catch (e) { fail(e, '重命名失败。'); }
}
async function generate() {
  if (loading.value) return; loading.value = true; error.value = ''; message.value = '';
  try {
    const r = await axios.post('/user/production/speech', { ...speech.value, request_key: crypto.randomUUID() });
    if (r.data.status !== 'success') throw new Error(r.data.message);
    message.value = '任务已提交，请在下方查看状态。'; await refresh();
  } catch (e) { fail(e, '提交失败，请先检查任务记录，避免重复提交。'); } finally { loading.value = false; }
}
watch(isSpeech, () => { error.value = ''; message.value = ''; });
onMounted(refresh); onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
  <main class="production">
    <p v-if="error" class="notice error" role="alert">{{ error }}</p><p v-if="message" class="notice success" role="status">{{ message }}</p>
    <p v-if="!configured" class="notice">请先在管理后台的 AI 接入配置中设置百炼语音合成服务。</p>
    <template v-if="!isSpeech">
      <p class="muted">AI+新媒体</p><h1>音色管理</h1>
      <section class="surface"><h2>添加音色</h2><p class="muted">优先使用声音设计创建原创音色。已有音色可填写 ID 导入；音色与模型、业务空间绑定，不能混用。</p>
        <form class="voice-form" @submit.prevent="createVoice">
          <label>音色名称<input v-model.trim="form.name" required maxlength="80"></label>
          <label>添加方式<select v-model="mode"><option value="designed">声音设计</option><option value="existing">已有音色／预置音色 ID</option><option value="cloned">声音复刻</option></select></label>
          <label v-if="mode==='designed'">声音描述<textarea v-model.trim="form.description" required minlength="5" maxlength="500" rows="3" placeholder="例如：温暖知性的成年女性，普通话标准，语速适中。"></textarea></label>
          <template v-if="mode==='existing'"><label>音色 ID<input v-model.trim="form.voice_id" required maxlength="250"></label><label>绑定模型<select v-model="form.model" required><option v-for="model in models" :key="model">{{ model }}</option></select></label><p class="muted">请填写该音色对应的模型，音色与模型需要匹配。</p></template>
          <template v-if="mode==='cloned'"><label>参考音频方式<select v-model="audioSource"><option value="file">上传音频文件</option><option value="url">使用音频链接</option></select></label><label v-if="audioSource==='file'">参考音频文件<input :key="fileInputKey" type="file" accept=".wav,.mp3,.m4a,audio/wav,audio/mpeg,audio/mp4" required @change="audioFile=($event.target as HTMLInputElement).files?.[0] || null"></label><label v-else>参考音频 URL<input v-model.trim="form.audio_url" type="url" required></label><p class="muted">支持 WAV、MP3、M4A，最大 10 MB；建议使用 10～20 秒清晰的单人录音。链接需为公网可访问的 HTTPS 地址。</p><label class="check"><input v-model="form.consent" type="checkbox" required>我拥有该声音的合法使用及复刻授权。</label></template>
          <div><button class="primary" :disabled="loading||!configured">{{ loading?'处理中…':'保存音色' }}</button></div>
        </form>
      </section>
      <section><h2>可用音色</h2><p v-if="!voices.length" class="muted">还没有音色，请先添加。</p><article v-for="voice in voices" :key="voice.id" class="surface"><div class="row"><div><h2>{{ voice.name }}</h2><p class="muted">音色 ID：{{ voice.voice_id }}</p></div><div class="actions"><button @click="renameVoice(voice)">重命名</button><button @click="archiveVoice(voice)">停用</button></div></div><audio v-if="voice.has_preview" controls preload="none" :src="`/user/production/voices/${voice.id}/preview`"></audio><router-link to="/ai/production/speech">前往声音合成试用</router-link></article></section>
    </template>
    <template v-else>
      <SpeechComposer :voices="voices" :form="speech" :busy="loading" :configured="configured" @submit="generate" />
      <div class="row"><h2>最近生成记录</h2><button @click="refresh">刷新状态</button></div><p v-if="!tasks.length" class="muted">暂无生成记录。</p>
      <article v-for="task in tasks" :key="task.id" class="task"><div class="row"><strong>任务 #{{ task.id }}</strong><span class="status">{{ {queued:'排队中',processing:'生成中',completed:'完成',failed:'失败'}[task.status] || task.status }}</span></div><small>{{ task.created_at?.replace('T',' ').slice(0,19) }}</small><p>{{ task.text }}</p><p v-if="task.error" class="error-text">{{ task.error }}</p><audio v-if="task.status==='completed'" controls preload="none" :src="`/user/production/tasks/${task.id}/audio`"></audio><a v-if="task.status==='completed'" :href="`/user/production/tasks/${task.id}/audio`" download>下载配音</a></article>
    </template>
  </main>
</template>

<style scoped>
.production{max-width:1100px;margin:auto;padding:32px 28px 70px;color:#29273e}h1{font-size:24px;margin:4px 0 18px}h2{font-size:18px;margin:0 0 16px}p{line-height:1.6;overflow-wrap:anywhere}.muted,small{color:#777387;font-size:13px}.surface,.task{padding:22px;border:1px solid #e5e7eb;border-radius:8px;background:#fff;margin:18px 0}.voice-form{display:grid;gap:16px;max-width:750px}.voice-form label{display:grid;gap:7px;font-size:14px;font-weight:600}input:not([type=checkbox]),select,textarea{box-sizing:border-box;width:100%;padding:10px;border:1px solid #d9dce3;border-radius:6px;font:inherit;background:white}textarea{resize:vertical}.check{display:flex!important;align-items:center;font-weight:400!important}.row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.actions{display:flex;gap:8px;flex-wrap:wrap}button{padding:9px 14px;border:1px solid #d9dce3;border-radius:6px;background:#fff;cursor:pointer;color:#343541}button:disabled{opacity:.5;cursor:not-allowed}.primary{background:#d43278;color:white;border:0}.notice{padding:10px 14px;background:#fff8e8;color:#795300;border-radius:6px;font-size:14px}.error{background:#fff1f1;color:#a02424}.success{background:#edf9f1;color:#22683a}.task p{white-space:pre-wrap}.task audio,.surface audio,.task video{display:block;max-width:100%;margin:12px 0}.task video{width:480px;max-height:480px;background:#111}.task a,.surface a{color:#b72c67}.status{padding:4px 9px;background:#f4f4f7;border-radius:4px;font-size:13px}.error-text{color:#a02424}input:focus,textarea:focus,select:focus,button:focus-visible{outline:2px solid #d43278;outline-offset:1px}@media(max-width:650px){.production{padding:24px 16px}.surface,.task{padding:16px}}
</style>
