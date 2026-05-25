<template>
    <div
        class="space-y-6 rounded-3xl border border-gray-100 bg-slate-50/50 p-6"
    >
        <div class="flex items-center gap-6 border-b border-gray-200 pb-4">
            <label class="flex cursor-pointer items-center gap-2">
                <input
                    type="radio"
                    v-model="inputType"
                    value="text"
                    class="h-4 w-4 text-blue-600 focus:ring-blue-500"
                    @change="handleTypeChange"
                />
                <span class="text-sm font-bold text-slate-700"
                    >直接输入文案</span
                >
            </label>
            <label class="flex cursor-pointer items-center gap-2">
                <input
                    type="radio"
                    v-model="inputType"
                    value="url"
                    class="h-4 w-4 text-blue-600 focus:ring-blue-500"
                    @change="handleTypeChange"
                />
                <span class="text-sm font-bold text-slate-700"
                    >提取网页链接</span
                >
            </label>
        </div>

        <div v-show="inputType === 'text'">
            <label class="mb-2 block text-sm font-bold text-slate-700"
                >文章主题或内容大纲 <span class="text-red-500">*</span></label
            >
            <textarea
                :value="modelValue.prompt"
                @input="handlePromptInput"
                class="min-h-[160px] w-full rounded-2xl border border-gray-200 bg-white p-5 text-sm leading-relaxed transition-all outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10"
                placeholder="请输入您要生成的文章核心内容、大纲，或者直接粘贴草稿..."
            ></textarea>
        </div>

        <div v-show="inputType === 'url'">
            <label class="mb-2 block text-sm font-bold text-slate-700"
                >参考网页链接 (URL) <span class="text-red-500">*</span></label
            >
            <input
                type="text"
                :value="modelValue.url"
                @input="handleUrlInput"
                class="w-full rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm outline-none focus:border-blue-500"
                placeholder="例如：https://mp.weixin.qq.com/s/..."
            />
            <p class="mt-2 text-xs text-slate-500">
                💡 AI 将自动读取该网页的所有文本内容并进行重新排版
            </p>
        </div>

        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
            <div>
                <label class="mb-2 block text-sm font-bold text-slate-700"
                    >改写类型 <span class="text-red-500">*</span></label
                >
                <select
                    :value="modelValue.rewrite_type"
                    @change="updateData({ rewrite_type: $event.target.value })"
                    class="w-full rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm outline-none focus:border-blue-500"
                >
                    <option value="品牌介绍类文章生成">
                        默认: 品牌介绍类文章生成
                    </option>
                    <option value="心理学理论实践改写">
                        心理学理论实践改写
                    </option>
                    <option value="心理行为解析改写">心理行为解析改写</option>
                    <option value="心理危机与干预改写">
                        心理危机与干预改写
                    </option>
                    <option value="人物介绍与课程改写">
                        人物介绍与课程改写
                    </option>
                    <option value="家长面临问题结合产品改写">
                        家长面临问题结合产品改写
                    </option>
                </select>
            </div>

            <div>
                <label class="mb-2 block text-sm font-bold text-slate-700"
                    >排版主题色 <span class="text-red-500">*</span></label
                >
                <div class="relative flex items-center">
                    <div
                        class="absolute left-3 flex items-center justify-center"
                    >
                        <input
                            type="color"
                            :value="getSafeHexColor()"
                            @input="
                                updateData({ theme_color: $event.target.value })
                            "
                            class="h-7 w-7 cursor-pointer border-0 bg-transparent p-0"
                        />
                    </div>
                    <input
                        type="text"
                        :value="modelValue.theme_color"
                        @input="
                            updateData({ theme_color: $event.target.value })
                        "
                        class="w-full rounded-xl border border-gray-200 bg-white py-3 pr-4 pl-12 text-sm transition-all outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10"
                        placeholder="输入文字（如：蓝色）或点击图标取色"
                    />
                </div>
            </div>
        </div>
    </div>
</template>

<script>
export default {
    name: 'CopywritingInput',
    props: {
        modelValue: {
            type: Object,
            default: () => ({}),
        },
    },
    data() {
        return {
            inputType: 'text', // 仅用于控制前端UI显示
        };
    },
    created() {
        // 组件初始化：保证所有字段都有值
        const initData = { ...this.modelValue };
        if (!initData.theme_color) initData.theme_color = '#2f57d0'; // 匹配你截图里的颜色
        if (!initData.rewrite_type)
            initData.rewrite_type = '品牌介绍类文章生成';
        if (!initData.prompt) initData.prompt = '';
        if (!initData.url) initData.url = '';

        this.$emit('update:modelValue', initData);
    },
    methods: {
        // 统一的数据更新出口，确保单向数据流
        updateData(updates) {
            this.$emit('update:modelValue', { ...this.modelValue, ...updates });
        },

        // 处理文案输入
        handlePromptInput(e) {
            this.updateData({ prompt: e.target.value });
        },

        // 🚨 核心魔法：处理 URL 输入
        handleUrlInput(e) {
            const urlVal = e.target.value;
            // 只要输入了 URL，就强行给 prompt 赋一个占位值，瞬间点亮提交按钮！
            this.updateData({
                url: urlVal,
                prompt: urlVal ? `【网页链接解析】${urlVal}` : '',
            });
        },

        // 切换输入模式
        handleTypeChange() {
            if (this.inputType === 'text') {
                // 切换到文案模式：清空 URL，清空 Prompt 让人重填
                this.updateData({ url: '', prompt: '' });
            } else {
                // 切换到链接模式：如果有 URL，填入占位符点亮按钮
                this.updateData({
                    prompt: this.modelValue.url
                        ? `【网页链接解析】${this.modelValue.url}`
                        : '',
                });
            }
        },

        // 获取安全的颜色代码用于色块预览
        getSafeHexColor() {
            const color = this.modelValue.theme_color;
            if (
                color &&
                typeof color === 'string' &&
                color.startsWith('#') &&
                color.length === 7
            ) {
                return color;
            }
            return '#2f57d0';
        },
    },
};
</script>
