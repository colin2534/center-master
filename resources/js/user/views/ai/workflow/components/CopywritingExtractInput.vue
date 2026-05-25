<template>
  <div class="extract-input-container">
    <div class="golden-input-layout">

      <div class="editor-main">
        <div class="relative group h-full flex flex-col">

          <div class="absolute -top-3 left-6 px-4 py-1 bg-white text-indigo-600 rounded-md text-xs font-bold flex items-center gap-2 z-10 shadow-sm border border-indigo-100">
            <LinkIcon :size="12" class="text-indigo-500" />
            <span>分享链接解析槽</span>
          </div>

          <textarea
            :value="modelValue.link || ''"
            @input="updateField('link', $event.target.value)"
            class="w-full bg-slate-50 border-2 border-slate-100 rounded-[2rem] p-8 pt-12 text-slate-700 text-base leading-relaxed focus:bg-white focus:border-indigo-300/50 focus:ring-4 focus:ring-indigo-500/10 transition-all outline-none resize-none flex-grow shadow-inner placeholder-slate-400"
            placeholder="请直接粘贴抖音的分享文案，系统会自动提取其中的链接...&#10;&#10;💡 例如：7.88 O@D.Pk 04/23 【快来看这个超棒的视频！】 https://v.douyin.com/xxx/ 复制此链接，打开Dou音搜索..."
          ></textarea>

        </div>
      </div>

      <div class="editor-side">
        <div class="hint-card transition-all hover:shadow-md hover:shadow-indigo-500/5">
          <div class="flex items-center gap-2 font-black text-indigo-800 mb-4">
            <div class="dot-pinger"><span class="ping"></span><span class="dot"></span></div>
            <span>爬虫引擎已就绪</span>
          </div>
          <div class="flex flex-wrap gap-2 mb-5">
            <span class="bg-white px-2.5 py-1 rounded-lg text-[11px] font-extrabold text-indigo-600 shadow-sm border border-indigo-100 flex items-center gap-1">
               <Video :size="12"/> 自动剔除杂字
            </span>
            <span class="bg-white px-2.5 py-1 rounded-lg text-[11px] font-extrabold text-indigo-600 shadow-sm border border-indigo-100 flex items-center gap-1">
               <FileText :size="12"/> 纯净文本提取
            </span>
          </div>
          <p class="text-xs text-indigo-700/80 leading-relaxed font-medium">
            无需手动截取 URL，直接将抖音 APP 复制的“整段分享文案”粘贴在左侧，底层算法会自动嗅探有效链接并提取无水印文案。
          </p>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { Link as LinkIcon, Video, FileText } from 'lucide-vue-next';

export default {
  name: 'CopywritingExtractInput',
  components: { LinkIcon, Video, FileText },
  props: {
    modelValue: {
      type: Object,
      default: () => ({ link: '' }) // 只需要这一个参数
    },
    config: { type: Object, default: () => ({}) }
  },
  methods: {
    updateField(field, value) {
      this.$emit('update:modelValue', { ...this.modelValue, [field]: value });
    }
  }
};
</script>

<style scoped>
.extract-input-container { width: 100%; height: 350px; } /* 工具类稍微矮一点显得紧凑 */
.golden-input-layout { display: flex; gap: 24px; width: 100%; height: 100%; }
.editor-main { flex: 0 0 65%; min-width: 0; }
.editor-side { flex: 1; min-width: 0; }

.hint-card {
  background: #eef2ff; /* indigo-50 */
  border: 1px solid #e0e7ff; /* indigo-100 */
  border-radius: 2rem;
  padding: 24px;
  height: 100%;
}

.dot-pinger { position: relative; width: 10px; height: 10px; }
.dot-pinger .ping { position: absolute; width: 100%; height: 100%; background: #6366f1; border-radius: 50%; opacity: 0.6; animation: ping-animate 1.5s cubic-bezier(0, 0, 0.2, 1) infinite; }
.dot-pinger .dot { position: relative; display: block; width: 10px; height: 10px; background: #6366f1; border-radius: 50%; }
@keyframes ping-animate { 75%, 100% { transform: scale(2.5); opacity: 0; } }
</style>
