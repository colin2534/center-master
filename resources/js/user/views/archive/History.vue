<script lang="ts">
import { defineComponent } from 'vue';
import { ArrowLeft, FileText, MessageSquare, Headphones, Loader2 } from 'lucide-vue-next';
import type { ApiResponse } from '@/plugins/Api';

interface MessageItem {
  role: 'system' | 'user' | 'assistant';
  content: string;
}

interface DataItem {
  id: number;
  type: number;
  type_name: string;
  name: string;
  text: string;
}

export default defineComponent({
  name: 'ArchiveHistory',
  components: {
    ArrowLeft,
    FileText,
    MessageSquare,
    Headphones,
    Loader2,
  },
  data() {
    return {
      // 咨询ID
      analyzeId: 0,

      // 咨询详情
      analyzeInfo: {
        id: 0,
        archive_id: 0,
        solutions: '',
        solutions_status: 0,
        summary: '',
        summary_status: 0,
        status: 0,
        audio_file: null as { id: number; name: string; url: string } | null,
        archive: {
          id: 0,
          name: '',
          datas: [] as DataItem[],
        },
        created_at: '',
        updated_at: '',
      },

      // 对话消息
      messages: [] as MessageItem[],

      // 加载状态
      loading: false,

      // 当前选中的Tab
      activeTab: 'summary' as 'summary' | 'solutions' | 'messages' | 'audio',
    };
  },
  mounted() {
    // 获取咨询ID
    this.analyzeId = parseInt(this.$route.params.id as string) || 0;
    if (!this.analyzeId) {
      this.$router.push('/archive/list');
      return;
    }

    // 加载数据
    this.loadData();
  },
  methods: {
    // 加载数据
    loadData() {
      this.loading = true;

      this.$api.Request(
        {
          url: this.$path.userCenter.archive.analyzeDetail.replace(':id', this.analyzeId.toString()),
          method: 'GET',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.analyzeInfo = {
              id: response.data.id,
              archive_id: response.data.archive_id,
              solutions: response.data.solutions,
              solutions_status: response.data.solutions_status,
              summary: response.data.summary,
              summary_status: response.data.summary_status,
              status: response.data.status,
              audio_file: response.data.audio_file,
              archive: response.data.archive,
              created_at: response.data.created_at,
              updated_at: response.data.updated_at,
            };
            this.messages = response.data.message_history || [];
          }
        },
        (error: any) => {
          alert(error?.response?.data?.message || '加载失败');
        },
        () => {
          this.loading = false;
        }
      );
    },

    // 格式化日期
    formatDate(dateStr: string | null) {
      if (!dateStr) return '-';
      return this.$api.dayjs(dateStr).format('YYYY-MM-DD HH:mm:ss');
    },

    // 返回列表
    handleBack() {
      this.$router.push('/archive/list');
    },

    // 切换Tab
    handleTabChange(tab: 'summary' | 'solutions' | 'messages' | 'audio') {
      this.activeTab = tab;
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
          <h1 class="text-2xl font-bold text-slate-800">历史咨询详情</h1>
          <p class="mt-1 text-sm text-slate-500">{{ analyzeInfo.archive.name ? `档案：${analyzeInfo.archive.name}` : '' }}</p>
        </div>
      </div>

      <!-- 加载中 -->
      <div v-if="loading" class="flex h-64 items-center justify-center">
        <Loader2 class="h-8 w-8 animate-spin text-slate-400" />
      </div>

      <template v-else>
        <!-- Tab切换 -->
        <div class="flex gap-2 border-b border-slate-200">
          <button
            @click="handleTabChange('summary')"
            class="flex items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium transition-colors"
            :class="{
              'border-blue-600 text-blue-600': activeTab === 'summary',
              'border-transparent text-slate-600 hover:text-slate-800': activeTab !== 'summary',
            }"
          >
            <FileText class="h-4 w-4" />
            总结报告
          </button>
          <button
            @click="handleTabChange('solutions')"
            class="flex items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium transition-colors"
            :class="{
              'border-blue-600 text-blue-600': activeTab === 'solutions',
              'border-transparent text-slate-600 hover:text-slate-800': activeTab !== 'solutions',
            }"
          >
            <FileText class="h-4 w-4" />
            咨询方案
          </button>
          <button
            @click="handleTabChange('messages')"
            class="flex items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium transition-colors"
            :class="{
              'border-blue-600 text-blue-600': activeTab === 'messages',
              'border-transparent text-slate-600 hover:text-slate-800': activeTab !== 'messages',
            }"
          >
            <MessageSquare class="h-4 w-4" />
            对话记录
          </button>
          <button
            v-if="analyzeInfo.audio_file"
            @click="handleTabChange('audio')"
            class="flex items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium transition-colors"
            :class="{
              'border-blue-600 text-blue-600': activeTab === 'audio',
              'border-transparent text-slate-600 hover:text-slate-800': activeTab !== 'audio',
            }"
          >
            <Headphones class="h-4 w-4" />
            录音
          </button>
        </div>

        <!-- 内容区域 -->
        <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          <!-- 总结报告 -->
          <div v-if="activeTab === 'summary'">
            <h2 class="mb-4 text-lg font-semibold text-slate-800">总结报告</h2>
            <div v-if="analyzeInfo.summary_status === 2 && analyzeInfo.summary" class="prose prose-sm max-w-none">
              <pre class="whitespace-pre-wrap font-sans text-sm text-slate-700">{{ analyzeInfo.summary }}</pre>
            </div>
            <div v-else-if="analyzeInfo.summary_status === 1" class="flex items-center gap-2 text-slate-500">
              <Loader2 class="h-4 w-4 animate-spin" />
              <span>正在生成总结报告...</span>
            </div>
            <div v-else class="text-slate-400">
              <p>暂无总结报告</p>
            </div>
          </div>

          <!-- 咨询方案 -->
          <div v-if="activeTab === 'solutions'">
            <h2 class="mb-4 text-lg font-semibold text-slate-800">咨询方案</h2>
            <div v-if="analyzeInfo.solutions_status === 2 && analyzeInfo.solutions" class="prose prose-sm max-w-none">
              <pre class="whitespace-pre-wrap font-sans text-sm text-slate-700">{{ analyzeInfo.solutions }}</pre>
            </div>
            <div v-else-if="analyzeInfo.solutions_status === 1" class="flex items-center gap-2 text-slate-500">
              <Loader2 class="h-4 w-4 animate-spin" />
              <span>正在生成咨询方案...</span>
            </div>
            <div v-else class="text-slate-400">
              <p>暂无咨询方案</p>
            </div>
          </div>

          <!-- 对话记录 -->
          <div v-if="activeTab === 'messages'">
            <h2 class="mb-4 text-lg font-semibold text-slate-800">对话记录</h2>
            <div v-if="messages.length > 0" class="space-y-4">
              <template v-for="(msg, index) in messages" :key="index">
                <!-- 系统消息不显示 -->
                <template v-if="msg.role !== 'system'">
                  <!-- 用户消息 -->
                  <div v-if="msg.role === 'user'" class="flex justify-end">
                    <div class="max-w-[80%] rounded-lg bg-blue-600 px-4 py-2 text-white">
                      <pre class="whitespace-pre-wrap font-sans text-sm">{{ msg.content }}</pre>
                    </div>
                  </div>
                  <!-- AI消息 -->
                  <div v-else class="flex justify-start">
                    <div class="max-w-[80%] rounded-lg bg-slate-100 px-4 py-2 text-slate-800">
                      <pre class="whitespace-pre-wrap font-sans text-sm">{{ msg.content }}</pre>
                    </div>
                  </div>
                </template>
              </template>
            </div>
            <div v-else class="text-slate-400">
              <p>暂无对话记录</p>
            </div>
          </div>

          <!-- 录音 -->
          <div v-if="activeTab === 'audio'">
            <h2 class="mb-4 text-lg font-semibold text-slate-800">咨询录音</h2>
            <div v-if="analyzeInfo.audio_file" class="space-y-4">
              <audio :src="analyzeInfo.audio_file.url" controls class="w-full"></audio>
              <p class="text-sm text-slate-500">文件名：{{ analyzeInfo.audio_file.name }}</p>
            </div>
            <div v-else class="text-slate-400">
              <p>暂无录音</p>
            </div>
          </div>
        </div>

        <!-- 档案资料 -->
        <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
          <h2 class="mb-4 text-lg font-semibold text-slate-800">档案资料</h2>
          <div v-if="analyzeInfo.archive.datas.length > 0" class="space-y-4">
            <div
              v-for="data in analyzeInfo.archive.datas"
              :key="data.id"
              class="rounded-lg border border-slate-200 p-4"
            >
              <div class="mb-2 flex items-center gap-2">
                <h3 class="font-medium text-slate-800">{{ data.name }}</h3>
                <span class="text-xs text-slate-500">({{ data.type_name }})</span>
              </div>
              <pre class="whitespace-pre-wrap font-sans text-sm text-slate-600">{{ data.text }}</pre>
            </div>
          </div>
          <div v-else class="text-slate-400">
            <p>暂无档案资料</p>
          </div>
        </div>
      </template>
    </div>
  </div>
</template>
