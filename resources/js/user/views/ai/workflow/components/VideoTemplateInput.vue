<template>
    <div
        class="space-y-6 rounded-3xl border border-gray-100 bg-slate-50/50 p-6"
    >
        <div>
            <label class="mb-3 block text-xs font-bold text-slate-500"
                >1. 选择分镜与配乐模板
                <span class="text-red-500">*</span></label
            >
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <div
                    v-for="tpl in templates"
                    :key="tpl.id"
                    @click="modelValue.template_id = tpl.id"
                    :class="[
                        'cursor-pointer rounded-2xl border-2 p-4 text-center transition-all hover:border-blue-200',
                        modelValue.template_id === tpl.id
                            ? 'border-blue-500 bg-blue-50/50'
                            : 'border-gray-100 bg-white',
                    ]"
                >
                    <span class="mb-2 block text-3xl">{{ tpl.icon }}</span>
                    <h4 class="text-sm font-bold text-slate-700">
                        {{ tpl.name }}
                    </h4>
                    <p class="mt-1 text-[10px] text-slate-400">
                        {{ tpl.desc }}
                    </p>
                </div>
            </div>
        </div>

        <div>
            <label class="mb-2 block text-xs font-bold text-slate-500"
                >2. 视频脚本大纲或解说文案 (Prompt)
                <span class="text-red-500">*</span></label
            >
            <textarea
                v-model="modelValue.prompt"
                class="w-full rounded-xl border border-gray-200 bg-white p-4 text-sm transition-all outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10"
                placeholder="请输入您的课程脚本或知识点大纲，AI 将自动根据所选模板为您分配分镜并生成视频..."
                rows="5"
            ></textarea>
        </div>
    </div>
</template>

<script>
export default {
    name: 'VideoTemplateInput',
    props: {
        modelValue: { type: Object, required: true },
    },
    data() {
        return {
            // 这里可以灵活配置你们业务常用的模板分类
            templates: [
                {
                    id: 'tpl_sci',
                    name: '科普解说',
                    desc: '信息图表动态展示',
                    icon: '🧬',
                },
                {
                    id: 'tpl_vlog',
                    name: '日常记录',
                    desc: '生活节奏卡点配乐',
                    icon: '📱',
                },
                {
                    id: 'tpl_story',
                    name: '绘本故事',
                    desc: '童话风格配乐分镜',
                    icon: '📖',
                },
            ],
        };
    },
    mounted() {
        // 默认选中第一个模板
        if (!this.modelValue.template_id) {
            this.$emit('update:modelValue', {
                prompt: '',
                template_id: 'tpl_sci',
            });
        }
    },
};
</script>
