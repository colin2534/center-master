<template>
    <div class="rounded-3xl border border-blue-100 bg-white p-6 shadow-sm">
        <div class="mb-6 flex flex-col gap-4 border-b border-gray-100 pb-6 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-xl font-black text-slate-800">🎬 视频草稿已生成</h3>
                <p class="mt-1 text-xs text-slate-500">
                    您可以点击下方链接，前往剪映（或对应平台）继续编辑或导出您的视频。
                </p>
            </div>

            <button
                v-if="videoUrl"
                @click="openVideoUrl"
                class="flex items-center justify-center gap-2 whitespace-nowrap rounded-xl bg-[#2D5CFE] px-6 py-3 font-bold text-white shadow-lg shadow-blue-200 transition-all active:scale-95 hover:bg-blue-600"
            >
                <span>🔗 前往下载视频编辑小助手</span>
            </button>
        </div>

        <div class="rounded-2xl border border-gray-200 bg-[#F7F7F7] p-8 text-center">
            <div v-if="videoUrl" class="space-y-4">
                <div class="mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-blue-100 text-3xl text-blue-600 shadow-inner">
                    🎥
                </div>
                <p class="font-bold text-slate-700">视频生成成功！</p>
                <div class="mx-auto max-w-lg rounded-lg bg-white p-4 text-xs font-mono text-slate-500 shadow-sm overflow-hidden break-all">
                    {{ videoUrl }}
                </div>
            </div>

            <div v-else class="text-slate-500">
                <div class="text-4xl mb-3">⚠️</div>
                <p class="font-bold text-red-500">未找到有效的视频链接</p>
                <p class="mt-2 text-xs">原始返回数据：</p>
                <pre class="mt-4 text-left text-[10px] overflow-auto max-h-40 bg-gray-100 p-2 rounded">{{ data }}</pre>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    data: {
        type: [Object, String],
        required: true
    }
})

// 核心魔法：从 Coze 那嵌套了好几层的变态 JSON 里把链接挖出来
const videoUrl = computed(() => {
    try {
        // 1. 统一转成对象
        let d = typeof props.data === 'string' ? JSON.parse(props.data) : props.data;
        if (!d) return null;

        // 2. 方案 A：深度剥洋葱（针对 ID: 25 这种嵌套格式）
        const getNested = (obj) => {
            if (obj.video_url) return obj.video_url;
            if (obj.url && String(obj.url).includes('fyshark')) return obj.url;
            if (obj.output) {
                let out = typeof obj.output === 'string' ? JSON.parse(obj.output) : obj.output;
                if (out.Output) {
                    let inner = typeof out.Output === 'string' ? JSON.parse(out.Output) : out.Output;
                    return inner.output || inner.url || null;
                }
                return out.url || out.video_url || null;
            }
            return null;
        };

        let result = getNested(d);
        if (result) return result;

        // 3. 方案 B：暴力全文本搜索（针对 ID: 26 这种不按套路出牌的格式）
        const rawStr = JSON.stringify(d);
        // 匹配 fyshark 域名下的链接
        const match = rawStr.match(/https?:\/\/[^\s\\"']*(?:fyshark|jianyin|oss-cn)[^\s\\"']*/);
        return match ? match[0].replace(/\\/g, '') : null;

    } catch (e) {
        console.error("解析失败", e);
        return null;
    }
})

// 跳转方法
const openVideoUrl = () => {
    if (videoUrl.value) {
        window.open(videoUrl.value, '_blank')
    }
}
</script>
