<script lang="ts">
import { defineComponent } from 'vue';
import { ArrowLeft, Eye, Loader2 } from 'lucide-vue-next';
import Paginator from '@/components/Paginator.vue';
import type { ApiResponse, PaginatorQueryResponse_Meta_Pagination, PaginatorQueryResponse } from '@/plugins/Api';

interface AnalyzeItem {
  id: number;
  archive_id: number;
  archive_name: string;
  solutions_status: number;
  summary_status: number;
  status: number;
  created_at: string;
  updated_at: string;
}

export default defineComponent({
  name: 'ArchiveAnalyzes',
  components: {
    ArrowLeft,
    Eye,
    Loader2,
    Paginator,
  },
  data() {
    return {
      // 档案ID
      archiveId: 0,
      archiveName: '',

      // 查询结果
      tableData: [] as AnalyzeItem[],
      pagination: {
        count: 0,
        current_page: 1,
        per_page: 15,
        total: 0,
        total_pages: 0,
      } as PaginatorQueryResponse_Meta_Pagination,

      // 加载状态
      loading: false,
    };
  },
  mounted() {
    // 获取档案ID
    this.archiveId = parseInt(this.$route.params.id as string) || 0;
    if (!this.archiveId) {
      this.$router.push('/archive/list');
      return;
    }

    // 获取档案名称
    this.loadArchiveInfo();

    // 加载数据
    this.loadData();
  },
  methods: {
    // 获取档案信息
    loadArchiveInfo() {
      this.$api.Request(
        {
          url: this.$path.userCenter.archive.detail.replace(':id', this.archiveId.toString()),
          method: 'GET',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.archiveName = response.data.name;
          }
        }
      );
    },

    // 加载数据
    loadData(page: number = 1) {
      this.loading = true;

      this.$api.Request(
        {
          url: this.$path.userCenter.archive.analyzes.replace(':id', this.archiveId.toString()),
          method: 'GET',
          params: {
            page: page,
          },
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            const d = response.data as PaginatorQueryResponse;
            this.tableData = d.list || [];
            this.pagination = d.meta.pagination;
          }
        },
        (error: any) => {
          alert(error?.response?.data?.message || '查询失败');
        },
        () => {
          this.loading = false;
        }
      );
    },

    // 分页变化
    handlePageChange(page: number) {
      this.loadData(page);
    },

    // 格式化日期
    formatDate(dateStr: string | null) {
      if (!dateStr) return '-';
      return this.$api.dayjs(dateStr).format('YYYY-MM-DD HH:mm:ss');
    },

    // 获取状态名称
    getStatusName(status: number): string {
      switch (status) {
        case 0:
          return '咨询中';
        case 1:
          return '已完成';
        default:
          return '未知';
      }
    },

    // 获取方案状态名称
    getSolutionsStatusName(status: number): string {
      switch (status) {
        case 0:
          return '未生成';
        case 1:
          return '生成中';
        case 2:
          return '已完成';
        default:
          return '未知';
      }
    },

    // 获取总结状态名称
    getSummaryStatusName(status: number): string {
      switch (status) {
        case 0:
          return '未生成';
        case 1:
          return '生成中';
        case 2:
          return '已完成';
        default:
          return '未知';
      }
    },

    // 返回列表
    handleBack() {
      this.$router.push('/archive/list');
    },

    // 查看详情
    handleView(id: number) {
      this.$router.push(`/archive/history/${id}`);
    },
  },
});
</script>

<template>
  <div class="">
    <div class="mx-auto space-y-6">
      <!-- 页面标题 -->
      <div class="flex items-center gap-4">
        <button
          @click="handleBack"
          class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-3 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-200"
        >
          <ArrowLeft class="h-4 w-4" />
          返回
        </button>
        <div>
          <h1 class="text-2xl font-bold text-slate-800">咨询记录</h1>
          <p class="mt-1 text-sm text-slate-500">{{ archiveName ? `档案：${archiveName}` : '' }}</p>
        </div>
      </div>

      <!-- 数据表格 -->
      <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <!-- 表格 -->
        <div class="overflow-x-auto">
          <table class="w-full">
            <thead class="bg-slate-50">
              <tr>
                <th class="w-20 px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-slate-500">编号</th>
                <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-slate-500">档案名称</th>
                <th class="w-24 px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-slate-500">方案状态</th>
                <th class="w-24 px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-slate-500">总结状态</th>
                <th class="w-24 px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-slate-500">咨询状态</th>
                <th class="w-44 px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-slate-500">创建时间</th>
                <th class="w-32 px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-slate-500">操作</th>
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
                  <p>暂无咨询记录</p>
                </td>
              </tr>
              <tr v-for="item in tableData" :key="item.id" class="transition-colors hover:bg-slate-50">
                <td class="px-4 py-3 text-sm font-medium text-slate-900">{{ item.id }}</td>
                <td class="px-4 py-3 text-sm text-slate-700">{{ item.archive_name }}</td>
                <td class="px-4 py-3 text-sm text-slate-700">{{ getSolutionsStatusName(item.solutions_status) }}</td>
                <td class="px-4 py-3 text-sm text-slate-700">{{ getSummaryStatusName(item.summary_status) }}</td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  <span
                    class="inline-flex rounded-full px-2 py-1 text-xs font-medium"
                    :class="{
                      'bg-blue-100 text-blue-700': item.status === 0,
                      'bg-green-100 text-green-700': item.status === 1,
                    }"
                  >
                    {{ getStatusName(item.status) }}
                  </span>
                </td>
                <td class="px-4 py-3 text-sm text-slate-700">{{ formatDate(item.created_at) }}</td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  <button
                    @click="handleView(item.id)"
                    class="inline-flex items-center gap-1 rounded px-3 py-1.5 text-xs text-blue-600 transition-colors hover:bg-blue-50 hover:text-blue-800"
                  >
                    <Eye class="h-3 w-3" />
                    查看详情
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- 分页 -->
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
  </div>
</template>
