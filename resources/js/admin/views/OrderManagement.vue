<script setup lang="ts">
import axios from 'axios';
import { computed, onMounted, reactive, ref } from 'vue';
import { Eye, RefreshCw, Search, X } from 'lucide-vue-next';

type OptionItem = {
  value: number;
  label: string;
};

type AdminOrder = {
  id: number;
  user_id: number;
  user_name: string;
  user_phone: string | null;
  out_trade_no: string;
  detail: string | null;
  goods_type: number;
  goods_type_text: string;
  order_price: number;
  buyer_pay_price: number;
  refund_price: number;
  status: number;
  status_text: string;
  channel: number | null;
  channel_text: string;
  channel_order_id: string | null;
  channel_trade_no: string | null;
  channel_payway_name: string | null;
  channel_order_status: string | null;
  channel_payment: number;
  payment_log_count?: number;
  pay_date: string | null;
  expired_at: string | null;
  refunded_at: string | null;
  created_at: string | null;
  updated_at: string | null;
};

type PaymentLog = {
  id: number;
  provider: string;
  endpoint: string;
  method: string;
  http_status: number | null;
  result_code: string | null;
  biz_result_code: string | null;
  success: boolean;
  duration_ms: number | null;
  error_message: string | null;
  request_payload: unknown;
  response_payload: unknown;
  created_at: string | null;
};

type WalletTransaction = {
  id: number;
  direction: string;
  price: number;
  detail: string | null;
  transaction_type_text: string;
  transaction_data: unknown;
  transaction_at: string | null;
};

const orders = ref<AdminOrder[]>([]);
const selectedOrder = ref<AdminOrder | null>(null);
const paymentLogs = ref<PaymentLog[]>([]);
const walletTransactions = ref<WalletTransaction[]>([]);
const loading = ref(false);
const detailLoading = ref(false);
const page = ref(1);
const total = ref(0);
const lastPage = ref(1);
const filtersLoaded = ref(false);
const filterOptions = reactive({
  statuses: [] as OptionItem[],
  channels: [] as OptionItem[],
  goodsTypes: [] as OptionItem[],
});
const filters = reactive({
  keyword: '',
  status: '',
  channel: '',
  goods_type: '',
  created_from: '',
  created_to: '',
});

const responseData = (response: any) => response.data?.data || {};
const money = (value: unknown) => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const dateText = (value?: string | null) => (value ? new Date(value).toLocaleString() : '-');
const jsonText = (value: unknown) => JSON.stringify(value ?? {}, null, 2);

const currentUserText = computed(() => {
  if (!selectedOrder.value) return '-';
  return `${selectedOrder.value.user_name || selectedOrder.value.user_phone || '未命名用户'} / ID ${selectedOrder.value.user_id}`;
});

const loadOrders = async (targetPage = page.value) => {
  loading.value = true;
  try {
    const res = await axios.get('/api/admin/orders', {
      params: {
        keyword: filters.keyword || undefined,
        status: filters.status || undefined,
        channel: filters.channel || undefined,
        goods_type: filters.goods_type || undefined,
        created_from: filters.created_from || undefined,
        created_to: filters.created_to || undefined,
        page: targetPage,
        per_page: 20,
      },
    });
    const data = responseData(res);
    orders.value = data.list || [];
    total.value = Number(data.total || 0);
    page.value = Number(data.current_page || targetPage);
    lastPage.value = Number(data.last_page || 1);
    if (!filtersLoaded.value && data.filters) {
      filterOptions.statuses = data.filters.statuses || [];
      filterOptions.channels = data.filters.channels || [];
      filterOptions.goodsTypes = data.filters.goods_types || [];
      filtersLoaded.value = true;
    }
  } finally {
    loading.value = false;
  }
};

const searchOrders = async () => {
  await loadOrders(1);
};

const resetFilters = async () => {
  filters.keyword = '';
  filters.status = '';
  filters.channel = '';
  filters.goods_type = '';
  filters.created_from = '';
  filters.created_to = '';
  await loadOrders(1);
};

const changePage = async (target: number) => {
  if (target < 1 || target > lastPage.value || target === page.value) return;
  await loadOrders(target);
};

const openDetail = async (order: AdminOrder) => {
  selectedOrder.value = order;
  paymentLogs.value = [];
  walletTransactions.value = [];
  detailLoading.value = true;
  try {
    const res = await axios.get(`/api/admin/orders/${order.id}`);
    const data = responseData(res);
    selectedOrder.value = data.order || order;
    paymentLogs.value = data.payment_logs || [];
    walletTransactions.value = data.wallet_transactions || [];
  } finally {
    detailLoading.value = false;
  }
};

const closeDetail = () => {
  selectedOrder.value = null;
  paymentLogs.value = [];
  walletTransactions.value = [];
};

const statusClass = (order: AdminOrder) => {
  if (order.status === 3) return 'bg-emerald-100 text-emerald-700';
  if (order.status === 0) return 'bg-blue-100 text-blue-700';
  if (order.status < 0) return 'bg-red-100 text-red-700';
  return 'bg-amber-100 text-amber-700';
};

onMounted(() => loadOrders());
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">订单流水</h1>
        <p class="mt-1 text-sm text-gray-500">查看用户订单、支付状态、支付接口日志和余额流水。</p>
      </div>
      <button class="inline-flex items-center justify-center gap-2 rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white" @click="loadOrders()"><RefreshCw :size="17" /> 刷新</button>
    </header>

    <section class="rounded-xl bg-white p-5 shadow-sm">
      <div class="grid gap-3 lg:grid-cols-[1.4fr_0.8fr_0.8fr_0.8fr_0.8fr_0.8fr_auto]">
        <input v-model="filters.keyword" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400" placeholder="搜网站订单号、收钱吧订单号、交易号、用户ID、手机号" @keyup.enter="searchOrders" />
        <select v-model="filters.status" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400">
          <option value="">全部状态</option>
          <option v-for="item in filterOptions.statuses" :key="item.value" :value="item.value">{{ item.label }}</option>
        </select>
        <select v-model="filters.channel" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400">
          <option value="">全部通道</option>
          <option v-for="item in filterOptions.channels" :key="item.value" :value="item.value">{{ item.label }}</option>
        </select>
        <select v-model="filters.goods_type" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400">
          <option value="">全部类型</option>
          <option v-for="item in filterOptions.goodsTypes" :key="item.value" :value="item.value">{{ item.label }}</option>
        </select>
        <input v-model="filters.created_from" type="date" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400" />
        <input v-model="filters.created_to" type="date" class="rounded-lg border border-gray-200 px-3 py-2 text-sm outline-none focus:border-blue-400" />
        <div class="flex gap-2">
          <button class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white" @click="searchOrders"><Search :size="16" /> 查询</button>
          <button class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-700" @click="resetFilters">重置</button>
        </div>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl bg-white shadow-sm">
      <div class="overflow-x-auto">
        <table class="w-full min-w-[1280px] text-left text-sm">
          <thead class="bg-gray-50 text-xs text-gray-500">
            <tr>
              <th class="px-4 py-3">订单</th>
              <th class="px-4 py-3">用户</th>
              <th class="px-4 py-3">类型</th>
              <th class="px-4 py-3">金额</th>
              <th class="px-4 py-3">实付</th>
              <th class="px-4 py-3">状态</th>
              <th class="px-4 py-3">支付通道</th>
              <th class="px-4 py-3">收钱吧订单号</th>
              <th class="px-4 py-3">日志</th>
              <th class="px-4 py-3">创建时间</th>
              <th class="px-4 py-3 text-right">操作</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="order in orders" :key="order.id" class="hover:bg-gray-50">
              <td class="px-4 py-4">
                <div class="font-mono text-xs font-semibold text-gray-900">{{ order.out_trade_no }}</div>
                <div class="mt-1 text-xs text-gray-400">ID {{ order.id }}</div>
              </td>
              <td class="px-4 py-4">
                <div class="font-semibold text-gray-900">{{ order.user_name || order.user_phone || '未命名用户' }}</div>
                <div class="text-xs text-gray-500">{{ order.user_phone || '-' }} · ID {{ order.user_id }}</div>
              </td>
              <td class="px-4 py-4 text-gray-600">{{ order.goods_type_text }}</td>
              <td class="px-4 py-4 font-mono text-gray-900">{{ money(order.order_price) }}</td>
              <td class="px-4 py-4 font-mono text-gray-900">{{ money(order.channel_payment || order.buyer_pay_price) }}</td>
              <td class="px-4 py-4">
                <span class="rounded-full px-2.5 py-1 text-xs font-bold" :class="statusClass(order)">{{ order.status_text }}</span>
                <div v-if="order.channel_order_status" class="mt-1 text-xs text-gray-400">{{ order.channel_order_status }}</div>
              </td>
              <td class="px-4 py-4">
                <div class="text-gray-700">{{ order.channel_text }}</div>
                <div class="text-xs text-gray-400">{{ order.channel_payway_name || '-' }}</div>
              </td>
              <td class="px-4 py-4">
                <div class="max-w-[180px] truncate font-mono text-xs text-gray-500">{{ order.channel_order_id || '-' }}</div>
                <div class="max-w-[180px] truncate font-mono text-xs text-gray-400">{{ order.channel_trade_no || '' }}</div>
              </td>
              <td class="px-4 py-4 text-gray-600">{{ order.payment_log_count || 0 }}</td>
              <td class="px-4 py-4 text-gray-500">{{ dateText(order.created_at) }}</td>
              <td class="px-4 py-4 text-right">
                <button class="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white" @click="openDetail(order)"><Eye :size="15" /> 查看</button>
              </td>
            </tr>
            <tr v-if="!orders.length && !loading">
              <td colspan="11" class="px-5 py-12 text-center text-gray-400">暂无订单</td>
            </tr>
            <tr v-if="loading">
              <td colspan="11" class="px-5 py-12 text-center text-gray-400">加载中...</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="flex items-center justify-between border-t border-gray-100 px-5 py-4 text-sm">
        <button class="rounded-lg border border-gray-200 px-3 py-2 font-semibold disabled:cursor-not-allowed disabled:opacity-40" :disabled="page <= 1" @click="changePage(page - 1)">上一页</button>
        <span class="text-gray-500">共 {{ total }} 条，第 {{ page }} / {{ lastPage }} 页</span>
        <button class="rounded-lg border border-gray-200 px-3 py-2 font-semibold disabled:cursor-not-allowed disabled:opacity-40" :disabled="page >= lastPage" @click="changePage(page + 1)">下一页</button>
      </div>
    </section>

    <div v-if="selectedOrder" class="fixed inset-0 z-50 flex justify-end bg-black/40">
      <aside class="h-full w-full max-w-5xl overflow-y-auto bg-white shadow-xl">
        <div class="sticky top-0 z-10 flex items-center justify-between border-b border-gray-100 bg-white px-6 py-4">
          <div>
            <h2 class="text-xl font-bold text-gray-900">订单详情</h2>
            <p class="mt-1 font-mono text-xs text-gray-500">{{ selectedOrder.out_trade_no }}</p>
          </div>
          <button class="rounded-lg p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-600" @click="closeDetail">
            <X :size="20" />
          </button>
        </div>

        <div class="space-y-6 p-6">
          <div v-if="detailLoading" class="rounded-xl bg-gray-50 p-6 text-center text-sm text-gray-500">加载详情中...</div>

          <section class="grid gap-4 md:grid-cols-4">
            <div class="rounded-xl bg-gray-50 p-4">
              <div class="text-xs text-gray-400">用户</div>
              <div class="mt-2 text-sm font-semibold text-gray-900">{{ currentUserText }}</div>
              <div class="mt-1 text-xs text-gray-500">{{ selectedOrder.user_phone || '-' }}</div>
            </div>
            <div class="rounded-xl bg-gray-50 p-4">
              <div class="text-xs text-gray-400">订单金额</div>
              <div class="mt-2 font-mono text-xl font-bold text-gray-900">{{ money(selectedOrder.order_price) }}</div>
            </div>
            <div class="rounded-xl bg-gray-50 p-4">
              <div class="text-xs text-gray-400">实付金额</div>
              <div class="mt-2 font-mono text-xl font-bold text-gray-900">{{ money(selectedOrder.channel_payment || selectedOrder.buyer_pay_price) }}</div>
            </div>
            <div class="rounded-xl bg-gray-50 p-4">
              <div class="text-xs text-gray-400">状态</div>
              <div class="mt-2">
                <span class="rounded-full px-2.5 py-1 text-xs font-bold" :class="statusClass(selectedOrder)">{{ selectedOrder.status_text }}</span>
              </div>
            </div>
          </section>

          <section class="rounded-xl border border-gray-100 p-5">
            <h3 class="font-bold text-gray-900">订单信息</h3>
            <div class="mt-4 grid gap-3 text-sm md:grid-cols-2">
              <div>
                <span class="text-gray-400">网站订单号：</span><span class="font-mono">{{ selectedOrder.out_trade_no }}</span>
              </div>
              <div>
                <span class="text-gray-400">收钱吧订单号：</span><span class="font-mono">{{ selectedOrder.channel_order_id || '-' }}</span>
              </div>
              <div>
                <span class="text-gray-400">支付交易号：</span><span class="font-mono">{{ selectedOrder.channel_trade_no || '-' }}</span>
              </div>
              <div><span class="text-gray-400">支付方式：</span>{{ selectedOrder.channel_payway_name || selectedOrder.channel_text }}</div>
              <div><span class="text-gray-400">创建时间：</span>{{ dateText(selectedOrder.created_at) }}</div>
              <div><span class="text-gray-400">支付时间：</span>{{ dateText(selectedOrder.pay_date) }}</div>
              <div><span class="text-gray-400">过期时间：</span>{{ dateText(selectedOrder.expired_at) }}</div>
              <div><span class="text-gray-400">退款时间：</span>{{ dateText(selectedOrder.refunded_at) }}</div>
              <div class="md:col-span-2"><span class="text-gray-400">订单说明：</span>{{ selectedOrder.detail || '-' }}</div>
            </div>
          </section>

          <section class="rounded-xl border border-gray-100 p-5">
            <h3 class="font-bold text-gray-900">余额流水</h3>
            <div v-if="!walletTransactions.length" class="mt-4 rounded-lg bg-gray-50 p-5 text-center text-sm text-gray-400">暂无余额流水</div>
            <div v-else class="mt-4 overflow-x-auto">
              <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500">
                  <tr>
                    <th class="px-3 py-2">ID</th>
                    <th class="px-3 py-2">方向</th>
                    <th class="px-3 py-2">金额</th>
                    <th class="px-3 py-2">类型</th>
                    <th class="px-3 py-2">说明</th>
                    <th class="px-3 py-2">时间</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  <tr v-for="item in walletTransactions" :key="item.id">
                    <td class="px-3 py-3">{{ item.id }}</td>
                    <td class="px-3 py-3">{{ item.direction }}</td>
                    <td class="px-3 py-3 font-mono">{{ money(item.price) }}</td>
                    <td class="px-3 py-3">{{ item.transaction_type_text }}</td>
                    <td class="px-3 py-3">{{ item.detail || '-' }}</td>
                    <td class="px-3 py-3 text-gray-500">{{ dateText(item.transaction_at) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>

          <section class="rounded-xl border border-gray-100 p-5">
            <h3 class="font-bold text-gray-900">支付接口日志</h3>
            <div v-if="!paymentLogs.length" class="mt-4 rounded-lg bg-gray-50 p-5 text-center text-sm text-gray-400">暂无支付接口日志</div>
            <div v-else class="mt-4 space-y-3">
              <article v-for="log in paymentLogs" :key="log.id" class="rounded-xl border border-gray-100 p-4">
                <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                  <div>
                    <div class="font-mono text-sm font-semibold text-gray-900">{{ log.method }} {{ log.endpoint }}</div>
                    <div class="mt-1 text-xs text-gray-500">{{ dateText(log.created_at) }} · HTTP {{ log.http_status || '-' }} · {{ log.duration_ms || 0 }}ms</div>
                  </div>
                  <span class="w-fit rounded-full px-2.5 py-1 text-xs font-bold" :class="log.success ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700'">
                    {{ log.success ? '成功' : '失败' }}
                  </span>
                </div>
                <div class="mt-3 grid gap-2 text-xs text-gray-500 md:grid-cols-3">
                  <div>result_code：{{ log.result_code || '-' }}</div>
                  <div>biz_result_code：{{ log.biz_result_code || '-' }}</div>
                  <div>错误：{{ log.error_message || '-' }}</div>
                </div>
                <details class="mt-3 rounded-lg bg-gray-50 p-3 text-xs">
                  <summary class="cursor-pointer font-semibold text-gray-700">查看请求与响应 JSON</summary>
                  <div class="mt-3 grid gap-3 md:grid-cols-2">
                    <pre class="max-h-80 overflow-auto rounded-lg bg-white p-3 whitespace-pre-wrap text-gray-600">{{ jsonText(log.request_payload) }}</pre>
                    <pre class="max-h-80 overflow-auto rounded-lg bg-white p-3 whitespace-pre-wrap text-gray-600">{{ jsonText(log.response_payload) }}</pre>
                  </div>
                </details>
              </article>
            </div>
          </section>
        </div>
      </aside>
    </div>
  </div>
</template>
