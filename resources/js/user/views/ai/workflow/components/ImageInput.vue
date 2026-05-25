<template>
    <div class="space-y-4">
        <div class="mb-2 flex items-end justify-between">
            <div class="ml-1 flex items-center gap-2">
                <Sparkles class="h-4 w-4 text-blue-500" />
                <Label
                    for="ai-prompt-input"
                    class="block text-sm font-bold text-slate-700"
                >
                    创意描述 (Prompt)
                </Label>
            </div>
            <span class="font-mono text-[10px] tracking-wider text-slate-400">
                TEXT_TO_IMAGE
            </span>
        </div>

        <div class="group relative">
            <textarea
                id="ai-prompt-input"
                :value="modelValue.prompt"
                @input="handleInput"
                class="h-44 w-full resize-none rounded-[2rem] border border-slate-100 bg-slate-50 p-6 text-lg text-slate-700 placeholder-slate-300 shadow-inner transition-all outline-none focus:border-blue-200 focus:bg-white focus:ring-4 focus:ring-blue-50"
                placeholder="请详细描述你想要的画面，例如：一个正在星空下认真写作业的小猫，水彩风格，暖色调..."
            ></textarea>

            <div
                class="absolute right-6 bottom-4 flex items-center gap-2 text-slate-300"
            >
                <ImageIcon class="h-4 w-4" />
                <span class="font-mono text-xs"
                    >{{ modelValue.prompt?.length || 0 }} / 500</span
                >
            </div>
        </div>

        <p class="ml-2 flex items-center gap-1.5 text-xs text-slate-400">
            <Info class="h-3.5 w-3.5 text-slate-300" />
            提示：描述越详细（主体、环境、风格），AI 生成的画面越精准。
        </p>
    </div>
</template>

<script>
// 🚨 规范：引入 reka-ui 与 lucide-vue-next
import { Label } from 'reka-ui';
import { Sparkles, Image as ImageIcon, Info } from 'lucide-vue-next';

export default {
    name: 'ImageInput',

    // 🚨 规范：必须显式注册引入的组件
    components: {
        Label,
        Sparkles,
        ImageIcon,
        Info,
    },

    // 接收父组件 v-model 传过来的对象
    props: {
        modelValue: {
            type: Object,
            default: () => ({ prompt: '' }),
        },
    },

    // 🚨 规范：严格使用 Options API
    methods: {
        handleInput(event) {
            // 通过触发 update:modelValue 事件，更新父组件的 formData
            this.$emit('update:modelValue', {
                ...this.modelValue,
                prompt: event.target.value,
            });
        },
    },
};
</script>

<style scoped>
/* 可选：针对 webkit 浏览器的滚动条美化 */
textarea::-webkit-scrollbar {
    width: 6px;
}
textarea::-webkit-scrollbar-thumb {
    background-color: #cbd5e1;
    border-radius: 10px;
}
textarea::-webkit-scrollbar-track {
    background: transparent;
}
</style>
