<script setup lang="ts">
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';

type Voice = { id: number; name: string; voice_id: string; model: string; kind: string; has_preview: boolean };
type Task = { id: number; status: string; text: string; error?: string; created_at: string };
const route = useRoute();
const isSpeech = computed(() => route.name === 'ProductionSpeech');
const voices = ref<Voice[]>([]), tasks = ref<Task[]>([]), models = ref<string[]>([]);
const configured = ref(false), loading = ref(false), message = ref(''), error = ref('');
const mode = ref('designed');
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
    const r = await axios.post('/user/production/voices', { ...form.value, mode: mode.value });
    if (r.data.status !== 'success') throw new Error(r.data.message);
    message.value = '音色已保存。'; form.value.name = ''; form.value.description = ''; form.value.voice_id = ''; form.value.audio_url = ''; form.value.consent = false;
    await refresh();
  } catch (e) { fail(e, '保存失败，请检查服务商记录后再试。'); } finally { loading.value = false; }
}
async function archiveVoice(voice: Voice) {
  if (!confirm(`确定移除音色“${voice.name}”吗？`)) return;
  try { await axios.patch(`/user/production/voices/${voice.id}`, { active: false }); await refresh(); }
  catch (e) { fail(e, '移除失败。'); }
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
    <header><div><h1>{{ isSpeech ? '声音合成' : '音色管理' }}</h1><p>{{ isSpeech ? '选择音色，将文字转换为语音。' : '创建或导入音色，用于声音合成。' }}</p></div></header>
    <p v-if="!configured" class="notice">请先在管理后台的 AI 接入配置中设置百炼语音合成服务。</p>
    <p v-if="error" class="notice error" role="alert">{{ error }}</p><p v-if="message" class="notice success" role="status">{{ message }}</p>
    <div v-if="!isSpeech" class="columns">
      <section class="surface"><h2>添加音色</h2>
        <div class="tabs"><button v-for="option in [{id:'designed',name:'描述创建'},{id:'cloned',name:'声音克隆'},{id:'existing',name:'导入音色'}]" :key="option.id" :class="{selected:mode===option.id}" @click="mode=option.id">{{ option.name }}</button></div>
        <form @submit.prevent="createVoice">
          <label>音色名称<input v-model.trim="form.name" required maxlength="80" placeholder="例如：温柔女声"></label>
          <label v-if="mode==='designed'">声音描述<textarea v-model.trim="form.description" required minlength="5" maxlength="500" placeholder="描述声音的性别、年龄、音色和表达方式"></textarea></label>
          <template v-if="mode==='cloned'"><label>音频链接<input v-model.trim="form.audio_url" type="url" required placeholder="公网可访问的 HTTPS 音频链接"></label><label class="check"><input v-model="form.consent" type="checkbox" required>我已获得声音使用授权</label></template>
          <template v-if="mode==='existing'"><label>音色 ID<input v-model.trim="form.voice_id" required placeholder="服务商音色 ID"></label><label>绑定模型<select v-model="form.model" required><option v-for="model in models" :key="model">{{ model }}</option></select></label></template>
          <button class="primary" :disabled="loading || !configured">{{ loading ? '保存中…' : '保存音色' }}</button>
        </form>
      </section>
      <section class="surface"><h2>我的音色</h2><p v-if="!voices.length" class="empty">还没有音色，请先添加。</p>
        <div v-for="voice in voices" :key="voice.id" class="item"><div><strong>{{ voice.name }}</strong><p>{{ voice.model }} · {{ voice.voice_id }}</p><audio v-if="voice.has_preview" controls preload="none" :src="`/user/production/voices/${voice.id}/preview`"></audio></div><button class="quiet" @click="archiveVoice(voice)">移除</button></div>
      </section>
    </div>
    <div v-else class="columns"><section class="surface"><h2>生成语音</h2><form @submit.prevent="generate">
      <label>选择音色<select v-model="speech.voice_id" required><option value="" disabled>请先添加音色</option><option v-for="voice in voices" :key="voice.id" :value="String(voice.id)">{{ voice.name }}</option></select></label>
      <label>合成文字<textarea v-model.trim="speech.text" required maxlength="3000" rows="8" placeholder="输入需要合成的文字"></textarea><small>{{ speech.text.length }} / 3000</small></label>
      <div class="fields"><label>语速（0.5–2）<input v-model.number="speech.rate" type="number" min="0.5" max="2" step="0.1"></label><label>音量（0–100）<input v-model.number="speech.volume" type="number" min="0" max="100"></label></div>
      <label>语音指令（选填）<input v-model.trim="speech.instruction" maxlength="100" placeholder="例如：语气轻快"></label>
      <p class="hint">直接使用已配置的服务商，不扣除工作台余额。</p><button class="primary" :disabled="loading || !configured || !voices.length">{{ loading ? '提交中…' : '生成语音' }}</button>
    </form></section><section class="surface"><h2>生成记录</h2><p v-if="!tasks.length" class="empty">暂无生成记录。</p>
      <div v-for="task in tasks" :key="task.id" class="task"><div class="task-head"><strong>{{ {queued:'排队中',processing:'生成中',completed:'已完成',failed:'失败'}[task.status] || task.status }}</strong><small>{{ task.created_at?.replace('T',' ').slice(0,19) }}</small></div><p class="task-text">{{ task.text }}</p><p v-if="task.error" class="error-text">{{ task.error }}</p><audio v-if="task.status==='completed'" controls preload="none" :src="`/user/production/tasks/${task.id}/audio`"></audio><a v-if="task.status==='completed'" :href="`/user/production/tasks/${task.id}/audio`" download>下载音频</a></div>
    </section></div>
  </main>
</template>

<style scoped>
.production{max-width:1400px;margin:auto;padding:28px;color:#252735}h1{font-size:24px;margin:0 0 8px}header p,.hint,.item p,.empty{color:#686d7b;font-size:14px}header{margin-bottom:22px}.columns{display:grid;grid-template-columns:minmax(320px,0.9fr) minmax(360px,1.1fr);gap:18px;align-items:start}.surface{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:20px;min-width:0}h2{font-size:17px;margin:0 0 18px}.tabs{display:flex;gap:8px;margin-bottom:18px}.tabs button,.quiet{background:#fff;border:1px solid #d9dce3;color:#414553;border-radius:6px;padding:8px 12px;cursor:pointer}.tabs .selected{color:#be286b;border-color:#d43278;background:#fff5f9}form{display:grid;gap:15px}label{display:grid;gap:7px;font-size:14px;font-weight:600}input,select,textarea{width:100%;box-sizing:border-box;border:1px solid #d9dce3;border-radius:6px;padding:10px;font:inherit;font-weight:400;background:white}textarea{resize:vertical;min-height:100px}input:focus,textarea:focus,select:focus,button:focus-visible{outline:2px solid #d43278;outline-offset:1px}.check{display:flex;align-items:center;font-weight:400}.check input{width:auto}.primary{background:#d43278;color:white;border:0;border-radius:6px;padding:10px 18px;font-weight:600;cursor:pointer;justify-self:start}.primary:disabled{opacity:.5;cursor:not-allowed}.fields{display:grid;grid-template-columns:1fr 1fr;gap:12px}.notice{padding:10px 14px;background:#fff8e8;color:#795300;border-radius:6px;font-size:14px}.error{background:#fff1f1;color:#a02424}.success{background:#edf9f1;color:#22683a}.item,.task{border-top:1px solid #eceef1;padding:16px 0}.item{display:flex;justify-content:space-between;gap:12px;align-items:start}.item p{overflow-wrap:anywhere}.item audio,.task audio{max-width:100%;height:36px}.task-head{display:flex;justify-content:space-between;gap:10px}.task-head small,small{color:#777}.task-text{white-space:pre-wrap;overflow-wrap:anywhere;font-size:14px}.error-text{color:#aa3030;font-size:14px}.task a{display:inline-block;color:#bb286a;margin-left:10px;font-size:14px}.hint{margin:0}@media(max-width:900px){.columns{grid-template-columns:1fr}}@media(max-width:480px){.production{padding:16px}.surface{padding:16px}.tabs{flex-wrap:wrap}.fields{grid-template-columns:1fr}.task-head{flex-direction:column}}
</style>
