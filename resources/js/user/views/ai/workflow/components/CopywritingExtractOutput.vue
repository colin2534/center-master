<template>
  <div class="extract-output-container mt-8 animate-fade-in" v-if="parsedData">

    <div class="bg-white rounded-t-[2rem] border-t-2 border-x-2 border-slate-100 p-6 flex items-center justify-between shadow-sm relative z-20">
      <div class="flex items-center gap-4">
        <div class="bg-indigo-100 p-3 rounded-2xl border border-indigo-200 shadow-inner">
          <FileText size="24" class="text-indigo-600" />
        </div>
        <div>
          <div class="text-2xl font-black text-slate-800">对标文案提取完成</div>
          <div class="text-xs font-bold text-slate-400 mt-1 uppercase flex items-center gap-1.5">
            <Hash size="12" class="text-slate-300"/> {{ record?.category || 'AI+效率工具' }}
          </div>
        </div>
      </div>
    </div>

    <div class="bg-slate-50 border-x-2 border-b-2 border-slate-100 p-6 rounded-b-[2rem] shadow-inner relative z-10 flex flex-col gap-6">

      <div class="flex flex-col md:flex-row gap-6 items-stretch w-full">

        <div class="w-full md:w-[70%] flex flex-col">
          <div class="bg-white rounded-3xl border border-indigo-100 shadow-sm overflow-hidden h-full flex flex-col max-h-[500px]">
            <div class="bg-indigo-50/50 px-6 py-4 border-b border-indigo-100 flex justify-between items-center shrink-0">
              <div class="font-black text-indigo-800 flex items-center gap-2">
                <ScanText size="18" class="text-indigo-500" /> 原视频口播提取
              </div>
              <button
                @click="copyText(parsedData.Text)"
                class="flex items-center gap-1.5 px-4 py-1.5 rounded-full bg-indigo-500 text-white text-xs font-bold hover:bg-indigo-600 transition-all active:scale-95 shadow-lg"
              >
                <Copy size="14" /> {{ copyStatusText }}
              </button>
            </div>

            <div class="p-6 text-slate-800 whitespace-pre-wrap leading-relaxed text-[1.1rem] font-medium overflow-y-auto grow custom-scrollbar pr-2" v-html="formatText(parsedData.Text)">
            </div>
          </div>
        </div>

        <div class="w-full md:w-[30%] flex flex-col">
          <div class="bg-indigo-950 rounded-3xl border border-indigo-900 shadow-xl flex flex-col p-6 h-full">
            <div class="font-bold text-white mb-4 flex items-center gap-2 pb-4 border-b border-indigo-800/50 shrink-0">
              <Lightbulb size="18" class="text-indigo-400" /> 创作建议
            </div>
            <div class="text-sm text-indigo-100/90 leading-relaxed flex flex-col gap-4 mt-2">
              <p>1. <strong class="text-white">一键复制</strong>左侧提取出的口播文案。</p>
              <p>2. 前往左侧菜单中的<strong class="text-indigo-300">「小红书/朋友圈/小绿书」</strong>等创作模块。</p>
              <p>3. 将复制的文本粘贴进<strong class="text-white">输入框</strong>，作为对标素材，配合专属知识库进行风格改写或二次创作。</p>
            </div>
          </div>
        </div>

      </div>
    </div>
  </div>
</template>

<script>
import { FileText, Hash, Copy, ScanText, Lightbulb } from 'lucide-vue-next';

export default {
  name: 'CopywritingExtractOutput',
  components: { FileText, Hash, Copy, ScanText, Lightbulb },
  props: {
    data: { type: [Object, String, Array], default: null },
    config: { type: Object, default: () => ({}) }
  },
  data() {
    return { copyStatusText: '一键复制文案' }
  },
  computed: {
    record() {
      if (!this.data) return {};
      let obj = this.data;
      if (typeof obj === 'string') { try { obj = JSON.parse(obj); } catch (e) {} }
      return obj;
    },
    // 专为只输出 text 字段定制的解析器
    parsedData() {
      if (!this.data) return null;

      let rootData = this.data;
      if (typeof rootData === 'string') {
        try { rootData = JSON.parse(rootData); } catch (e) {}
      }

      let text = "";

      try {
        let level1 = rootData?.output || rootData?.Output || rootData;
        if (typeof level1 === 'string') {
          try { level1 = JSON.parse(level1); } catch (e) {}
        }

        let level2 = level1?.Output || level1?.output || level1;

        if (typeof level2 === 'string') {
          try {
            let parsedLevel2 = JSON.parse(level2);
            text = parsedLevel2?.text || "";
          } catch (e) {
            // 正则兜底提取 text 字段
            const textMatch = level2.match(/"text"\s*:\s*"([^]*?)"(?=\s*\})/i);
            if (textMatch) text = textMatch[1];
          }
        } else if (typeof level2 === 'object') {
          text = level2?.text || "";
        }
      } catch (e) {
        console.error("提取文案失败:", e);
      }

      // 清洗大模型残余的转义换行符
      if (text) {
        text = text.replace(/\\\\n/g, '\n').replace(/\\n/g, '\n').replace(/\\"/g, '"');
      }

      return {
        Text: text || "⚠️ 系统未能从链接中解析出有效口播内容，请确认链接是否包含有效视频。"
      };
    }
  },
  methods: {
    formatText(text) {
      if (!text) return '';
      return text.replace(/\n/g, '<br>');
    },
    async copyText(text) {
      if (!text) return;
      const plainText = text;
      try {
        await navigator.clipboard.writeText(plainText);
        this.copyStatusText = '✅ 复制成功';
        setTimeout(() => { this.copyStatusText = '一键复制文案'; }, 2000);
      } catch (err) {
        const textArea = document.createElement("textarea");
        textArea.value = plainText;
        document.body.appendChild(textArea);
        textArea.select();
        try { document.execCommand('copy'); this.copyStatusText = '✅ 复制成功'; }
        catch (err) { this.copyStatusText = '❌ 复制失败'; }
        document.body.removeChild(textArea);
        setTimeout(() => { this.copyStatusText = '一键复制文案'; }, 2000);
      }
    }
  }
}
</script>

<style scoped>
.extract-output-container { width: 100%; }
.dot-pinger { position: relative; }
.dot-pinger .ping { position: absolute; width: 100%; height: 100%; background: #10b981; border-radius: 50%; opacity: 0.6; animation: ping-animate 1.5s cubic-bezier(0, 0, 0.2, 1) infinite; }
.dot-pinger .dot { position: relative; display: block; width: 10px; height: 10px; background: #10b981; border-radius: 50%; }
@keyframes ping-animate { 75%, 100% { transform: scale(2.5); opacity: 0; } }

.custom-scrollbar::-webkit-scrollbar { width: 6px; }
.custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
.custom-scrollbar::-webkit-scrollbar-thumb { background-color: rgba(99, 102, 241, 0.2); border-radius: 10px; } /* indigo-500 */
.custom-scrollbar:hover::-webkit-scrollbar-thumb { background-color: rgba(99, 102, 241, 0.4); }

.animate-fade-in { animation: fadeIn 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
@keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
</style>
