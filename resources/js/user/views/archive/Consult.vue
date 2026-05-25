<script lang="ts">
import { Loader2 } from 'lucide-vue-next';
import { defineComponent } from 'vue';
import type { ApiResponse } from '@/plugins/Api';
import ArchivePanel from './components/ArchivePanel.vue';
import ChatPanel from './components/ChatPanel.vue';
import HeaderBar from './components/HeaderBar.vue';

interface ArchiveInfo {
  id: number;
  name: string;
  count: number;
  data: number;
  analyze_id: number | null;
  message_id: number | null;
  message_history: number[];
}

interface AnalyzeInfo {
  id: number;
  archive_id: number;
  solutions: string;
  solutions_status: number;
  message_id: number | null;
  message_history: number[];
  status: number;
}

interface RoleItem {
  key: string;
  name: string;
  detail: string;
}

export default defineComponent({
  name: 'ArchiveConsult',
  components: {
    Loader2,
    HeaderBar,
    ChatPanel,
    ArchivePanel,
  },
  data() {
    return {
      // URL参数
      pageType: '' as 'archive' | 'analyze',
      archiveId: 0,
      analyzeId: 0,

      message_id: 0,
      message_history: [] as number[],

      // 档案数据
      archiveInfo: null as ArchiveInfo | null,
      analyzeInfo: null as AnalyzeInfo | null,
      roleList: [] as RoleItem[],

      // 加载状态
      loading: false,
    };
  },
  computed: {
    // 是否显示结束咨询按钮
    showEndConsult(): boolean {
      return this.pageType === 'analyze' && this.analyzeInfo?.status === 0;
    },
  },
  mounted() {
    this.parseUrlParams();
    if (!this.archiveId) {
      this.$router.push('/archive/list');
      return;
    }
    this.initPage();
  },
  methods: {
    // 解析URL参数
    parseUrlParams() {
      const query = this.$route.query;
      this.pageType = (query.type as 'archive' | 'analyze') || 'archive';
      this.archiveId = parseInt(query.archive_id as string) || 0;
      this.analyzeId = parseInt(query.analyze_id as string) || 0;
    },

    // 初始化页面
    async initPage() {
      this.loading = true;
      try {
        // 1. 加载档案基本信息
        if (this.archiveId) await this.loadArchiveInfo();
        // 2. 如果是咨询模式，加载咨询详情
        if (this.pageType === 'analyze') {
          if (this.analyzeId) {
            await this.loadAnalyzeInfo();
            // 用咨询模式的message_id
            this.message_id = this.analyzeInfo?.message_id ?? 0;
            this.message_history = this.analyzeInfo?.message_history ?? [];
          }
        } else {
          // 用档案模式的message_id
          this.message_id = this.archiveInfo?.message_id ?? 0;
          this.message_history = this.archiveInfo?.message_history ?? [];
        }
      } catch (error) {
        console.error('初始化失败:', error);
      } finally {
        this.loading = false;
      }
    },

    // 加载档案基本信息
    loadArchiveInfo(): Promise<void> {
      return new Promise((resolve, reject) => {
        this.$api.Request(
          {
            url: this.$path.userCenter.archive.detail.replace(
              ':id',
              this.archiveId.toString(),
            ),
            method: 'GET',
          },
          (response: ApiResponse) => {
            if (response.status === 'success') {
              const data = response.data;
              this.archiveInfo = data.archive;
              this.roleList = data.role || [];
              resolve();
            } else {
              reject(response.message);
            }
          },
          (error: any) => reject(error),
        );
      });
    },

    // 加载咨询详情
    loadAnalyzeInfo(): Promise<void> {
      return new Promise((resolve, reject) => {
        this.$api.Request(
          {
            url: this.$path.userCenter.archive.analyzeDetail.replace(
              ':id',
              this.analyzeId.toString(),
            ),
            method: 'GET',
          },
          (response: ApiResponse) => {
            if (response.status === 'success') {
              this.analyzeInfo = response.data.detail;
              resolve();
            } else {
              reject(response.message);
            }
          },
          (error: any) => reject(error),
        );
      });
    },

    // 更新消息ID
    handleUpdateMessageId(newId: number) {
      this.message_id = newId;
    },

    // 更新消息历史
    handleUpdateMessageHistory(newHistory: number[]) {
      this.message_history = newHistory;
    },

    // 更新咨询信息
    handleUpdateAnalyzeInfo(newInfo: AnalyzeInfo) {
      this.analyzeInfo = newInfo;
    },

    // 结束咨询
    handleEndConsult() {
      if (!this.analyzeId) return;

      this.$api.json(
        {
          url: this.$path.userCenter.archive.completeAnalyze.replace(
            ':id',
            this.analyzeId.toString(),
          ),
          data: {},
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            alert('咨询已结束');
            this.$router.push('/archive/list');
          }
        },
        (error: any) => {
          alert(error?.response?.data?.message || '结束咨询失败');
        },
      );
    },
  },
});
</script>

<template>
  <div class="flex h-full flex-col">
    <!-- 加载中 -->
    <div v-if="loading" class="flex h-full items-center justify-center">
      <Loader2 class="h-8 w-8 animate-spin text-slate-400" />
    </div>

    <template v-else>
      <!-- 顶部横栏 -->
      <HeaderBar
        :page-type="pageType"
        :archive-name="archiveInfo?.name || ''"
      />

      <!-- 主内容区 -->
      <div class="flex min-h-0 flex-1 grow">
        <!-- 左侧：AI对话 -->
        <ChatPanel
          :page-type="pageType"
          :archive-id="archiveId"
          :analyze-id="analyzeId"
          :message-id="message_id"
          :message-history="message_history"
          :roles="roleList"
          :show-end-consult="showEndConsult"
          @update:message-id="handleUpdateMessageId"
          @update:message-history="handleUpdateMessageHistory"
          @end-consult="handleEndConsult"
        />

        <!-- 右侧：档案管理 -->
        <ArchivePanel
          :page-type="pageType"
          :archive-id="archiveId"
          :analyze-id="analyzeId"
          :analyze-info="analyzeInfo"
          @analyze-updated="handleUpdateAnalyzeInfo"
        />
      </div>
    </template>
  </div>
</template>
