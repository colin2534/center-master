<template>
    <div class="space-y-8">
        <div>
            <label class="mb-3 block text-sm font-bold text-slate-800"
                >1. 选择创作模式</label
            >
            <div class="flex rounded-2xl bg-slate-100 p-1">
                <button
                    v-for="cat in categories"
                    :key="cat.value"
                    @click="switchCategory(cat.value)"
                    :class="[
                        'flex-1 rounded-xl py-3 text-sm font-bold transition-all',
                        modelValue.category === cat.value
                            ? 'bg-white text-[#2D5CFE] shadow-sm'
                            : 'text-slate-500 hover:text-slate-700',
                    ]"
                >
                    {{ cat.label }}
                </button>
            </div>
        </div>

        <div class="animate-in duration-300 fade-in">
            <label class="mb-3 block text-sm font-bold text-slate-800"
                >2. 选择细分模板</label
            >
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <div
                    v-for="tpl in currentTemplates"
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

        <div class="rounded-3xl border border-gray-100 bg-slate-50/50 p-6">
            <label class="mb-4 block text-sm font-bold text-slate-800"
                >3. 填写内容参数</label
            >

            <div class="space-y-5">
                <div v-if="modelValue.category === 'image_to_video'">
                    <label class="mb-2 block text-xs font-bold text-slate-500"
                        >上传参考图 <span class="text-red-500">*</span></label
                    >

                    <div
                        class="relative flex min-h-[160px] cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-gray-200 bg-white transition-colors hover:border-blue-400 hover:bg-blue-50"
                    >
                        <input
                            type="file"
                            accept="image/*"
                            class="absolute inset-0 z-10 h-full w-full cursor-pointer opacity-0"
                            @change="handleImageUpload"
                            :disabled="isUploading"
                        />

                        <div v-if="isUploading" class="text-center">
                            <div
                                class="mb-2 inline-block h-6 w-6 animate-spin rounded-full border-2 border-slate-200 border-t-blue-600"
                            ></div>
                            <p class="text-xs font-medium text-slate-500">
                                图片上传中...
                            </p>
                        </div>

                        <div
                            v-else-if="modelValue.image_url"
                            class="absolute inset-0 p-2"
                        >
                            <img
                                :src="modelValue.image_url"
                                class="h-full w-full rounded-xl object-contain"
                            />
                            <div
                                class="absolute right-4 bottom-4 rounded-lg bg-black/60 px-3 py-1 text-xs text-white backdrop-blur-sm"
                            >
                                点击更换图片
                            </div>
                        </div>

                        <div v-else class="text-center">
                            <span class="mb-2 block text-3xl">📸</span>
                            <p class="text-sm font-bold text-slate-600">
                                点击或拖拽上传图片
                            </p>
                            <p class="mt-1 text-xs text-slate-400">
                                支持 JPG, PNG，最大 5MB
                            </p>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="mb-2 block text-xs font-bold text-slate-500"
                        >画面描述 (Prompt)
                        <span class="text-red-500">*</span></label
                    >
                    <textarea
                        v-model="modelValue.prompt"
                        class="w-full rounded-xl border border-gray-200 bg-white p-4 text-sm transition-all outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10"
                        :placeholder="getPromptPlaceholder()"
                        rows="4"
                    ></textarea>
                </div>

                <div class="w-1/2 pr-2">
                    <label class="mb-2 block text-xs font-bold text-slate-500"
                        >视频比例</label
                    >
                    <select
                        v-model="modelValue.ratio"
                        class="w-full rounded-xl border border-gray-200 bg-white p-3 text-sm outline-none"
                    >
                        <option value="16:9">横屏 (16:9)</option>
                        <option value="9:16">竖屏 (9:16)</option>
                        <option value="1:1">方形 (1:1)</option>
                    </select>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
export default {
    name: 'VideoInput',
    props: {
        modelValue: {
            type: Object,
            required: true,
        },
    },
    data() {
        return {
            isUploading: false,
            // 1级：大类定义
            categories: [
                { label: '文生视频', value: 'text_to_video' },
                { label: '图生视频', value: 'image_to_video' },
                { label: '固定模板', value: 'template_video' },
            ],
            // 2级：细分模板定义字典
            templateDictionary: {
                text_to_video: [
                    {
                        id: 't2v_real',
                        name: '电影写实',
                        desc: '真实物理引擎光影',
                        icon: '🎬',
                    },
                    {
                        id: 't2v_anime',
                        name: '二次元动漫',
                        desc: '日系/国风动漫效果',
                        icon: '🌸',
                    },
                    {
                        id: 't2v_3d',
                        name: '3D 动画',
                        desc: '皮克斯风格 3D 渲染',
                        icon: '🧸',
                    },
                ],
                image_to_video: [
                    {
                        id: 'i2v_motion',
                        name: '智能运镜',
                        desc: '让静图产生平滑运镜',
                        icon: '🎥',
                    },
                    {
                        id: 'i2v_animate',
                        name: '局部动效',
                        desc: '让水流/云朵产生动态',
                        icon: '✨',
                    },
                    {
                        id: 'i2v_character',
                        name: '人物开口',
                        desc: '上传人像生成说话视频',
                        icon: '🗣️',
                    },
                ],
                template_video: [
                    {
                        id: 'tpl_vlog',
                        name: '日常 Vlog',
                        desc: '自动卡点配乐',
                        icon: '📱',
                    },
                    {
                        id: 'tpl_news',
                        name: '口播快讯',
                        desc: '带字幕与背景装饰',
                        icon: '📰',
                    },
                    {
                        id: 'tpl_sci',
                        name: '科普解说',
                        desc: '信息图表动态展示',
                        icon: '🧬',
                    },
                ],
            },
        };
    },
    computed: {
        // 根据当前选中的大类，获取对应的模板列表
        currentTemplates() {
            const cat = this.modelValue.category || 'text_to_video';
            return this.templateDictionary[cat] || [];
        },
    },
    mounted() {
        // 初始化默认参数
        if (!this.modelValue.category) {
            this.switchCategory('text_to_video');
        }
    },
    methods: {
        // 切换大类，并自动选中该大类下的第一个模板，清空不相关数据
        switchCategory(categoryValue) {
            const firstTemplateId =
                this.templateDictionary[categoryValue][0].id;

            this.$emit('update:modelValue', {
                category: categoryValue,
                template_id: firstTemplateId,
                prompt: this.modelValue.prompt || '',
                ratio: '16:9',
                image_url: '', // 切换大类时清空图片
            });
        },

        getPromptPlaceholder() {
            if (this.modelValue.category === 'image_to_video')
                return '请描述您希望图片产生什么样的动态效果...';
            if (this.modelValue.category === 'template_video')
                return '请输入您的视频大纲或解说文案...';
            return '请描述完整的视频画面、动作和场景...';
        },

        // 🚨 处理图片上传的核心逻辑
        handleImageUpload(event) {
            const file = event.target.files[0];
            if (!file) return;

            // 这里使用原生的 FormData 组装文件
            const formData = new FormData();
            formData.append('file', file);
            formData.append('type', 'image'); // 如果你们的附件接口需要传类型

            this.isUploading = true;
            const self = this;

            // ⚠️ 请将这里的 URL 替换为你们实际的附件上传接口
            // 参考你文档里写的: app/Services/Attachment.php
            this.$api.Request(
                {
                    url: '/user/attachment/upload', // 假设的上传路由
                    method: 'POST',
                    data: formData,
                    headers: { 'Content-Type': 'multipart/form-data' },
                },
                function (res) {
                    if (res.code === 200) {
                        // 上传成功，将后端的 URL 赋值给表单
                        self.modelValue.image_url = res.data.url;
                    } else {
                        alert('图片上传失败: ' + res.msg);
                    }
                    self.isUploading = false;
                },
                function (err) {
                    alert('上传网络错误');
                    self.isUploading = false;
                },
            );
        },
    },
};
</script>
