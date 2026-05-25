<script lang="ts">
import { defineComponent } from 'vue';
import { Plus, Pencil, Trash2, Loader2 } from 'lucide-vue-next';
import { ApiResponse, PaginatorQueryResponse_Meta_Pagination, PaginatorQueryResponse } from '@/plugins/Api';
import Paginator from '@/components/Paginator.vue';

interface GroupItem {
  id: number;
  user_id: number;
  note: string;
  created_at: string;
  updated_at: string;
}

export default defineComponent({
  name: 'TestCardGroup',
  components: {
    Plus,
    Pencil,
    Trash2,
    Loader2,
    Paginator,
  },
  data() {
    return {
      // 查询结果
      tableData: [] as GroupItem[],
      pagination: {
        count: 0,
        current_page: 1,
        per_page: 15,
        total: 0,
        total_pages: 0,
      } as PaginatorQueryResponse_Meta_Pagination,

      // 加载状态
      loading: false,

      // 消息
      message: '',
      messageType: '' as 'success' | 'error' | '',

      // 创建分组对话框
      showCreateDialog: false,
      createNote: '',
      creating: false,

      // 修改备注对话框
      showEditDialog: false,
      editGroupId: null as number | null,
      editNote: '',
      editing: false,

      // 删除确认对话框
      showDeleteDialog: false,
      deleteGroupId: null as number | null,
      deleting: false,
    };
  },
  mounted() {
    this.loadData();
  },
  methods: {
    // 加载数据
    loadData(page: number = 1) {
      this.loading = true;

      this.$api.Request(
        {
          url: this.$path.userCenter.testcard.group,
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
          this.showMessage(error?.response?.data?.message || '查询失败，请稍后重试', 'error');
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

    // 打开创建分组对话框
    openCreateDialog() {
      this.createNote = '';
      this.showCreateDialog = true;
    },

    // 关闭创建分组对话框
    closeCreateDialog() {
      this.showCreateDialog = false;
      this.createNote = '';
    },

    // 确认创建分组
    handleCreate() {
      if (!this.createNote.trim()) {
        this.showMessage('备注信息不能为空', 'error');
        return;
      }

      this.creating = true;

      this.$api.Request(
        {
          url: this.$path.userCenter.testcard.group,
          method: 'POST',
          data: {
            note: this.createNote.trim(),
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
        }
      );
    },

    // 打开修改备注对话框
    openEditDialog(group: GroupItem) {
      this.editGroupId = group.id;
      this.editNote = group.note;
      this.showEditDialog = true;
    },

    // 关闭修改备注对话框
    closeEditDialog() {
      this.showEditDialog = false;
      this.editGroupId = null;
      this.editNote = '';
    },

    // 确认修改备注
    handleEdit() {
      if (!this.editNote.trim()) {
        this.showMessage('备注信息不能为空', 'error');
        return;
      }

      if (!this.editGroupId) {
        this.showMessage('分组 ID 不存在', 'error');
        return;
      }

      this.editing = true;

      this.$api.Request(
        {
          url: `${this.$path.userCenter.testcard.group}/${this.editGroupId}/note`,
          method: 'POST',
          data: {
            note: this.editNote.trim(),
          },
        },
        (response: any) => {
          if (response.status === 'success') {
            this.showMessage('修改成功', 'success');
            this.closeEditDialog();
            this.loadData(this.pagination.current_page);
          }
        },
        (error: any) => {
          this.showMessage(error?.response?.data?.message || '修改失败，请稍后重试', 'error');
        },
        () => {
          this.editing = false;
        }
      );
    },

    // 打开删除确认对话框
    openDeleteDialog(group: GroupItem) {
      this.deleteGroupId = group.id;
      this.showDeleteDialog = true;
    },

    // 关闭删除确认对话框
    closeDeleteDialog() {
      this.showDeleteDialog = false;
      this.deleteGroupId = null;
    },

    // 确认删除分组
    handleDelete() {
      if (!this.deleteGroupId) {
        this.showMessage('分组 ID 不存在', 'error');
        return;
      }

      this.deleting = true;

      this.$api.Request(
        {
          url: `${this.$path.userCenter.testcard.group}/${this.deleteGroupId}`,
          method: 'DELETE',
        },
        (response: any) => {
          if (response.status === 'success') {
            this.showMessage('删除成功', 'success');
            this.closeDeleteDialog();
            this.loadData(this.pagination.current_page);
          }
        },
        (error: any) => {
          this.showMessage(error?.response?.data?.message || '删除失败，请稍后重试', 'error');
        },
        () => {
          this.deleting = false;
        }
      );
    },
    toCardPage(group_id: number) {
      window.open(this.$router.resolve({
        path: `/testcard/query`,
        query: {
          group_id
        }
      }).href, '_blank');
    }
  },
});
</script>

<template>
  <div class="">
    <div class="mx-auto space-y-6">
      <!-- 页面标题 -->
      <div class="flex items-center justify-between">
        <div>
          <h1 class="text-2xl font-bold text-slate-800">测评卡分组</h1>
          <p class="text-sm text-slate-500 mt-1">管理您的测评卡分组</p>
        </div>

        <!-- 创建分组按钮 -->
        <button
          @click="openCreateDialog"
          class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg transition-colors"
        >
          <Plus class="h-4 w-4" />
          创建分组
        </button>
      </div>

      <!-- 消息提示 -->
      <div
        v-if="message"
        class="p-4 rounded-lg"
        :class="{
          'bg-green-50 text-green-700': messageType === 'success',
          'bg-red-50 text-red-700': messageType === 'error',
        }"
      >
        {{ message }}
      </div>

      <!-- 数据表格 -->
      <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
        <!-- 表格 -->
        <div class="overflow-x-auto">
          <table class="w-full">
            <thead class="bg-slate-50">
              <tr>
                <th class="px-4 py-3 w-20 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">编号</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">备注信息</th>
                <th class="px-4 py-3 w-44 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">创建时间</th>
                <th class="px-4 py-3 w-44 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">更新时间</th>
                <th class="px-4 py-3 w-78 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">操作</th>
              </tr>
            </thead>
            <tbody class="bg-white divide-y divide-slate-200">
              <tr v-if="loading">
                <td colspan="5" class="px-4 py-12 text-center">
                  <Loader2 class="h-6 w-6 animate-spin text-slate-400 mx-auto" />
                  <p class="text-sm text-slate-400 mt-2">加载中...</p>
                </td>
              </tr>
              <tr v-else-if="tableData.length === 0">
                <td colspan="5" class="px-4 py-12 text-center text-slate-400">
                  <p>暂无数据</p>
                  <p class="text-sm mt-1">点击"创建分组"按钮添加新分组</p>
                </td>
              </tr>
              <tr v-for="item in tableData" :key="item.id" class="hover:bg-slate-50 transition-colors">
                <td class="px-4 py-3 text-sm font-medium text-slate-900">{{ item.id }}</td>
                <td class="px-4 py-3 text-sm text-slate-700">{{ item.note }}</td>
                <td class="px-4 py-3 text-sm text-slate-700">{{ formatDate(item.created_at) }}</td>
                <td class="px-4 py-3 text-sm text-slate-700">{{ formatDate(item.updated_at) }}</td>
                <td class="px-4 py-3 text-sm text-slate-700">
                  <div class="flex items-center gap-2">
                    <button
                      @click="openEditDialog(item)"
                      class="inline-flex items-center gap-1 px-3 py-1.5 text-xs text-blue-600 hover:text-blue-800 hover:bg-blue-50 rounded transition-colors"
                    >
                      <Pencil class="h-3 w-3" />
                      修改备注
                    </button>
                    <button
                      @click="openDeleteDialog(item)"
                      class="inline-flex items-center gap-1 px-3 py-1.5 text-xs text-red-600 hover:text-red-800 hover:bg-red-50 rounded transition-colors"
                    >
                      <Trash2 class="h-3 w-3" />
                      删除分组
                    </button>
                    <button
                      class="inline-flex items-center gap-1 px-3 py-1.5 text-xs text-emerald-800 hover:bg-blue-200 rounded transition-colors"
                      @click="toCardPage(item.id)"
                    >查看测评卡</button>
                  </div>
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

    <!-- 创建分组对话框 -->
    <div
      v-if="showCreateDialog"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/50"
      @click.self="closeCreateDialog"
    >
      <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-md mx-4">
        <h3 class="text-lg font-semibold text-slate-800 mb-4">创建分组</h3>

        <div class="mb-4">
          <label class="block text-sm font-medium text-slate-700 mb-1">备注信息</label>
          <textarea
            v-model="createNote"
            placeholder="请输入备注信息"
            maxlength="255"
            class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
            @keyup.enter="handleCreate"
          />
        </div>

        <div class="flex justify-end gap-3">
          <button
            @click="closeCreateDialog"
            class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium rounded-lg transition-colors"
          >
            取消
          </button>
          <button
            @click="handleCreate"
            :disabled="creating"
            class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 disabled:bg-blue-400 text-white font-medium rounded-lg transition-colors"
          >
            <Loader2 v-if="creating" class="h-4 w-4 animate-spin" />
            {{ creating ? '创建中...' : '确定' }}
          </button>
        </div>
      </div>
    </div>

    <!-- 修改备注对话框 -->
    <div
      v-if="showEditDialog"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/50"
      @click.self="closeEditDialog"
    >
      <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-md mx-4">
        <h3 class="text-lg font-semibold text-slate-800 mb-4">修改备注</h3>

        <div class="mb-4">
          <label class="block text-sm font-medium text-slate-700 mb-1">备注信息</label>
          <textarea
            v-model="editNote"
            placeholder="请输入备注信息"
            maxlength="255"
            class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
            @keyup.enter="handleEdit"
          />
        </div>

        <div class="flex justify-end gap-3">
          <button
            @click="closeEditDialog"
            class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium rounded-lg transition-colors"
          >
            取消
          </button>
          <button
            @click="handleEdit"
            :disabled="editing"
            class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 disabled:bg-blue-400 text-white font-medium rounded-lg transition-colors"
          >
            <Loader2 v-if="editing" class="h-4 w-4 animate-spin" />
            {{ editing ? '保存中...' : '确定' }}
          </button>
        </div>
      </div>
    </div>

    <!-- 删除确认对话框 -->
    <div
      v-if="showDeleteDialog"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/50"
      @click.self="closeDeleteDialog"
    >
      <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-md mx-4">
        <h3 class="text-lg font-semibold text-slate-800 mb-4">确认删除</h3>

        <p class="text-slate-600 mb-6">
          确定要删除该分组吗？此操作不可恢复。
        </p>

        <div class="flex justify-end gap-3">
          <button
            @click="closeDeleteDialog"
            class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium rounded-lg transition-colors"
          >
            取消
          </button>
          <button
            @click="handleDelete"
            :disabled="deleting"
            class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 disabled:bg-red-400 text-white font-medium rounded-lg transition-colors"
          >
            <Loader2 v-if="deleting" class="h-4 w-4 animate-spin" />
            {{ deleting ? '删除中...' : '确定删除' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
