<template>
    <div class="w-full">
        <div v-if="imageUrl" class="flex flex-col gap-4">
            <div
                class="overflow-hidden rounded-[2rem] border border-slate-100 bg-slate-50 p-2 shadow-sm"
            >
                <img
                    :src="imageUrl"
                    class="w-full rounded-3xl object-contain"
                    alt="AI 生成的视觉笔记"
                />
            </div>

            <div class="flex justify-end">
                <button
                    @click="simulateRightClickCopy"
                    :class="[
                        'flex items-center justify-center gap-2 rounded-xl px-6 py-3 text-sm font-bold whitespace-nowrap text-white shadow-lg transition-all active:scale-95',
                        isCopied
                            ? 'bg-green-500 shadow-green-200'
                            : 'bg-[#2D5CFE] shadow-blue-200 hover:bg-blue-600',
                    ]"
                >
                    <span>{{
                        isCopied ? '✓ 图片已复制' : '🖼️ 一键复制图片'
                    }}</span>
                </button>
            </div>
        </div>

        <div
            v-else
            class="overflow-auto rounded-2xl border border-red-100 bg-red-50 p-6 text-xs text-slate-600 shadow-sm"
        >
            <div class="mb-3 flex items-center gap-2">
                <span class="text-xl">⚠️</span>
                <p class="text-sm font-bold text-red-600">未能提取到图片链接</p>
            </div>
            <p class="mb-2 font-medium text-slate-500">原始返回数据：</p>
            <pre
                class="rounded-lg border border-red-50 bg-white p-3 break-all whitespace-pre-wrap"
                >{{ data }}</pre
            >
        </div>
    </div>
</template>

<script>
export default {
    name: 'ImageOutput',
    props: {
        data: {
            type: [Object, String, Array],
            default: () => ({}),
        },
    },
    data() {
        return {
            isCopied: false, // 控制成功状态动画
        };
    },
    computed: {
        //你的终极防弹解析器（保持不变）
        imageUrl() {
            if (!this.data) return null;
            if (typeof this.data === 'object') {
                const directUrl = this.data.url || this.data.output || this.data.ImageUrl || this.data.image_url;
                if (typeof directUrl === 'string' && directUrl) return directUrl;
            }
            try {
                let layer1Str = this.data.output || this.data;
                let layer1 =
                    typeof layer1Str === 'string'
                        ? JSON.parse(layer1Str)
                        : layer1Str;
                if (layer1 && layer1.Output) {
                    let layer2 =
                        typeof layer1.Output === 'string'
                            ? JSON.parse(layer1.Output)
                            : layer1.Output;
                    if (layer2 && layer2.output) return layer2.output;
                }
            } catch (error) {}

            try {
                const rawString =
                    typeof this.data === 'string'
                        ? this.data
                        : JSON.stringify(this.data);
                const urlRegex = /https?:\/\/[^\s\\"'{}]+/g;
                const matches = rawString.match(urlRegex);
                if (matches && matches.length > 0) return matches[0];

                const dataUrlRegex = /data:image\/[a-zA-Z0-9.+-]+;base64,[A-Za-z0-9+/=]+/;
                const dataUrlMatch = rawString.match(dataUrlRegex);
                if (dataUrlMatch) return dataUrlMatch[0];
            } catch (e) {}

            return null;
        },
    },
    methods: {
        // 🚨 核心魔法：点击 Vue 组件模拟右键复制图片本体
        simulateRightClickCopy() {
            if (!this.imageUrl) return;

            // 1. 创建一个临时的、隐藏的图片元素
            const imgToCopy = document.createElement('img');
            imgToCopy.src = this.imageUrl;

            // 2. 把它藏起来，但必须在 DOM 里（比如设置透明度为0，绝对定位离屏）
            // 注意：不能用 display: none，否则无法被选中
            imgToCopy.style.position = 'fixed';
            imgToCopy.style.left = '-9999px';
            imgToCopy.style.opacity = '0';
            document.body.appendChild(imgToCopy);

            // 3. 等待图片加载完成（瞬间的事，不需要 loading）
            imgToCopy.onload = () => {
                try {
                    // 4. 创建一个 Range 对象，包裹住这个隐藏图片
                    const range = document.createRange();
                    range.selectNode(imgToCopy);

                    // 5. 获取系统的 Selection 对象，清空并塞入刚刚创建的 Range
                    const selection = window.getSelection();
                    selection.removeAllRanges();
                    selection.addRange(range);

                    // 6. 执行浏览器的复制命令（这就像用户按了 Ctrl+C）
                    document.execCommand('copy');

                    // 7. 触发 Vue 的成功动画状态
                    this.isCopied = true;
                    setTimeout(() => {
                        this.isCopied = false;
                    }, 3000);
                } catch (err) {
                    console.error('模拟复制失败:', err);
                    alert('由于浏览器限制，无法一键复制图片。请直接在图片上【右键】->【复制图像】。');
                } finally {
                    // 8. 不管成功失败，用完即焚，把临时图片清理掉
                    // ✅ 修复报错：直接重新获取 selection 并清空
                    window.getSelection().removeAllRanges();
                    document.body.removeChild(imgToCopy);
                }
            };

            imgToCopy.onerror = () => {
                console.error('临时图片加载失败');
                document.body.removeChild(imgToCopy);
                alert('图片加载失败，请重试或右键手动复制');
            };
        },
    },
};
</script>
