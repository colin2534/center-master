<script lang="ts">
import { Search, RefreshCw } from 'lucide-vue-next';
import { defineComponent } from 'vue';
import Paginator from '@/components/Paginator.vue';
import type {
  ApiResponse,
  PaginatorQueryResponse_Meta_Pagination,
  PaginatorQueryResponse,
} from '@/plugins/Api';

function defaultQueryForm() {
  return {
    id: '',
    out_trade_no: '',
    status: '',
    page: 1,
  };
}

interface OrderItem {
  id: number;
  out_trade_no: string;
  user_id: number;
  goods_type: number;
  goods_type_name: string;
  goods_id: number | null;
  goods_data: any;
  order_price: number | null;
  buyer_pay_price: number | null;
  status: number;
  status_name: string;
  channel: number | null;
  channel_name: string;
  pay_type: number | null;
  pay_date: string | null;
  created_at: string | null;
  detail: string | null;
}

export default defineComponent({
  name: 'OrderList',
  components: {
    Search,
    RefreshCw,
    Paginator,
  },
  data() {
    return {
      orders: [] as OrderItem[],
      loading: false,
      pagination: {
        count: 0,
        current_page: 0,
        per_page: 0,
        total: 0,
        total_pages: 0,
      } as PaginatorQueryResponse_Meta_Pagination,
      // 查询表单
      form: defaultQueryForm() as Record<any, any>,
      ext: {
        statusList: {} as Record<any, any>,
        channelList: {} as Record<any, any>,
      },
    };
  },
  mounted() {
    this.loadOrders();
  },
  methods: {
    loadOrders() {
      this.loading = true;
      this.$api.Request(
        {
          url: this.$path.userCenter.order.list,
          method: 'GET',
          params: this.form,
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            const d = response.data as PaginatorQueryResponse;
            this.pagination = d.meta.pagination;
            this.ext.statusList = d.extends.statusList;
            this.ext.channelList = d.extends.channelList;
            this.orders = d.list;
          }
        },
        (error: any) => {
          console.error('加载订单列表失败', error);
        },
        () => {
          this.loading = false;
        },
      );
    },
    // 搜索
    handleSearch() {
      this.loadOrders();
    },
    // 重置搜索
    handleReset() {
      this.form = defaultQueryForm();
      this.loadOrders();
    },
    // 分页变化
    handlePageChange(page: number) {
      this.form.page = page;
      this.loadOrders();
    },
    // 查看订单详情
    viewDetail(id: number) {
      location.hash = `/order/detail?id=${id}`;
    },
    toPay(id: number) {
      window.open(
        `/order#/pay?order_id=${id}&to_path=${encodeURIComponent(`/user#/order/detail?id=${id}`)}`,
      );
    },
  },
});
</script>

<template>
  <div class="">
    <!-- 页面头部 -->
    <div class="mb-6 flex items-center justify-between">
      <h1 class="text-2xl font-bold text-slate-800">订单列表</h1>
      <button
        @click="handleSearch"
        class="flex items-center gap-2 rounded-lg px-4 py-2 font-medium text-slate-600 transition-all duration-200 hover:bg-slate-100"
      >
        <RefreshCw class="h-4 w-4" />
        刷新
      </button>
    </div>

    <!-- 查询表单 -->
    <div class="mb-6 rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
      <div class="flex flex-row flex-wrap items-center gap-4">
        <!-- 订单 ID -->
        <div>
          <label class="block w-40 text-sm font-medium text-slate-700"
            >订单 ID</label
          >
          <input
            v-model="form.id"
            type="text"
            placeholder="请输入订单 ID"
            class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-transparent focus:ring-2 focus:ring-blue-500 focus:outline-none"
          />
        </div>
        <!-- 订单号 -->
        <div>
          <label class="block w-40 text-sm font-medium text-slate-700"
            >订单号</label
          >
          <input
            v-model="form.out_trade_no"
            type="text"
            placeholder="请输入订单号"
            class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-transparent focus:ring-2 focus:ring-blue-500 focus:outline-none"
          />
        </div>
        <!-- 订单状态 -->
        <div>
          <label class="block w-40 text-sm font-medium text-slate-700"
            >订单状态</label
          >
          <select
            v-model="form.status"
            class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-transparent focus:ring-2 focus:ring-blue-500 focus:outline-none"
          >
            <option value="">全部</option>
            <option
              v-for="(name, val) in ext.statusList"
              :key="val"
              :value="val"
            >
              {{ name }}
            </option>
          </select>
        </div>
      </div>
      <!-- 操作按钮 -->
      <div class="mt-4 flex items-center gap-4">
        <button
          @click="handleSearch"
          class="flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 font-medium text-white transition-all duration-200 hover:bg-blue-700"
        >
          <Search class="h-4 w-4" />
          搜索
        </button>
        <button
          @click="handleReset"
          class="rounded-lg px-4 py-2 font-medium text-slate-600 transition-all duration-200 hover:bg-slate-100"
        >
          重置
        </button>
      </div>
    </div>

    <!-- 数据列表 -->
    <div v-if="loading" class="rounded-xl bg-white py-12 text-center shadow-sm">
      <div
        class="inline-block h-8 w-8 animate-spin rounded-full border-4 border-blue-600 border-t-transparent"
      ></div>
      <p class="mt-4 text-slate-500">加载中...</p>
    </div>

    <div
      v-else-if="orders.length === 0"
      class="rounded-xl bg-white py-12 text-center shadow-sm"
    >
      <p class="text-slate-500">暂无订单数据</p>
    </div>

    <div
      v-else
      class="overflow-hidden rounded-xl border border-slate-100 bg-white shadow-sm"
    >
      <div class="overflow-x-auto">
        <table class="w-full">
          <thead class="bg-slate-50">
            <tr>
              <th
                class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
              >
                订单ID
              </th>
              <th
                class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
              >
                订单号
              </th>
              <th
                class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
              >
                商品类型
              </th>
              <th>订单信息</th>
              <th
                class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
              >
                订单金额
              </th>
              <th
                class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
              >
                支付金额
              </th>
              <th
                class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
              >
                支付方式
              </th>
              <th
                class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
              >
                状态
              </th>
              <th
                class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
              >
                创建时间
              </th>
              <th
                class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
              >
                操作
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="order in orders"
              :key="order.id"
              class="transition-colors duration-150 hover:bg-slate-50"
            >
              <td class="px-4 py-3 text-sm text-slate-900">{{ order.id }}</td>
              <td class="px-4 py-3 font-mono text-sm text-slate-600">
                {{ order.out_trade_no }}
              </td>
              <td class="px-4 py-3 text-sm text-slate-600">
                {{ order.goods_type_name }}
              </td>
              <td class="px-4 py-3 text-sm text-slate-600">
                {{ order.detail }}
              </td>
              <td class="px-4 py-3 text-sm text-slate-600">
                ¥{{ order.order_price }}
              </td>
              <td class="px-4 py-3 text-sm text-slate-600">
                <span
                  v-if="order.buyer_pay_price !== null"
                  class="text-slate-900"
                >
                  ¥{{ order.buyer_pay_price }}</span
                >
                <span v-else class="text-slate-400">-</span>
              </td>
              <td class="px-4 py-3 text-sm text-slate-600">
                {{ order.channel ? ext.channelList[order.channel] : '-' }}
              </td>
              <td class="px-4 py-3">
                <span
                  class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                  >{{ ext.statusList?.[order.status] }}</span
                >
              </td>
              <td class="px-4 py-3 text-sm text-slate-600">
                {{ $api.dayjs(order.created_at).format('YYYY-MM-DD HH:mm:ss') }}
              </td>
              <td class="text-sm">
                <button
                  @click="viewDetail(order.id)"
                  class="cursor-pointer p-2 font-medium text-blue-600 transition-colors duration-150 hover:text-blue-800"
                >
                  详情
                </button>
                <button
                  v-if="order.status == 0"
                  @click="toPay(order.id)"
                  class="cursor-pointer p-2 font-medium text-emerald-600 transition-colors duration-150 hover:text-emerald-800"
                >
                  付款
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- 分页 -->
    <template v-if="orders.length">
      <paginator
        :count="pagination.count"
        :current_page="pagination.current_page"
        :per_page="pagination.per_page"
        :total="pagination.total"
        :total_pages="pagination.total_pages"
        @page-change="handlePageChange"
      />
    </template>
  </div>
</template>
