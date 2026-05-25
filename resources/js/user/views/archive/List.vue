<script lang="ts">
import { Search, Plus, Loader2, FileText, MessageSquare, History, Eye } from 'lucide-vue-next';
import { defineComponent } from 'vue';
import Paginator from '@/components/Paginator.vue';
import type { ApiResponse, PaginatorQueryResponse_Meta_Pagination, PaginatorQueryResponse } from '@/plugins/Api';

interface ArchiveItem {
  id: number;
  name: string;
  count: number;
  data: number;
  analyze_id: number | null;
  message_id: number | null;
  created_at: string;
  updated_at: string;
}

export default defineComponent({
  name: 'ArchiveList',
  components: {
    Search,
    Plus,
    Loader2,
    MessageSquare,
    History,
    Eye,
    Paginator,
  },
  data() {
    return {
      // 查询表单
      searchForm: {
        name: '',
      } as Record<string, string>,

      // 查询结果
      tableData: [] as ArchiveItem[],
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

      // 创建档案对话框
      showCreateDialog: false,
      createName: '',
      creating: false,
    };
  },
  mounted() {
    this.loadData();
  },
  methods: {
    // 加载数据
    loadData(page: number = 1) {
      this.loading = true;

      const params = {
        page: page,
      } as Record<string, any>;

      if (this.searchForm.name) {
        params.name = this.searchForm.name;
      }

      this.$api.Request(
        {
          url: this.$path.userCenter.archive.list,
          method: 'GET',
          params: params,
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            const d = response.data as PaginatorQueryResponse;
            this.tableData = d.list || [];
            this.pagination = d.meta.pagination;
          }
        },
        (error: any) => {
          this.showMessage(error?.response?.data?.message || '查询失败，请稍后重试', 'error');
        },
        () => {
          this.loading = false;
          this.searching = false;
        },
      );
    },

    // 执行搜索
    handleSearch() {
      this.searching = true;
      this.loadData(1);
    },

    // 重置搜索
    handleReset() {
      this.searchForm.name = '';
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

    // 打开创建档案对话框
    openCreateDialog() {
      this.createName = '';
      this.showCreateDialog = true;
    },

    // 关闭创建档案对话框
    closeCreateDialog() {
      this.showCreateDialog = false;
      this.createName = '';
    },

    // 确认创建档案
    handleCreate() {
      if (!this.createName.trim()) {
        this.showMessage('客户名称不能为空', 'error');
        return;
      }

      this.creating = true;

      this.$api.json(
        {
          url: this.$path.userCenter.archive.create,
          data: {
            name: this.createName.trim(),
          },
        },
        (response: any) => {
          if (response.status === 'success') {
            this.showMessage('创建成功', 'success');
            this.closeCreateDialog();
            this.loadData(1);
          }
        },
        (error: any) => {
          this.showMessage(error?.response?.data?.message || '创建失败，请稍后重试', 'error');
        },
        () => {
          this.creating = false;
        },
      );
    },

    // 查看档案详情
    handleView(id: number) {
      this.$router.push(`/archive/detail/${id}`);
    },

    // 继续咨询
    handleContinueAnalyze(archive: ArchiveItem) {
      if (archive.analyze_id) {
        this.$router.push({
          path: '/archive/consult',
          query: {
            type: 'analyze',
            analyze_id: archive.analyze_id.toString(),
          },
        });
      }
    },

    // 查看资料
    handleViewData(id: number) {
      window.open(
        this.$router.resolve({
          path: '/archive/consult',
          query: {
            type: 'archive',
            archive_id: id.toString(),
          },
        }).href,
      );
    },

    // 开始咨询
    handleStartAnalyze(archive: ArchiveItem) {
      this.$api.json(
        {
          url: this.$path.userCenter.archive.startAnalyze.replace(':id', archive.id.toString()),
          data: {},
        },
        (response: any) => {
          if (response.status === 'success') {
            this.showMessage('咨询已开始', 'success');
            this.$router.push({
              path: '/archive/consult',
              query: {
                type: 'analyze',
                analyze_id: response.data.analyze_id.toString(),
              },
            });
          }
        },
        (error: any) => {
          this.showMessage(error?.response?.data?.message || '开始咨询失败，请稍后重试', 'error');
        },
      );
    },

    // 查看咨询记录
    handleViewAnalyzes(id: number) {
      this.$router.push(`/archive/analyzes/${id}`);
    },
  },
});
</script>

<template>
  <div class="">
    <div class="mx-auto space-y-6">
      <!-- 页面标题 -->
      <div class="flex items-center justify-between">
        <div>
          <h1 class="text-2xl font-bold text-slate-800">AI心镜</h1>
        </div>

        <!-- 创建档案按钮 -->
        <button @click="openCreateDialog" class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 font-medium text-white transition-colors hover:bg-blue-700">
          <Plus class="h-4 w-4" />
          创建档案
        </button>
      </div>

      <!-- 消息提示 -->
      <div
        v-if="message"
        class="rounded-lg p-4"
        :class="{
          'bg-green-50 text-green-700': messageType === 'success',
          'bg-red-50 text-red-700': messageType === 'error',
        }"
      >
        {{ message }}
      </div>

      <!-- 查询表单 -->
      <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-end gap-4">
          <!-- 名称查询 -->
          <div class="max-w-xs flex-1">
            <label class="mb-1 block text-sm font-medium text-slate-700">客户名称</label>
            <input v-model="searchForm.name" type="text" placeholder="请输入客户名称" class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500" @keyup.enter="handleSearch" />
          </div>

          <!-- 查询按钮 -->
          <button @click="handleSearch" :disabled="searching" class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-6 py-2 font-medium text-white transition-colors hover:bg-blue-700 disabled:bg-blue-400">
            <Search v-if="!searching" class="h-4 w-4" />
            <Loader2 v-else class="h-4 w-4 animate-spin" />
            {{ searching ? '查询中...' : '查询' }}
          </button>

          <!-- 重置按钮 -->
          <button @click="handleReset" :disabled="searching" class="rounded-lg bg-slate-100 px-6 py-2 font-medium text-slate-700 transition-colors hover:bg-slate-200 disabled:bg-slate-50">重置</button>
        </div>
      </div>

      <!-- 数据表格 -->
      <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <!-- 表格 -->
        <div class="overflow-x-auto">
          <table class="w-full">
            <thead class="bg-slate-50">
              <tr>
                <th class="w-20 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase">编号</th>
                <th class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase">客户名称</th>
                <th class="w-24 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase">咨询次数</th>
                <th class="w-24 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase">资料数量</th>
                <th class="w-44 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase">创建时间</th>
                <th class="w-44 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase">更新时间</th>
                <th class="w-64 px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-500 uppercase">操作</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 bg-white">
              <tr v-if="loading">
                <td colspan="7" class="px-4 py-12 text-center">
                  <Loader2 class="mx-auto h-6 w-6 animate-spin text-slate-400" />
                  <p class="mt-2 text-sm text-slate-400">加载中...</p>
                </td>
              </tr>
              <tr v-else-if="tableData.length === 0">
                <td colspan="7" class="px-4 py-12 text-center text-slate-400">
                  <p>暂无数据</p>
                  <p class="mt-1 text-sm">点击"创建档案"按钮添加新档案</p>
                </td>
              </tr>
              <tr v-for="item in tableData" :key="item.id" class="transition-colors hover:bg-slate-50">
                <td class="px-4 py-3 text-sm font-medium text-slate-900">
                  {{ item.id }}
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  {{ item.name }}
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  {{ item.count }}
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  {{ item.data }}
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  {{ formatDate(item.created_at) }}
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  {{ formatDate(item.updated_at) }}
                </td>
                <td class="w-100">
                  <div class="flex flex-wrap gap-2">
                    <button @click="handleViewData(item.id)" class="flex shrink-0 cursor-pointer items-center gap-1 rounded px-3 py-2 text-xs text-blue-600 transition-colors hover:bg-blue-100 hover:text-blue-800">
                      <Eye class="h-4 w-4" />
                      查看资料
                    </button>
                    <!--                    <button @click="handleViewAnalyzes(item.id)" class="flex shrink-0 cursor-pointer items-center gap-1 rounded px-3 py-2 text-xs text-slate-600 transition-colors hover:bg-slate-200 hover:text-slate-800">-->
                    <!--                      <History class="h-4 w-4" />-->
                    <!--                      咨询记录-->
                    <!--                    </button>-->
                    <!--                    <button v-if="item.analyze_id" @click="handleContinueAnalyze(item)" class="flex shrink-0 cursor-pointer items-center gap-1 rounded px-3 py-2 text-xs text-nowrap text-emerald-600 transition-colors hover:bg-emerald-100 hover:text-emerald-800">-->
                    <!--                      <MessageSquare class="h-4 w-4" />-->
                    <!--                      继续咨询-->
                    <!--                    </button>-->
                    <!--                    <template v-else>-->
                    <!--                      <button @click="handleStartAnalyze(item)" class="flex shrink-0 cursor-pointer items-center gap-1 rounded px-3 py-2 text-xs text-emerald-600 transition-colors hover:bg-emerald-100 hover:text-emerald-800">-->
                    <!--                        <MessageSquare class="h-4 w-4" />-->
                    <!--                        开始咨询-->
                    <!--                      </button>-->
                    <!--                      <button class="flex shrink-0 cursor-pointer items-center gap-1 rounded px-3 py-2 text-xs text-red-600 transition-colors hover:bg-slate-200 hover:text-red-800">-->
                    <!--                        <History class="h-4 w-4" />-->
                    <!--                        删除-->
                    <!--                      </button>-->
                    <!--                    </template>-->
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- 分页 -->
      <template v-if="tableData.length">
        <paginator :count="pagination.count" :current_page="pagination.current_page" :per_page="pagination.per_page" :total="pagination.total" :total_pages="pagination.total_pages" @page-change="handlePageChange" />
      </template>
    </div>

    <!-- 创建档案对话框 -->
    <div v-if="showCreateDialog" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50" @click.self="closeCreateDialog">
      <div class="mx-4 w-full max-w-md rounded-xl bg-white p-6 shadow-lg">
        <h3 class="mb-4 text-lg font-semibold text-slate-800">创建档案</h3>

        <div class="mb-4">
          <label class="mb-1 block text-sm font-medium text-slate-700">客户名称</label>
          <input v-model="createName" type="text" placeholder="请输入客户名称" maxlength="255" class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500" @keyup.enter="handleCreate" />
        </div>

        <div class="flex justify-end gap-3">
          <button @click="closeCreateDialog" class="rounded-lg bg-slate-100 px-4 py-2 font-medium text-slate-700 transition-colors hover:bg-slate-200">取消</button>
          <button @click="handleCreate" :disabled="creating" class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 font-medium text-white transition-colors hover:bg-blue-700 disabled:bg-blue-400">
            <Loader2 v-if="creating" class="h-4 w-4 animate-spin" />
            {{ creating ? '创建中...' : '确定' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
