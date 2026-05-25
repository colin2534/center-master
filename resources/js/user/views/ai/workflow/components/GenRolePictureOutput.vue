<template>
  <div class="role-picture-output-container mt-8 animate-fade-in" v-if="parsedData">

    <div class="bg-white rounded-t-[2rem] border-t-2 border-x-2 border-slate-100 p-6 flex items-center justify-between shadow-sm relative z-20">
      <div class="flex items-center gap-4">
        <div class="bg-blue-100 p-3 rounded-2xl border border-blue-200 shadow-inner">
          <ImageIcon size="24" class="text-blue-600" />
        </div>
        <div>
          <div class="text-2xl font-black text-slate-800">形象照出片完成</div>
          <div class="text-xs font-bold text-slate-400 mt-1 uppercase flex items-center gap-1.5">
            <Hash size="12" class="text-slate-300"/> 任务 ID: {{ record?.id || '-' }} / 影棚处理
          </div>
        </div>
      </div>

      <div class="flex items-center gap-3">
        <span class="px-4 py-1.5 rounded-full text-xs font-black tracking-tight flex items-center gap-1.5 border transition-all duration-300"
              :class="record.status === 2 ? 'bg-emerald-50 text-emerald-700 border-emerald-100' : (record.status === 3 ? 'bg-rose-50 text-rose-700 border-rose-100' : 'bg-slate-100 text-slate-500 border-slate-200')">
          <div class="w-2.5 h-2.5 rounded-full relative"
               :class="record.status === 2 ? 'bg-emerald-500' : (record.status === 3 ? 'bg-rose-500' : 'bg-blue-400')">
            <span v-if="record.status === 1" class="absolute inset-0 rounded-full bg-current animate-ping opacity-60"></span>
          </div>
          {{ record.status === 2 ? '生成成功' : (record.status === 3 ? '生成失败' : 'AI 渲染中...') }}
        </span>
      </div>
    </div>

    <div class="bg-slate-50 border-2 border-slate-100 p-8 rounded-b-[2rem] shadow-inner relative z-10 flex flex-col items-center justify-center min-h-[500px]">

      <div class="relative w-full max-w-[600px] bg-white rounded-[2rem] p-4 shadow-xl border border-slate-200 flex flex-col items-center justify-center min-h-[400px]">

        <template v-if="parsedData.ImageUrl">
          <div class="relative w-full rounded-2xl overflow-hidden group">
            <img :src="parsedData.ImageUrl" alt="AI Generated Portrait" class="w-full h-auto object-cover max-h-[700px] transition-transform duration-700 group-hover:scale-[1.02]" />

            <div class="absolute bottom-4 left-1/2 -translate-x-1/2 flex gap-3 opacity-0 group-hover:opacity-100 transition-all translate-y-4 group-hover:translate-y-0">
              <button @click="downloadImage(parsedData.ImageUrl)" class="flex items-center gap-2 px-6 py-3 rounded-full bg-blue-600/90 backdrop-blur-md text-white text-sm font-bold hover:bg-blue-500 shadow-2xl transition-all hover:scale-105 active:scale-95">
                <Download size="16" /> 下载高清无水印原图
              </button>
            </div>
          </div>
        </template>

        <template v-else-if="record.status === 1">
          <div class="flex flex-col items-center justify-center text-slate-400 py-20 w-full h-full bg-slate-50 rounded-2xl animate-pulse">
            <Camera size="48" class="mb-4 opacity-30" />
            <div class="text-sm font-medium tracking-widest uppercase">AI 正在深度渲染光影细节...</div>
          </div>
        </template>

        <template v-else>
          <div class="flex flex-col items-center justify-center text-rose-400 py-20 w-full h-full bg-rose-50/50 rounded-2xl">
            <ImageOff size="48" class="mb-4 opacity-50" />
            <div class="text-sm font-medium">未能成功提取到图片链接，请检查任务状态</div>
          </div>
        </template>

      </div>
    </div>
  </div>
</template>

<script>
import { Image as ImageIcon, Hash, Download, Camera, ImageOff } from 'lucide-vue-next';

export default {
  name: 'GenRolePictureOutput',
  components: { ImageIcon, Hash, Download, Camera, ImageOff },
  props: {
    data: { type: [Object, String, Array], default: null },
    config: { type: Object, default: () => ({}) }
  },
  computed: {
    // 穿透提取状态记录
    record() {
      if (!this.data) return { status: 1 };
      const res = typeof this.data === 'string' ? JSON.parse(this.data) : this.data;
      return res.data || res;
    },
    // 专为“提取图片 URL”定制的超级防弹正则
    parsedData() {
      const rawStr = JSON.stringify(this.record);

      let imageUrl = "";
      // 策略 1：寻找标准键名 img_url, image_url, url, data 中的链接
      const imgMatch = rawStr.match(/"(?:img_url|image_url|url|data|output)\\*"\s*:\s*\\*"([^\\"]+)\\*"/i);

      if (imgMatch && imgMatch[1].startsWith('http')) {
        imageUrl = imgMatch[1];
      } else {
        // 策略 2：兜底爆破，只要是个像图片的 HTTP 链接就抓出来 (解决 Coze 有时直接在 output 里丢一个纯链接的问题)
        const httpMatch = rawStr.match(/https?:\/\/[^\s"'\\]+/i);
        if (httpMatch) {
          imageUrl = httpMatch[0];
        }
      }

      // 清洗大模型残留的反斜杠
      if (imageUrl) {
        imageUrl = imageUrl.replace(/\\\\/g, '').replace(/\\/g, '');
      }

      return {
        ImageUrl: imageUrl
      };
    }
  },
  methods: {
    async downloadImage(imageUrl) {
      if (!imageUrl) return;
      try {
        const response = await fetch(imageUrl);
        const blob = await response.blob();
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.style.display = 'none';
        a.href = url;
        a.download = `AI_Profile_Picture_${new Date().getTime()}.png`;
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
      } catch (error) {
        // 跨域降级策略
        window.open(imageUrl, '_blank');
      }
    }
  }
}
</script>

<style scoped>
.role-picture-output-container { width: 100%; }

.dot-pinger { position: relative; }
.dot-pinger .ping { position: absolute; width: 100%; height: 100%; background: #10b981; border-radius: 50%; opacity: 0.6; animation: ping-animate 1.5s cubic-bezier(0, 0, 0.2, 1) infinite; }
.dot-pinger .dot { position: relative; display: block; width: 10px; height: 10px; background: #10b981; border-radius: 50%; }
@keyframes ping-animate { 75%, 100% { transform: scale(2.5); opacity: 0; } }

.animate-fade-in { animation: fadeIn 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
@keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
</style>
