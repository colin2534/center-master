<script lang="ts">
import { defineComponent } from 'vue';
import MarkdownViewer from '@/components/MarkdownViewer.vue';

interface DataItemAnps {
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

export default defineComponent({
  name: 'UserArchiveDataAnps',
  components: {
    MarkdownViewer,
  },
  emits: ['reload'],
  props: {
    archiveData: {
      type: Object as () => DataItemAnps | null,
      default: null,
    },
  },
  data() {
    return {
      tabBar: 0,
      refTimer: 0,
    };
  },
  watch: {
    archiveData: {
      deep: true,
      handler: function () {
        this.checkRef();
      },
    },
  },
  mounted(): any {
    this.checkRef();
  },
  methods: {
    checkRef() {
      clearInterval(this.refTimer);
      if (this.archiveData?.ext_status == 1 || this.archiveData?.ext_status == 0) {
        this.refTimer = setInterval(() => {
          if (this.archiveData?.ext_status == 2) {
            clearInterval(this.refTimer);
            return;
          }
          this.$emit('reload', String(this.archiveData?.id));
        }, 10000);
      }
    },
  },
});
</script>

<template>
  <div v-if="archiveData">
    <div class="mb-4 flex items-end">
      <div class="flex grow flex-col">
        <h3 class="text-lg font-semibold text-slate-800">{{ archiveData.name }}</h3>
        <div class="mt-1 flex items-center gap-2 text-sm text-slate-500">
          <span>更新时间: {{ $api.dayjs(archiveData.updated_at).format('YYYY-MM-DD HH:mm') }}</span>
          <span v-if="archiveData.expired" class="text-amber-600">| 已过期</span>
        </div>
      </div>
      <div class="flex shrink-0 gap-2">
        <button :class="{ 'bg-amber-200': tabBar == 0, 'bg-slate-100': tabBar != 0 }" @click="tabBar = 0" class="flex h-auto cursor-pointer items-center justify-center rounded-lg px-6 py-2 text-center text-[14px] text-slate-700 transition-colors">报告内容</button>
        <button :class="{ 'bg-amber-200': tabBar == 1, 'bg-slate-100': tabBar != 1 }" @click="tabBar = 1" class="flex h-auto cursor-pointer items-center justify-center rounded-lg px-6 py-2 text-center text-[14px] text-slate-700 transition-colors">解读分析</button>
        <button :class="{ 'bg-amber-200': tabBar == 2, 'bg-slate-100': tabBar != 2 }" @click="tabBar = 2" class="flex h-auto cursor-pointer items-center justify-center rounded-lg px-6 py-2 text-center text-[14px] text-slate-700 transition-colors">干预建议</button>
        <button :class="{ 'bg-amber-200': tabBar == 3, 'bg-slate-100': tabBar != 3 }" @click="tabBar = 3" class="flex h-auto cursor-pointer items-center justify-center rounded-lg px-6 py-2 text-center text-[14px] text-slate-700 transition-colors">咨询设置</button>
        <button :class="{ 'bg-amber-200': tabBar == 4, 'bg-slate-100': tabBar != 4 }" @click="tabBar = 4" class="flex h-auto cursor-pointer items-center justify-center rounded-lg px-6 py-2 text-center text-[14px] text-slate-700 transition-colors">首次解读</button>
      </div>
    </div>
    <div class="prose prose-slate max-w-none">
      <MarkdownViewer :style="{ display: tabBar == 0 ? '' : 'none' }" :content="archiveData.text" />
      <div :style="{ display: tabBar != 0 ? '' : 'none' }">
        <div :style="{ display: archiveData.ext_status == 2 ? '' : 'none' }">
          <MarkdownViewer :style="{ display: tabBar == 1 ? '' : 'none' }" :content="archiveData?.ext_data?.jiedu" />
          <MarkdownViewer :style="{ display: tabBar == 2 ? '' : 'none' }" :content="archiveData?.ext_data?.ganyu" />
          <MarkdownViewer :style="{ display: tabBar == 3 ? '' : 'none' }" :content="archiveData?.ext_data?.zixun" />
          <MarkdownViewer :style="{ display: tabBar == 4 ? '' : 'none' }" :content="archiveData?.ext_data?.first" />
        </div>
        <div :style="{ display: archiveData.ext_status == 1 || archiveData.ext_status == 0 ? '' : 'none' }" class="mt-[20%] flex items-center justify-center text-2xl text-amber-400">AI 生成中，请稍后</div>
        <div :style="{ display: archiveData.ext_status == -1 ? '' : 'none' }" class="mt-[20%] flex items-center justify-center text-2xl text-red-400">AI生成失败，请重新导入</div>
      </div>
    </div>
  </div>
</template>
