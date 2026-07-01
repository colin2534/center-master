<script setup lang="ts">
import axios from 'axios'
import { computed, onMounted, reactive, ref } from 'vue'
import { CheckCircle2, Pencil, PlugZap, RefreshCw, Save, Star, Trash2 } from 'lucide-vue-next'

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
const groups = ref<Record<CategoryKey, ApiIntegration[]>>({
  chat: [],
  image: [],
  video: [],
  audio: [],
})
const loading = ref(false)
const saving = ref(false)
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
  endpoint_path: '',
  enabled: true,
  is_default: false,
  notes: '',
})

const currentItems = computed(() => groups.value[activeCategory.value] || [])
const activeLabel = computed(() => categories.value.find((item) => item.value === activeCategory.value)?.label || activeCategory.value)

const blankForm = (category: CategoryKey) => ({
  id: 0,
  category,
  name: '',
  provider: '',
  base_url: '',
  api_key: '',
  model: '',
  endpoint_path: '',
  enabled: true,
  is_default: false,
  notes: '',
})

const assignForm = (data: ReturnType<typeof blankForm>) => {
  Object.assign(form, data)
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
    if (!form.id) assignForm(blankForm(activeCategory.value))
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '加载失败'
  } finally {
    loading.value = false
  }
}

const switchCategory = (category: CategoryKey) => {
  activeCategory.value = category
  assignForm(blankForm(category))
}

const editItem = (item: ApiIntegration) => {
  assignForm({
    id: item.id,
    category: item.category,
    name: item.name,
    provider: item.provider,
    base_url: item.base_url,
    api_key: '',
    model: item.model,
    endpoint_path: item.endpoint_path || '',
    enabled: item.enabled,
    is_default: item.is_default,
    notes: item.notes || '',
  })
}

const payload = () => {
  const data: Record<string, unknown> = {
    category: form.category,
    name: form.name,
    provider: form.provider,
    base_url: form.base_url,
    model: form.model,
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

const saveItem = async () => {
  saving.value = true
  error.value = ''
  try {
    const res = form.id
      ? await axios.patch(`/api/admin/api-integrations/${form.id}`, payload())
      : await axios.post('/api/admin/api-integrations', payload())

    groups.value = normalizeGroups(res.data?.data?.groups)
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
        <h1 class="text-2xl font-bold text-gray-900">API 接入管理</h1>
        <p class="mt-1 text-sm text-gray-500">管理 Chat、图像、视频、音频四类上游 API。每一类必须保留一个默认接入。</p>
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

    <section class="flex flex-wrap gap-2 rounded-xl bg-white p-2 shadow-sm">
      <button
        v-for="category in categories"
        :key="category.value"
        class="rounded-lg px-4 py-2 text-sm font-semibold transition"
        :class="activeCategory === category.value ? 'bg-gray-900 text-white' : 'text-gray-500 hover:bg-gray-50 hover:text-gray-900'"
        @click="switchCategory(category.value)"
      >
        {{ category.label }}
      </button>
    </section>

    <div class="grid gap-6 xl:grid-cols-[1fr_420px]">
      <section class="overflow-hidden rounded-xl bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-gray-100 p-5">
          <div>
            <div class="font-semibold text-gray-900">{{ activeLabel }} 接入</div>
            <div class="mt-1 text-xs text-gray-500">密钥只显示掩码；编辑时留空表示不修改原密钥。</div>
          </div>
          <button class="inline-flex items-center gap-2 rounded-lg bg-gray-900 px-3 py-2 text-xs font-semibold text-white" @click="assignForm(blankForm(activeCategory))">
            <PlugZap :size="15" /> 新增
          </button>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full min-w-[980px] text-left text-sm">
            <thead class="bg-gray-50 text-xs text-gray-500">
              <tr>
                <th class="px-5 py-3">名称</th>
                <th class="px-5 py-3">供应商</th>
                <th class="px-5 py-3">模型</th>
                <th class="px-5 py-3">Base URL</th>
                <th class="px-5 py-3">Key</th>
                <th class="px-5 py-3">状态</th>
                <th class="px-5 py-3">操作</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="item in currentItems" :key="item.id">
                <td class="px-5 py-4">
                  <div class="flex items-center gap-2 font-semibold text-gray-900">
                    {{ item.name }}
                    <span v-if="item.is_default" class="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2 py-0.5 text-xs text-blue-700">
                      <Star :size="12" /> 默认
                    </span>
                  </div>
                  <div v-if="item.endpoint_path" class="mt-1 font-mono text-xs text-gray-400">{{ item.endpoint_path }}</div>
                </td>
                <td class="px-5 py-4">{{ item.provider }}</td>
                <td class="px-5 py-4 font-mono">{{ item.model }}</td>
                <td class="max-w-[260px] truncate px-5 py-4 font-mono text-xs text-gray-500">{{ item.base_url }}</td>
                <td class="px-5 py-4 font-mono text-xs text-gray-500">{{ item.api_key_masked || '未配置' }}</td>
                <td class="px-5 py-4">
                  <span class="rounded-full px-2 py-1 text-xs font-semibold" :class="item.enabled ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500'">
                    {{ item.enabled ? '启用' : '停用' }}
                  </span>
                </td>
                <td class="px-5 py-4">
                  <div class="flex flex-wrap gap-2">
                    <button class="inline-flex items-center gap-1 rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-semibold" @click="editItem(item)">
                      <Pencil :size="14" /> 编辑
                    </button>
                    <button class="inline-flex items-center gap-1 rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-semibold disabled:opacity-40" :disabled="item.is_default || !item.enabled" @click="setDefault(item)">
                      <CheckCircle2 :size="14" /> 设默认
                    </button>
                    <button class="inline-flex items-center gap-1 rounded-lg border border-red-100 px-3 py-1.5 text-xs font-semibold text-red-600 disabled:opacity-40" :disabled="item.is_default" @click="deleteItem(item)">
                      <Trash2 :size="14" /> 删除
                    </button>
                  </div>
                </td>
              </tr>
              <tr v-if="!currentItems.length && !loading">
                <td colspan="7" class="px-5 py-10 text-center text-gray-400">暂无接入配置。</td>
              </tr>
            </tbody>
          </table>
        </div>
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
            <input v-model="form.name" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" placeholder="例如 Yunwu GPT Image 2" />
          </label>
          <div class="grid grid-cols-2 gap-3">
            <label class="block text-sm">
              <span class="mb-1 block text-gray-500">供应商</span>
              <input v-model="form.provider" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" placeholder="yunwu" />
            </label>
            <label class="block text-sm">
              <span class="mb-1 block text-gray-500">模型</span>
              <input v-model="form.model" class="w-full rounded-lg border border-gray-200 px-3 py-2 font-mono text-sm outline-none focus:border-blue-400" placeholder="gpt-5.5" />
            </label>
          </div>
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
            <label class="inline-flex items-center gap-2">
              <input v-model="form.is_default" type="checkbox" />
              保存后设为默认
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
