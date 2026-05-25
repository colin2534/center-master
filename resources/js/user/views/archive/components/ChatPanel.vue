<script lang="ts">
import { Send, RefreshCw, X, Loader2, AlertCircle, Bot } from 'lucide-vue-next';
import { defineComponent } from 'vue';
import MarkdownViewer from '@/components/MarkdownViewer.vue';
import type { ApiResponse } from '@/plugins/Api';

interface MessageItem {
  role: 'system' | 'user' | 'assistant';
  content: string;
}

interface RoleItem {
  key: string;
  name: string;
  detail: string;
}

export default defineComponent({
  name: 'ChatPanel',
  components: {
    Send,
    RefreshCw,
    X,
    Loader2,
    AlertCircle,
    Bot,
    MarkdownViewer,
  },
  props: {
    pageType: {
      type: String as () => 'archive' | 'analyze',
      required: true,
    },
    archiveId: {
      type: Number,
      default: 0,
    },
    analyzeId: {
      type: Number,
      default: 0,
    },
    messageId: {
      type: Number,
      default: 0,
    },
    messageHistory: {
      type: Array as () => number[],
      default: () => [],
    },
    roles: {
      type: Array as () => RoleItem[],
      default: () => [],
    },
    showEndConsult: {
      type: Boolean,
      default: false,
    },
  },
  emits: ['update:message-id', 'update:message-history', 'end-consult', 'new-chat'],
  data() {
    return {
      messages: [] as MessageItem[],
      messageStatus: 1, // 0=等待AI回复 1=等待用户发送消息 -1=失败
      sending: false,
      userInput: '',
      statusTimer: null as number | null,
      selectedRole: '',
      showRoleSelector: true, // 默认显示角色选择
      loading: false,
    };
  },
  computed: {
    hasMessage(): boolean {
      return this.messageId > 0;
    },
    selectedRoleName(): string {
      const role = this.roles.find((r) => r.key === this.selectedRole);
      return role?.name || '';
    },
    canSend(): boolean {
      return !!this.userInput.trim() && this.messageStatus === 1 && !this.sending;
    },
  },
  mounted() {
    if (this.messageId) {
      this.loadMessage(this.messageId);
    }
  },
  watch: {
    messageId(newVal: number) {
      if (newVal > 0) {
        this.loadMessage(newVal);
      } else {
        this.backToRoleSelector();
      }
    },
    roles(newVal: RoleItem[]) {
      if (newVal.length > 0 && !this.selectedRole) {
        this.selectedRole = newVal[0].key;
      }
    },
  },
  beforeUnmount() {
    if (this.statusTimer) {
      clearInterval(this.statusTimer);
    }
  },
  methods: {
    // 加载对话
    loadMessage(messageId: number) {
      this.loading = true;
      this.$api.Request(
        {
          url: this.$path.userCenter.archive.message.replace(':id', messageId.toString()),
          method: 'GET',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.showRoleSelector = false;
            this.selectedRole = response.data.role;
            this.messages = response.data.message || [];
            this.messageStatus = response.data.status;
            if (this.messageStatus === 0) {
              this.startStatusPolling();
            }
            this.toBottom();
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
    },

    // 返回角色选择，清理数据
    backToRoleSelector() {
      this.showRoleSelector = true;
      this.messages = [];
      this.messageStatus = 1;
    },

    // 处理发送消息
    handleSend() {
      if (!this.canSend) return;
      const content = this.userInput.trim();
      this.userInput = '';

      if (!this.hasMessage) {
        this.createMessageAndSend(content);
      } else {
        this.sendMessageToExisting(content);
      }

      this.toBottom();
    },

    // 创建对话并发送第一条消息，后端会自动将旧message_id写入message_history
    createMessageAndSend(content: string) {
      this.sending = true;
      this.$api.json(
        {
          url: this.$path.userCenter.archive.createMessage + `?type=${this.pageType}&archive_id=${this.archiveId}&analyze_id=${this.analyzeId}`,
          data: {
            first_message: content,
            role: this.selectedRole,
          },
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.$emit('update:message-id', response.data.message_id);
            this.$emit('update:message-history', response.data.message_history);
          } else {
            alert(response.message);
          }
        },
        (error: any) => {
          console.debug(error);
        },
        () => {
          this.sending = false;
        },
      );
    },

    // 向已有对话发送消息
    sendMessageToExisting(content: string) {
      this.sending = true;
      if (this.messageStatus !== 1) {
        alert(new Error('请等待AI回复后再发送消息'));
        return;
      }
      this.$api.json(
        {
          url: this.$path.userCenter.archive.sendMessage.replace(':id', this.messageId.toString()),
          data: { content },
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.messageStatus = response.data.status;
            this.messages.push({ role: 'user', content });
            this.startStatusPolling();
          } else {
            alert(response.message);
          }
        },
        (error: any) => {
          console.error(error);
        },
        () => {
          this.sending = false;
        },
      );
    },

    // 开始状态轮询
    startStatusPolling() {
      if (this.statusTimer) {
        clearInterval(this.statusTimer);
      }
      if (this.messageStatus === 0) {
        this.statusTimer = window.setInterval(() => {
          this.checkMessageStatus();
        }, 2000);
      }
    },

    // 检查对话状态
    checkMessageStatus() {
      if (!this.messageId) return;
      this.$api.Request(
        {
          url: this.$path.userCenter.archive.messageStatus.replace(':id', this.messageId.toString()),
          method: 'GET',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.messageStatus = response.data.status;
            const aiMessage = response.data.message;
            if (aiMessage && aiMessage.role === 'assistant') {
              const lastMessage = this.messages[this.messages.length - 1];
              if (!lastMessage || lastMessage.role !== 'assistant' || lastMessage.content !== aiMessage.content) {
                this.messages.push(aiMessage);
              }
            }
            if (this.messageStatus === 1 || this.messageStatus === -1) {
              if (this.statusTimer) {
                clearInterval(this.statusTimer);
                this.statusTimer = null;
              }
            }
          }
        },
        (error: any) => console.error('检查状态失败:', error),
      );
    },

    // 开启新对话
    handleNewChat() {
      if (!confirm('确定要开启新对话吗？当前对话将被保存到历史记录。')) return;
      this.$emit('update:message-id', 0); // 直接标记成0完事
      this.backToRoleSelector();
    },

    // 结束咨询
    handleEndConsult() {
      if (!confirm('确定要结束本次咨询吗？')) return;
      this.$emit('end-consult');
    },

    // 重试
    handleRetry() {
      if (!this.messageId) return;
      this.$api.json(
        {
          url: this.$path.userCenter.archive.messageRetry.replace(':id', this.messageId.toString()),
          data: {},
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.messageStatus = response.data.status;
            this.startStatusPolling();
          }
        },
        (error: any) => alert(error?.response?.data?.message || '重试失败'),
      );
    },

    toBottom() {
      setTimeout(() => {
        const div = this.$refs.messageBox as HTMLDivElement;
        console.debug(div);
        div.scrollTop = div.scrollHeight;
      }, 1000);
    },
  },
});
</script>

<template>
  <div class="flex w-160 shrink-0 flex-col border border-slate-200 bg-white shadow-sm">
    <!-- 角色选择界面 -->
    <div v-if="showRoleSelector" class="flex h-full flex-col p-6">
      <div class="mb-6 flex items-center gap-2">
        <Bot class="h-6 w-6 text-blue-600" />
        <h3 class="text-lg font-semibold text-slate-800">选择AI角色</h3>
      </div>
      <p class="mb-4 text-sm text-slate-500">请选择本次对话的AI角色，不同角色会有不同的专业倾向和回答风格。</p>
      <div class="flex-1 space-y-3 overflow-y-auto">
        <div v-for="role in roles" :key="role.key" class="cursor-pointer rounded-lg border p-4 transition-colors hover:bg-slate-50" :class="selectedRole === role.key ? 'border-blue-500 bg-blue-50' : 'border-slate-200'">
          <div class="flex items-start gap-3" @click="selectedRole = role.key">
            <input v-model="selectedRole" type="radio" :value="role.key" class="mt-1 h-4 w-4 text-blue-600" @click.stop />
            <div class="flex-1">
              <div class="font-medium text-slate-800">{{ role.name }}</div>
              <div v-if="role.detail" class="mt-1 text-sm text-slate-500">
                {{ role.detail }}
              </div>
            </div>
          </div>
        </div>
        <div class="flex items-center justify-center">
          <button class="mt-6 rounded-[10px] bg-green-500 py-3 pe-4 pl-4 text-[16px] font-semibold text-white" @click="showRoleSelector = false">开始对话</button>
        </div>
      </div>
    </div>

    <!-- 聊天界面 -->
    <template v-else>
      <!-- 聊天头部 -->
      <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
        <div class="flex items-center gap-2">
          <h2 class="text-lg font-semibold text-slate-800">AI对话</h2>
          <span class="inline-flex items-center gap-1 rounded-full bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-700">
            <Bot class="h-3 w-3" />
            {{ selectedRoleName }}
          </span>
        </div>
        <div class="flex items-center gap-2">
          <button @click="handleNewChat" class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-3 py-1.5 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-200">
            <RefreshCw class="h-4 w-4" />
            新对话
          </button>
          <button v-if="showEndConsult" @click="handleEndConsult" class="inline-flex items-center gap-1 rounded-lg bg-red-100 px-3 py-1.5 text-sm font-medium text-red-700 transition-colors hover:bg-red-200">
            <X class="h-4 w-4" />
            结束咨询
          </button>
        </div>
      </div>

      <!-- 聊天记录 -->
      <div class="flex-1 overflow-y-auto p-4">
        <div v-if="loading" class="flex h-full items-center justify-center">
          <Loader2 class="h-8 w-8 animate-spin text-slate-400" />
        </div>
        <div v-else class="space-y-4" ref="messageBox">
          <template v-for="(msg, index) in messages" :key="index">
            <div v-if="msg.role === 'user'" class="flex justify-end">
              <div class="max-w-[90%] rounded-lg border-3 border-violet-300 p-2 text-slate-800">
                <MarkdownViewer :content="msg.content" />
              </div>
            </div>
            <div v-else class="flex justify-start">
              <div class="max-w-[90%] rounded-lg border-3 border-amber-300 p-2 text-slate-800">
                <MarkdownViewer :content="msg.content" />
              </div>
            </div>
          </template>

          <!-- 等待AI回复 -->
          <div v-if="messageStatus === 0" class="flex justify-start">
            <div class="flex items-center gap-2 rounded-lg bg-slate-100 px-4 py-2 text-slate-500">
              <Loader2 class="h-4 w-4 animate-spin" />
              <span class="text-sm">AI正在思考中...</span>
            </div>
          </div>

          <!-- AI生成失败 -->
          <div v-if="messageStatus === -1" class="flex justify-start">
            <div class="flex flex-col gap-2 rounded-lg bg-red-50 px-4 py-3 text-red-600">
              <div class="flex items-center gap-2">
                <AlertCircle class="h-4 w-4" />
                <span class="text-sm font-medium">AI生成失败，请重试</span>
              </div>
              <button @click="handleRetry" class="inline-flex items-center justify-center gap-1 rounded-lg bg-red-600 px-3 py-1.5 text-sm font-medium text-white transition-colors hover:bg-red-700">
                <RefreshCw class="h-4 w-4" />
                重试
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- 输入框 -->
      <div class="border-t border-slate-200 p-4">
        <div class="flex gap-2">
          <textarea v-model="userInput" placeholder="请输入您的问题..." rows="3" class="flex-1 resize-none rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500" :disabled="messageStatus !== 1 || sending" @keyup.enter.ctrl="handleSend" />
          <button @click="handleSend" :disabled="!canSend" class="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-4 py-2 font-medium text-white transition-colors hover:bg-blue-700 disabled:bg-blue-400">
            <Loader2 v-if="sending" class="h-4 w-4 animate-spin" />
            <Send v-else class="h-4 w-4" />
            {{ sending ? '发送中' : '发送' }}
          </button>
        </div>
        <p class="mt-1 text-xs text-slate-400">
          <span>Ctrl+Enter 发送消息</span>
          <span class="ml-4 text-xs text-amber-600"> <AlertCircle class="mr-1 inline-block h-3 w-3" />添加、修改、删除资料后，需要开启新对话以使用最新的数据。 </span>
        </p>
      </div>
    </template>
  </div>
</template>
