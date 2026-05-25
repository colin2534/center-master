<template>
  <div class="xiaolvshu-input-container">
    <div class="golden-input-layout">

      <div class="editor-main">
        <div class="relative group h-full flex flex-col">

          <div class="absolute -top-3 left-6 px-4 py-1 bg-white text-teal-600 rounded-md text-xs font-bold flex items-center gap-2 z-10 shadow-sm border border-teal-100">
            <Leaf :size="12" class="text-teal-500" />
            <span>小绿书创作引擎</span>
          </div>

          <textarea
            :value="modelValue.prompt || ''"
            @input="updateField('prompt', $event.target.value)"
            class="w-full bg-slate-50 border-2 border-slate-100 rounded-t-[2rem] p-8 pt-12 text-slate-700 text-base leading-relaxed focus:bg-white focus:border-teal-300/50 focus:ring-4 focus:ring-teal-500/10 transition-all outline-none resize-none flex-grow shadow-inner placeholder-slate-400"
            placeholder="请输入您想在小绿书分享的主题、干货内容或随笔...&#10;&#10;💡 例如：如何解决孩子厌学问题？...&#10;💡 或者：如何通过阅读改变孩子？分享我的3个习惯..."
          ></textarea>

          <div class="absolute top-4 right-8 text-[11px] font-bold z-10" :class="(modelValue.prompt || '').length > 0 ? 'text-teal-500' : 'text-slate-300'">
            {{ (modelValue.prompt || '').length }} / 2000
          </div>

          <div class="bg-white border-x-2 border-b-2 border-slate-100 rounded-b-[2rem] p-4 flex flex-wrap items-center justify-between gap-4 shadow-sm">

            <div class="flex items-center gap-3">
              <span class="text-xs font-bold text-slate-500 flex items-center gap-1">
                <Target size="14" class="text-teal-500" /> 图文风格
              </span>
              <div class="flex flex-wrap gap-2">
                <button
                  v-for="goal in availableGoals"
                  :key="goal"
                  @click="updateField('conversion_goal', goal)"
                  class="px-3 py-1.5 rounded-xl text-xs font-bold transition-all border"
                  :class="modelValue.conversion_goal === goal ? 'bg-teal-50 border-teal-200 text-teal-700 shadow-sm' : 'bg-white border-slate-200 text-slate-500 hover:bg-slate-50'"
                >
                  {{ goal }}
                </button>
              </div>
            </div>

            <div class="flex items-center gap-2 px-3 py-1.5 bg-slate-50 rounded-xl border border-slate-200">
              <span class="text-xs font-bold text-slate-600 flex items-center gap-1.5">
                <ImageIcon size="14" class="text-indigo-500" /> 自动配图
              </span>
              <label class="relative inline-flex items-center cursor-pointer">
                <input
                  type="checkbox"
                  class="sr-only peer"
                  :checked="modelValue.need_image === true"
                  @change="updateField('need_image', $event.target.checked)"
                >
                <div class="w-9 h-5 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-teal-500 shadow-inner"></div>
              </label>
            </div>

          </div>
        </div>
      </div>

      <div class="editor-side">
        <div class="kb-hint-card transition-all hover:shadow-md hover:shadow-teal-500/5">
          <div class="flex items-center gap-2 font-black text-teal-800 mb-4">
            <div class="dot-pinger"><span class="ping"></span><span class="dot"></span></div>
            <span>爆款灵感库已就绪</span>
          </div>
          <div class="flex flex-wrap gap-2 mb-5">
            <span class="bg-white px-2.5 py-1 rounded-lg text-[11px] font-extrabold text-teal-600 shadow-sm border border-teal-100 flex items-center gap-1">
               <Database :size="12"/> 个人全景信息
            </span>
            <span class="bg-white px-2.5 py-1 rounded-lg text-[11px] font-extrabold text-teal-600 shadow-sm border border-teal-100 flex items-center gap-1">
               <Fingerprint :size="12"/> 核心母题
            </span>
          </div>
          <p class="text-xs text-teal-700/80 leading-relaxed font-medium">
            系统将自动从专属知识库中提取您的专业背景，生成极具阅读价值与传播力的小绿书图文。
          </p>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { Leaf, Target, Image as ImageIcon, Database, Fingerprint } from 'lucide-vue-next';

export default {
  name: 'XiaolvshuInput',
  components: { Leaf, Target, ImageIcon, Database, Fingerprint },
  props: {
    modelValue: {
      type: Object,
      default: () => ({ prompt: '', conversion_goal: '📚 干货科普', need_image: false })
    },
    config: { type: Object, default: () => ({}) }
  },
  data() {
    return {
      availableGoals: ['📚 干货科普', '💡 观点洞察', '❤️ 情感共鸣']
    };
  },
  watch: {
    availableGoals: {
      immediate: true,
      handler(newGoals) {
        if (!this.modelValue.conversion_goal) {
          this.updateField('conversion_goal', newGoals[0]);
        }
      }
    }
  },
  mounted() {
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
.xiaolvshu-input-container { width: 100%; height: 420px; }
.golden-input-layout { display: flex; gap: 24px; width: 100%; height: 100%; }
.editor-main { flex: 0 0 65%; min-width: 0; }
.editor-side { flex: 1; min-width: 0; }

.kb-hint-card {
  background: #f0fdfa; /* teal-50 */
  border: 1px solid #ccfbf1; /* teal-100 */
  border-radius: 2rem;
  padding: 24px;
  height: 100%;
}

.dot-pinger { position: relative; width: 10px; height: 10px; }
.dot-pinger .ping {
  position: absolute; width: 100%; height: 100%;
  background: #14b8a6; /* teal-500 */
  border-radius: 50%; opacity: 0.6;
  animation: ping-animate 1.5s cubic-bezier(0, 0, 0.2, 1) infinite;
}
.dot-pinger .dot {
  position: relative; display: block; width: 10px; height: 10px;
  background: #14b8a6;
  border-radius: 50%;
}

@keyframes ping-animate { 75%, 100% { transform: scale(2.5); opacity: 0; } }
</style>
