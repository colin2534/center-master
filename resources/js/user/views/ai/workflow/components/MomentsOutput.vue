<template>
  <div class="moments-output-container mt-8 animate-fade-in" v-if="parsedData">

    <div class="bg-white rounded-t-[2rem] border-t-2 border-x-2 border-slate-100 p-6 flex items-center justify-between shadow-sm relative z-20">
      <div class="flex items-center gap-4">
        <div class="bg-emerald-100 p-3 rounded-2xl border border-emerald-200 shadow-inner">
          <MessageCircle size="24" class="text-emerald-600" />
        </div>
        <div>
          <div class="text-2xl font-black text-slate-800">私域朋友圈动态生成</div>
          <div class="text-xs font-bold text-slate-400 mt-1 uppercase flex items-center gap-1.5">
            <Hash size="12" class="text-slate-300"/> {{ record?.category || 'AI+私域' }}
          </div>
        </div>
      </div>
      </div>

    <div class="bg-slate-50 border-x-2 border-b-2 border-slate-100 p-6 rounded-b-[2rem] shadow-inner relative z-10 flex flex-col gap-6">

      <div class="flex flex-col md:flex-row gap-6 items-stretch w-full">

        <div class="w-full md:w-[61.8%] flex flex-col">
          <div class="bg-white rounded-3xl border border-emerald-100 shadow-sm overflow-hidden h-full flex flex-col min-h-[400px]">
            <div class="bg-emerald-50/50 px-6 py-4 border-b border-emerald-100 flex justify-between items-center shrink-0">
              <div class="font-black text-emerald-800 flex items-center gap-2">
                <Camera size="18" class="text-emerald-500" /> AI 朋友圈配图
              </div>
              <button
                @click="downloadImage(parsedData.ImageUrl)"
                class="flex items-center gap-1.5 px-4 py-1.5 rounded-full bg-emerald-100 text-emerald-700 text-xs font-bold hover:bg-emerald-500 hover:text-white transition-all active:scale-95 shadow-sm"
              >
                <Download size="14" /> {{ downloadStatusText }}
              </button>
            </div>

            <div class="p-6 flex-grow flex flex-col items-center justify-center custom-scrollbar relative">
              <div v-if="parsedData.ImageUrl" class="relative w-full max-w-[400px] aspect-square rounded-2xl overflow-hidden shadow-sm border border-slate-100 group flex items-center justify-center bg-slate-100 mx-auto">
                <img :src="parsedData.ImageUrl" alt="AI Generated Moment" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105" />
                <div class="absolute top-3 left-3 bg-black/60 backdrop-blur-md text-white text-[11px] font-bold px-2.5 py-1 rounded-md flex items-center gap-1.5">
                  <ImageIcon size="12" /> AI 配图
                </div>
              </div>
              <div v-else class="flex flex-col items-center justify-center text-slate-300 py-16">
                <ImageIcon size="48" class="mb-4 opacity-50" />
                <div class="text-sm font-medium">本次生成暂无 AI 配图</div>
              </div>
            </div>
          </div>
        </div>

        <div class="w-full md:w-[38.2%] flex flex-col">
          <div class="bg-white rounded-3xl border border-emerald-100 shadow-sm overflow-hidden h-full flex flex-col max-h-[570px]">
            <div class="bg-emerald-50/50 px-6 py-4 border-b border-emerald-100 flex justify-between items-center shrink-0">
              <div class="font-black text-emerald-800 flex items-center gap-2">
                <PenTool size="18" class="text-emerald-500" /> 私域文案
              </div>
              <button
                @click="copyText(parsedData.Script, 'Script')"
                class="flex items-center gap-1.5 px-4 py-1.5 rounded-full bg-emerald-500 text-white text-xs font-bold hover:bg-emerald-600 transition-all active:scale-95 shadow-lg"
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
        <div class="bg-emerald-950 rounded-3xl border border-emerald-900 shadow-xl flex flex-col p-6 max-h-[250px]">
          <div class="font-bold text-white mb-4 flex items-center gap-2 pb-4 border-b border-emerald-800/50 shrink-0">
            <Brain size="18" class="text-emerald-400" /> 私域人设与转化拆解
          </div>
          <div class="text-sm text-emerald-50/90 leading-relaxed overflow-y-auto grow custom-scrollbar pr-2" v-html="formatText(parsedData.Structure_analysis)">
          </div>
        </div>
      </div>

    </div>
  </div>
</template>

<script>
import { MessageCircle, Hash, Camera, Download, Copy, Brain, Image as ImageIcon, PenTool } from 'lucide-vue-next';

export default {
  name: 'MomentsOutput',
  components: { MessageCircle, Hash, Camera, Download, Copy, Brain, ImageIcon, PenTool },
  props: {
    data: { type: [Object, String, Array], default: null },
    config: { type: Object, default: () => ({}) }
  },
  data() {
    return {
      copyStatusText_Script: '复制文案',
      downloadStatusText: '下载配图'
    }
  },
  computed: {
    record() {
      if (!this.data) return {};
      let obj = this.data;
      if (typeof obj === 'string') { try { obj = JSON.parse(obj); } catch (e) {} }
      return obj;
    },
    // 🚀 复用已验证的“终极防弹解析引擎”，无惧大模型漏标点！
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
        let level1 = rootData?.output || rootData?.Output || rootData;
        if (typeof level1 === 'string') {
          try { level1 = JSON.parse(level1); } catch (e) {}
        }

        let level2 = level1?.Output || level1?.output || level1;

        if (typeof level2 === 'string') {
          // 核心防御：自动修复大模型忘记加逗号的 JSON 错误
          let fixedStr = level2.replace(/"\s*"\s*(output1|StructureAnalysis)\s*"/g, '","$1"');

          try {
            let parsedLevel2 = JSON.parse(fixedStr);
            imageUrl = parsedLevel2?.img_url || parsedLevel2?.ImageUrl || parsedLevel2?.image_url || "";
            script = parsedLevel2?.output || parsedLevel2?.Script || parsedLevel2?.script || parsedLevel2?.content || "";
            analysis = parsedLevel2?.output1 || parsedLevel2?.StructureAnalysis || parsedLevel2?.strategy_board || "";
          } catch (e) {
            // 正则暴力兜底
            const imgMatch = fixedStr.match(/"(?:img_url|ImageUrl)"\s*:\s*"([^"]+)"/i);
            if (imgMatch) imageUrl = imgMatch[1];

            const outputMatch = fixedStr.match(/"(?:output|Script)"\s*:\s*"([^]*?)"(?=\s*,?\s*"(?:output1|StructureAnalysis|HooksUsed)"|\s*\})/i);
            if (outputMatch) script = outputMatch[1];

            const output1Match = fixedStr.match(/"(?:output1|StructureAnalysis)"\s*:\s*"([^]*?)"(?=\s*,?\s*"|\s*\})/i);
            if (output1Match) analysis = output1Match[1];
          }
        } else if (typeof level2 === 'object') {
          imageUrl = level2?.img_url || level2?.ImageUrl || level2?.image_url || "";
          script = level2?.output || level2?.Script || level2?.script || level2?.content || "";
          analysis = level2?.output1 || level2?.StructureAnalysis || level2?.strategy_board || "";
        }
      } catch (e) {
        console.error("解析器捕获到异常:", e);
      }

      const cleanText = (str) => {
        if (!str) return "";
        return str.replace(/\\\\n/g, '\n').replace(/\\n/g, '\n').replace(/\\"/g, '"');
      };

      script = cleanText(script);
      analysis = cleanText(analysis);

      let finalAnalysis = "";
      if (analysis) {
        finalAnalysis += `<span class="text-emerald-300 font-black block mb-2">🧠 策略与解析：</span>${analysis}`;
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
        a.download = `moment_cover_${new Date().getTime()}.png`;
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
        this.downloadStatusText = '✅ 成功';
      } catch (error) {
        const a = document.createElement('a');
        a.style.display = 'none';
        a.href = imageUrl;
        a.download = `moment_cover_${new Date().getTime()}.png`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        this.downloadStatusText = '✅ 成功';
      }
      setTimeout(() => { this.downloadStatusText = '下载配图'; }, 2000);
    }
  }
}
</script>

<style scoped>
.moments-output-container { width: 100%; }

/* 状态卡片呼吸灯 (翠绿) */
.dot-pinger { position: relative; }
.dot-pinger .ping { position: absolute; width: 100%; height: 100%; background: #10b981; border-radius: 50%; opacity: 0.6; animation: ping-animate 1.5s cubic-bezier(0, 0, 0.2, 1) infinite; }
.dot-pinger .dot { position: relative; display: block; width: 10px; height: 10px; background: #10b981; border-radius: 50%; }
@keyframes ping-animate { 75%, 100% { transform: scale(2.5); opacity: 0; } }

/* 优雅的自定义滚动条 (适配翠绿色系) */
.custom-scrollbar::-webkit-scrollbar { width: 6px; }
.custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
.custom-scrollbar::-webkit-scrollbar-thumb { background-color: rgba(16, 185, 129, 0.2); border-radius: 10px; }
.custom-scrollbar:hover::-webkit-scrollbar-thumb { background-color: rgba(16, 185, 129, 0.4); }

.bg-emerald-950 .custom-scrollbar::-webkit-scrollbar-thumb { background-color: rgba(255, 255, 255, 0.2); }
.bg-emerald-950 .custom-scrollbar:hover::-webkit-scrollbar-thumb { background-color: rgba(255, 255, 255, 0.4); }

/* 进场淡入动画 */
.animate-fade-in {
  animation: fadeIn 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}
@keyframes fadeIn {
  from { opacity: 0; transform: translateY(10px); }
  to { opacity: 1; transform: translateY(0); }
}
</style>
