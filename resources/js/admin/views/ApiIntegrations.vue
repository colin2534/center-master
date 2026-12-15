<script setup lang="ts">
import axios from 'axios'
import { onMounted, ref } from 'vue'
import { ChevronDown, Plus, RefreshCw, Save, Star, Trash2 } from 'lucide-vue-next'

type Provider = {
  id?: number; category: string; name: string; provider: string; base_url: string;
  api_key: string | null; has_api_key?: boolean; model: string; model_label?: string;
  workspace_id?: string; endpoint_path?: string; enabled: boolean; is_default: boolean;
}
const categories = ref<Array<{ value: string; label: string }>>([])
const groups = ref<Record<string, Provider[]>>({})
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const message = ref('')
const adapters = [
  ['apifan', 'APIFAN / OpenAI 兼容'], ['openai_compatible', '其他 OpenAI 兼容'],
  ['deepseek', 'DeepSeek 官方'], ['minimax', 'MiniMax 官方'], ['toapis', 'ToAPIs'],
  ['aliyun', '阿里云百炼'], ['fish_audio', 'Fish Audio'], ['h3_comfy', '本机 ComfyUI H3'], ['fenglang', '丰浪'], ['runninghub', 'RunningHub'], ['everyinfra', 'EveryInfra'],
]
function failure(e: any) {
  error.value = Object.values(e.response?.data?.errors || {}).flat().join('；') || e.response?.data?.message || '操作失败，请稍后重试。'
}
async function load() {
  loading.value = true; error.value = ''
  try {
    const { data } = await axios.get('/api/admin/api-integrations')
    categories.value = data.data.categories; groups.value = data.data.groups
  } catch (e) { failure(e) } finally { loading.value = false }
}
function add(category: string) {
  const provider = ({ chat: 'apifan', vision: 'apifan', image: 'openai_compatible', asr: 'aliyun', audio: 'aliyun', voice_clone: 'aliyun', avatar: 'runninghub', local_avatar: 'h3_comfy', video_local: 'h3_comfy', video_cloud: 'fenglang', social_data: 'everyinfra' } as Record<string, string>)[category]
  groups.value[category].push({ category, name: '', provider, base_url: '', api_key: '', model: '', model_label: '', enabled: false, is_default: false })
}
async function save(item: Provider, makeDefault = false) {
  busy.value = true; error.value = ''; message.value = ''
  try {
    const body = { ...item, is_default: makeDefault || item.is_default }
    const { data } = item.id
      ? await axios.patch(`/api/admin/api-integrations/${item.id}`, body)
      : await axios.post('/api/admin/api-integrations', body)
    groups.value = data.data.groups; message.value = '已保存。新任务使用本类默认接入，已有任务不受影响。'
  } catch (e) { failure(e) } finally { busy.value = false }
}
async function remove(item: Provider) {
  if (!item.id) { groups.value[item.category] = groups.value[item.category].filter(x => x !== item); return }
  if (!window.confirm(`删除接入“${item.name}”？不会删除历史任务或素材。`)) return
  busy.value = true; error.value = ''; message.value = ''
  try {
    const { data } = await axios.delete(`/api/admin/api-integrations/${item.id}`)
    groups.value = data.data.groups; message.value = '接入已删除。'
  } catch (e) { failure(e) } finally { busy.value = false }
}
onMounted(load)
</script>

<template>
  <main class="ai-settings">
    <header class="page-head"><div><h1>AI 接入管理</h1><p>按能力独立配置默认服务商。显示名称仅用于界面，请求使用接口模型 ID。</p></div><button :disabled="loading || busy" @click="load"><RefreshCw :size="16" />刷新</button></header>
    <p v-if="error" role="alert" class="notice error">{{ error }}</p>
    <p v-if="message" role="status" class="notice success">{{ message }}</p>
    <p v-if="loading" role="status">正在加载配置…</p>
    <template v-else>
      <details v-for="category in categories" :key="category.value" class="category" open>
        <summary><ChevronDown :size="18" /><strong>{{ category.label }}</strong><span class="default-label">{{ groups[category.value]?.find(x => x.is_default && x.enabled)?.name || '未配置默认接入' }}</span></summary>
        <div class="category-body">
          <p v-if="!groups[category.value]?.length" class="empty">尚无服务商，请添加接入。不会自动使用旧配置。</p>
          <form v-for="(item, index) in groups[category.value]" :key="item.id || `new-${index}`" class="provider" @submit.prevent="save(item)">
            <div class="provider-head"><strong>{{ item.name || '新服务商' }}</strong><span v-if="item.is_default" class="badge">本类默认</span><label class="toggle"><input v-model="item.enabled" type="checkbox" :disabled="item.is_default || busy" />启用</label></div>
            <div class="fields">
              <label>服务商名称<input v-model="item.name" required maxlength="80" :disabled="busy" /></label>
              <label>接口类型<select v-model="item.provider" :disabled="busy"><option v-for="[value, label] in adapters" :key="value" :value="value">{{ label }}</option></select></label>
              <label class="wide">Base URL<input v-model="item.base_url" type="url" required placeholder="https://…/v1" :disabled="busy" /></label>
              <label class="wide">API Key<input v-model="item.api_key" type="password" autocomplete="new-password" :placeholder="item.has_api_key ? '已配置，留空保留原密钥' : '输入密钥（仅加密保存在服务端）'" :disabled="busy" /></label>
              <label>默认模型显示名称<input v-model="item.model_label" placeholder="仅用于界面展示" :disabled="busy" /></label>
              <label>接口模型 ID<input v-model="item.model" required maxlength="160" placeholder="精确填写，保留大小写" :disabled="busy" /></label>
              <label v-if="item.category === 'asr'">业务空间 ID<input v-model="item.workspace_id" :disabled="busy" /></label>
            </div>
            <details class="advanced"><summary>接口路径（可选）</summary><label>请求路径<input v-model="item.endpoint_path" placeholder="例如 /chat/completions" :disabled="busy" /></label></details>
            <footer><button type="submit" class="primary" :disabled="busy"><Save :size="15" />{{ busy ? '处理中…' : '保存' }}</button><button v-if="!item.is_default" type="button" :disabled="busy || !item.enabled" @click="save(item, true)"><Star :size="15" />保存并设为默认</button><button type="button" class="danger" :disabled="busy || item.is_default" @click="remove(item)"><Trash2 :size="15" />删除</button></footer>
          </form>
          <button :disabled="busy" @click="add(category.value)"><Plus :size="16" />添加服务商</button>
        </div>
      </details>
    </template>
  </main>
</template>

<style scoped>
.ai-settings{max-width:1120px;margin:auto;padding:24px;color:#102a31;font-size:14px}.page-head,.provider-head,footer{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.page-head{justify-content:space-between;margin-bottom:20px}h1{font-size:24px;margin:0 0 8px}p{color:#60767b;margin:6px 0}.category{border:1px solid #d6e4e6;border-radius:8px;background:#fbfdfd;margin-bottom:14px}.category>summary{display:flex;align-items:center;gap:10px;padding:16px;cursor:pointer;list-style:none;background:#eaf2f3;border-radius:8px}.default-label{margin-left:auto;color:#60767b;overflow-wrap:anywhere}.category-body{padding:16px}.provider{padding:0 0 20px;margin:0 0 20px;border-bottom:1px solid #d6e4e6;min-width:0}.provider-head{margin-bottom:14px}.toggle{margin-left:auto;display:flex;gap:6px;align-items:center}.badge{font-size:12px;background:#d9f0f2;color:#066c77;padding:3px 8px;border-radius:4px}.fields{display:grid;grid-template-columns:1fr 1fr;gap:14px}.wide{grid-column:1/-1}label{display:flex;flex-direction:column;gap:6px;min-width:0}input:not([type=checkbox]),select{width:100%;min-width:0;box-sizing:border-box;border:1px solid #c4d6d9;border-radius:6px;padding:9px 10px;background:#fff;color:#102a31;font:inherit}input:focus,select:focus{outline:2px solid #d9f0f2;border-color:#087f8c}.advanced{margin:14px 0;color:#60767b}.advanced summary{cursor:pointer;margin-bottom:8px}button{display:inline-flex;justify-content:center;align-items:center;gap:6px;border:1px solid #c4d6d9;border-radius:6px;background:#fff;padding:8px 12px;font:inherit;color:#102a31;cursor:pointer}button:disabled{opacity:.5;cursor:not-allowed}.primary{background:#087f8c;color:#fff;border-color:#087f8c}.danger{color:#b93838;margin-left:auto}.notice{padding:12px;border-radius:6px;margin-bottom:14px;overflow-wrap:anywhere}.error{color:#b93838;background:#fff0f0}.success{color:#16805f;background:#e9f7f0}.empty{margin-bottom:14px}@media(max-width:760px){.ai-settings{padding:14px}.fields{grid-template-columns:1fr}.wide{grid-column:auto}.default-label{margin-left:28px;width:100%}.category>summary{flex-wrap:wrap}.category-body{padding:12px}footer{gap:8px}footer button{flex:1}.danger{margin-left:0}h1{font-size:22px}}
</style>
