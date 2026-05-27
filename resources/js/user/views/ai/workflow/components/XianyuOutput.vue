<template>
  <div class="mt-8 animate-fade-in" v-if="parsedData">
    <div class="rounded-t-[2rem] border-x-2 border-t-2 border-slate-100 bg-white p-6 shadow-sm">
      <div class="flex items-center gap-4">
        <div class="rounded-2xl border border-amber-200 bg-amber-100 p-3 shadow-inner">
          <Store size="24" class="text-amber-700" />
        </div>
        <div>
          <div class="text-2xl font-black text-slate-800">闲鱼详情改写</div>
          <div class="mt-1 flex items-center gap-1.5 text-xs font-bold uppercase text-slate-400">
            <Hash size="12" class="text-slate-300" /> AI+公域
          </div>
        </div>
      </div>
    </div>

    <div class="grid gap-6 rounded-b-[2rem] border-x-2 border-b-2 border-slate-100 bg-slate-50 p-6 shadow-inner lg:grid-cols-[1fr_360px]">
      <section class="overflow-hidden rounded-3xl border border-amber-100 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-amber-100 bg-amber-50/60 px-6 py-4">
          <div class="flex items-center gap-2 font-black text-amber-900">
            <AlignLeft size="18" class="text-amber-600" /> 可发布详情文案
          </div>
          <button class="flex items-center gap-1.5 rounded-full bg-amber-500 px-4 py-1.5 text-xs font-bold text-white shadow-lg transition hover:bg-amber-600" @click="copyText(parsedData.Script)">
            <Copy size="14" /> {{ copyStatusText }}
          </button>
        </div>
        <div class="custom-scrollbar max-h-[620px] overflow-y-auto whitespace-pre-wrap p-6 text-[1.02rem] font-medium leading-relaxed text-slate-800" v-html="formatText(parsedData.Script)"></div>
      </section>

      <aside class="space-y-6">
        <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
          <div class="mb-4 flex items-center gap-2 font-black text-slate-800">
            <PenTool size="18" class="text-amber-600" /> 修改说明
          </div>
          <div class="text-sm leading-relaxed text-slate-600" v-html="formatText(parsedData.ChangeNotes || '本次以原文轻改为主，补强开头、信任和咨询动作。')"></div>
        </section>

        <section class="rounded-3xl border border-amber-900 bg-amber-950 p-6 shadow-xl">
          <div class="mb-4 flex items-center gap-2 border-b border-amber-800/60 pb-4 font-bold text-white">
            <Brain size="18" class="text-amber-300" /> 支点策略分析
          </div>
          <div class="custom-scrollbar max-h-[360px] overflow-y-auto pr-2 text-sm leading-relaxed text-amber-50/90" v-html="formatText(parsedData.StructureAnalysis)"></div>
        </section>
      </aside>
    </div>
  </div>
</template>

<script>
import { AlignLeft, Brain, Copy, Hash, PenTool, Store } from 'lucide-vue-next';

export default {
  name: 'XianyuOutput',
  components: { AlignLeft, Brain, Copy, Hash, PenTool, Store },
  props: {
    data: { type: [Object, String, Array], default: null }
  },
  data() {
    return { copyStatusText: '复制文案' };
  },
  computed: {
    parsedData() {
      if (!this.data) return null;
      let value = this.data;
      if (typeof value === 'string') {
        try { value = JSON.parse(value); } catch (e) {}
      }
      let inner = value?.output || value?.Output || value;
      if (typeof inner === 'string') {
        try { inner = JSON.parse(inner); } catch (e) {}
      }
      return {
        Script: this.clean(inner?.Script || inner?.script || inner?.output || ''),
        StructureAnalysis: this.clean(inner?.StructureAnalysis || inner?.Structure_analysis || inner?.output1 || ''),
        ChangeNotes: this.clean(inner?.ChangeNotes || inner?.change_notes || '')
      };
    }
  },
  methods: {
    clean(text) {
      return (text || '').replace(/\\\\n/g, '\n').replace(/\\n/g, '\n').replace(/\\"/g, '"');
    },
    formatText(text) {
      return (text || '').replace(/\n/g, '<br>');
    },
    async copyText(text) {
      if (!text) return;
      try {
        await navigator.clipboard.writeText(text);
        this.copyStatusText = '已复制';
      } catch (e) {
        this.copyStatusText = '复制失败';
      }
      setTimeout(() => { this.copyStatusText = '复制文案'; }, 1800);
    }
  }
};
</script>

<style scoped>
.animate-fade-in { animation: fadeIn 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
@keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
.custom-scrollbar::-webkit-scrollbar { width: 6px; }
.custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
.custom-scrollbar::-webkit-scrollbar-thumb { background-color: rgba(245, 158, 11, 0.28); border-radius: 10px; }
.custom-scrollbar:hover::-webkit-scrollbar-thumb { background-color: rgba(245, 158, 11, 0.48); }
</style>
