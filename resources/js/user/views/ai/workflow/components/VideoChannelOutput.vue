<template>
  <div class="video-channel-output-container mt-8 animate-fade-in" v-if="parsedData">

    <div class="golden-output-layout">

      <div class="output-main">
        <div class="bg-white rounded-3xl border border-emerald-100 shadow-sm overflow-hidden h-full flex flex-col">
          <div class="bg-emerald-50 px-6 py-4 border-b border-emerald-100 flex justify-between items-center shrink-0">
            <div class="font-black text-emerald-800 flex items-center gap-2">
              <MonitorPlay size="18" class="text-emerald-500" /> 视频号专属提词板
            </div>
            <button
              @click="copyText(parsedData.Script)"
              class="flex items-center gap-1.5 px-4 py-1.5 rounded-full bg-emerald-500 text-white text-xs font-bold hover:bg-emerald-600 shadow-sm transition-all active:scale-95"
            >
              <Copy size="14" /> {{ copyStatusText }}
            </button>
          </div>

          <div class="p-6 md:p-8 text-slate-800 leading-relaxed text-[1.1rem] font-medium overflow-y-auto grow custom-scrollbar" v-html="formatText(parsedData.Script)">
          </div>
        </div>
      </div>

      <div class="output-side">
        <div class="bg-emerald-900 rounded-3xl border border-emerald-800 shadow-xl h-full flex flex-col p-6">
          <div class="font-bold text-white mb-5 flex items-center gap-2 pb-4 border-b border-emerald-700/60 shrink-0">
            <Brain size="18" class="text-emerald-400" /> 爆款结构与人设拆解
          </div>

          <div class="text-sm text-emerald-50/90 leading-relaxed overflow-y-auto grow custom-scrollbar pr-2" v-html="formatText(parsedData.Structure_analysis)">
          </div>
        </div>
      </div>

    </div>
  </div>
</template>

<script>
import { MonitorPlay, Copy, Brain } from 'lucide-vue-next';

export default {
  name: 'VideoChannelOutput',
  components: { MonitorPlay, Copy, Brain },
  props: {
    data: {
      type: [Object, String, Array],
      default: null
    }
  },
  data() {
    return {
      copyStatusText: '一键复制'
    }
  },
  computed: {
    // 超强防弹解析器：一层一层剥开 Coze 的套娃 JSON
    parsedData() {
      if (!this.data) return null;

      let targetObj = this.data;

      // 第 1 层剥皮
      if (typeof targetObj === 'string') {
        try { targetObj = JSON.parse(targetObj); } catch (e) {}
      }

      // 第 2 层剥皮：解析 output_data.output
      if (targetObj.output) {
        if (typeof targetObj.output === 'string') {
          try { targetObj = JSON.parse(targetObj.output); } catch (e) {}
        } else {
          targetObj = targetObj.output;
        }
      }

      // 第 3 层剥皮：解析内层大写的 Output
      if (targetObj.Output) {
        if (typeof targetObj.Output === 'string') {
          try { targetObj = JSON.parse(targetObj.Output); } catch (e) {}
        } else {
          targetObj = targetObj.Output;
        }
      }

      // 提取核心字段（做大小写兼容防错）
      let script = targetObj.Script || targetObj.script || "";
      let analysis = targetObj.StructureAnalysis || targetObj.Structure_analysis || targetObj.strategy_board || "";
      let hooks = targetObj.HooksUsed || targetObj.hooks_used || "";

      // 组装右侧侧边栏展示内容
      let finalAnalysis = "";
      if (hooks) {
        finalAnalysis += `<span class="text-emerald-300 font-bold block mb-1">🎯 调用的IP锚点：</span>${hooks}\n\n`;
      }
      if (analysis) {
        finalAnalysis += `<span class="text-emerald-300 font-bold block mb-1">🧠 底层逻辑拆解：</span>${analysis}`;
      }

      return {
        Script: script || "⚠️ 未能成功提取到文案，请检查 Coze 输出格式。",
        Structure_analysis: finalAnalysis || "本次生成暂无拆解分析。"
      };
    }
  },
  methods: {
    // 处理换行符，将后端传来的 \n 渲染为 HTML 的 <br>
    formatText(text) {
      if (!text) return '';
      return text.replace(/\\n/g, '<br>').replace(/\n/g, '<br>');
    },
    // 纯原生一键复制功能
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
        try {
          document.execCommand('copy');
          this.copyStatusText = '✅ 复制成功';
        } catch (err) {
          this.copyStatusText = '❌ 复制失败';
        }
        document.body.removeChild(textArea);
        setTimeout(() => { this.copyStatusText = '一键复制'; }, 2000);
      }
    }
  }
}
</script>

<style scoped>
.video-channel-output-container {
  width: 100%;
}

/* 完美复刻的黄金比例左右布局 */
.golden-output-layout {
  display: flex;
  gap: 24px;
  width: 100%;
  align-items: stretch; /* 确保左右两边等高 */
}

/* 左边占比 61.8% */
.output-main {
  flex: 0 0 61.8%;
  min-width: 0;
}

/* 右边自动占据剩余空间 (约 38.2%) */
.output-side {
  flex: 1;
  min-width: 0;
}

/* 淡入动画 */
.animate-fade-in {
  animation: fadeIn 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}

@keyframes fadeIn {
  from { opacity: 0; transform: translateY(10px); }
  to { opacity: 1; transform: translateY(0); }
}

/* 优雅的自定义滚动条，防止长文案破坏布局 */
.custom-scrollbar::-webkit-scrollbar {
  width: 6px;
}
.custom-scrollbar::-webkit-scrollbar-track {
  background: transparent;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
  background-color: rgba(16, 185, 129, 0.2);
  border-radius: 10px;
}
.output-side .custom-scrollbar::-webkit-scrollbar-thumb {
  background-color: rgba(255, 255, 255, 0.2);
}
.custom-scrollbar:hover::-webkit-scrollbar-thumb {
  background-color: rgba(16, 185, 129, 0.5);
}
</style>
