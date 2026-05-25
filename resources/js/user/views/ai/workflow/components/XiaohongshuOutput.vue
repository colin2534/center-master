<template>
  <div class="xiaohongshu-output-container mt-8 animate-fade-in" v-if="parsedData">

    <div class="bg-white rounded-t-[2rem] border-t-2 border-x-2 border-slate-100 p-6 flex items-center justify-between shadow-sm relative z-20">
      <div class="flex items-center gap-4">
        <div class="bg-rose-100 p-3 rounded-2xl border border-rose-200 shadow-inner">
          <Sparkles size="24" class="text-rose-600" />
        </div>
        <div>
          <div class="text-2xl font-black text-slate-800">小红书高赞笔记生成</div>
          <div class="text-xs font-bold text-slate-400 mt-1 uppercase flex items-center gap-1.5">
            <Hash size="12" class="text-slate-300"/> {{ record?.category || 'AI+公域' }}
          </div>
        </div>
      </div>
    </div>

    <div class="bg-slate-50 border-x-2 border-b-2 border-slate-100 p-6 rounded-b-[2rem] shadow-inner relative z-10 flex flex-col gap-6">

      <div class="flex flex-col md:flex-row gap-6 items-stretch w-full">

        <div class="w-full md:w-[61.8%] flex flex-col">
          <div class="bg-white rounded-3xl border border-rose-100 shadow-sm overflow-hidden h-full flex flex-col min-h-[400px]">
            <div class="bg-rose-50/50 px-6 py-4 border-b border-rose-100 flex justify-between items-center shrink-0">
              <div class="font-black text-rose-800 flex items-center gap-2">
                <Clapperboard size="18" class="text-rose-500" /> AI 生成封面
              </div>
              <button
                @click="downloadImage(parsedData.ImageUrl)"
                class="flex items-center gap-1.5 px-4 py-1.5 rounded-full bg-rose-100 text-rose-700 text-xs font-bold hover:bg-rose-500 hover:text-white transition-all active:scale-95 shadow-sm"
              >
                <Download size="14" /> {{ downloadStatusText }}
              </button>
            </div>

            <div class="p-6 flex-grow flex flex-col items-center justify-center custom-scrollbar relative">
              <div v-if="parsedData.ImageUrl" class="relative w-full rounded-2xl overflow-hidden shadow-sm border border-slate-100 group flex items-center justify-center bg-slate-100 h-full min-h-[300px]">
                <img :src="parsedData.ImageUrl" alt="AI Generated Cover" class="w-full h-full object-contain max-h-[500px] transition-transform duration-500 group-hover:scale-105" />
                <div class="absolute top-3 left-3 bg-black/60 backdrop-blur-md text-white text-[11px] font-bold px-2.5 py-1 rounded-md flex items-center gap-1.5">
                  <ImageIcon size="12" /> AI 配图
                </div>
              </div>
              <div v-else class="flex flex-col items-center justify-center text-slate-300 py-16">
                <ImageIcon size="48" class="mb-4 opacity-50" />
                <div class="text-sm font-medium">未检测到图片或图片生成失败</div>
              </div>
            </div>
          </div>
        </div>

        <div class="w-full md:w-[38.2%] flex flex-col">
          <div class="bg-white rounded-3xl border border-rose-100 shadow-sm overflow-hidden h-full flex flex-col max-h-[570px]">
            <div class="bg-rose-50/50 px-6 py-4 border-b border-rose-100 flex justify-between items-center shrink-0">
              <div class="font-black text-rose-800 flex items-center gap-2">
                <Target size="18" class="text-rose-500" /> 爆款文案
              </div>
              <button
                @click="copyText(parsedData.Script, 'Script')"
                class="flex items-center gap-1.5 px-4 py-1.5 rounded-full bg-rose-500 text-white text-xs font-bold hover:bg-rose-600 transition-all active:scale-95 shadow-lg"
              >
                <Copy size="14" /> {{ copyStatusText_Script }}
              </button>
            </div>

            <div class="p-6 text-slate-800 whitespace-pre-wrap leading-relaxed text-[1.05rem] font-medium overflow-y-auto grow custom-scrollbar" v-html="formatText(parsedData.Script)">
            </div>
          </div>
        </div>
      </div>

      <div class="w-full">
        <div class="bg-rose-950 rounded-3xl border border-rose-900 shadow-xl flex flex-col p-6 max-h-[250px]">
          <div class="font-bold text-white mb-4 flex items-center gap-2 pb-4 border-b border-rose-800/50 shrink-0">
            <Brain size="18" class="text-rose-400" /> 爆款策略与解析
          </div>
          <div class="text-sm text-rose-100/90 leading-relaxed overflow-y-auto grow custom-scrollbar pr-2" v-html="formatText(parsedData.Structure_analysis)">
          </div>
        </div>
      </div>

    </div>
  </div>
</template>

<script>
import { Sparkles, Hash, Clapperboard, Download, Copy, Brain, Image as ImageIcon, Target } from 'lucide-vue-next';

export default {
  name: 'XiaohongshuOutput',
  components: { Sparkles, Hash, Clapperboard, Download, Copy, Brain, ImageIcon, Target },
  props: {
    data: { type: [Object, String, Array], default: null },
    config: { type: Object, default: () => ({}) }
  },
  data() {
    return {
      copyStatusText_Script: '复制文案',
      downloadStatusText: '下载原图'
    }
  },
  computed: {
    record() {
      if (!this.data) return {};
      let obj = this.data;
      if (typeof obj === 'string') { try { obj = JSON.parse(obj); } catch (e) {} }
      return obj;
    },
    // 🚀 终极防弹解析引擎：专门针对 Coze 双层嵌套与漏标点 Bug
    parsedData() {
      if (!this.data) return null;

      let rootData = this.data;
      if (typeof rootData === 'string') {
        try { rootData = JSON.parse(rootData); } catch (e) {}
      }

      let imageUrl = "";
      let script = "";
      let analysis = "";

      try {
        // 第一层脱壳：获取最外层返回的 output
        let level1 = rootData?.output || rootData?.Output || rootData;
        if (typeof level1 === 'string') {
          try { level1 = JSON.parse(level1); } catch (e) {}
        }

        // 第二层脱壳：获取真正包含业务数据的内层字符串
        let level2 = level1?.Output || level1?.output || level1;

        if (typeof level2 === 'string') {
          // 🚀 核心大招：手动为大模型修复漏掉的逗号！("xxx""output1" 替换为 "xxx","output1")
          let fixedStr = level2.replace(/"\s*"\s*(output1|StructureAnalysis)\s*"/g, '","$1"');

          try {
            let parsedLevel2 = JSON.parse(fixedStr);
            imageUrl = parsedLevel2?.img_url || parsedLevel2?.ImageUrl || parsedLevel2?.image_url || "";
            script = parsedLevel2?.output || parsedLevel2?.Script || parsedLevel2?.script || parsedLevel2?.content || "";
            analysis = parsedLevel2?.output1 || parsedLevel2?.StructureAnalysis || parsedLevel2?.strategy_board || "";
          } catch (e) {
            // 兜底：如果 JSON 还是崩了，启用终极无差别正则提取
            const imgMatch = fixedStr.match(/"(?:img_url|ImageUrl)"\s*:\s*"([^"]+)"/i);
            if (imgMatch) imageUrl = imgMatch[1];

            const outputMatch = fixedStr.match(/"(?:output|Script)"\s*:\s*"([^]*?)"(?=\s*,?\s*"(?:output1|StructureAnalysis|HooksUsed)"|\s*\})/i);
            if (outputMatch) script = outputMatch[1];

            const output1Match = fixedStr.match(/"(?:output1|StructureAnalysis)"\s*:\s*"([^]*?)"(?=\s*,?\s*"|\s*\})/i);
            if (output1Match) analysis = output1Match[1];
          }
        } else if (typeof level2 === 'object') {
          // 如果 Coze 良心发现，直接返回了对象
          imageUrl = level2?.img_url || level2?.ImageUrl || level2?.image_url || "";
          script = level2?.output || level2?.Script || level2?.script || level2?.content || "";
          analysis = level2?.output1 || level2?.StructureAnalysis || level2?.strategy_board || "";
        }
      } catch (e) {
        console.error("解析器捕获到异常:", e);
      }

      // 清洗大模型残余的转义换行符，将其变成真正的换行
      const cleanText = (str) => {
        if (!str) return "";
        return str.replace(/\\\\n/g, '\n').replace(/\\n/g, '\n').replace(/\\"/g, '"');
      };

      script = cleanText(script);
      analysis = cleanText(analysis);

      // 组装最终结果
      let finalAnalysis = "";
      if (analysis) {
        finalAnalysis += `<span class="text-rose-300 font-black block mb-2">🧠 策略与解析：</span>${analysis}`;
      }

      return {
        ImageUrl: imageUrl,
        Script: script || "⚠️ 提取文案失败。大模型输出格式严重异常。",
        Structure_analysis: finalAnalysis || "本次生成暂无策略拆解。"
      };
    }
  },
  methods: {
    formatText(text) {
      if (!text) return '';
      // 将真实换行符转为 HTML 的 br 标签进行渲染
      return text.replace(/\n/g, '<br>');
    },
    async copyText(text, type) {
      if (!text) return;
      const plainText = text;
      try {
        await navigator.clipboard.writeText(plainText);
        this.copyStatusText_Script = '✅ 成功';
        setTimeout(() => { this.copyStatusText_Script = '复制文案'; }, 2000);
      } catch (err) {
        const textArea = document.createElement("textarea");
        textArea.value = plainText;
        document.body.appendChild(textArea);
        textArea.select();
        try {
          document.execCommand('copy');
          this.copyStatusText_Script = '✅ 成功';
        } catch (err) {
          this.copyStatusText_Script = '❌ 失败';
        }
        document.body.removeChild(textArea);
        setTimeout(() => { this.copyStatusText_Script = '复制文案'; }, 2000);
      }
    },
    async downloadImage(imageUrl) {
      if (!imageUrl) return;
      this.downloadStatusText = '⏳ 下载中';
      try {
        const response = await fetch(imageUrl);
        const blob = await response.blob();
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.style.display = 'none';
        a.href = url;
        a.download = `xiaohongshu_cover_${new Date().getTime()}.png`;
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
        this.downloadStatusText = '✅ 成功';
      } catch (error) {
        const a = document.createElement('a');
        a.style.display = 'none';
        a.href = imageUrl;
        a.download = `xiaohongshu_cover_${new Date().getTime()}.png`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        this.downloadStatusText = '✅ 成功';
      }
      setTimeout(() => { this.downloadStatusText = '下载原图'; }, 2000);
    }
  }
}
</script>

<style scoped>
.xiaohongshu-output-container { width: 100%; }

/* 状态卡片呼吸灯 */
.dot-pinger { position: relative; }
.dot-pinger .ping { position: absolute; width: 100%; height: 100%; background: #10b981; border-radius: 50%; opacity: 0.6; animation: ping-animate 1.5s cubic-bezier(0, 0, 0.2, 1) infinite; }
.dot-pinger .dot { position: relative; display: block; width: 10px; height: 10px; background: #10b981; border-radius: 50%; }
@keyframes ping-animate { 75%, 100% { transform: scale(2.5); opacity: 0; } }

/* 优雅的自定义滚动条 (适配玫瑰红色系) */
.custom-scrollbar::-webkit-scrollbar { width: 6px; }
.custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
.custom-scrollbar::-webkit-scrollbar-thumb { background-color: rgba(244, 63, 94, 0.2); border-radius: 10px; }
.custom-scrollbar:hover::-webkit-scrollbar-thumb { background-color: rgba(244, 63, 94, 0.4); }

.bg-rose-950 .custom-scrollbar::-webkit-scrollbar-thumb { background-color: rgba(255, 255, 255, 0.2); }
.bg-rose-950 .custom-scrollbar:hover::-webkit-scrollbar-thumb { background-color: rgba(255, 255, 255, 0.4); }

/* 进场淡入动画 */
.animate-fade-in {
  animation: fadeIn 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}
@keyframes fadeIn {
  from { opacity: 0; transform: translateY(10px); }
  to { opacity: 1; transform: translateY(0); }
}
</style>
