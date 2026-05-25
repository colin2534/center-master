<template>
  <div class="xiaohongshu-input-container">
    <div class="golden-input-layout">
      <div class="editor-main">
        <div class="relative group h-full flex flex-col">

          <div class="absolute -top-3 left-6 px-4 py-1 bg-white text-rose-500 rounded-md text-xs font-bold flex items-center gap-2 z-10 shadow-sm border border-rose-100">
            <Sparkles :size="12" class="text-rose-400" />
            <span>小红书爆款引擎</span>
          </div>

          <textarea
            :value="modelValue.prompt || ''"
            @input="updateField('prompt', $event.target.value)"
            class="w-full bg-slate-50 border-2 border-slate-100 rounded-t-[2rem] p-8 pt-12 text-slate-700 text-base leading-relaxed focus:bg-white focus:border-rose-300/50 focus:ring-4 focus:ring-rose-500/10 transition-all outline-none resize-none flex-grow shadow-inner placeholder-slate-400"
            placeholder="请输入您的产品卖点、想分享的故事片段，或想要模仿的爆款主题...&#10;&#10;💡 例如：学习力如何影响孩子的成绩？&#10;💡 或者：英语外教避坑指南..."
          ></textarea>

          <div class="absolute top-4 right-8 text-[11px] font-bold z-10" :class="(modelValue.prompt || '').length > 0 ? 'text-rose-400' : 'text-slate-300'">
            {{ (modelValue.prompt || '').length }} / 2000
          </div>

          <div class="bg-white border-x-2 border-b-2 border-slate-100 rounded-b-[2rem] p-4 flex flex-wrap items-center justify-between gap-4 shadow-sm">

            <div class="flex items-center gap-3">
              <span class="text-xs font-bold text-slate-500 flex items-center gap-1">
                <Target size="14" class="text-rose-400" /> 转化目标
              </span>
              <div class="flex flex-wrap gap-2">
                <button
                  v-for="target in targets"
                  :key="target.value"
                  @click="updateField('target', target.value)"
                  class="px-3 py-1.5 rounded-xl text-xs font-bold transition-all border"
                  :class="(modelValue.target || '种草安利') === target.value ? 'bg-rose-50 border-rose-200 text-rose-600 shadow-sm' : 'bg-white border-slate-200 text-slate-500 hover:bg-slate-50'"
                >
                  {{ target.label }}
                </button>
              </div>
            </div>

            <div class="flex items-center gap-2 px-3 py-1.5 bg-slate-50 rounded-xl border border-slate-200">
              <span class="text-xs font-bold text-slate-600 flex items-center gap-1.5">
                <ImageIcon size="14" class="text-indigo-500" /> 自动生成配图
              </span>
              <label class="relative inline-flex items-center cursor-pointer">
                <input
                  type="checkbox"
                  class="sr-only peer"
                  :checked="modelValue.need_image === true"
                  @change="updateField('need_image', $event.target.checked)"
                >
                <div class="w-9 h-5 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-indigo-500 shadow-inner"></div>
              </label>
            </div>

          </div>
        </div>
      </div>

      <div class="editor-side">
        <div class="kb-hint-card transition-all hover:shadow-md hover:shadow-rose-500/5">
          <div class="flex items-center gap-2 font-black text-rose-800 mb-4">
            <div class="dot-pinger"><span class="ping"></span><span class="dot"></span></div>
            <span>爆款灵感库已挂载</span>
          </div>
          <div class="flex flex-wrap gap-2 mb-5">
            <span class="bg-white px-2.5 py-1 rounded-lg text-[11px] font-extrabold text-rose-600 shadow-sm border border-rose-100 flex items-center gap-1">
               <Database :size="12"/> 个人全景信息
            </span>
            <span class="bg-white px-2.5 py-1 rounded-lg text-[11px] font-extrabold text-rose-600 shadow-sm border border-rose-100 flex items-center gap-1">
               <Fingerprint :size="12"/> 核心母题
            </span>
          </div>
          <p class="text-xs text-rose-600/80 leading-relaxed font-medium">
            系统将自动从您的专属知识库中提取身份背景与价值观，生成带“呼吸感”的小红书爆款文案。
          </p>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { Sparkles, Target, Image as ImageIcon, Database, Fingerprint } from 'lucide-vue-next';

export default {
  name: 'XiaohongshuInput',
  components: { Sparkles, Target, ImageIcon, Database, Fingerprint },
  props: {
    modelValue: { type: Object, default: () => ({ prompt: '', target: '种草安利', need_image: false }) },
    config: { type: Object, default: () => ({}) }
  },
  data() {
    return {
      targets: [
        { label: '✨ 种草安利', value: '种草安利' },
        { label: '🔥 爆款笔记', value: '爆款笔记' },
        { label: '📦 产品测评', value: '产品测评' },
        { label: '💡 经验分享', value: '经验分享' },
        { label: '🎯 痛点刺激', value: '痛点刺激' }
      ]
    }
  },
  mounted() {
    // 初始化默认值，确保开关默认是关的，转化目标有默认值
    if (!this.modelValue.target) {
      this.updateField('target', '种草安利');
    }
    if (typeof this.modelValue.need_image === 'undefined') {
      this.updateField('need_image', false);
    }
  },
  methods: {
    updateField(field, value) {
      this.$emit('update:modelValue', { ...this.modelValue, [field]: value });
    }
  }
};
</script>

<style scoped>
.xiaohongshu-input-container { width: 100%; height: 420px; }
.golden-input-layout { display: flex; gap: 24px; width: 100%; height: 100%; }
.editor-main { flex: 0 0 65%; min-width: 0; }
.editor-side { flex: 1; min-width: 0; }

.kb-hint-card {
  background: #fff1f2; /* rose-50 */
  border: 1px solid #ffe4e6; /* rose-100 */
  border-radius: 2rem;
  padding: 24px;
  height: 100%;
}

.dot-pinger { position: relative; width: 10px; height: 10px; }
.dot-pinger .ping {
  position: absolute; width: 100%; height: 100%;
  background: #f43f5e; /* rose-500 */
  border-radius: 50%; opacity: 0.6;
  animation: ping-animate 1.5s cubic-bezier(0, 0, 0.2, 1) infinite;
}
.dot-pinger .dot {
  position: relative; display: block; width: 10px; height: 10px;
  background: #f43f5e;
  border-radius: 50%;
}

@keyframes ping-animate {
  75%, 100% { transform: scale(2.5); opacity: 0; }
}
</style>
