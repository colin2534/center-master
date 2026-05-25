<template>
    <div
        class="space-y-6 rounded-3xl border border-gray-100 bg-slate-50/50 p-6"
    >
        <div class="space-y-5">
            <div>
                <label class="mb-2 block text-xs font-bold text-slate-500"
                    >上传参考首帧图 <span class="text-red-500">*</span></label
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
                    </div>
                </div>
            </div>

            <div>
                <label class="mb-2 block text-xs font-bold text-slate-500"
                    >画面动态描述 (Prompt)
                    <span class="text-red-500">*</span></label
                >
                <textarea
                    v-model="modelValue.prompt"
                    class="w-full rounded-xl border border-gray-200 bg-white p-4 text-sm transition-all outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10"
                    placeholder="请描述您希望图片产生什么样的动态效果，例如：火焰在燃烧，水流缓缓流动..."
                    rows="3"
                ></textarea>
            </div>

            <div class="w-1/2 pr-2">
                <label class="mb-2 block text-xs font-bold text-slate-500"
                    >运镜强度 (Motion)</label
                >
                <input
                    type="range"
                    v-model="modelValue.motion_strength"
                    min="0.1"
                    max="1.0"
                    step="0.1"
                    class="w-full accent-blue-600"
                />
                <div class="mt-1 text-right text-xs text-gray-400">
                    当前强度: {{ modelValue.motion_strength }}
                </div>
            </div>
        </div>
    </div>
</template>

<script>
export default {
    name: 'VideoImageToVideoInput',
    props: {
        modelValue: {
            type: Object,
            required: true,
        },
    },
    data() {
        return {
            isUploading: false,
        };
    },
    mounted() {
        // 组件挂载时，初始化所需的数据结构，防止 v-model 绑定报错
        if (!this.modelValue || !this.modelValue.image_url) {
            this.$emit('update:modelValue', {
                prompt: '',
                image_url: '',
                motion_strength: 0.5,
            });
        }
    },
    methods: {
        handleImageUpload(event) {
            const file = event.target.files[0];
            if (!file) return;

            const formData = new FormData();
            formData.append('file', file);

            this.isUploading = true;
            const self = this;

            this.$api.Request(
                {
                    url: '/user/attachment/upload',
                    method: 'POST',
                    data: formData,
                    headers: { 'Content-Type': 'multipart/form-data' },
                },
                function (res) {
                    if (res.code === 200) {
                        self.modelValue.image_url = res.data.url;
                    } else {
                        alert('图片上传失败: ' + res.msg);
                    }
                    self.isUploading = false;
                },
                function (err) {
                    alert('网络请求失败');
                    self.isUploading = false;
                },
            );
        },
    },
};
</script>
