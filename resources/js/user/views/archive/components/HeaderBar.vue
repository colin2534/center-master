<script lang="ts">
import { FileText, MessageCircle, Settings, Bell, User, ChevronLeft } from 'lucide-vue-next';
import { defineComponent } from 'vue';

export default defineComponent({
  name: 'HeaderBar',
  components: {
    ChevronLeft,
    FileText,
    MessageCircle,
    Settings,
    Bell,
    User,
  },
  props: {
    pageType: {
      type: String as () => 'archive' | 'analyze',
      required: true,
    },
    archiveName: {
      type: String,
      default: '',
    },
  },
  computed: {
    title(): string {
      return this.pageType === 'analyze' ? '咨询中' : '查看档案';
    },
  },
});
</script>

<template>
  <div class="flex h-14 shrink-0 items-center justify-between border-b border-slate-200 bg-sky-100 pr-6 pl-6">
    <!-- 左侧标题 -->
    <div class="flex items-center gap-3">
      <div class="flex items-center gap-2">
        <FileText v-if="pageType === 'archive'" class="h-5 w-5 text-blue-600" />
        <MessageCircle v-else class="h-5 w-5 text-green-600" />
        <h1 class="text-lg font-semibold text-slate-800">{{ title }}</h1>
      </div>
      <span v-if="archiveName" class="text-sm text-slate-500"> - {{ archiveName }} </span>
    </div>

    <!-- 右侧按钮组 -->
    <div class="flex items-center gap-2">
      <button class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-3 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-200">
        <Settings class="h-4 w-4" />
        设置
      </button>
      <button class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-3 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-200">
        <Bell class="h-4 w-4" />
        通知
      </button>
      <button class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-3 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-200">
        <User class="h-4 w-4" />
        个人中心
      </button>
    </div>
  </div>
</template>
