<template>
  <div class="xianyu-input-container">
    <div class="golden-input-layout">
      <div class="editor-main">
        <div class="relative flex h-full flex-col">
          <div class="absolute -top-3 left-6 z-10 flex items-center gap-2 rounded-md border border-amber-100 bg-white px-4 py-1 text-xs font-bold text-amber-600 shadow-sm">
            <Sparkles :size="12" class="text-amber-500" />
            <span>闲鱼详情改写</span>
          </div>

          <textarea
            :value="modelValue.prompt || ''"
            @input="updateField('prompt', $event.target.value)"
            class="w-full flex-grow resize-none rounded-t-[2rem] border-2 border-slate-100 bg-slate-50 p-8 pt-12 text-base leading-relaxed text-slate-700 shadow-inner outline-none transition-all placeholder-slate-400 focus:border-amber-300/70 focus:bg-white focus:ring-4 focus:ring-amber-500/10"
            placeholder="把采集来的闲鱼详情描述复制到这里。&#10;&#10;系统会保留原文主体，只做小幅补充和修改：优化开头、挂载产品资产、补强信任与行动指令。"
          ></textarea>

          <div class="absolute right-8 top-4 z-10 text-[11px] font-bold" :class="(modelValue.prompt || '').length > 0 ? 'text-amber-500' : 'text-slate-300'">
            {{ (modelValue.prompt || '').length }} / 4000
          </div>

          <div class="flex flex-wrap items-center justify-between gap-4 rounded-b-[2rem] border-x-2 border-b-2 border-slate-100 bg-white p-4 shadow-sm">
            <div class="flex items-center gap-3">
              <span class="flex items-center gap-1 text-xs font-bold text-slate-500">
                <Target size="14" class="text-amber-500" /> 改写目标
              </span>
              <div class="flex flex-wrap gap-2">
                <button
                  v-for="target in targets"
                  :key="target.value"
                  @click="updateField('conversion_goal', target.value)"
                  class="rounded-xl border px-3 py-1.5 text-xs font-bold transition-all"
                  :class="(modelValue.conversion_goal || '提升咨询转化') === target.value ? 'border-amber-200 bg-amber-50 text-amber-700 shadow-sm' : 'border-slate-200 bg-white text-slate-500 hover:bg-slate-50'"
                >
                  {{ target.label }}
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="editor-side">
        <div class="kb-hint-card">
          <div class="mb-4 flex items-center gap-2 font-black text-amber-900">
            <div class="dot-pinger"><span class="ping"></span><span class="dot"></span></div>
            <span>资产与支点已挂载</span>
          </div>
          <div class="mb-5 flex flex-wrap gap-2">
            <span class="flex items-center gap-1 rounded-lg border border-amber-100 bg-white px-2.5 py-1 text-[11px] font-extrabold text-amber-700 shadow-sm">
              <Database :size="12" /> 产品资产
            </span>
            <span class="flex items-center gap-1 rounded-lg border border-amber-100 bg-white px-2.5 py-1 text-[11px] font-extrabold text-amber-700 shadow-sm">
              <Fingerprint :size="12" /> 27支点
            </span>
          </div>
          <p class="text-xs font-medium leading-relaxed text-amber-700/90">
            适合把采集来的详情页文案轻改成“更可信、更好问、更容易咨询”的闲鱼表达，不会凭空编造价格、案例和承诺。
          </p>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { Database, Fingerprint, Sparkles, Target } from 'lucide-vue-next';

export default {
  name: 'XianyuInput',
  components: { Database, Fingerprint, Sparkles, Target },
  props: {
    modelValue: { type: Object, default: () => ({ prompt: '', conversion_goal: '提升咨询转化' }) },
    config: { type: Object, default: () => ({}) }
  },
  data() {
    return {
      targets: [
        { label: '提升咨询转化', value: '提升咨询转化' },
        { label: '补强信任', value: '补强信任' },
        { label: '突出差异', value: '突出差异' },
        { label: '降低顾虑', value: '降低顾虑' }
      ]
    };
  },
  mounted() {
    if (!this.modelValue.conversion_goal) {
      this.updateField('conversion_goal', '提升咨询转化');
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
.xianyu-input-container { width: 100%; height: 420px; }
.golden-input-layout { display: flex; gap: 24px; width: 100%; height: 100%; }
.editor-main { flex: 0 0 65%; min-width: 0; }
.editor-side { flex: 1; min-width: 0; }
.kb-hint-card { height: 100%; border: 1px solid #fde68a; border-radius: 2rem; background: #fffbeb; padding: 24px; }
.dot-pinger { position: relative; width: 10px; height: 10px; }
.dot-pinger .ping { position: absolute; width: 100%; height: 100%; border-radius: 50%; background: #f59e0b; opacity: 0.6; animation: ping-animate 1.5s cubic-bezier(0, 0, 0.2, 1) infinite; }
.dot-pinger .dot { position: relative; display: block; width: 10px; height: 10px; border-radius: 50%; background: #f59e0b; }
@keyframes ping-animate { 75%, 100% { transform: scale(2.5); opacity: 0; } }
@media (max-width: 900px) {
  .xianyu-input-container { height: auto; }
  .golden-input-layout { flex-direction: column; }
  .editor-main { flex: none; min-height: 380px; }
}
</style>
