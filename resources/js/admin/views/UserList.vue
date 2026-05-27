<script setup lang="ts">
import axios from 'axios'
import { computed, onMounted, reactive, ref } from 'vue'
import { RefreshCw, Search, Wallet, X } from 'lucide-vue-next'

type AdminUser = {
  id: number
  phone?: string
  nick_name?: string
  group_id?: number
  created_at?: string
  wallet?: {
    balance?: number
    balance_locked?: number
    total_consumption?: number
  }
}

const users = ref<AdminUser[]>([])
const keyword = ref('')
const loading = ref(false)
const saving = ref(false)
const page = ref(1)
const total = ref(0)
const lastPage = ref(1)
const selectedUser = ref<AdminUser | null>(null)
const rechargeForm = reactive({
  amount: 0,
  note: '',
})

const selectedUserName = computed(() => {
  if (!selectedUser.value) return ''
  return selectedUser.value.nick_name || selectedUser.value.phone || `用户 ${selectedUser.value.id}`
})

const responseData = (response: any) => response.data?.data || {}
const money = (value: unknown) => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 4 })
const dateText = (value?: string) => value ? new Date(value).toLocaleString() : '-'

const loadUsers = async () => {
  loading.value = true
  try {
    const res = await axios.get('/api/admin/users', {
      params: {
        keyword: keyword.value || undefined,
        page: page.value,
        per_page: 20,
      },
    })
    const data = responseData(res)
    users.value = data.list || []
    total.value = Number(data.total || 0)
    lastPage.value = Number(data.last_page || 1)
  } finally {
    loading.value = false
  }
}

const searchUsers = async () => {
  page.value = 1
  await loadUsers()
}

const openRecharge = (user: AdminUser) => {
  selectedUser.value = user
  rechargeForm.amount = 0
  rechargeForm.note = ''
}

const closeRecharge = () => {
  selectedUser.value = null
  saving.value = false
}

const submitRecharge = async () => {
  if (!selectedUser.value || rechargeForm.amount <= 0) return
  saving.value = true
  try {
    await axios.post(`/api/admin/users/${selectedUser.value.id}/recharge`, {
      amount: rechargeForm.amount,
      note: rechargeForm.note,
    })
    closeRecharge()
    await loadUsers()
  } finally {
    saving.value = false
  }
}

const changePage = async (target: number) => {
  if (target < 1 || target > lastPage.value || target === page.value) return
  page.value = target
  await loadUsers()
}

onMounted(loadUsers)
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">用户列表</h1>
        <p class="mt-1 text-sm text-gray-500">统一余额管理。管理员可手动给用户充值，平台 Key 调用会从该余额扣费。</p>
      </div>
      <button class="inline-flex items-center justify-center gap-2 rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white" @click="loadUsers">
        <RefreshCw :size="17" /> 刷新
      </button>
    </header>

    <section class="rounded-xl bg-white p-5 shadow-sm">
      <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div class="flex flex-1 gap-2">
          <input
            v-model="keyword"
            class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400 md:max-w-sm"
            placeholder="搜索手机号、昵称或用户 ID"
            @keyup.enter="searchUsers"
          />
          <button class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white" @click="searchUsers">
            <Search :size="16" /> 查询
          </button>
        </div>
        <div class="text-sm text-gray-500">共 {{ total }} 个用户</div>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl bg-white shadow-sm">
      <div class="overflow-x-auto">
        <table class="w-full min-w-[920px] text-left text-sm">
          <thead class="bg-gray-50 text-xs text-gray-500">
            <tr>
              <th class="px-5 py-3">用户</th>
              <th class="px-5 py-3">统一余额</th>
              <th class="px-5 py-3">锁定余额</th>
              <th class="px-5 py-3">累计消费</th>
              <th class="px-5 py-3">注册时间</th>
              <th class="px-5 py-3">操作</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="user in users" :key="user.id">
              <td class="px-5 py-4">
                <div class="font-semibold text-gray-900">{{ user.nick_name || '未命名用户' }}</div>
                <div class="text-xs text-gray-500">{{ user.phone || '-' }} · ID {{ user.id }}</div>
              </td>
              <td class="px-5 py-4">
                <div class="font-mono font-semibold text-gray-900">{{ money(user.wallet?.balance) }}</div>
              </td>
              <td class="px-5 py-4 font-mono text-gray-600">{{ money(user.wallet?.balance_locked) }}</td>
              <td class="px-5 py-4 font-mono text-gray-600">{{ money(user.wallet?.total_consumption) }}</td>
              <td class="px-5 py-4 text-gray-500">{{ dateText(user.created_at) }}</td>
              <td class="px-5 py-4">
                <button class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white" @click="openRecharge(user)">
                  <Wallet :size="15" /> 充值
                </button>
              </td>
            </tr>
            <tr v-if="!users.length && !loading">
              <td colspan="6" class="px-5 py-12 text-center text-gray-400">暂无用户</td>
            </tr>
            <tr v-if="loading">
              <td colspan="6" class="px-5 py-12 text-center text-gray-400">加载中...</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="flex items-center justify-between border-t border-gray-100 px-5 py-4 text-sm">
        <button class="rounded-lg border border-gray-200 px-3 py-2 font-semibold disabled:cursor-not-allowed disabled:opacity-40" :disabled="page <= 1" @click="changePage(page - 1)">
          上一页
        </button>
        <span class="text-gray-500">第 {{ page }} / {{ lastPage }} 页</span>
        <button class="rounded-lg border border-gray-200 px-3 py-2 font-semibold disabled:cursor-not-allowed disabled:opacity-40" :disabled="page >= lastPage" @click="changePage(page + 1)">
          下一页
        </button>
      </div>
    </section>

    <div v-if="selectedUser" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
      <div class="w-full max-w-md rounded-xl bg-white shadow-xl">
        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
          <div>
            <div class="text-lg font-bold text-gray-900">后台充值</div>
            <div class="mt-1 text-sm text-gray-500">{{ selectedUserName }}</div>
          </div>
          <button class="rounded-lg p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-600" @click="closeRecharge">
            <X :size="18" />
          </button>
        </div>

        <div class="space-y-4 p-5">
          <div class="rounded-lg bg-blue-50 p-3 text-sm text-blue-800">
            充值进入统一余额。插件 API 调用、站内余额展示都使用这一套余额口径。
          </div>

          <label class="block text-sm">
            <span class="mb-1 block font-semibold text-gray-700">充值金额</span>
            <input
              v-model.number="rechargeForm.amount"
              type="number"
              min="0.01"
              step="0.01"
              class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400"
              placeholder="例如 100"
            />
          </label>

          <label class="block text-sm">
            <span class="mb-1 block font-semibold text-gray-700">备注</span>
            <input
              v-model="rechargeForm.note"
              maxlength="120"
              class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400"
              placeholder="例如：线下收款后充值"
            />
          </label>
        </div>

        <div class="flex justify-end gap-2 border-t border-gray-100 px-5 py-4">
          <button class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold" @click="closeRecharge">取消</button>
          <button
            class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="saving || rechargeForm.amount <= 0"
            @click="submitRecharge"
          >
            {{ saving ? '提交中...' : '确认充值' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
