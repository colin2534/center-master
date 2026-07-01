<script setup lang="ts">
import axios from 'axios'
import { computed, onMounted, ref } from 'vue'
import { RefreshCw, Save, WalletCards } from 'lucide-vue-next'

type RechargePlan = {
  id?: number
  sort_order?: number
  recharge_amount: number
  credit_amount: number
}

const plans = ref<RechargePlan[]>([
  { recharge_amount: 10, credit_amount: 10 },
  { recharge_amount: 20, credit_amount: 20 },
  { recharge_amount: 50, credit_amount: 50 },
  { recharge_amount: 100, credit_amount: 100 },
])
const loading = ref(false)
const saving = ref(false)
const message = ref('')
const error = ref('')

const totalBonus = computed(() => plans.value.reduce((sum, plan) => {
  return sum + Math.max(0, Number(plan.credit_amount || 0) - Number(plan.recharge_amount || 0))
}, 0))

const money = (value: unknown) => Number(value || 0).toFixed(2)

const normalizePlan = (plan: Partial<RechargePlan>): RechargePlan => ({
  id: plan.id,
  sort_order: plan.sort_order,
  recharge_amount: Number(plan.recharge_amount || 0),
  credit_amount: Number(plan.credit_amount || 0),
})

const loadSettings = async () => {
  loading.value = true
  error.value = ''
  try {
    const res = await axios.get('/api/admin/recharge-settings')
    if (res.data?.status === 'success' && Array.isArray(res.data.data?.plans)) {
      plans.value = res.data.data.plans.map(normalizePlan)
    }
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '加载失败'
  } finally {
    loading.value = false
  }
}

const saveSettings = async () => {
  saving.value = true
  message.value = ''
  error.value = ''
  try {
    const res = await axios.put('/api/admin/recharge-settings', {
      plans: plans.value.map((plan) => ({
        recharge_amount: Number(plan.recharge_amount || 0),
        credit_amount: Number(plan.credit_amount || 0),
      })),
    })

    if (res.data?.status !== 'success') {
      throw new Error(res.data?.message || '保存失败')
    }

    plans.value = (res.data.data?.plans || plans.value).map(normalizePlan)
    message.value = '充值设置已保存'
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

onMounted(loadSettings)
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">充值设置</h1>
        <p class="mt-1 text-sm text-gray-500">设置前端四档充值按钮：用户支付“充值金额”，账户实际增加“到账金额”。</p>
      </div>
      <div class="flex gap-2">
        <button
          class="inline-flex items-center justify-center gap-2 rounded-lg border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700"
          :disabled="loading || saving"
          @click="loadSettings"
        >
          <RefreshCw :size="17" :class="{ 'animate-spin': loading }" /> 刷新
        </button>
        <button
          class="inline-flex items-center justify-center gap-2 rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:bg-gray-300"
          :disabled="saving"
          @click="saveSettings"
        >
          <Save :size="17" /> {{ saving ? '保存中' : '保存设置' }}
        </button>
      </div>
    </header>

    <section class="grid gap-4 md:grid-cols-3">
      <div class="rounded-xl bg-white p-5 shadow-sm">
        <div class="flex items-center gap-3">
          <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
            <WalletCards :size="22" />
          </div>
          <div>
            <div class="text-xs font-semibold text-gray-400">当前档位</div>
            <div class="mt-1 text-2xl font-bold text-gray-900">4 档</div>
          </div>
        </div>
      </div>
      <div class="rounded-xl bg-white p-5 shadow-sm">
        <div class="text-xs font-semibold text-gray-400">最高充值金额</div>
        <div class="mt-2 text-2xl font-bold text-gray-900">￥{{ money(Math.max(...plans.map((plan) => Number(plan.recharge_amount || 0)))) }}</div>
      </div>
      <div class="rounded-xl bg-white p-5 shadow-sm">
        <div class="text-xs font-semibold text-gray-400">四档合计赠送</div>
        <div class="mt-2 text-2xl font-bold text-emerald-600">￥{{ money(totalBonus) }}</div>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl bg-white shadow-sm">
      <div class="border-b border-gray-100 p-5">
        <div class="font-semibold text-gray-900">充值档位</div>
        <div class="mt-1 text-xs text-gray-500">到账金额必须大于或等于充值金额；例如充值 20、到账 21，即赠送 1 元余额。</div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-left text-sm">
          <thead class="bg-gray-50 text-xs text-gray-500">
            <tr>
              <th class="px-5 py-3">档位</th>
              <th class="px-5 py-3">充值金额</th>
              <th class="px-5 py-3">到账金额</th>
              <th class="px-5 py-3">赠送金额</th>
              <th class="px-5 py-3">前端展示</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="(plan, index) in plans" :key="index">
              <td class="px-5 py-4 font-semibold text-gray-900">第 {{ index + 1 }} 档</td>
              <td class="px-5 py-4">
                <input
                  v-model.number="plan.recharge_amount"
                  type="number"
                  min="0.01"
                  step="0.01"
                  class="w-36 rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400"
                />
              </td>
              <td class="px-5 py-4">
                <input
                  v-model.number="plan.credit_amount"
                  type="number"
                  min="0.01"
                  step="0.01"
                  class="w-36 rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400"
                />
              </td>
              <td class="px-5 py-4">
                <span class="rounded-full px-2.5 py-1 text-xs font-bold" :class="Number(plan.credit_amount || 0) > Number(plan.recharge_amount || 0) ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500'">
                  ￥{{ money(Math.max(0, Number(plan.credit_amount || 0) - Number(plan.recharge_amount || 0))) }}
                </span>
              </td>
              <td class="px-5 py-4 text-gray-600">
                充 ￥{{ money(plan.recharge_amount) }}，到账 ￥{{ money(plan.credit_amount) }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <p v-if="message" class="rounded-xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ message }}</p>
    <p v-if="error" class="rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{{ error }}</p>
  </div>
</template>
