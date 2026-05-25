<template>
  <div class="douyin-output-container mt-8 animate-fade-in" v-if="parsedData">
    <div class="golden-output-layout">

      <div class="output-main">
        <div class="bg-white rounded-3xl border border-violet-100 shadow-sm overflow-hidden h-full flex flex-col">
          <div class="bg-violet-50/50 px-6 py-4 border-b border-violet-50 flex justify-between items-center shrink-0">
            <div class="font-black text-violet-800 flex items-center gap-2">
              <Clapperboard size="18" class="text-violet-500" /> 抖音专供提词板
            </div>
            <button
              @click="copyText(parsedData.Script)"
              class="flex items-center gap-1.5 px-4 py-1.5 rounded-full bg-violet-100 text-violet-700 text-xs font-bold hover:bg-violet-500 hover:text-white shadow-sm transition-all active:scale-95"
            >
              <Copy size="14" /> {{ copyStatusText }}
            </button>
          </div>

          <div class="p-6 md:p-8 text-slate-800 leading-relaxed text-[1.1rem] font-medium overflow-y-auto grow custom-scrollbar" v-html="formatText(parsedData.Script)">
          </div>
        </div>
      </div>

      <div class="output-side">
        <div class="bg-violet-50/80 rounded-3xl border border-violet-100 shadow-sm h-full flex flex-col p-6">
          <div class="font-bold text-violet-800 mb-5 flex items-center gap-2 pb-4 border-b border-violet-200 shrink-0">
            <Flame size="18" class="text-violet-500" /> 流量密码与人设拆解
          </div>

          <div class="text-sm text-slate-700 leading-relaxed overflow-y-auto grow custom-scrollbar pr-2" v-html="formatText(parsedData.Structure_analysis)">
          </div>
        </div>
      </div>

    </div>
  </div>
</template>

<script>
import { Clapperboard, Copy, Flame } from 'lucide-vue-next';

export default {
  name: 'DouyinOutput',
  components: { Clapperboard, Copy, Flame },
  props: {
    data: { type: [Object, String, Array], default: null }
  },
  data() {
    return { copyStatusText: '一键复制' }
  },
  computed: {
    // 解析逻辑 100% 保持不变，确保业务跑通
    parsedData() {
      if (!this.data) return null;
      let targetObj = this.data;
      if (typeof targetObj === 'string') { try { targetObj = JSON.parse(targetObj); } catch (e) {} }
      if (targetObj.output) {
        if (typeof targetObj.output === 'string') { try { targetObj = JSON.parse(targetObj.output); } catch (e) {} }
        else { targetObj = targetObj.output; }
      }
      if (targetObj.Output) {
        if (typeof targetObj.Output === 'string') { try { targetObj = JSON.parse(targetObj.Output); } catch (e) {} }
        else { targetObj = targetObj.Output; }
      }

      let script = targetObj.Script || targetObj.script || "";
      let analysis = targetObj.StructureAnalysis || targetObj.Structure_analysis || targetObj.strategy_board || "";
      let hooks = targetObj.HooksUsed || targetObj.hooks_used || "";

      let finalAnalysis = "";
      // 样式换成了更柔和的紫色标签
      if (hooks) finalAnalysis += `<span class="text-violet-600 bg-violet-100 px-2 py-0.5 rounded text-xs font-bold block w-fit mb-2 mt-3">🎯 调用的IP锚点</span>${hooks}\n\n`;
      if (analysis) finalAnalysis += `<span class="text-violet-600 bg-violet-100 px-2 py-0.5 rounded text-xs font-bold block w-fit mb-2 mt-3">🔥 爆款逻辑拆解</span>${analysis}`;

      return {
        Script: script || "⚠️ 未能成功提取到文案，请检查格式。",
        Structure_analysis: finalAnalysis || "本次生成暂无拆解分析。"
      };
    }
  },
  methods: {
    formatText(text) {
      if (!text) return '';
      return text.replace(/\\n/g, '<br>').replace(/\n/g, '<br>');
    },
    async copyText(text) {
      if (!text) return;
      const plainText = text.replace(/\\n/g, '\n').replace(/<br>/g, '\n');
      try {
        await navigator.clipboard.writeText(plainText);
        this.copyStatusText = '✅ 复制成功';
        setTimeout(() => { this.copyStatusText = '一键复制'; }, 2000);
      } catch (err) {
        const textArea = document.createElement("textarea");
        textArea.value = plainText;
        document.body.appendChild(textArea);
        textArea.select();
        try { document.execCommand('copy'); this.copyStatusText = '✅ 复制成功'; } catch (err) { this.copyStatusText = '❌ 失败'; }
        document.body.removeChild(textArea);
        setTimeout(() => { this.copyStatusText = '一键复制'; }, 2000);
      }
    }
  }
}
</script>

<style scoped>
.douyin-output-container { width: 100%; }
.golden-output-layout { display: flex; gap: 24px; width: 100%; align-items: stretch; }
.output-main { flex: 0 0 61.8%; min-width: 0; }
.output-side { flex: 1; min-width: 0; }
.animate-fade-in { animation: fadeIn 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
@keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

/* 配合浅紫色的自定义滚动条 */
.custom-scrollbar::-webkit-scrollbar { width: 6px; }
.custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
.custom-scrollbar::-webkit-scrollbar-thumb { background-color: rgba(139, 92, 246, 0.2); border-radius: 10px; }
.custom-scrollbar:hover::-webkit-scrollbar-thumb { background-color: rgba(139, 92, 246, 0.4); }
</style>
