<script setup lang="ts">
import axios from 'axios'
import { computed, onMounted, reactive, ref } from 'vue'
import { Ban, CheckCircle2, KeyRound, RefreshCw, Search, Wallet, X } from 'lucide-vue-next'

type GatewayUser = {
  id: number
  phone?: string
  nick_name?: string
  status: string
  balance: number
  daily_limit: number
  monthly_limit: number
  daily_image_limit: number
  monthly_image_limit: number
  keys_count: number
}

const activeTab = ref<'users' | 'models' | 'keys' | 'logs'>('users')
const users = ref<GatewayUser[]>([])
const models = ref<any[]>([])
const keys = ref<any[]>([])
const logs = ref<any[]>([])
const selectedUser = ref<GatewayUser | null>(null)
const selectedLog = ref<any | null>(null)
const loading = ref(false)
const filterUserId = ref('')
const logKeyword = ref('')
const logStatus = ref('')
const logRequestType = ref('')
const logCreatedFrom = ref('')
const logCreatedTo = ref('')
const quotaForm = reactive({
  daily_limit: 0,
  monthly_limit: 0,
  daily_image_limit: 0,
  monthly_image_limit: 0,
})

const tabs = [
  { value: 'users', label: '用户额度' },
  { value: 'models', label: '模型价格' },
  { value: 'keys', label: 'API Key' },
  { value: 'logs', label: '请求日志' },
] as const

const currentUserName = computed(() => {
  if (!selectedUser.value) return ''
  return selectedUser.value.nick_name || selectedUser.value.phone || `用户 ${selectedUser.value.id}`
})

const responseData = (response: any) => response.data?.data || {}
const money = (value: unknown) => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 4 })
const dateText = (value?: string | null) => value ? new Date(value).toLocaleString() : '-'

const loadUsers = async () => {
  loading.value = true
  try {
    const res = await axios.get('/api/admin/ai-gateway/users')
    users.value = responseData(res).list || []
  } finally {
    loading.value = false
  }
}

const loadKeys = async () => {
  loading.value = true
  try {
    const res = await axios.get('/api/admin/ai-gateway/api-keys', {
      params: filterUserId.value ? { user_id: filterUserId.value } : {},
    })
    keys.value = responseData(res).data || []
  } finally {
    loading.value = false
  }
}

const loadModels = async () => {
  loading.value = true
  try {
    const res = await axios.get('/api/admin/ai-gateway/model-policies')
    models.value = responseData(res) || []
  } finally {
    loading.value = false
  }
}

const loadLogs = async () => {
  loading.value = true
  try {
    const res = await axios.get('/api/admin/ai-gateway/logs', {
      params: {
        user_id: filterUserId.value || undefined,
        keyword: logKeyword.value || undefined,
        status: logStatus.value || undefined,
        request_type: logRequestType.value || undefined,
        created_from: logCreatedFrom.value || undefined,
        created_to: logCreatedTo.value || undefined,
        per_page: 50,
      },
    })
    const data = responseData(res)
    logs.value = data.list || data.data || []
  } finally {
    loading.value = false
  }
}

const refresh = async () => {
  if (activeTab.value === 'users') await loadUsers()
  if (activeTab.value === 'models') await loadModels()
  if (activeTab.value === 'keys') await loadKeys()
  if (activeTab.value === 'logs') await loadLogs()
}

const selectUser = (user: GatewayUser) => {
  selectedUser.value = user
  quotaForm.daily_limit = Number(user.daily_limit || 0)
  quotaForm.monthly_limit = Number(user.monthly_limit || 0)
  quotaForm.daily_image_limit = Number(user.daily_image_limit || 0)
  quotaForm.monthly_image_limit = Number(user.monthly_image_limit || 0)
}

const saveQuota = async () => {
  if (!selectedUser.value) return
  await axios.patch(`/api/admin/ai-gateway/users/${selectedUser.value.id}/quota`, quotaForm)
  selectedUser.value = null
  await loadUsers()
}

const toggleUser = async (user: GatewayUser) => {
  const action = user.status === 'active' ? 'disable' : 'enable'
  await axios.patch(`/api/admin/ai-gateway/users/${user.id}/${action}`)
  await loadUsers()
}

const toggleKey = async (key: any) => {
  const action = key.status === 'active' ? 'disable' : 'enable'
  await axios.patch(`/api/admin/ai-gateway/api-keys/${key.id}/${action}`)
  await loadKeys()
}

const saveModel = async (model: any) => {
  await axios.patch(`/api/admin/ai-gateway/model-policies/${model.id}`, {
    enabled: model.enabled,
    upstream_model: model.upstream_model,
    input_token_price: model.input_token_price,
    output_token_price: model.output_token_price,
    cached_input_token_price: model.cached_input_token_price,
    token_price_unit: model.token_price_unit,
    image_price: model.image_price,
    request_price: model.request_price,
    billing_multiplier: model.billing_multiplier,
  })
  await loadModels()
}

const tabChanged = async (tab: 'users' | 'models' | 'keys' | 'logs') => {
  activeTab.value = tab
  await refresh()
}

const statusClass = (status: string) => status === 'success' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'
const jsonText = (value: unknown) => JSON.stringify(value ?? {}, null, 2)

onMounted(loadUsers)
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">AI 网关管理</h1>
        <p class="mt-1 text-sm text-gray-500">管理平台 API Key、用户额度、模型价格和请求日志。</p>
      </div>
      <button class="inline-flex items-center justify-center gap-2 rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white" @click="refresh">
        <RefreshCw :size="17" /> 刷新
      </button>
    </header>

    <div class="flex flex-wrap gap-2 rounded-xl bg-white p-2 shadow-sm">
      <button
        v-for="tab in tabs"
        :key="tab.value"
        class="rounded-lg px-4 py-2 text-sm font-semibold transition"
        :class="activeTab === tab.value ? 'bg-blue-600 text-white' : 'text-gray-500 hover:bg-blue-50 hover:text-blue-700'"
        @click="tabChanged(tab.value)"
      >
        {{ tab.label }}
      </button>
    </div>

    <section v-if="activeTab === 'users'" class="grid gap-6 xl:grid-cols-[1fr_360px]">
      <div class="overflow-hidden rounded-xl bg-white shadow-sm">
        <div class="border-b border-gray-100 p-5 font-semibold text-gray-900">用户列表</div>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[920px] text-left text-sm">
            <thead class="bg-gray-50 text-xs text-gray-500">
              <tr>
                <th class="px-5 py-3">用户</th>
                <th class="px-5 py-3">状态</th>
                <th class="px-5 py-3">统一余额</th>
                <th class="px-5 py-3">每日请求</th>
                <th class="px-5 py-3">每月请求</th>
                <th class="px-5 py-3">图片限额</th>
                <th class="px-5 py-3">Key</th>
                <th class="px-5 py-3">操作</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="user in users" :key="user.id">
                <td class="px-5 py-4">
                  <div class="font-semibold text-gray-900">{{ user.nick_name || '未命名用户' }}</div>
                  <div class="text-xs text-gray-500">{{ user.phone || `ID ${user.id}` }}</div>
                </td>
                <td class="px-5 py-4">
                  <span class="rounded-full px-2 py-1 text-xs font-semibold" :class="user.status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500'">{{ user.status }}</span>
                </td>
                <td class="px-5 py-4 font-mono">{{ money(user.balance) }}</td>
                <td class="px-5 py-4">{{ user.daily_limit }}</td>
                <td class="px-5 py-4">{{ user.monthly_limit }}</td>
                <td class="px-5 py-4">{{ user.daily_image_limit }} / {{ user.monthly_image_limit }}</td>
                <td class="px-5 py-4">{{ user.keys_count }}</td>
                <td class="px-5 py-4">
                  <div class="flex flex-wrap gap-2">
                    <button class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-semibold" @click="selectUser(user)">调额度</button>
                    <button class="inline-flex items-center gap-1 rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-semibold" @click="toggleUser(user)">
                      <component :is="user.status === 'active' ? Ban : CheckCircle2" :size="14" />
                      {{ user.status === 'active' ? '停用' : '启用' }}
                    </button>
                  </div>
                </td>
              </tr>
              <tr v-if="!users.length && !loading">
                <td colspan="8" class="px-5 py-10 text-center text-gray-400">暂无用户。</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <aside class="rounded-xl bg-white p-5 shadow-sm">
        <div class="mb-4 flex items-center gap-2 font-semibold text-gray-900">
          <Wallet :size="18" class="text-blue-600" /> 额度调整
        </div>
        <template v-if="selectedUser">
          <div class="mb-4 rounded-lg bg-blue-50 p-3 text-sm font-semibold text-blue-800">{{ currentUserName }}</div>
          <div class="space-y-3">
            <label class="block text-sm">
              <span class="mb-1 block text-gray-500">每日请求</span>
              <input v-model.number="quotaForm.daily_limit" type="number" min="0" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" />
            </label>
            <label class="block text-sm">
              <span class="mb-1 block text-gray-500">每月请求</span>
              <input v-model.number="quotaForm.monthly_limit" type="number" min="0" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" />
            </label>
            <div class="grid grid-cols-2 gap-3">
              <label class="block text-sm">
                <span class="mb-1 block text-gray-500">每日图片</span>
                <input v-model.number="quotaForm.daily_image_limit" type="number" min="0" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" />
              </label>
              <label class="block text-sm">
                <span class="mb-1 block text-gray-500">每月图片</span>
                <input v-model.number="quotaForm.monthly_image_limit" type="number" min="0" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" />
              </label>
            </div>
            <button class="w-full rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white" @click="saveQuota">保存</button>
          </div>
        </template>
        <div v-else class="rounded-lg bg-gray-50 p-5 text-sm text-gray-500">选择一个用户后可调整请求限额和图片限额。余额请到用户列表里统一充值。</div>
      </aside>
    </section>

    <section v-else-if="activeTab === 'models'" class="rounded-xl bg-white shadow-sm">
      <div class="border-b border-gray-100 p-5">
        <div class="font-semibold text-gray-900">模型价格</div>
        <div class="mt-1 text-xs text-gray-500">按模型维护站内计费价格；保存后立即影响后续请求。</div>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[1120px] text-left text-sm">
          <thead class="bg-gray-50 text-xs text-gray-500">
            <tr>
              <th class="px-5 py-3">模型</th>
              <th class="px-5 py-3">类型</th>
              <th class="px-5 py-3">启用</th>
              <th class="px-5 py-3">输入单价</th>
              <th class="px-5 py-3">输出单价</th>
              <th class="px-5 py-3">缓存单价</th>
              <th class="px-5 py-3">计价单位</th>
              <th class="px-5 py-3">图片单价</th>
              <th class="px-5 py-3">保底价</th>
              <th class="px-5 py-3">倍率</th>
              <th class="px-5 py-3">操作</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="model in models" :key="model.id">
              <td class="px-5 py-4">
                <div class="font-semibold text-gray-900">{{ model.model }}</div>
                <input v-model="model.upstream_model" class="mt-1 w-44 rounded border border-gray-200 px-2 py-1 text-xs" />
              </td>
              <td class="px-5 py-4">{{ model.type }}</td>
              <td class="px-5 py-4"><input v-model="model.enabled" type="checkbox" /></td>
              <td class="px-5 py-4"><input v-model.number="model.input_token_price" type="number" min="0" step="0.000001" class="w-24 rounded border border-gray-200 px-2 py-1" /></td>
              <td class="px-5 py-4"><input v-model.number="model.output_token_price" type="number" min="0" step="0.000001" class="w-24 rounded border border-gray-200 px-2 py-1" /></td>
              <td class="px-5 py-4"><input v-model.number="model.cached_input_token_price" type="number" min="0" step="0.000001" class="w-24 rounded border border-gray-200 px-2 py-1" /></td>
              <td class="px-5 py-4"><input v-model.number="model.token_price_unit" type="number" min="1" class="w-28 rounded border border-gray-200 px-2 py-1" /></td>
              <td class="px-5 py-4"><input v-model.number="model.image_price" type="number" min="0" step="0.0001" class="w-24 rounded border border-gray-200 px-2 py-1" /></td>
              <td class="px-5 py-4"><input v-model.number="model.request_price" type="number" min="0" step="0.0001" class="w-24 rounded border border-gray-200 px-2 py-1" /></td>
              <td class="px-5 py-4"><input v-model.number="model.billing_multiplier" type="number" min="0" step="0.1" class="w-20 rounded border border-gray-200 px-2 py-1" /></td>
              <td class="px-5 py-4"><button class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white" @click="saveModel(model)">保存</button></td>
            </tr>
            <tr v-if="!models.length && !loading">
              <td colspan="11" class="px-5 py-10 text-center text-gray-400">暂无模型策略。</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-else class="rounded-xl bg-white shadow-sm">
      <div class="flex flex-col gap-3 border-b border-gray-100 p-5">
        <div class="font-semibold text-gray-900">{{ activeTab === 'keys' ? 'API Key 列表' : '请求日志' }}</div>
        <div v-if="activeTab === 'keys'" class="flex gap-2">
          <input v-model="filterUserId" class="w-48 rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400" placeholder="按用户 ID 筛选" />
          <button class="inline-flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm font-semibold" @click="refresh">
            <Search :size="16" /> 查询
          </button>
        </div>
        <div v-else class="grid gap-2 md:grid-cols-[1.2fr_0.7fr_0.8fr_0.8fr_0.8fr_0.8fr_auto]">
          <input v-model="logKeyword" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400" placeholder="请求ID、模型、接口、错误、用户ID" />
          <input v-model="filterUserId" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400" placeholder="用户ID" />
          <select v-model="logStatus" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400">
            <option value="">全部状态</option>
            <option value="success">成功</option>
            <option value="failed">失败</option>
          </select>
          <select v-model="logRequestType" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400">
            <option value="">全部类型</option>
            <option value="chat">Chat</option>
            <option value="image_generation">图片生成</option>
            <option value="image_edit">图片编辑</option>
          </select>
          <input v-model="logCreatedFrom" type="date" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400" />
          <input v-model="logCreatedTo" type="date" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400" />
          <button class="inline-flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm font-semibold" @click="refresh">
            <Search :size="16" /> 查询
          </button>
        </div>
      </div>

      <div v-if="activeTab === 'keys'" class="overflow-x-auto">
        <table class="w-full min-w-[900px] text-left text-sm">
          <thead class="bg-gray-50 text-xs text-gray-500">
            <tr>
              <th class="px-5 py-3">Key</th>
              <th class="px-5 py-3">用户</th>
              <th class="px-5 py-3">状态</th>
              <th class="px-5 py-3">最后使用</th>
              <th class="px-5 py-3">创建时间</th>
              <th class="px-5 py-3">操作</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="key in keys" :key="key.id">
              <td class="px-5 py-4">
                <div class="flex items-center gap-2 font-semibold text-gray-900"><KeyRound :size="16" class="text-blue-600" /> {{ key.name }}</div>
                <div class="mt-1 font-mono text-xs text-gray-500">{{ key.key_prefix }}...</div>
              </td>
              <td class="px-5 py-4">{{ key.user?.nick_name || key.user?.phone || key.user_id }}</td>
              <td class="px-5 py-4">{{ key.status }}</td>
              <td class="px-5 py-4 text-gray-500">{{ key.last_used_at || '暂无' }}</td>
              <td class="px-5 py-4 text-gray-500">{{ dateText(key.created_at) }}</td>
              <td class="px-5 py-4">
                <button class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-semibold" @click="toggleKey(key)">
                  {{ key.status === 'active' ? '停用' : '启用' }}
                </button>
              </td>
            </tr>
            <tr v-if="!keys.length && !loading">
              <td colspan="6" class="px-5 py-10 text-center text-gray-400">暂无 API Key。</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[1280px] text-left text-sm">
          <thead class="bg-gray-50 text-xs text-gray-500">
            <tr>
              <th class="px-5 py-3">时间</th>
              <th class="px-5 py-3">请求号</th>
              <th class="px-5 py-3">用户</th>
              <th class="px-5 py-3">模型</th>
              <th class="px-5 py-3">接口</th>
              <th class="px-5 py-3">类型</th>
              <th class="px-5 py-3">状态</th>
              <th class="px-5 py-3">扣费</th>
              <th class="px-5 py-3">耗时</th>
              <th class="px-5 py-3">错误</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="log in logs" :key="log.id" class="hover:bg-gray-50">
              <td class="px-5 py-4 text-gray-500">{{ dateText(log.created_at) }}</td>
              <td class="px-5 py-4">
                <button class="max-w-[220px] truncate font-mono text-xs font-semibold text-blue-700 hover:underline" @click="selectedLog = log">{{ log.request_id || `LOG${log.id}` }}</button>
                <div class="text-[11px] text-gray-400">ID {{ log.id }}</div>
              </td>
              <td class="px-5 py-4">
                <div>{{ log.user_name || log.user_phone || log.user_id }}</div>
                <div class="text-xs text-gray-400">ID {{ log.user_id }}</div>
              </td>
              <td class="px-5 py-4">
                <div class="font-mono text-xs text-gray-900">{{ log.model }}</div>
                <div class="max-w-[180px] truncate font-mono text-[11px] text-gray-400">{{ log.upstream_model }}</div>
              </td>
              <td class="px-5 py-4 font-mono text-xs text-gray-500">{{ log.method }} {{ log.endpoint }}</td>
              <td class="px-5 py-4">{{ log.request_type }}</td>
              <td class="px-5 py-4">
                <span class="rounded-full px-2.5 py-1 text-xs font-bold" :class="statusClass(log.status)">{{ log.status }}</span>
                <div class="mt-1 text-xs text-gray-400">HTTP {{ log.http_status || '-' }}</div>
              </td>
              <td class="px-5 py-4 font-mono">{{ money(log.billed_amount) }}</td>
              <td class="px-5 py-4">{{ log.latency_ms || 0 }}ms</td>
              <td class="px-5 py-4">
                <button v-if="log.error_message" class="max-w-[240px] truncate text-left text-xs text-rose-600 hover:underline" @click="selectedLog = log">{{ log.error_message }}</button>
                <span v-else class="text-gray-400">-</span>
              </td>
            </tr>
            <tr v-if="!logs.length && !loading">
              <td colspan="10" class="px-5 py-10 text-center text-gray-400">暂无请求日志。</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <div v-if="selectedLog" class="fixed inset-0 z-50 flex justify-end bg-black/40">
      <aside class="h-full w-full max-w-3xl overflow-y-auto bg-white shadow-xl">
        <div class="sticky top-0 z-10 flex items-center justify-between border-b border-gray-100 bg-white px-6 py-4">
          <div>
            <h2 class="text-xl font-bold text-gray-900">请求日志详情</h2>
            <p class="mt-1 font-mono text-xs text-gray-500">{{ selectedLog.request_id }}</p>
          </div>
          <button class="rounded-lg p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-600" @click="selectedLog = null">
            <X :size="20" />
          </button>
        </div>
        <div class="space-y-4 p-6">
          <section class="grid gap-3 text-sm md:grid-cols-2">
            <div class="rounded-xl bg-gray-50 p-4"><span class="text-gray-400">用户：</span>{{ selectedLog.user_name || selectedLog.user_phone || selectedLog.user_id }}</div>
            <div class="rounded-xl bg-gray-50 p-4"><span class="text-gray-400">模型：</span>{{ selectedLog.model }}</div>
            <div class="rounded-xl bg-gray-50 p-4"><span class="text-gray-400">接口：</span>{{ selectedLog.method }} {{ selectedLog.endpoint }}</div>
            <div class="rounded-xl bg-gray-50 p-4"><span class="text-gray-400">状态：</span>{{ selectedLog.status }} / HTTP {{ selectedLog.http_status || '-' }}</div>
            <div class="rounded-xl bg-gray-50 p-4"><span class="text-gray-400">扣费：</span>{{ money(selectedLog.billed_amount) }}</div>
            <div class="rounded-xl bg-gray-50 p-4"><span class="text-gray-400">耗时：</span>{{ selectedLog.latency_ms || 0 }}ms</div>
          </section>
          <section class="rounded-xl border border-gray-100 p-5">
            <h3 class="font-bold text-gray-900">Token 与 Hash</h3>
            <pre class="mt-3 max-h-80 overflow-auto rounded-lg bg-gray-50 p-4 text-xs whitespace-pre-wrap text-gray-600">{{ jsonText({
              prompt_tokens: selectedLog.prompt_tokens,
              completion_tokens: selectedLog.completion_tokens,
              cached_tokens: selectedLog.cached_tokens,
              total_tokens: selectedLog.total_tokens,
              estimated_cost: selectedLog.estimated_cost,
              actual_cost: selectedLog.actual_cost,
              request_body_hash: selectedLog.request_body_hash,
              response_body_hash: selectedLog.response_body_hash,
            }) }}</pre>
          </section>
          <section class="rounded-xl border border-gray-100 p-5">
            <h3 class="font-bold text-gray-900">错误信息</h3>
            <p class="mt-3 whitespace-pre-wrap rounded-lg bg-gray-50 p-4 text-sm text-gray-600">{{ selectedLog.error_message || '无错误' }}</p>
          </section>
        </div>
      </aside>
    </div>
  </div>
</template>
