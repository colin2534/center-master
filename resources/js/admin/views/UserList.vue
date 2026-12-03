<script setup lang="ts">
import axios from 'axios'
import { computed, onMounted, reactive, ref } from 'vue'
import { RefreshCw, Search, Wallet, X } from 'lucide-vue-next'

type AdminUser = {
  id: number
  phone?: string
  email?: string
  nick_name?: string
  group_id?: number
  referrer_user_id?: number | null
  referral_reward_total?: number
  created_at?: string
  wallet?: {
    balance?: number
    balance_locked?: number
    total_consumption?: number
  }
}

type WalletTransaction = {
  id: number
  user_id: number
  user_name?: string
  user_phone?: string
  direction: string
  type: boolean
  price: number
  detail?: string
  out_trade_no?: string | null
  transaction_type_text: string
  source?: string
  transaction_at?: string
}

const activeTab = ref<'users' | 'transactions'>('users')
const users = ref<AdminUser[]>([])
const transactions = ref<WalletTransaction[]>([])
const keyword = ref('')
const transactionKeyword = ref('')
const transactionDirection = ref('')
const transactionType = ref('')
const createdFrom = ref('')
const createdTo = ref('')
const loading = ref(false)
const transactionLoading = ref(false)
const saving = ref(false)
const page = ref(1)
const total = ref(0)
const lastPage = ref(1)
const transactionPage = ref(1)
const transactionTotal = ref(0)
const transactionLastPage = ref(1)
const transactionTypes = ref<{ value: number; label: string }[]>([])
const selectedUser = ref<AdminUser | null>(null)
const showCreate = ref(false)
const newUser = reactive({ email: '', password: '' })
const createError = ref('')
const createUser = async () => {
  saving.value = true
  createError.value = ''
  try {
    const response = await axios.post('/api/admin/users', newUser)
    if (response.data?.status !== 'success') { createError.value = response.data?.message || '创建失败'; return }
    newUser.email = ''; newUser.password = ''; showCreate.value = false
    await loadUsers()
  } catch (error: any) { createError.value = error?.response?.data?.message || '创建失败，请检查邮箱和密码' }
  finally { saving.value = false }
}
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
const dateText = (value?: string | null) => value ? new Date(value).toLocaleString() : '-'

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

const loadTransactions = async (targetPage = transactionPage.value) => {
  transactionLoading.value = true
  try {
    const res = await axios.get('/api/admin/user-transactions', {
      params: {
        keyword: transactionKeyword.value || undefined,
        direction: transactionDirection.value || undefined,
        transaction_type: transactionType.value || undefined,
        created_from: createdFrom.value || undefined,
        created_to: createdTo.value || undefined,
        page: targetPage,
        per_page: 20,
      },
    })
    const data = responseData(res)
    transactions.value = data.list || []
    transactionTotal.value = Number(data.total || 0)
    transactionPage.value = Number(data.current_page || targetPage)
    transactionLastPage.value = Number(data.last_page || 1)
    transactionTypes.value = data.filters?.transaction_types || transactionTypes.value
  } finally {
    transactionLoading.value = false
  }
}

const searchUsers = async () => {
  page.value = 1
  await loadUsers()
}

const searchTransactions = async () => {
  await loadTransactions(1)
}

const resetTransactionFilters = async () => {
  transactionKeyword.value = ''
  transactionDirection.value = ''
  transactionType.value = ''
  createdFrom.value = ''
  createdTo.value = ''
  await loadTransactions(1)
}

const tabChanged = async (tab: 'users' | 'transactions') => {
  activeTab.value = tab
  if (tab === 'users') await loadUsers()
  else await loadTransactions()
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
    await loadTransactions(1)
  } finally {
    saving.value = false
  }
}

const changePage = async (target: number) => {
  if (target < 1 || target > lastPage.value || target === page.value) return
  page.value = target
  await loadUsers()
}

const changeTransactionPage = async (target: number) => {
  if (target < 1 || target > transactionLastPage.value || target === transactionPage.value) return
  await loadTransactions(target)
}

const directionClass = (item: WalletTransaction) => item.type ? 'text-emerald-700' : 'text-rose-700'

onMounted(async () => {
  await loadUsers()
  await loadTransactions(1)
})
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">用户管理</h1>
        <p class="mt-1 text-sm text-gray-500">管理用户余额，并查看人工充值、线上充值和模型扣费流水。</p>
      </div>
      <button class="inline-flex items-center justify-center gap-2 rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white" @click="activeTab === 'users' ? loadUsers() : loadTransactions()">
        <RefreshCw :size="17" /> 刷新
      </button>
    </header>

    <div class="flex flex-wrap gap-2 rounded-xl bg-white p-2 shadow-sm">
      <button
        class="rounded-lg px-4 py-2 text-sm font-semibold transition"
        :class="activeTab === 'users' ? 'bg-blue-600 text-white' : 'text-gray-500 hover:bg-blue-50 hover:text-blue-700'"
        @click="tabChanged('users')"
      >
        用户列表
      </button>
      <button
        class="rounded-lg px-4 py-2 text-sm font-semibold transition"
        :class="activeTab === 'transactions' ? 'bg-blue-600 text-white' : 'text-gray-500 hover:bg-blue-50 hover:text-blue-700'"
        @click="tabChanged('transactions')"
      >
        余额流水
      </button>
    </div>

    <template v-if="activeTab === 'users'">
      <section class="rounded-xl bg-white p-5 shadow-sm">
        <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white" @click="showCreate = !showCreate">{{ showCreate ? '取消创建' : '创建账号' }}</button>
        <form v-if="showCreate" class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="createUser">
          <label class="text-sm">邮箱 <input v-model="newUser.email" type="email" required autocomplete="off" class="block rounded-lg border border-gray-200 px-3 py-2" /></label>
          <label class="text-sm">初始密码（至少10位） <input v-model="newUser.password" type="password" minlength="10" required autocomplete="new-password" class="block rounded-lg border border-gray-200 px-3 py-2" /></label>
          <button :disabled="saving" class="rounded-lg bg-gray-900 px-4 py-2 text-white" type="submit">{{ saving ? '创建中' : '创建' }}</button>
          <p v-if="createError" role="alert" class="text-sm text-red-700">{{ createError }}</p>
        </form>
      </section>
      <section class="rounded-xl bg-white p-5 shadow-sm">
        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
          <div class="flex flex-1 gap-2">
            <input
              v-model="keyword"
              class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400 md:max-w-sm"
              placeholder="搜索邮箱、手机号、昵称或用户 ID"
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
          <table class="w-full min-w-[1220px] text-left text-sm">
            <thead class="bg-gray-50 text-xs text-gray-500">
              <tr>
                <th class="px-5 py-3">用户</th>
                <th class="px-5 py-3">统一余额</th>
                <th class="px-5 py-3">锁定余额</th>
                <th class="px-5 py-3">累计消费</th>
                <th class="px-5 py-3">推荐人</th>
                <th class="px-5 py-3">推荐奖励</th>
                <th class="px-5 py-3">注册时间</th>
                <th class="px-5 py-3">操作</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="user in users" :key="user.id">
                <td class="px-5 py-4">
                  <div class="font-semibold text-gray-900">{{ user.nick_name || '未命名用户' }}</div>
                  <div class="text-xs text-gray-500">{{ user.email || user.phone || '-' }} · ID {{ user.id }}</div>
                </td>
                <td class="px-5 py-4 font-mono font-semibold text-gray-900">{{ money(user.wallet?.balance) }}</td>
                <td class="px-5 py-4 font-mono text-gray-600">{{ money(user.wallet?.balance_locked) }}</td>
                <td class="px-5 py-4 font-mono text-gray-600">{{ money(user.wallet?.total_consumption) }}</td>
                <td class="px-5 py-4 font-mono text-gray-600">{{ user.referrer_user_id || '-' }}</td>
                <td class="px-5 py-4 font-mono font-semibold text-amber-600">{{ money(user.referral_reward_total) }}</td>
                <td class="px-5 py-4 text-gray-500">{{ dateText(user.created_at) }}</td>
                <td class="px-5 py-4">
                  <button class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white" @click="openRecharge(user)">
                    <Wallet :size="15" /> 充值
                  </button>
                </td>
              </tr>
              <tr v-if="!users.length && !loading">
                <td colspan="8" class="px-5 py-12 text-center text-gray-400">暂无用户</td>
              </tr>
              <tr v-if="loading">
                <td colspan="8" class="px-5 py-12 text-center text-gray-400">加载中...</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="flex items-center justify-between border-t border-gray-100 px-5 py-4 text-sm">
          <button class="rounded-lg border border-gray-200 px-3 py-2 font-semibold disabled:cursor-not-allowed disabled:opacity-40" :disabled="page <= 1" @click="changePage(page - 1)">上一页</button>
          <span class="text-gray-500">第 {{ page }} / {{ lastPage }} 页</span>
          <button class="rounded-lg border border-gray-200 px-3 py-2 font-semibold disabled:cursor-not-allowed disabled:opacity-40" :disabled="page >= lastPage" @click="changePage(page + 1)">下一页</button>
        </div>
      </section>
    </template>

    <template v-else>
      <section class="rounded-xl bg-white p-5 shadow-sm">
        <div class="grid gap-3 lg:grid-cols-[1.4fr_0.7fr_0.9fr_0.8fr_0.8fr_auto]">
          <input v-model="transactionKeyword" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400" placeholder="搜索用户、流水 ID、订单号或备注" @keyup.enter="searchTransactions" />
          <select v-model="transactionDirection" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400">
            <option value="">全部方向</option>
            <option value="income">收入</option>
            <option value="expense">支出</option>
          </select>
          <select v-model="transactionType" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400">
            <option value="">全部类型</option>
            <option v-for="item in transactionTypes" :key="item.value" :value="item.value">{{ item.label }}</option>
          </select>
          <input v-model="createdFrom" type="date" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400" />
          <input v-model="createdTo" type="date" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400" />
          <div class="flex gap-2">
            <button class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white" @click="searchTransactions"><Search :size="16" /> 查询</button>
            <button class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-700" @click="resetTransactionFilters">重置</button>
          </div>
        </div>
      </section>

      <section class="overflow-hidden rounded-xl bg-white shadow-sm">
        <div class="overflow-x-auto">
          <table class="w-full min-w-[1180px] text-left text-sm">
            <thead class="bg-gray-50 text-xs text-gray-500">
              <tr>
                <th class="px-4 py-3">流水 ID</th>
                <th class="px-4 py-3">用户</th>
                <th class="px-4 py-3">方向</th>
                <th class="px-4 py-3">金额</th>
                <th class="px-4 py-3">类型</th>
                <th class="px-4 py-3">订单号</th>
                <th class="px-4 py-3">说明</th>
                <th class="px-4 py-3">时间</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="item in transactions" :key="item.id" class="hover:bg-gray-50">
                <td class="px-4 py-4 font-mono text-xs font-semibold text-gray-900">{{ item.id }}</td>
                <td class="px-4 py-4">
                  <div class="font-semibold text-gray-900">{{ item.user_name || item.user_phone || '未命名用户' }}</div>
                  <div class="text-xs text-gray-500">{{ item.user_phone || '-' }} · ID {{ item.user_id }}</div>
                </td>
                <td class="px-4 py-4 font-bold" :class="directionClass(item)">{{ item.direction }}</td>
                <td class="px-4 py-4 font-mono font-bold" :class="directionClass(item)">{{ item.type ? '+' : '-' }}{{ money(item.price) }}</td>
                <td class="px-4 py-4 text-gray-700">{{ item.transaction_type_text }}</td>
                <td class="px-4 py-4">
                  <span class="block max-w-[210px] truncate font-mono text-xs text-gray-500">{{ item.out_trade_no || '-' }}</span>
                </td>
                <td class="px-4 py-4 text-gray-600">{{ item.detail || '-' }}</td>
                <td class="px-4 py-4 text-gray-500">{{ dateText(item.transaction_at) }}</td>
              </tr>
              <tr v-if="!transactions.length && !transactionLoading">
                <td colspan="8" class="px-5 py-12 text-center text-gray-400">暂无流水</td>
              </tr>
              <tr v-if="transactionLoading">
                <td colspan="8" class="px-5 py-12 text-center text-gray-400">加载中...</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="flex items-center justify-between border-t border-gray-100 px-5 py-4 text-sm">
          <button class="rounded-lg border border-gray-200 px-3 py-2 font-semibold disabled:cursor-not-allowed disabled:opacity-40" :disabled="transactionPage <= 1" @click="changeTransactionPage(transactionPage - 1)">上一页</button>
          <span class="text-gray-500">共 {{ transactionTotal }} 条，第 {{ transactionPage }} / {{ transactionLastPage }} 页</span>
          <button class="rounded-lg border border-gray-200 px-3 py-2 font-semibold disabled:cursor-not-allowed disabled:opacity-40" :disabled="transactionPage >= transactionLastPage" @click="changeTransactionPage(transactionPage + 1)">下一页</button>
        </div>
      </section>
    </template>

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
            充值进入统一余额。提交后会生成一条后台充值流水，方便之后核对。
          </div>

          <label class="block text-sm">
            <span class="mb-1 block font-semibold text-gray-700">充值金额</span>
            <input v-model.number="rechargeForm.amount" type="number" min="0.01" step="0.01" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" placeholder="例如 100" />
          </label>

          <label class="block text-sm">
            <span class="mb-1 block font-semibold text-gray-700">备注</span>
            <input v-model="rechargeForm.note" maxlength="120" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" placeholder="例如：线下收款后充值" />
          </label>
        </div>

        <div class="flex justify-end gap-2 border-t border-gray-100 px-5 py-4">
          <button class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold" @click="closeRecharge">取消</button>
          <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50" :disabled="saving || rechargeForm.amount <= 0" @click="submitRecharge">
            {{ saving ? '提交中...' : '确认充值' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
