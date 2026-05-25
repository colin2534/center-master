<template>
  <div class="douyin-input-container">
    <div class="input-group mb-6">
      <div class="px-2 text-xs font-black text-slate-400 uppercase tracking-widest flex items-center gap-1">
        <Sparkles :size="14" class="text-violet-500"/> 抖音公域引擎
      </div>
      <div class="flex flex-wrap gap-3 mt-3">
        <button
          class="px-5 py-2.5 rounded-2xl text-sm font-bold border transition-all bg-violet-50 border-violet-100 text-violet-600 shadow-sm cursor-default flex items-center gap-2"
        >
          <Clapperboard size="16" class="text-violet-400" /> 黄金三秒爆款生成
        </button>
      </div>
    </div>

    <div class="golden-input-layout">
      <div class="editor-main">
        <div class="relative group">
          <div class="absolute -top-3 left-6 px-4 py-1 bg-white text-violet-600 rounded-md text-xs font-bold flex items-center gap-2 z-10 shadow-sm border border-violet-100">
            <Hash :size="12" class="text-violet-400" />
            <span>热点直击：核心选题</span>
          </div>

          <textarea
            :value="modelValue.prompt || ''"
            @input="updateField('prompt', $event.target.value)"
            rows="12"
            class="w-full bg-slate-50 border-2 border-slate-100 rounded-[2rem] p-8 pt-12 text-slate-700 text-base leading-relaxed focus:bg-white focus:border-violet-300/50 focus:ring-4 focus:ring-violet-500/10 transition-all outline-none resize-y shadow-inner placeholder-slate-400"
            placeholder="请输入本次抖音短视频要探讨的话题或痛点。&#10;&#10;💡 例如：高中物理运动学核心考点，如何用一分钟讲透？&#10;💡 或者：融学教育分享给家长的快速提分小妙招..."
          ></textarea>

          <div class="absolute bottom-6 right-8 text-[11px] font-bold" :class="(modelValue.prompt || '').length > 0 ? 'text-violet-500' : 'text-slate-300'">
            {{ (modelValue.prompt || '').length }} / 2000
          </div>
        </div>
      </div>

      <div class="editor-side">
        <div class="kb-hint-card transition-all hover:shadow-md hover:shadow-violet-500/5">
          <div class="flex items-center gap-2 font-black text-violet-800 mb-4">
            <div class="dot-pinger"><span class="ping"></span><span class="dot"></span></div>
            <span>网感知识库已挂载</span>
          </div>

          <div class="flex flex-wrap gap-2 mb-5">
            <span class="bg-white px-2.5 py-1 rounded-lg text-[11px] font-extrabold text-violet-600 shadow-sm border border-violet-100 flex items-center gap-1">
               <Database :size="12"/> 账号全景对齐
            </span>
            <span class="bg-white px-2.5 py-1 rounded-lg text-[11px] font-extrabold text-violet-600 shadow-sm border border-violet-100 flex items-center gap-1">
               <Fingerprint :size="12"/> 核心母题注入
            </span>
          </div>

          <p class="text-xs text-violet-600/80 leading-relaxed font-medium">
            抖音算法极速匹配中。系统将结合您的专业背景，生成极具“完播率”和“互动率”的短平快网感脚本。
          </p>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { Sparkles, Clapperboard, Hash, Database, Fingerprint } from 'lucide-vue-next';

export default {
  name: 'DouyinInput',
  components: { Sparkles, Clapperboard, Hash, Database, Fingerprint },
  props: {
    modelValue: { type: Object, default: () => ({ prompt: '' }) },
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
.douyin-input-container { width: 100%; }
.golden-input-layout { display: flex; gap: 24px; width: 100%; }
.editor-main { flex: 0 0 61.8%; min-width: 0; }
.editor-side { flex: 1; min-width: 0; }

/* 极淡紫底色卡片 */
.kb-hint-card {
  background: #f5f3ff; /* Tailwind violet-50 */
  border: 1px solid #ede9fe; /* Tailwind violet-100 */
  border-radius: 2rem;
  padding: 24px;
  height: 100%;
}

/* 柔和的紫色呼吸灯 */
.dot-pinger { position: relative; width: 10px; height: 10px; }
.dot-pinger .ping {
  position: absolute; width: 100%; height: 100%;
  background: #8b5cf6; /* violet-500 */
  border-radius: 50%; opacity: 0.6;
  animation: ping-animate 1.5s cubic-bezier(0, 0, 0.2, 1) infinite;
}
.dot-pinger .dot {
  position: relative; display: block; width: 10px; height: 10px;
  background: #8b5cf6;
  border-radius: 50%;
}

@keyframes ping-animate {
  75%, 100% { transform: scale(2.5); opacity: 0; }
}
</style>
