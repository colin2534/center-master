<script setup lang="ts">
import axios from 'axios'
import { computed, onMounted, reactive, ref } from 'vue'
import { CheckCircle2, Pencil, PlugZap, RefreshCw, Save, Search, Star, Trash2 } from 'lucide-vue-next'

type CategoryKey = 'chat' | 'image' | 'video' | 'audio'

type Category = {
  value: CategoryKey
  label: string
}

type ApiIntegration = {
  id: number
  category: CategoryKey
  name: string
  provider: string
  base_url: string
  api_key: null
  api_key_masked: string
  model: string
  models: Array<{ id: number; model: string; upstream_model: string; enabled: boolean; is_default: boolean }>
  endpoint_path?: string | null
  enabled: boolean
  is_default: boolean
  notes?: string | null
}

const categories = ref<Category[]>([
  { value: 'chat', label: 'Chat / 文本' },
  { value: 'image', label: '图像' },
  { value: 'video', label: '视频' },
  { value: 'audio', label: '音频' },
])
const activeCategory = ref<CategoryKey>('chat')
const activeIntegrationId = ref(0)
const groups = ref<Record<CategoryKey, ApiIntegration[]>>({
  chat: [],
  image: [],
  video: [],
  audio: [],
})
const loading = ref(false)
const saving = ref(false)
const discovering = ref(false)
const discoveredModels = ref<string[]>([])
const message = ref('')
const error = ref('')

const form = reactive({
  id: 0,
  category: 'chat' as CategoryKey,
  name: '',
  provider: '',
  base_url: '',
  api_key: '',
  model: '',
  model_lines: '',
  endpoint_path: '',
  enabled: true,
  is_default: false,
  notes: '',
})

const currentItems = computed(() => groups.value[activeCategory.value] || [])
const currentIntegration = computed(() => currentItems.value.find((item) => item.id === activeIntegrationId.value) || currentItems.value[0] || null)
const activeLabel = computed(() => categories.value.find((item) => item.value === activeCategory.value)?.label || activeCategory.value)

const blankForm = (category: CategoryKey) => ({
  id: 0,
  category,
  name: '',
  provider: '',
  base_url: '',
  api_key: '',
  model: '',
  model_lines: '',
  endpoint_path: '',
  enabled: true,
  is_default: false,
  notes: '',
})

const assignForm = (data: ReturnType<typeof blankForm>) => {
  Object.assign(form, data)
  discoveredModels.value = data.model_lines ? data.model_lines.split(/\r?\n/).map((line) => line.split('=')[0].trim()).filter(Boolean) : []
}

const normalizeGroups = (raw: any): Record<CategoryKey, ApiIntegration[]> => ({
  chat: Array.isArray(raw?.chat) ? raw.chat : [],
  image: Array.isArray(raw?.image) ? raw.image : [],
  video: Array.isArray(raw?.video) ? raw.video : [],
  audio: Array.isArray(raw?.audio) ? raw.audio : [],
})

const showMessage = (text: string) => {
  message.value = text
  window.setTimeout(() => {
    if (message.value === text) message.value = ''
  }, 2200)
}

const loadSettings = async () => {
  loading.value = true
  error.value = ''
  try {
    const res = await axios.get('/api/admin/api-integrations')
    if (Array.isArray(res.data?.data?.categories)) {
      categories.value = res.data.data.categories
    }
    groups.value = normalizeGroups(res.data?.data?.groups)
    if (!currentItems.value.some((item) => item.id === activeIntegrationId.value)) {
      activeIntegrationId.value = currentItems.value[0]?.id || 0
    }
    if (!form.id) assignForm(blankForm(activeCategory.value))
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '加载失败'
  } finally {
    loading.value = false
  }
}

const switchCategory = (category: CategoryKey) => {
  activeCategory.value = category
  activeIntegrationId.value = groups.value[category]?.[0]?.id || 0
  assignForm(blankForm(category))
}

const editItem = (item: ApiIntegration) => {
  activeCategory.value = item.category
  activeIntegrationId.value = item.id
  assignForm({
    id: item.id,
    category: item.category,
    name: item.name,
    provider: item.provider,
    base_url: item.base_url,
    api_key: '',
    model: item.model,
    model_lines: (item.models || []).map((model) => model.upstream_model === model.model ? model.model : `${model.model} = ${model.upstream_model}`).join('\n'),
    endpoint_path: item.endpoint_path || '',
    enabled: item.enabled,
    is_default: item.is_default,
    notes: item.notes || '',
  })
}

const payload = () => {
  const models = form.model_lines.split(/\r?\n|,/).map((line) => line.trim()).filter(Boolean).map((line) => {
    const [model, upstream] = line.split('=').map((part) => part.trim())
    const current = currentItems.value.find((item: ApiIntegration) => item.id === form.id)
    const previous = current?.models.find((item) => item.model === model)
    return { model, upstream_model: upstream || model, enabled: true, is_default: previous?.is_default || false }
  })
  const data: Record<string, unknown> = {
    category: form.category,
    name: form.name,
    provider: form.provider,
    base_url: form.base_url,
    model: models[0]?.model || form.model,
    models,
    endpoint_path: form.endpoint_path || null,
    enabled: form.enabled,
    is_default: form.is_default,
    notes: form.notes || null,
  }

  if (form.api_key.trim() !== '') {
    data.api_key = form.api_key.trim()
  }

  return data
}

const selectedModelNames = computed(() => new Set(form.model_lines.split(/\r?\n|,/).map((line) => line.split('=')[0].trim()).filter(Boolean)))

const toggleDiscoveredModel = (model: string, checked: boolean) => {
  const selected = new Set(selectedModelNames.value)
  if (checked) selected.add(model)
  else selected.delete(model)
  form.model_lines = Array.from(selected).join('\n')
}

const discoverModels = async () => {
  discovering.value = true
  error.value = ''
  try {
    const res = await axios.post('/api/admin/api-integrations/discover-models', {
      integration_id: form.id || null,
      base_url: form.base_url,
      api_key: form.api_key || null,
    })
    discoveredModels.value = res.data?.data?.models || []
    showMessage(`读取到 ${discoveredModels.value.length} 个模型，请勾选需要开放的模型`)
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '读取模型失败'
  } finally {
    discovering.value = false
  }
}

const saveItem = async () => {
  saving.value = true
  error.value = ''
  try {
    const res = form.id
      ? await axios.patch(`/api/admin/api-integrations/${form.id}`, payload())
      : await axios.post('/api/admin/api-integrations', payload())

    groups.value = normalizeGroups(res.data?.data?.groups)
    activeIntegrationId.value = res.data?.data?.integration?.id || currentItems.value[0]?.id || 0
    assignForm(blankForm(activeCategory.value))
    showMessage('API 接入配置已保存')
  } catch (e: any) {
    const validation = e?.response?.data?.errors
    if (validation) {
      error.value = Object.values(validation).reduce<string[]>((items, item) => {
        return items.concat(Array.isArray(item) ? item.map(String) : [String(item)])
      }, []).join('；')
    } else {
      error.value = e?.response?.data?.message || e?.message || '保存失败'
    }
  } finally {
    saving.value = false
  }
}

const setDefault = async (item: ApiIntegration) => {
  if (item.is_default) return
  error.value = ''
  try {
    const res = await axios.patch(`/api/admin/api-integrations/${item.id}/default`)
    groups.value = normalizeGroups(res.data?.data?.groups)
    showMessage('默认接入已更新')
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '设置默认失败'
  }
}

const setDefaultModel = async (model: ApiIntegration['models'][number]) => {
  if (model.is_default) return
  error.value = ''
  try {
    const res = await axios.patch(`/api/admin/api-integration-models/${model.id}/default`)
    groups.value = normalizeGroups(res.data?.data?.groups)
    showMessage(`${model.model} 默认供应商已更新`)
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '设置默认失败'
  }
}

const toggleModelEnabled = async (model: ApiIntegration['models'][number], enabled: boolean) => {
  error.value = ''
  try {
    const res = await axios.patch(`/api/admin/api-integration-models/${model.id}`, { enabled })
    groups.value = normalizeGroups(res.data?.data?.groups)
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '更新模型状态失败'
  }
}

const deleteItem = async (item: ApiIntegration) => {
  if (item.is_default) {
    error.value = '默认接入不能删除，请先设置同类其他接入为默认。'
    return
  }
  if (!confirm(`确认删除 ${item.name}？`)) return

  error.value = ''
  try {
    const res = await axios.delete(`/api/admin/api-integrations/${item.id}`)
    groups.value = normalizeGroups(res.data?.data?.groups)
    if (form.id === item.id) assignForm(blankForm(activeCategory.value))
    showMessage('API 接入已删除')
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '删除失败'
  }
}

onMounted(loadSettings)
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">模型中转管理</h1>
        <p class="mt-1 text-sm text-gray-500">每家供应商只配置一次地址和密钥，再登记其提供的模型；同名模型只能选择一家作为默认通道。</p>
      </div>
      <button
        class="inline-flex items-center justify-center gap-2 rounded-lg border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700"
        :disabled="loading || saving"
        @click="loadSettings"
      >
        <RefreshCw :size="17" :class="{ 'animate-spin': loading }" /> 刷新
      </button>
    </header>

    <p v-if="message" class="rounded-xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ message }}</p>
    <p v-if="error" class="rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{{ error }}</p>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_420px]">
      <section class="min-w-0 space-y-5">
        <article v-for="category in categories" :key="category.value" class="overflow-hidden rounded-xl bg-white shadow-sm">
          <header class="flex items-center justify-between border-b border-gray-100 p-5"><div><strong>{{ category.label }}</strong><div class="mt-1 text-xs text-gray-400">{{ groups[category.value]?.length || 0 }} 家供应商</div></div><button class="inline-flex items-center gap-2 rounded-lg bg-gray-900 px-3 py-2 text-xs font-semibold text-white" @click="switchCategory(category.value);assignForm(blankForm(category.value))"><PlugZap :size="15"/>新增</button></header>
          <div class="grid gap-3 p-5 sm:grid-cols-2">
            <div v-for="item in groups[category.value]" :key="item.id" class="border border-gray-200 p-4">
              <div class="flex items-center justify-between gap-3"><strong>{{ item.name }}</strong><button class="text-xs font-semibold text-blue-600" @click="editItem(item)"><Pencil :size="14" class="inline"/> 编辑</button></div>
              <div class="mt-3 flex flex-wrap gap-2"><button v-for="model in item.models" :key="model.id" class="border border-gray-200 px-2 py-1 font-mono text-xs" @click="editItem(item)">{{ model.model }}</button></div>
            </div>
            <div v-if="!groups[category.value]?.length" class="border border-dashed border-gray-200 p-7 text-center text-sm text-gray-400">暂无接入</div>
          </div>
        </article>
      </section>

      <aside class="rounded-xl bg-white p-5 shadow-sm">
        <div class="mb-4 font-semibold text-gray-900">{{ form.id ? '编辑接入' : '新增接入' }}</div>
        <div class="space-y-4">
          <label class="block text-sm">
            <span class="mb-1 block text-gray-500">类别</span>
            <select v-model="form.category" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400">
              <option v-for="category in categories" :key="category.value" :value="category.value">{{ category.label }}</option>
            </select>
          </label>
          <label class="block text-sm">
            <span class="mb-1 block text-gray-500">名称</span>
            <input v-model="form.name" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" placeholder="例如 OpenLux 国际站" />
          </label>
          <div>
            <label class="block text-sm">
              <span class="mb-1 block text-gray-500">供应商</span>
              <input v-model="form.provider" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" placeholder="openlux" />
            </label>
          </div>
          <label class="block text-sm">
            <span class="mb-1 block text-gray-500">提供的模型（每行一个）</span>
            <button class="mb-3 inline-flex w-full items-center justify-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2.5 font-semibold text-blue-700 disabled:opacity-50" :disabled="discovering || !form.base_url" @click="discoverModels">
              <Search :size="16" /> {{ discovering ? '正在读取模型' : '读取该中转支持的模型' }}
            </button>
            <div v-if="discoveredModels.length" class="max-h-64 space-y-1 overflow-y-auto rounded-lg border border-gray-200 p-2">
              <label v-for="model in discoveredModels" :key="model" class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-2 font-mono text-xs hover:bg-gray-50">
                <input type="checkbox" :checked="selectedModelNames.has(model)" @change="toggleDiscoveredModel(model, ($event.target as HTMLInputElement).checked)" />
                <span class="min-w-0 break-all">{{ model }}</span>
              </label>
            </div>
            <div v-else class="rounded-lg border border-dashed border-gray-200 p-4 text-center text-xs text-gray-400">填写地址和密钥后点击读取，无需手工录入模型名。</div>
            <small class="mt-2 block text-gray-400">已选择 {{ selectedModelNames.size }} 个；保存后在左侧为重合模型勾选默认供应商。</small>
          </label>
          <label class="block text-sm">
            <span class="mb-1 block text-gray-500">Base URL</span>
            <input v-model="form.base_url" class="w-full rounded-lg border border-gray-200 px-3 py-2 font-mono text-sm outline-none focus:border-blue-400" placeholder="https://example.com/v1" />
          </label>
          <label class="block text-sm">
            <span class="mb-1 block text-gray-500">API Key</span>
            <input v-model="form.api_key" class="w-full rounded-lg border border-gray-200 px-3 py-2 font-mono text-sm outline-none focus:border-blue-400" :placeholder="form.id ? '留空不修改原密钥' : '填入上游 API Key'" />
          </label>
          <label class="block text-sm">
            <span class="mb-1 block text-gray-500">接口路径</span>
            <input v-model="form.endpoint_path" class="w-full rounded-lg border border-gray-200 px-3 py-2 font-mono text-sm outline-none focus:border-blue-400" placeholder="/chat/completions" />
          </label>
          <label class="block text-sm">
            <span class="mb-1 block text-gray-500">备注</span>
            <textarea v-model="form.notes" rows="3" class="w-full resize-none rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" placeholder="用途、价格、稳定性等内部备注"></textarea>
          </label>
          <div class="flex flex-wrap gap-4 text-sm">
            <label class="inline-flex items-center gap-2">
              <input v-model="form.enabled" type="checkbox" />
              启用
            </label>
          </div>
          <button
            class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:bg-gray-300"
            :disabled="saving"
            @click="saveItem"
          >
            <Save :size="17" /> {{ saving ? '保存中' : '保存配置' }}
          </button>
        </div>
      </aside>
    </div>
  </div>
</template>
