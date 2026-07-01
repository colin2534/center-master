<template>
  <div class="font-sans text-slate-900 md:p-10">
    <div class="mx-auto max-w-5xl">
      <button @click="goBack" class="mb-8 flex items-center gap-2 text-sm font-bold text-slate-400 transition-all hover:text-blue-600"><ArrowLeft :size="18" /> 返回工作台</button>

      <div class="grid gap-6 lg:grid-cols-[1fr_0.82fr]">
        <section class="rounded-[2rem] border border-slate-100 bg-white p-6 shadow-[0_30px_80px_rgba(15,23,42,0.06)] sm:p-8">
          <div class="flex items-start justify-between gap-4">
            <div>
              <p class="text-sm font-bold text-blue-600">余额充值</p>
              <h1 class="mt-2 text-3xl font-black text-slate-950">选择金额，扫码到账</h1>
              <p class="mt-3 text-sm leading-7 text-slate-500">用于内容生成、图片生成和模型调用。支付成功后自动计入账户余额。</p>
            </div>
            <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-50 text-blue-600">
              <Wallet :size="30" />
            </div>
          </div>

          <div class="mt-6 rounded-2xl bg-slate-950 p-5 text-white">
            <div class="text-sm text-slate-300">当前余额</div>
            <div class="mt-2 text-3xl font-black">{{ balanceText }}</div>
          </div>

          <div class="mt-8">
            <div class="mb-3 text-sm font-black text-slate-900">充值金额</div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
              <button
                v-for="plan in rechargePlans"
                :key="plan.recharge_amount"
                class="rounded-2xl border px-4 py-5 text-left transition"
                :class="!customMode && selectedAmount === plan.recharge_amount ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-100 bg-white hover:border-blue-200 hover:bg-blue-50/60'"
                @click="selectAmount(plan.recharge_amount)"
              >
                <div class="text-2xl font-black">{{ formatMoney(plan.recharge_amount) }}</div>
                <div class="mt-3 rounded-xl bg-slate-50 px-3 py-2 text-xs font-bold text-slate-500">
                  到账 {{ formatMoney(plan.credit_amount) }} 元
                </div>
                <div v-if="Number(plan.credit_amount || 0) > Number(plan.recharge_amount || 0)" class="mt-2 text-xs font-black text-emerald-600">
                  多送 {{ formatMoney(Number(plan.credit_amount || 0) - Number(plan.recharge_amount || 0)) }} 元
                </div>
                <div class="mt-1 text-xs font-bold text-slate-400">元</div>
              </button>
            </div>

            <div class="mt-4 rounded-2xl border border-dashed p-4" :class="customEnabled ? 'border-blue-200 bg-blue-50/40' : 'border-slate-200 bg-slate-50 opacity-70'">
              <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <button class="rounded-xl px-4 py-3 text-sm font-black" :class="customMode ? 'bg-blue-600 text-white' : 'bg-white text-slate-700'" :disabled="!customEnabled" @click="enableCustom()">自定义金额</button>
                <input
                  v-model="customAmount"
                  type="number"
                  min="0.01"
                  step="0.01"
                  :disabled="!customEnabled"
                  @focus="enableCustom(false)"
                  @input="enableCustom(false)"
                  placeholder="开发测试用"
                  class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-blue-400 disabled:cursor-not-allowed disabled:bg-slate-100"
                />
              </div>
              <p class="mt-2 text-xs text-slate-500">自定义金额仅本地开发开放，线上默认灰置。</p>
            </div>
          </div>

          <div class="mt-6">
            <label class="mb-2 block text-sm font-black text-slate-900">代金券</label>
            <input v-model="couponCode" maxlength="64" placeholder="预留入口，暂未启用" class="w-full rounded-2xl border border-slate-100 bg-slate-50 px-4 py-4 text-sm transition outline-none focus:border-blue-300 focus:bg-white" />
          </div>

          <button
            class="mt-6 flex w-full items-center justify-center gap-2 rounded-2xl bg-slate-950 px-5 py-4 text-sm font-black text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:bg-slate-300"
            :disabled="creating || payableAmount <= 0 || !paymentEnabled"
            @click="createOrder"
          >
            <LoaderCircle v-if="creating" :size="18" class="animate-spin" />
            <QrCode v-else :size="18" />
            {{ creating ? '正在生成订单...' : '去支付' }}
          </button>

          <p v-if="!paymentEnabled" class="mt-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm font-bold text-amber-700">当前支付通道暂未开通，已暂停生成收款码。</p>

          <p v-if="error" class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-bold text-red-600">
            {{ error }}
          </p>
        </section>

        <section class="rounded-[2rem] border border-slate-100 bg-white p-6 shadow-[0_30px_80px_rgba(15,23,42,0.06)] sm:p-8">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-sm font-bold text-slate-500">支付状态</p>
              <h2 class="mt-1 text-2xl font-black text-slate-950">{{ currentOrder ? currentOrder.status_text : '等待生成收款码' }}</h2>
            </div>
            <CheckCircle2 v-if="currentOrder?.paid" class="text-emerald-500" :size="30" />
            <Clock3 v-else class="text-slate-300" :size="30" />
          </div>

          <div v-if="currentOrder?.qr_code && currentOrder.can_repay" class="mt-8 text-center">
            <div class="mx-auto inline-flex rounded-[1.75rem] border border-slate-100 bg-white p-5 shadow-sm">
              <QrcodeVue :value="currentOrder.qr_code" :size="220" level="M" />
            </div>
            <div class="mt-5 text-sm font-bold text-slate-700">请使用微信、支付宝或云闪付扫码支付</div>
            <div class="mt-2 text-xs text-slate-400">订单有效期约 4 分钟，页面会自动查询到账状态。</div>

            <div class="mt-6 grid gap-3 sm:grid-cols-2">
              <button class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm font-black text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-60" :disabled="checking" @click="checkOrder">
                {{ checking ? '正在查询' : '我已支付，立即查询' }}
              </button>
              <button class="w-full rounded-2xl bg-blue-600 px-4 py-3 text-sm font-black text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="repaying" @click="repayOrder">
                {{ repaying ? '正在发起' : '重新支付当前订单' }}
              </button>
            </div>
          </div>

          <div v-else-if="currentOrder?.paid" class="mt-8 rounded-3xl bg-emerald-50 p-6 text-center">
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-500 text-white">
              <CheckCircle2 :size="34" />
            </div>
            <h3 class="mt-4 text-xl font-black text-emerald-900">充值已到账</h3>
            <p class="mt-2 text-sm text-emerald-700">当前余额：{{ balanceText }}</p>
            <button class="mt-6 w-full rounded-2xl bg-emerald-600 px-4 py-3 text-sm font-black text-white transition hover:bg-emerald-700" @click="goBack">返回继续使用</button>
          </div>

          <div v-else-if="currentOrder && !currentOrder.paid && (currentOrder.closed || !currentOrder.can_repay)" class="mt-8 rounded-3xl bg-red-50 p-6 text-center">
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-red-500 text-white">
              <Clock3 :size="34" />
            </div>
            <h3 class="mt-4 text-xl font-black text-red-900">支付失败或订单已关闭</h3>
            <p class="mt-2 text-sm leading-7 text-red-700">请重新创建一笔 0.01 元测试订单，或选择固定金额继续支付。</p>
          </div>

          <div v-else class="mt-8 rounded-3xl border border-dashed border-slate-200 bg-slate-50 p-8 text-center">
            <QrCode class="mx-auto text-slate-300" :size="54" />
            <p class="mt-4 text-sm leading-7 text-slate-500">选择左侧金额后生成二维码。当前先支持固定金额；自定义金额只用于本地测试。</p>
          </div>

          <div v-if="currentOrder" class="mt-6 rounded-2xl bg-slate-50 p-4 text-xs leading-6 text-slate-500">
            <div>订单号：{{ currentOrder.out_trade_no }}</div>
            <div>支付金额：{{ formatMoney(currentOrder.recharge_amount ?? currentOrder.amount) }} 元</div>
            <div>到账金额：{{ formatMoney(currentOrder.credit_amount ?? currentOrder.amount) }} 元</div>
            <div v-if="currentOrder.created_at">创建时间：{{ formatTime(currentOrder.created_at) }}</div>
            <div v-if="currentOrder.expired_at">有效期：{{ currentOrder.expired_at }}</div>
          </div>
        </section>
      </div>

      <section class="mt-6 rounded-[2rem] border border-slate-100 bg-white p-6 shadow-[0_30px_80px_rgba(15,23,42,0.06)] sm:p-8">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <p class="text-sm font-bold text-blue-600">充值流水</p>
            <h2 class="mt-1 text-2xl font-black text-slate-950">全部充值记录</h2>
          </div>
          <button class="rounded-2xl border border-slate-200 px-4 py-3 text-sm font-black text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-60" :disabled="historyLoading" @click="loadOrderHistory()">
            {{ historyLoading ? '正在刷新' : '刷新流水' }}
          </button>
        </div>

        <div v-if="orderHistory.length === 0" class="mt-6 rounded-3xl border border-dashed border-slate-200 bg-slate-50 p-8 text-center text-sm text-slate-500">暂无充值记录。</div>

        <div v-else class="mt-6 overflow-x-auto rounded-3xl border border-slate-100">
          <table class="w-full min-w-[980px] text-left text-sm">
            <thead class="bg-slate-50 text-xs font-black text-slate-500">
              <tr>
                <th class="px-4 py-3">用户ID</th>
                <th class="px-4 py-3">用户名</th>
                <th class="px-4 py-3">充值时间</th>
                <th class="px-4 py-3">到账金额</th>
                <th class="px-4 py-3">支付金额</th>
                <th class="px-4 py-3">支付方式</th>
                <th class="px-4 py-3">订单号</th>
                <th class="px-4 py-3">订单状态</th>
                <th class="px-4 py-3 text-right">操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="order in orderHistory" :key="order.order_id" class="border-t border-slate-100" :class="currentOrder?.order_id === order.order_id ? 'bg-blue-50/50' : 'bg-white'">
                <td class="px-4 py-4 font-bold text-slate-700">{{ order.user_id }}</td>
                <td class="px-4 py-4 text-slate-600">{{ order.user_name || '-' }}</td>
                <td class="px-4 py-4 text-slate-500">{{ formatTime(order.created_at) }}</td>
                <td class="px-4 py-4 font-black text-slate-950">{{ formatMoney(order.credit_amount ?? order.amount) }}</td>
                <td class="px-4 py-4 text-slate-700">{{ order.paid_amount.toFixed(2) }}</td>
                <td class="px-4 py-4 text-slate-600">{{ order.payway_name || '聚合支付' }}</td>
                <td class="px-4 py-4">
                  <span class="block max-w-[210px] truncate font-mono text-xs text-slate-500">{{ order.out_trade_no }}</span>
                </td>
                <td class="px-4 py-4">
                  <span class="rounded-full px-2.5 py-1 text-xs font-black" :class="statusBadgeClass(order)">
                    {{ order.status_text }}
                  </span>
                </td>
                <td class="px-4 py-4 text-right">
                  <button v-if="order.can_repay" class="rounded-xl bg-blue-600 px-3 py-2 text-xs font-black text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:bg-slate-300" :disabled="repaying" @click="continuePay(order)">重新支付</button>
                  <span v-else class="text-xs text-slate-400">-</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="orderHistory.length > 0" class="mt-4 flex flex-col gap-3 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between">
          <div>共 {{ pagination.total }} 条，第 {{ pagination.page }} / {{ pagination.last_page }} 页</div>
          <div class="flex gap-2">
            <button class="rounded-xl border border-slate-200 px-4 py-2 font-black text-slate-700 disabled:cursor-not-allowed disabled:opacity-40" :disabled="pagination.page <= 1 || historyLoading" @click="changeHistoryPage(pagination.page - 1)">上一页</button>
            <button class="rounded-xl border border-slate-200 px-4 py-2 font-black text-slate-700 disabled:cursor-not-allowed disabled:opacity-40" :disabled="pagination.page >= pagination.last_page || historyLoading" @click="changeHistoryPage(pagination.page + 1)">下一页</button>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>

<script setup lang="ts">
import axios from 'axios';
import { ArrowLeft, CheckCircle2, Clock3, LoaderCircle, QrCode, Wallet } from 'lucide-vue-next';
import QrcodeVue from 'qrcode.vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { Account } from '@/user/account';

type RechargeOrder = {
  order_id: number;
  user_id: number;
  user_name: string;
  out_trade_no: string;
  amount: number;
  recharge_amount?: number;
  credit_amount?: number;
  bonus_amount?: number;
  paid_amount: number;
  status: number;
  status_text: string;
  paid: boolean;
  closed: boolean;
  can_repay: boolean;
  expired_at: string | null;
  created_at: string | null;
  updated_at: string | null;
  qr_code: string | null;
  payway: string;
  payway_name?: string | null;
  wallet?: {
    balance: number;
  };
};

type Pagination = {
  page: number;
  page_size: number;
  total: number;
  last_page: number;
};

type RechargePlan = {
  id?: number;
  sort_order?: number;
  recharge_amount: number;
  credit_amount: number;
};

const router = useRouter();
const rechargePlans = ref<RechargePlan[]>([
  { recharge_amount: 10, credit_amount: 10 },
  { recharge_amount: 20, credit_amount: 20 },
  { recharge_amount: 50, credit_amount: 50 },
  { recharge_amount: 100, credit_amount: 100 },
]);
const paymentEnabled = ref(false);
const customEnabled = ref(false);
const selectedAmount = ref(10);
const customMode = ref(false);
const customAmount = ref('');
const couponCode = ref('');
const creating = ref(false);
const checking = ref(false);
const repaying = ref(false);
const error = ref('');
const currentOrder = ref<RechargeOrder | null>(null);
const orderHistory = ref<RechargeOrder[]>([]);
const historyLoading = ref(false);
const pagination = ref<Pagination>({
  page: 1,
  page_size: 10,
  total: 0,
  last_page: 1,
});
let timer: number | undefined;
let pollingStartedAt = 0;

const balanceText = computed(() => Number(Account.info.wallet?.balance || 0).toFixed(2));
const formatMoney = (value: unknown) => Number(value || 0).toFixed(2);
const payableAmount = computed(() => {
  if (!customMode.value) return selectedAmount.value;
  const value = Number(customAmount.value);
  return Number.isFinite(value) ? Math.max(0, value) : 0;
});

const loadOptions = async () => {
  const res = await axios.get('/user/recharge/options');
  if (res.data?.status === 'success') {
    const plans = Array.isArray(res.data.data.plans) ? res.data.data.plans : [];
    if (plans.length > 0) {
      rechargePlans.value = plans.map((plan: any) => ({
        id: plan.id,
        sort_order: plan.sort_order,
        recharge_amount: Number(plan.recharge_amount || 0),
        credit_amount: Number(plan.credit_amount || plan.recharge_amount || 0),
      }));
    } else if (Array.isArray(res.data.data.amounts)) {
      rechargePlans.value = res.data.data.amounts.map((amount: number) => ({
        recharge_amount: Number(amount),
        credit_amount: Number(amount),
      }));
    }
    customEnabled.value = Boolean(res.data.data.custom_enabled);
    paymentEnabled.value = Boolean(res.data.data.payment_enabled);
    selectedAmount.value = rechargePlans.value[0]?.recharge_amount || 10;
  }
};

const loadPendingOrder = async () => {
  if (!paymentEnabled.value) return;

  const res = await axios.get('/user/recharge/orders/pending');
  if (res.data?.status === 'success' && res.data.data) {
    currentOrder.value = res.data.data;
    syncWallet(res.data.data);
    upsertHistoryOrder(res.data.data);
    if (!currentOrder.value?.paid && !currentOrder.value?.closed) {
      startPolling();
    }
  }
};

const loadOrderHistory = async (page = pagination.value.page) => {
  if (!paymentEnabled.value) return;

  historyLoading.value = true;
  try {
    const res = await axios.get('/user/recharge/orders/history', {
      params: {
        page,
        page_size: pagination.value.page_size,
      },
    });
    if (res.data?.status === 'success') {
      orderHistory.value = res.data.data?.list || [];
      pagination.value = res.data.data?.pagination || pagination.value;
      if (currentOrder.value) {
        const updated = orderHistory.value.find((order) => order.order_id === currentOrder.value?.order_id);
        if (updated) {
          currentOrder.value = updated;
          syncWallet(updated);
        }
      }
    }
  } finally {
    historyLoading.value = false;
  }
};

const changeHistoryPage = async (page: number) => {
  const nextPage = Math.min(Math.max(1, page), pagination.value.last_page);
  await loadOrderHistory(nextPage);
};

const selectAmount = (amount: number) => {
  customMode.value = false;
  selectedAmount.value = amount;
};

const enableCustom = (withDefault = true) => {
  if (!customEnabled.value) return;
  customMode.value = true;
  if (withDefault && !customAmount.value) customAmount.value = '0.01';
};

const createOrder = async () => {
  error.value = '';
  creating.value = true;
  stopPolling();

  try {
    const res = await axios.post('/user/recharge/orders', {
      amount: payableAmount.value,
      coupon_code: couponCode.value,
    });

    if (res.data?.status !== 'success') {
      throw new Error(res.data?.message || '收款码生成失败');
    }

    currentOrder.value = res.data.data;
    syncWallet(res.data.data);
    upsertHistoryOrder(res.data.data);
    await loadOrderHistory();
    startPolling();
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '收款码生成失败';
  } finally {
    creating.value = false;
  }
};

const checkOrder = async () => {
  if (!currentOrder.value) return;
  checking.value = true;

  try {
    const res = await axios.get(`/user/recharge/orders/${currentOrder.value.out_trade_no}`);
    if (res.data?.status === 'success') {
      currentOrder.value = res.data.data;
      syncWallet(res.data.data);
      upsertHistoryOrder(res.data.data);
      void loadOrderHistory();
      if (currentOrder.value?.paid || currentOrder.value?.closed) stopPolling();
    }
  } finally {
    checking.value = false;
  }
};

const repayOrder = async () => {
  if (!currentOrder.value) return;
  error.value = '';
  repaying.value = true;

  try {
    const res = await axios.post(`/user/recharge/orders/${currentOrder.value.out_trade_no}/repay`);

    if (res.data?.status !== 'success') {
      throw new Error(res.data?.message || '重新发起支付失败');
    }

    currentOrder.value = res.data.data;
    syncWallet(res.data.data);
    upsertHistoryOrder(res.data.data);
    await loadOrderHistory();
    startPolling();
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '重新发起支付失败';
  } finally {
    repaying.value = false;
  }
};

const continuePay = async (order: RechargeOrder) => {
  currentOrder.value = order;
  await repayOrder();
};

const upsertHistoryOrder = (order: RechargeOrder) => {
  const index = orderHistory.value.findIndex((item) => item.order_id === order.order_id);
  if (index >= 0) {
    orderHistory.value.splice(index, 1, order);
    return;
  }

  orderHistory.value.unshift(order);
};

const statusBadgeClass = (order: RechargeOrder) => {
  if (order.paid) return 'bg-emerald-100 text-emerald-700';
  if (order.can_repay) return 'bg-blue-100 text-blue-700';
  return 'bg-red-100 text-red-700';
};

const formatTime = (value?: string | null) => {
  if (!value) return '-';

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;

  return date.toLocaleString('zh-CN', {
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  });
};

const syncWallet = (order: RechargeOrder) => {
  if (typeof order.wallet?.balance === 'number') {
    Account.info.wallet.balance = order.wallet.balance;
  }
};

const startPolling = () => {
  stopPolling();
  pollingStartedAt = Date.now();
  scheduleNextPoll();
};

const stopPolling = () => {
  if (timer) window.clearTimeout(timer);
  timer = undefined;
  pollingStartedAt = 0;
};

const scheduleNextPoll = () => {
  if (!currentOrder.value || currentOrder.value.paid || currentOrder.value.closed) {
    stopPolling();
    return;
  }

  const elapsed = Date.now() - pollingStartedAt;
  if (elapsed >= 5 * 60 * 1000) {
    stopPolling();
    return;
  }

  const delay = elapsed < 2 * 60 * 1000 ? 5000 : 10000;
  timer = window.setTimeout(async () => {
    await checkOrder();
    scheduleNextPoll();
  }, delay);
};

const goBack = () => {
  stopPolling();
  if (history.length > 1) {
    router.back();
    return;
  }

  router.push('/');
};

onMounted(async () => {
  await loadOptions();
  await loadOrderHistory();
  await loadPendingOrder();
});

onBeforeUnmount(stopPolling);
</script>
