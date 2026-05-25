<template>
  <div class="video-channel-input-container">
    <div class="input-group mb-6">
      <div class="px-2 text-xs font-black text-slate-500 uppercase tracking-widest flex items-center gap-1">
        <MonitorPlay :size="14" class="text-emerald-500"/> 视频号专属引擎
      </div>
      <div class="flex flex-wrap gap-3 mt-3">
        <button
          class="px-5 py-2.5 rounded-2xl text-sm font-bold border-2 transition-all bg-emerald-50 border-emerald-200 text-emerald-600 shadow-sm cursor-default flex items-center gap-2"
        >
          <span>🎬</span> 沉浸式口播创作
        </button>
      </div>
    </div>

    <div class="golden-input-layout">
      <div class="editor-main">
        <div class="relative group">
          <div class="absolute -top-3 left-6 px-4 py-1 bg-emerald-50 text-emerald-700 rounded-md text-xs font-bold flex items-center gap-2 z-10 shadow-sm border border-emerald-100">
            <Clapperboard :size="12" class="text-emerald-500" />
            <span>SCENE 01: 核心选题</span>
          </div>

          <textarea
            :value="modelValue.prompt || ''"
            @input="updateField('prompt', $event.target.value)"
            rows="12"
            class="w-full bg-slate-50 border-2 border-slate-100 rounded-[2rem] p-8 pt-12 text-slate-700 text-base leading-relaxed focus:bg-white focus:border-emerald-400/50 focus:ring-4 focus:ring-emerald-500/10 transition-all outline-none resize-y shadow-inner"
            placeholder="请输入本次视频探讨的话题或痛点。&#10;&#10;💡 例如：输入一个口播选题。"
          ></textarea>

          <div class="absolute bottom-6 right-8 text-[11px] font-bold" :class="(modelValue.prompt || '').length > 0 ? 'text-emerald-500' : 'text-slate-300'">
            {{ (modelValue.prompt || '').length }} / 2000
          </div>
        </div>
      </div>

      <div class="editor-side">
        <div class="kb-hint-card transition-all hover:shadow-md">
          <div class="flex items-center gap-2 font-black text-emerald-800 mb-4">
            <div class="dot-pinger"><span class="ping"></span><span class="dot"></span></div>
            <span>IP 知识库已就绪</span>
          </div>

          <div class="flex flex-wrap gap-2 mb-5">
            <span class="bg-white px-2.5 py-1 rounded-lg text-[11px] font-extrabold text-emerald-600 shadow-sm border border-emerald-100 flex items-center gap-1">
               <Database :size="12"/> 个人全景信息接入
            </span>
            <span class="bg-white px-2.5 py-1 rounded-lg text-[11px] font-extrabold text-emerald-600 shadow-sm border border-emerald-100 flex items-center gap-1">
               <Fingerprint :size="12"/> 核心母题注入
            </span>
          </div>

          <p class="text-xs text-emerald-600/80 leading-relaxed font-medium">
            系统将自动从您的专属知识库中提取身份背景与核心价值观，为您生成极具“网感”和“真人感”的视频号口播脚本。
          </p>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { MonitorPlay, Clapperboard, Database, Fingerprint } from 'lucide-vue-next';

export default {
  name: 'VideoChannelInput',
  components: { MonitorPlay, Clapperboard, Database, Fingerprint },
  props: {
    modelValue: {
      type: Object,
      default: () => ({ prompt: '' })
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
.video-channel-input-container { width: 100%; }

.golden-input-layout {
  display: flex;
  gap: 24px;
  width: 100%;
}
.editor-main { flex: 0 0 61.8%; min-width: 0; }
.editor-side { flex: 1; min-width: 0; }

/* 浅绿色清新卡片风格 (对应原版的浅蓝色) */
.kb-hint-card {
  background: #ecfdf5; /* Tailwind emerald-50 */
  border: 1px solid #d1fae5; /* Tailwind emerald-100 */
  border-radius: 2rem;
  padding: 24px;
  height: 100%;
}

/* 微信绿呼吸灯效果 */
.dot-pinger {
  position: relative;
  width: 10px;
  height: 10px;
}
.dot-pinger .ping {
  position: absolute;
  width: 100%;
  height: 100%;
  background: #10b981; /* Tailwind emerald-500 */
  border-radius: 50%;
  opacity: 0.6;
  animation: ping-animate 1.5s cubic-bezier(0, 0, 0.2, 1) infinite;
}
.dot-pinger .dot {
  position: relative;
  display: block;
  width: 10px;
  height: 10px;
  background: #10b981;
  border-radius: 50%;
}

@keyframes ping-animate {
  75%, 100% { transform: scale(2.5); opacity: 0; }
}
</style>
