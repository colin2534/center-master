<template>
    <div class="rounded-3xl border border-green-100 bg-white p-6 shadow-sm">
        <div
            class="mb-6 flex flex-col gap-4 border-b border-gray-100 pb-6 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h3 class="text-xl font-black text-slate-800">
                    ✅ 微信排版已生成
                </h3>
                <p class="mt-1 text-xs text-slate-500">
                    可先预览效果，确认无误后复制源码，前往微信公众号使用
                    <span class="font-bold text-green-600">壹伴插件</span>
                    粘贴。
                </p>
            </div>

            <div class="flex gap-3">
                <button
                    @click="copyForWechat"
                    :class="[
                        'flex items-center justify-center gap-2 rounded-xl px-5 py-2.5 text-sm font-bold whitespace-nowrap shadow-lg transition-all active:scale-95',
                        isCopiedRich
                            ? 'bg-green-500 text-white shadow-green-200'
                            : 'border border-green-200 bg-green-50 text-green-600 hover:bg-green-100',
                    ]"
                >
                    <span>{{
                        isCopiedRich ? '✓ 效果已复制' : '👁️ 复制视觉排版'
                    }}</span>
                </button>

                <button
                    @click="copyHtmlCode"
                    :class="[
                        'flex items-center justify-center gap-2 rounded-xl px-5 py-2.5 text-sm font-bold whitespace-nowrap text-white shadow-lg transition-all active:scale-95',
                        isCopiedSource
                            ? 'bg-blue-500 shadow-blue-200'
                            : 'bg-[#2D5CFE] shadow-blue-200 hover:bg-blue-600',
                    ]"
                >
                    <span>{{
                        isCopiedSource ? '✓ 源码已复制' : '💻 复制底层源码'
                    }}</span>
                </button>
            </div>
        </div>

        <div class="mb-4 flex gap-4 border-b border-gray-100">
            <button
                @click="viewMode = 'preview'"
                :class="[
                    'pb-2 text-sm font-bold transition-colors',
                    viewMode === 'preview'
                        ? 'border-b-2 border-blue-600 text-blue-600'
                        : 'text-slate-400 hover:text-slate-600',
                ]"
            >
                👁️ 效果预览
            </button>
            <button
                @click="viewMode = 'code'"
                :class="[
                    'pb-2 text-sm font-bold transition-colors',
                    viewMode === 'code'
                        ? 'border-b-2 border-blue-600 text-blue-600'
                        : 'text-slate-400 hover:text-slate-600',
                ]"
            >
                💻 HTML 源码
            </button>
        </div>

        <div
            v-if="viewMode === 'preview'"
            class="rounded-2xl border border-gray-200 bg-[#F7F7F7] p-4"
        >
            <div class="wechat-preview-container" v-html="htmlContent"></div>
        </div>

        <div
            v-if="viewMode === 'code'"
            class="relative overflow-hidden rounded-2xl bg-[#1E1E1E] p-4"
        >
            <div
                class="absolute top-0 right-0 rounded-bl-xl bg-slate-700 px-3 py-1 text-[10px] text-slate-300"
            >
                HTML Source Code
            </div>
            <pre
                class="custom-scrollbar max-h-[500px] overflow-y-auto font-mono text-xs leading-relaxed break-all whitespace-pre-wrap text-[#D4D4D4] select-all"
                >{{ htmlContent }}</pre
            >
        </div>
    </div>
</template>

<script>
export default {
    name: 'CopywritingOutput',
    props: {
        data: { type: [Object, String], required: true },
    },
    data() {
        return {
            isCopiedRich: false, // 富文本复制状态
            isCopiedSource: false, // 源码复制状态
            viewMode: 'preview',
        };
    },
    computed: {
        // 🚨 降维打击版：物理提取 + 无脑清洗
        htmlContent() {
            if (!this.data) return '';

            let extracted = '';
            const rawString =
                typeof this.data === 'string'
                    ? this.data
                    : JSON.stringify(this.data);

            // 1. 尝试 JSON 解析
            try {
                let layer1 =
                    typeof this.data === 'string'
                        ? JSON.parse(this.data)
                        : this.data;
                if (layer1.output)
                    layer1 =
                        typeof layer1.output === 'string'
                            ? JSON.parse(layer1.output)
                            : layer1.output;

                if (layer1 && layer1.Output) {
                    let layer2 =
                        typeof layer1.Output === 'string'
                            ? JSON.parse(layer1.Output)
                            : layer1.Output;
                    if (layer2 && layer2.output1) extracted = layer2.output1;
                }
            } catch (error) {
                console.warn('排版数据解析异常，启用物理切割法提取...');
            }

            // 2. 物理切割（只要没提取到，或者里面还有斜杠，就强制切割）
            if (!extracted || extracted.includes('\\')) {
                let startIdx = rawString.indexOf('<section');
                if (startIdx === -1) startIdx = rawString.indexOf('<div');

                if (startIdx !== -1) {
                    let endIdx = rawString.lastIndexOf('>');
                    if (endIdx > startIdx) {
                        extracted = rawString.substring(startIdx, endIdx + 1);
                    }
                }
            }

            // 3. 🚀 核心魔法：化繁为简的无脑清洗
            if (extracted) {
                let cleanHtml = extracted;

                // 第一步：干掉所有的换行符标记 (连带前面的斜杠一起，比如 \n, \\n, \\\n全杀)
                cleanHtml = cleanHtml.replace(/\\+n/g, '');

                // 第二步：干掉真实的换行符 (真实换行符有时会打断 Vue 渲染内联 style)
                cleanHtml = cleanHtml.replace(/\n/g, '');

                // 第三步：无脑抹除所有残留的反斜杠！
                // 这招最狠，管你是 \", 还是 \\\", 反斜杠一没，全都会瞬间变成纯净的 "
                cleanHtml = cleanHtml.replace(/\\/g, '');

                return cleanHtml;
            }

            return '<div class="p-4 text-red-500 font-bold">未能提取到排版源码，请检查数据格式。</div>';
        },
    },
    methods: {
        // 🚀 方法一：复制底层源码 (用于微信壹伴等插件，100%无损)
        copyHtmlCode() {
            if (!this.htmlContent) return;
            navigator.clipboard.writeText(this.htmlContent).then(() => {
                this.isCopiedSource = true;
                setTimeout(() => { this.isCopiedSource = false; }, 3000);
            }).catch(() => {
                alert('剪贴板写入失败，请在 HTML 源码模式下手动画选复制。');
            });
        },

        // 🚀 方法二：富文本直接复制 (用于粘贴到Word、飞书、语雀等不强力过滤的工具)
        copyForWechat() {
            if (!this.htmlContent) return;
            const container = document.createElement('div');
            container.innerHTML = this.htmlContent;
            container.style.position = 'fixed';
            container.style.left = '-9999px';
            container.style.top = '0';
            document.body.appendChild(container);

            try {
                const selection = window.getSelection();
                const range = document.createRange();
                range.selectNodeContents(container);
                selection.removeAllRanges();
                selection.addRange(range);
                document.execCommand('copy');

                this.isCopiedRich = true;
                setTimeout(() => { this.isCopiedRich = false; }, 3000);
            } catch (err) {
                alert('富文本复制失败，请尝试复制底层源码。');
            } finally {
                window.getSelection().removeAllRanges();
                document.body.removeChild(container);
            }
        }
    }
};
</script>

<style scoped>
/* 美化滚动条 */
.custom-scrollbar::-webkit-scrollbar {
    width: 6px;
}
.custom-scrollbar::-webkit-scrollbar-track {
    background: #2d2d2d;
    border-radius: 4px;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
    background: #555;
    border-radius: 4px;
}
.custom-scrollbar::-webkit-scrollbar-thumb:hover {
    background: #777;
}

/* 隔离微信预览区的样式，防止影响外部组件 */
.wechat-preview-container {
    max-width: 600px;
    margin: 0 auto;
    background: #fff;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
}
</style>
