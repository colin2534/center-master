<script lang="ts">
import { Plus, Pencil, MoreVertical, Trash2, Loader2, PlayCircle, FileText } from 'lucide-vue-next';
import { defineComponent } from 'vue';
import MarkdownViewer from '@/components/MarkdownViewer.vue';
import type { ApiResponse } from '@/plugins/Api';
import UserArchiveDataAnps from './ArchiveData/anps.vue';
import UserArchiveDataASCP from './ArchiveData/ascp.vue';

interface DataItem {
  id: number;
  type: number;
  type_name: string;
  name: string;
  text: string;
  custom_prompt: string;
  expired: boolean;
  ext_status: number;
  ext_data: Record<string, string> | null;
  created_at: string;
  updated_at: string;
}

interface AnalyzeInfo {
  id: number;
  solutions: string;
  solutions_status: number;
  status: number;
}

export default defineComponent({
  name: 'ArchivePanel',
  components: {
    Plus,
    Pencil,
    MoreVertical,
    Trash2,
    Loader2,
    PlayCircle,
    FileText,
    MarkdownViewer,
    UserArchiveDataAnps,
    UserArchiveDataASCP,
  },
  props: {
    pageType: {
      type: String as () => 'archive' | 'analyze',
      required: true,
    },
    archiveId: {
      type: Number,
      required: true,
    },
    analyzeId: {
      type: Number,
      default: 0,
    },
    analyzeInfo: {
      type: Object as () => AnalyzeInfo | null,
      default: null,
    },
  },
  emits: ['data-updated', 'analyze-updated'],
  data() {
    return {
      dataList: [] as DataItem[],
      dataCache: {} as Record<string, DataItem>,
      selectedIndex: null as string | null,
      loading: false,
      loadingDataDetail: false,
      showActionMenu: false,
      dataTypeList: {} as Record<number, string>,
      showAddButton: false,
      importCard: {
        tcid: '',
        tcpw: '',
        open: false,
        loading: false,
        type: '',
      },
    };
  },
  computed: {
    solutionsStatusText(): string {
      const status = this.analyzeInfo?.solutions_status ?? 0;
      switch (status) {
        case 0:
          return '未生成';
        case 1:
          return '生成中...';
        case 2:
          return '已完成';
        default:
          return '未知';
      }
    },
  },
  mounted() {
    this.loadDataList();
  },
  watch: {
    archiveId() {
      this.loadDataList();
    },
  },
  methods: {
    // 加载资料列表
    loadDataList() {
      if (this.archiveId) {
        this.loading = true;
        this.$api.Request(
          {
            url: this.$path.userCenter.archive.dataList.replace(':id', this.archiveId.toString()),
            method: 'GET',
          },
          (response: ApiResponse) => {
            if (response.status === 'success') {
              this.dataList = response.data.list || [];
              this.dataCache = {};
              if (this.dataList.length > 0) {
                // 检查旧的选中id是否还存在
                if (
                  this.selectedIndex &&
                  this.dataList.find((item) => {
                    return String(item.id) == this.selectedIndex;
                  })
                ) {
                  this.selectData(this.selectedIndex);
                } else {
                  this.selectData(String(this.dataList[0].id));
                }
              }
            } else {
              alert(response.message);
            }
          },
          (error: any) => {
            console.error(error);
          },
          () => {
            this.loading = false;
          },
        );
      }
    },

    // 选择资料
    selectData(index: string | null) {
      this.selectedIndex = null;
      if (index) {
        if (Object.keys(this.dataCache).indexOf(index) == -1) {
          this.loadDataDetail(index);
        }
        this.selectedIndex = index;
      }
    },

    // 加载资料详情
    loadDataDetail(dataId: string) {
      this.loadingDataDetail = true;
      this.$api.Request(
        {
          url: this.$path.userCenter.archive.dataDetail.replace(':id', dataId.toString()),
          method: 'GET',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            // 更新选中资料的完整信息
            this.dataCache[response.data.id] = response.data;
          } else {
            alert(response.message);
          }
        },
        (error: any) => {
          console.error(error);
        },
        () => {
          this.loadingDataDetail = false;
        },
      );
    },

    // 添加资料
    handleAddData() {
      this.$router.push({
        path: '/archive/data/form',
        query: { archive_id: this.archiveId.toString() },
      });
    },

    // 编辑资料
    handleEditData() {
      if (!this.selectedIndex) return;
      this.$router.push({
        path: '/archive/data/form',
        query: {
          archive_id: this.archiveId.toString(),
          data_id: this.selectedIndex,
        },
      });
    },

    // 删除资料
    handleDeleteData() {
      if (!this.selectedIndex) return;
      if (!confirm(`确定要删除资料"${this.dataCache[this.selectedIndex].name}"吗？此操作不可恢复。`)) {
        return;
      }

      this.$api.Request(
        {
          url: this.$path.userCenter.archive.deleteData.replace(':id', this.selectedIndex),
          method: 'DELETE',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            alert('删除成功');
            this.selectedIndex = null;
            this.loadDataList();
          }
        },
        (error: any) => {
          alert(error?.response?.data?.message || '删除失败');
        },
      );
    },

    // 标记过期
    handleMarkExpired(expired = true) {
      if (!this.selectedIndex) return;
      if (expired && !confirm('是否将该资料标记为已过期？AI分析时会忽略该资料。')) {
        return;
      }
      this.$api.json(
        {
          url: this.$path.userCenter.archive.updateData.replace(':id', this.selectedIndex),
          data: { expired },
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.loadDataList();
          }
        },
        (error: any) => {
          alert(error?.response?.data?.message || '操作失败');
        },
      );
    },

    // 生成方案
    handleGenerateSolutions() {
      if (!this.analyzeId) return;

      this.$emit('analyze-updated', {
        ...this.analyzeInfo,
        solutions_status: 1,
      });

      this.$api.json(
        {
          url: this.$path.userCenter.archive.generateSolutions.replace(':id', this.analyzeId.toString()),
          data: {},
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.startSolutionsPolling();
          }
        },
        (error: any) => {
          alert(error?.response?.data?.message || '生成方案失败');
          this.$emit('analyze-updated', {
            ...this.analyzeInfo,
            solutions_status: 0,
          });
        },
      );
    },

    // 开始方案状态轮询
    startSolutionsPolling() {
      const timer = window.setInterval(() => {
        this.$api.Request(
          {
            url: this.$path.userCenter.archive.solutionsStatus.replace(':id', this.analyzeId.toString()),
            method: 'GET',
          },
          (response: ApiResponse) => {
            if (response.status === 'success') {
              this.$emit('analyze-updated', {
                ...this.analyzeInfo,
                solutions_status: response.data.solutions_status,
                solutions: response.data.solutions,
              });

              if (response.data.solutions_status === 2) {
                clearInterval(timer);
              }
            }
          },
        );
      }, 3000);
    },

    // 格式化日期
    formatDate(dateStr: string): string {
      if (!dateStr) return '-';
      return this.$api.dayjs(dateStr).format('YYYY-MM-DD HH:mm');
    },

    // 导入测评卡数据
    importCardPost() {
      this.importCard.loading = true;
      let url: string = '';
      if (this.importCard.type == 'anps') url = this.$path.userCenter.archive.import.anps.replace(':id', String(this.archiveId));
      else if (this.importCard.type == 'ascp') url = this.$path.userCenter.archive.import.ascp.replace(':id', String(this.archiveId));
      this.$api.json(
        {
          url: url,
          data: {
            tcid: this.importCard.tcid,
            tcpw: this.importCard.tcpw,
          },
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.loadDataList();
            this.importCard.open = false;
            setTimeout(() => {
              this.selectData(response.data.archive_data_id);
            }, 1000);
          } else {
            alert(response.message);
          }
        },
        (error: any) => {
          alert('保存失败');
          console.error(error);
        },
        () => {
          this.importCard.loading = false;
        },
      );
    },
  },
});
</script>

<template>
  <div class="flex grow flex-col border border-slate-200 bg-white shadow-sm">
    <!-- 资料选择栏 -->
    <div class="border-b border-slate-200 px-4 py-3">
      <div class="flex items-center justify-between gap-2">
        <!-- 资料切换 -->
        <select :value="selectedIndex" @change="(e: Event) => selectData((e.target as HTMLSelectElement).value)" class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500">
          <option value="">请选择资料</option>
          <option v-for="data in dataList" :key="data.id" :value="data.id">{{ data.expired ? '[已过期] ' : '' }}{{ data.name }}</option>
        </select>

        <!-- 添加按钮组 -->
        <div class="relative ml-2">
          <button @click="showAddButton = !showAddButton" class="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-3 py-2 text-sm font-medium text-white transition-colors hover:bg-blue-700">
            <Plus class="h-4 w-4" />
            添加
          </button>
          <!-- 操作菜单 -->
          <div v-if="showAddButton" @click="showAddButton = !showAddButton" class="absolute top-full right-0 z-10 mt-1 w-100 rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
            <button @click="handleAddData" class="flex w-full items-center gap-1 px-4 py-2 text-left text-sm text-slate-700 transition-colors hover:bg-slate-100">
              <Plus class="h-4 w-4" />
              添加 自定义资料
            </button>
            <button
              class="flex w-full items-center gap-1 px-4 py-2 text-left text-sm text-slate-700 transition-colors hover:bg-slate-100"
              @click="
                importCard.type = 'anps';
                importCard.open = true;
              "
            >
              导入 ANPS 青少年学习潜能测评报告
            </button>
            <button
              class="flex w-full items-center gap-1 px-4 py-2 text-left text-sm text-slate-700 transition-colors hover:bg-slate-100"
              @click="
                importCard.type = 'ascp';
                importCard.open = true;
              "
            >
              导入 ASCP 青少年生涯发展综合素质测评报告
            </button>
          </div>
        </div>

        <!-- 管理按钮组 -->
        <div v-if="selectedIndex" class="relative ml-2">
          <button @click="showActionMenu = !showActionMenu" class="inline-flex items-center rounded-lg p-2 text-slate-600 transition-colors hover:bg-slate-100">
            <MoreVertical class="h-5 w-5" />
            <span>管理</span>
          </button>
          <!-- 操作菜单 -->
          <div v-if="showActionMenu" @click="showActionMenu = !showActionMenu" class="absolute top-full right-0 z-10 mt-1 w-32 rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
            <button v-if="dataCache?.[selectedIndex]?.type == 1" @click="handleEditData" class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 transition-colors hover:bg-slate-100">
              <Pencil class="h-4 w-4" />
              编辑
            </button>
            <button v-if="!dataCache?.[selectedIndex]?.expired" @click="handleMarkExpired(true)" class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-amber-600 transition-colors hover:bg-slate-100">
              <Trash2 class="h-4 w-4" />
              标记过期
            </button>
            <button v-if="dataCache?.[selectedIndex]?.expired" @click="handleMarkExpired(false)" class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-emerald-600 transition-colors hover:bg-slate-100">
              <Trash2 class="h-4 w-4" />
              标记正常
            </button>
            <button @click="handleDeleteData" class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-red-600 transition-colors hover:bg-slate-100">
              <Trash2 class="h-4 w-4" />
              删除
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- 资料内容区 -->
    <div class="flex-1 overflow-y-auto p-4">
      <div v-if="loading" class="flex h-full items-center justify-center">
        <Loader2 class="h-8 w-8 animate-spin text-slate-400" />
      </div>
      <div v-else-if="!selectedIndex" class="flex h-full flex-col items-center justify-center text-slate-400">
        <FileText class="mb-2 h-12 w-12" />
        <p>请从上方选择或添加资料</p>
      </div>
      <div v-else>
        <!-- 青少年学能展示 -->
        <user-archive-data-anps v-if="dataCache?.[selectedIndex]?.type == 2" :archive-data="dataCache[selectedIndex]" @reload="loadDataDetail" />
        <user-archive-data-a-s-c-p v-else-if="dataCache?.[selectedIndex]?.type == 3" :archive-data="dataCache[selectedIndex]" @reload="loadDataDetail" />
        <!-- 默认资料显示 -->
        <template v-else>
          <div class="mb-4">
            <h3 class="text-lg font-semibold text-slate-800">
              {{ dataCache?.[selectedIndex]?.name }}
            </h3>
            <div class="mt-1 flex items-center gap-2 text-sm text-slate-500">
              <span>类型: {{ dataCache?.[selectedIndex]?.type_name }}</span>
              <span>|</span>
              <span>更新时间: {{ formatDate(dataCache?.[selectedIndex]?.updated_at) }}</span>
              <span v-if="dataCache?.[selectedIndex]?.expired" class="text-amber-600">| 已过期</span>
            </div>
          </div>
          <div v-if="loadingDataDetail" class="flex items-center justify-center py-8">
            <Loader2 class="h-6 w-6 animate-spin text-slate-400" />
          </div>
          <div v-else class="prose prose-slate max-w-none">
            <MarkdownViewer :content="dataCache?.[selectedIndex]?.text" />
          </div>
        </template>
      </div>
    </div>

    <!-- 咨询方案区（仅在咨询模式显示） -->
    <div v-if="pageType === 'analyze' && analyzeInfo" class="border-t border-slate-200 bg-slate-50 p-4">
      <div class="flex items-center justify-between">
        <div>
          <h4 class="font-medium text-slate-800">咨询方案</h4>
          <p class="text-sm text-slate-500">状态: {{ solutionsStatusText }}</p>
        </div>
        <button v-if="analyzeInfo.solutions_status === 0" @click="handleGenerateSolutions" class="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-blue-700">
          <PlayCircle class="h-4 w-4" />
          生成方案
        </button>
        <div v-else-if="analyzeInfo.solutions_status === 1" class="flex items-center gap-2 text-slate-500">
          <Loader2 class="h-5 w-5 animate-spin" />
          <span class="text-sm">生成中...</span>
        </div>
      </div>
      <!-- 方案内容 -->
      <div v-if="analyzeInfo.solutions_status === 2 && analyzeInfo.solutions" class="mt-4">
        <div class="rounded-lg bg-white p-4">
          <MarkdownViewer :content="analyzeInfo.solutions" />
        </div>
      </div>
    </div>

    <!-- 导入anps -->
    <div v-if="importCard.open" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50" @click.self="importCard.open = false">
      <div class="mx-4 w-full max-w-md rounded-xl bg-white p-6 shadow-lg">
        <h3 v-if="importCard.type == 'anps'" class="mb-4 text-lg font-semibold text-slate-800">导入 青少年学习潜能测评报告</h3>
        <h3 v-if="importCard.type == 'ascp'" class="mb-4 text-lg font-semibold text-slate-800">导入 青少年生涯发展综合素质测评</h3>

        <div class="mb-4">
          <label class="mb-1 block text-sm font-medium text-slate-700">测评卡号</label>
          <input v-model="importCard.tcid" type="text" placeholder="请输入测评卡号" maxlength="255" class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500" />
        </div>
        <div class="mb-4">
          <label class="mb-1 block text-sm font-medium text-slate-700">测评卡密码</label>
          <input v-model="importCard.tcpw" type="text" placeholder="请输入测评卡密码" maxlength="255" class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500" />
        </div>

        <div class="flex justify-end gap-3">
          <button @click="importCard.open = false" class="rounded-lg bg-slate-100 px-4 py-2 font-medium text-slate-700 transition-colors hover:bg-slate-200">取消</button>
          <button @click="importCardPost" :disabled="importCard.loading" class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 font-medium text-white transition-colors hover:bg-blue-700 disabled:bg-blue-400">
            <Loader2 v-if="importCard.loading" class="h-4 w-4 animate-spin" />
            {{ importCard.loading ? '创建中...' : '确定' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
