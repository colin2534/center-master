<template>
  <div class="moments-input">
    <div class="editor">
      <label for="moments-prompt">{{ currentLabel }}</label>
      <textarea id="moments-prompt" :value="modelValue.prompt || ''" :placeholder="currentPlaceholder" @input="updateField('prompt', $event.target.value)"></textarea>
      <div class="editor-foot"><span>描述主题、经历或观点</span><span>{{ (modelValue.prompt || '').length }} / 2000</span></div>
      <div class="goals"><span class="goals-label"><Target :size="15" /> 创作模式</span><div class="goal-options"><button v-for="goal in availableGoals" :key="goal" type="button" :aria-pressed="modelValue.conversion_goal === goal" :class="{ selected: modelValue.conversion_goal === goal }" @click="updateField('conversion_goal', goal)">{{ goal }}</button></div></div>
    </div>
    <aside class="asset-hint"><h3><Database :size="16" /> 产品资产</h3><p>生成时会使用产品全景信息和核心母题。</p><router-link to="/assets/product">查看产品资产 →</router-link></aside>
  </div>
</template>
<script>
import { Sparkles, Target, Database, Fingerprint } from 'lucide-vue-next';

export default {
  name: 'MomentsInput',
  components: { Sparkles, Target, Database, Fingerprint },
  props: {
    modelValue: {
      type: Object,
      default: () => ({ prompt: '', conversion_goal: '灵感型' })
    },
    config: { type: Object, default: () => ({}) }
  },
  data() {
    return {
      availableGoals: ['✨ 灵感型', '🎬 剧本编排型']
    };
  },
  computed: {
    // 动态提示文本
    currentPlaceholder() {
      if (this.modelValue.conversion_goal === '🎬 剧本编排型') {
        return "如果没有灵感请描述生成方向。\n例如：假期已到，请帮我生成朋友圈文案。";
      }
      return "请输入您的随手记、感悟，或者想要包装的产品活动...\n\n💡 例如：今天一位妈妈问我如何培养孩子的学习力？... (随意输入感悟、故事或观点即可)";
    },
    // 动态浮动标签
    currentLabel() {
      return this.modelValue.conversion_goal === '🎬 剧本编排型' ? '剧本要素输入' : '创作灵感与随手记';
    }
  },
  watch: {
    // 初始化默认选中第一个模式
    availableGoals: {
      immediate: true,
      handler(newGoals) {
        if (!this.modelValue.conversion_goal) {
          this.updateField('conversion_goal', newGoals[0]);
        }
      }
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
.moments-input{display:grid;grid-template-columns:minmax(0,1fr) 240px;gap:20px;align-items:start}.editor{min-width:0}.editor>label{display:block;font-size:14px;font-weight:600;color:#29273e;margin-bottom:9px}.editor textarea{display:block;box-sizing:border-box;width:100%;min-height:230px;padding:14px;border:1px solid #d9d8e0;border-radius:6px;background:#fff;color:#29273e;line-height:1.7;font-size:14px;resize:vertical}.editor textarea:focus{outline:2px solid #2d5cfe;outline-offset:1px}.editor-foot{display:flex;justify-content:space-between;gap:10px;margin-top:7px;color:#777387;font-size:12px}.goals{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-top:22px}.goals-label{display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:600;color:#555262}.goals-label svg{color:#2d5cfe}.goal-options{display:flex;gap:8px;flex-wrap:wrap}.goal-options button{padding:8px 12px;border:1px solid #dedde4;border-radius:6px;background:#fff;font-size:13px;color:#565361}.goal-options button.selected{background:#edf3ff;border-color:#2d5cfe;color:#2454d6}.asset-hint{padding:16px;border:1px solid #dce7ff;border-radius:8px;background:#f5f8ff}.asset-hint h3{display:flex;align-items:center;gap:8px;margin:0;font-size:14px;font-weight:600;color:#2454d6}.asset-hint p{margin:10px 0;font-size:13px;line-height:1.6;color:#686477}.asset-hint a{font-size:13px;color:#2d5cfe}.goal-options button:focus-visible,.asset-hint a:focus-visible{outline:2px solid #2d5cfe;outline-offset:2px}@media(max-width:900px){.moments-input{grid-template-columns:1fr}.asset-hint{padding:12px 14px}.editor textarea{min-height:180px}}@media(max-width:480px){.editor-foot{font-size:11px}.goals{align-items:flex-start;flex-direction:column;gap:8px}}
</style>
