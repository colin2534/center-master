<script lang="ts">
import { Search, Loader2 } from 'lucide-vue-next';
import { defineComponent } from 'vue';
import Paginator from '@/components/Paginator.vue';
import type {
  ApiResponse,
  PaginatorQueryResponse_Meta_Pagination,
  PaginatorQueryResponse,
} from '@/plugins/Api';

interface TestCardItem {
  id: number;
  password: number;
  user_id: number;
  view_report: boolean;
  goods_id: number;
  goods_name: string | null;
  goods_version: string;
  api_test_id: string | null;
  api_report_id: string | null;
  test_finish: boolean | null;
  report_finish: boolean | null;
  note: string | null;
  group_id: number | null;
  group_name: string | null;
  expired_at: string | null;
  created_at: string;
  updated_at: string;
}

export default defineComponent({
  name: 'TestCardQuery',
  components: {
    Search,
    Loader2,
    Paginator,
  },
  data() {
    return {
      // 查询表单
      searchForm: {
        id: '',
        group_id: '',
      } as Record<any, any>,

      // 查询结果
      tableData: [] as TestCardItem[],
      selectedCards: [] as number[],
      selectAll: false,
      pagination: {
        count: 0,
        current_page: 1,
        per_page: 15,
        total: 0,
        total_pages: 0,
      } as PaginatorQueryResponse_Meta_Pagination,

      // 加载状态
      loading: false,
      searching: false,

      // 消息
      message: '',
      messageType: '' as 'success' | 'error' | '',

      // 添加到分组对话框
      showAddToGroupDialog: false,
      groupId: '',
      addingToGroup: false,
    };
  },
  mounted() {
    for (const k in this.$route.query) {
      this.searchForm[k] = this.$route.query[k];
    }
    this.loadData();
  },
  methods: {
    // 加载数据
    loadData(page: number = 1) {
      this.searching = true;

      const params = {
        page: page,
      } as Record<any, any>;
      for (const k in this.searchForm) {
        params[k] = this.searchForm[k];
      }

      this.$api.Request(
        {
          url: this.$path.userCenter.testcard.query,
          method: 'GET',
          params: params,
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            const d = response.data as PaginatorQueryResponse;
            this.tableData = d.list || [];
            this.pagination = d.meta.pagination;
            this.selectedCards = [];
            this.selectAll = false;
          }
        },
        (error: any) => {
          this.showMessage(
            error?.response?.data?.message || '查询失败，请稍后重试',
            'error',
          );
        },
        () => {
          this.searching = false;
        },
      );
    },

    // 执行搜索
    handleSearch() {
      this.loadData(1);
    },

    // 重置搜索
    handleReset() {
      this.searchForm.id = '';
      this.loadData(1);
    },

    // 分页变化
    handlePageChange(page: number) {
      this.loadData(page);
    },

    // 显示消息
    showMessage(message: string, type: 'success' | 'error') {
      this.message = message;
      this.messageType = type;
      setTimeout(() => {
        this.message = '';
        this.messageType = '';
      }, 3000);
    },

    // 格式化日期
    formatDate(dateStr: string | null) {
      if (!dateStr) return '-';
      return this.$api.dayjs(dateStr).format('YYYY-MM-DD HH:mm:ss');
    },

    // 格式化布尔值
    formatBoolean(value: boolean | null) {
      if (value === null) return '-';
      return value ? '是' : '-';
    },

    // 查看详情
    handleView(id: number) {
      this.$router.push(`/testcard/detail/${id}`);
    },

    // 单选/取消单选
    toggleSelection(cardId: number) {
      const index = this.selectedCards.indexOf(cardId);
      if (index > -1) {
        this.selectedCards.splice(index, 1);
      } else {
        this.selectedCards.push(cardId);
      }
      this.updateSelectAllState();
    },

    // 全选/取消全选
    toggleSelectAll() {
      if (this.selectAll) {
        this.selectedCards = this.tableData.map((item) => item.id);
      } else {
        this.selectedCards = [];
      }
    },

    // 更新全选状态
    updateSelectAllState() {
      this.selectAll =
        this.tableData.length > 0 &&
        this.selectedCards.length === this.tableData.length;
    },

    // 打开添加到分组对话框
    openAddToGroupDialog() {
      if (this.selectedCards.length === 0) {
        this.showMessage('请先选择要添加的测评卡', 'error');
        return;
      }
      this.groupId = '';
      this.showAddToGroupDialog = true;
    },

    // 关闭添加到分组对话框
    closeAddToGroupDialog() {
      this.showAddToGroupDialog = false;
      this.groupId = '';
    },

    // 确认添加到分组
    handleAddToGroup() {
      if (!this.groupId.trim()) {
        this.showMessage('请输入分组 ID', 'error');
        return;
      }

      const groupIdNum = parseInt(this.groupId.trim());
      if (isNaN(groupIdNum) || groupIdNum <= 0) {
        this.showMessage('分组 ID 必须是正整数', 'error');
        return;
      }

      this.addingToGroup = true;

      this.$api.Request(
        {
          url: this.$path.userCenter.testcard.queryAddToGroup,
          method: 'POST',
          data: {
            card_ids: this.selectedCards,
            group_id: groupIdNum,
          },
        },
        (response: any) => {
          if (response.status === 'success') {
            alert('添加成功');
            this.closeAddToGroupDialog();
            this.loadData(this.pagination.current_page);
          }
        },
        (error: any) => {
          this.showMessage(
            error?.response?.data?.message || '操作失败，请稍后重试',
            'error',
          );
        },
        () => {
          this.addingToGroup = false;
        },
      );
    },

    testWorkflow() {
      // this.$api.Request(
      //   {
      //     url: this.$path.userCenter.workflow_v2.create + `?type=1`,
      //     method: 'POST',
      //     data: {
      //       prompt: '在山顶看下，梯田，金黄的稻田',
      //     },
      //   },
      //   (result) => {
      //     console.debug(result);
      //   },
      // );
      // this.$api.Request(
      //   {
      //     url: this.$path.userCenter.workflow_v2.detail + `/1`,
      //     method: 'GET',
      //   },
      //   (result) => {
      //     console.debug(result);
      //   },
      // );
    },
  },
});
</script>

<template>
  <div class="">
    <div class="mx-auto space-y-6">
      <!-- 页面标题 -->
      <div>
        <h1 class="text-2xl font-bold text-slate-800">测评卡查询</h1>
        <p class="mt-1 text-sm text-slate-500">查询和管理您的测评卡</p>
      </div>

      <!-- 上部：查询表单 -->
      <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="mb-4 text-lg font-semibold text-slate-800">查询条件</h2>
        <div class="flex flex-wrap items-end gap-4">
          <!-- ID 查询 -->
          <div class="max-w-40 flex-1">
            <label class="mb-1 block text-sm font-medium text-slate-700"
              >测评卡号</label
            >
            <input
              v-model="searchForm.id"
              type="text"
              class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500"
              @keyup.enter="handleSearch"
            />
          </div>
          <div class="max-w-40 flex-1">
            <label class="mb-1 block text-sm font-medium text-slate-700"
              >分组编号</label
            >
            <input
              v-model="searchForm.group_id"
              type="text"
              class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500"
              @keyup.enter="handleSearch"
            />
          </div>

          <!-- 查询按钮 -->
          <button
            @click="handleSearch"
            :disabled="searching"
            class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-6 py-2 font-medium text-white transition-colors hover:bg-blue-700 disabled:bg-blue-400"
          >
            <Search v-if="!searching" class="h-4 w-4" />
            <Loader2 v-else class="h-4 w-4 animate-spin" />
            {{ searching ? '查询中...' : '查询' }}
          </button>

          <!-- 重置按钮 -->
          <button
            @click="handleReset"
            :disabled="searching"
            class="rounded-lg bg-slate-100 px-6 py-2 font-medium text-slate-700 transition-colors hover:bg-slate-200 disabled:bg-slate-50"
          >
            重置
          </button>

<!--          <button-->
<!--            @click="testWorkflow"-->
<!--            class="rounded-lg bg-slate-100 px-6 py-2 font-medium text-slate-700 transition-colors hover:bg-slate-200 disabled:bg-slate-50"-->
<!--          >-->
<!--            测试-->
<!--          </button>-->

          <!-- 消息提示 -->
          <div
            v-if="message"
            class="flex items-center gap-2 text-sm"
            :class="{
              'text-green-600': messageType === 'success',
              'text-red-600': messageType === 'error',
            }"
          >
            {{ message }}
          </div>
        </div>
      </div>

      <!-- 中部：查询结果表格 -->
      <div
        class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
      >
        <div
          class="flex items-center justify-between border-b border-slate-200 px-6 py-4"
        >
          <h2 class="text-lg font-semibold text-slate-800">查询结果</h2>

          <!-- 添加到分组按钮 -->
          <button
            v-if="selectedCards.length > 0"
            @click="openAddToGroupDialog"
            class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-blue-700"
          >
            添加到分组 (已选 {{ selectedCards.length }} 个)
          </button>
        </div>

        <!-- 表格 -->
        <div class="overflow-x-auto">
          <table class="w-full">
            <thead class="bg-slate-50">
              <tr>
                <th
                  class="w-12 px-4 py-3 text-center text-xs font-medium tracking-wider text-slate-500 uppercase"
                >
                  <input
                    type="checkbox"
                    :checked="selectAll"
                    @change="toggleSelectAll"
                    class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                  />
                </th>
                <th
                  class="w-24 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
                >
                  卡号
                </th>
                <th
                  class="w-20 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
                >
                  密码
                </th>
                <th
                  class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
                >
                  测评产品
                </th>
                <th
                  class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
                >
                  分组
                </th>
                <th
                  class="w-22 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
                >
                  可看报告
                </th>
                <th
                  class="w-22 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
                >
                  已使用
                </th>
                <th
                  class="w-22 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
                >
                  测试完成
                </th>
                <th
                  class="w-22 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
                >
                  报告生成
                </th>
                <th
                  class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
                >
                  备注
                </th>
                <th
                  class="w-44 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
                >
                  过期时间
                </th>
                <th
                  class="w-44 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
                >
                  创建时间
                </th>
                <th
                  class="w-32 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase"
                >
                  操作
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 bg-white">
              <tr v-if="tableData.length === 0">
                <td colspan="12" class="px-4 py-12 text-center text-slate-400">
                  <p>暂无数据</p>
                </td>
              </tr>
              <tr
                v-for="item in tableData"
                :key="item.id"
                class="transition-colors hover:bg-slate-50"
              >
                <td class="px-4 py-3 text-center">
                  <input
                    type="checkbox"
                    :checked="selectedCards.includes(item.id)"
                    @change="toggleSelection(item.id)"
                    class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                  />
                </td>
                <td class="px-4 py-3 text-sm font-medium text-slate-900">
                  {{ item.id }}
                </td>
                <td class="px-4 py-3 text-sm font-medium text-slate-900">
                  {{ item.password }}
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  <span v-if="item.goods_name" class="text-slate-700">{{
                    item.goods_name
                  }}</span>
                  <span v-if="item.goods_version" class="ml-1 text-slate-400"
                    >版本 ({{ item.goods_version }})</span
                  >
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  <template v-if="item.group_id">
                    <span class="text-slate-700">{{ item.group_name }}</span>
                    <span class="ml-1 text-slate-400"
                      >({{ item.group_id }})</span
                    >
                  </template>
                  <span v-else>-</span>
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  {{ formatBoolean(item.view_report) }}
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  {{ item?.api_test_id ? '是' : '-' }}
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  {{ item.test_finish ? '是' : '-' }}
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  {{ item.report_finish ? '是' : '-' }}
                </td>
                <td
                  class="max-w-[150px] truncate px-4 py-3 text-sm text-slate-700"
                  :title="item.note || ''"
                >
                  {{ item.note || '-' }}
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  {{ formatDate(item.expired_at) }}
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  {{ formatDate(item.created_at) }}
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  <button
                    @click="handleView(item.id)"
                    class="rounded px-3 py-1 text-xs text-blue-600 transition-colors hover:bg-blue-50 hover:text-blue-800"
                  >
                    查看
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- 下部：分页 -->
      <template v-if="tableData.length">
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

    <!-- 添加到分组对话框 -->
    <div
      v-if="showAddToGroupDialog"
      class="bg-opacity-50 fixed inset-0 z-50 flex items-center justify-center bg-black"
      @click.self="closeAddToGroupDialog"
    >
      <div class="mx-4 w-full max-w-md rounded-xl bg-white p-6 shadow-lg">
        <h3 class="mb-4 text-lg font-semibold text-slate-800">添加到分组</h3>

        <div class="mb-4">
          <label class="mb-1 block text-sm font-medium text-slate-700"
            >分组 ID</label
          >
          <input
            v-model="groupId"
            type="text"
            placeholder="请输入分组 ID"
            class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500"
            @keyup.enter="handleAddToGroup"
          />
        </div>

        <div class="flex justify-end gap-3">
          <button
            @click="closeAddToGroupDialog"
            class="rounded-lg bg-slate-100 px-4 py-2 font-medium text-slate-700 transition-colors hover:bg-slate-200"
          >
            取消
          </button>
          <button
            @click="handleAddToGroup"
            :disabled="addingToGroup"
            class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 font-medium text-white transition-colors hover:bg-blue-700 disabled:bg-blue-400"
          >
            <Loader2 v-if="addingToGroup" class="h-4 w-4 animate-spin" />
            {{ addingToGroup ? '提交中...' : '确定' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
