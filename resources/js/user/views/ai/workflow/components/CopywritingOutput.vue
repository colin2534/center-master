<template>
    <div class="rounded-3xl border border-slate-100 bg-white p-6 shadow-sm">
        <div class="mb-6 flex flex-col gap-4 border-b border-slate-100 pb-6 lg:flex-row lg:items-start lg:justify-between">
            <div>
                <div class="mb-2 text-xs font-black text-blue-600">公众号推文结果</div>
                <h3 class="text-2xl font-black leading-tight text-slate-900">{{ mainTitle || '已生成公众号文章' }}</h3>
                <p v-if="mainDigest" class="mt-2 text-sm leading-6 text-slate-500">{{ mainDigest }}</p>
                <p class="mt-2 text-xs font-bold text-slate-400">模板：{{ themeLabel }}</p>
            </div>

            <div class="grid grid-cols-2 gap-2 sm:flex">
                <button type="button" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-black text-slate-600 transition hover:bg-slate-50" @click="copyText(markdownContent)">
                    复制文章
                </button>
                <button type="button" class="rounded-xl border border-green-200 bg-green-50 px-4 py-2 text-xs font-black text-green-700 transition hover:bg-green-100" @click="copyRichHtml">
                    复制排版
                </button>
                <button type="button" class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-2 text-xs font-black text-blue-700 transition hover:bg-blue-100" @click="copyText(htmlContent)">
                    复制 HTML
                </button>
                <button type="button" class="rounded-xl bg-slate-950 px-4 py-2 text-xs font-black text-white transition hover:bg-slate-800" @click="saveGeneratedStyle">
                    保存风格
                </button>
            </div>
        </div>

        <div class="mb-5 flex flex-wrap gap-2 border-b border-slate-100 pb-3">
            <button
                v-for="tab in tabs"
                :key="tab.value"
                type="button"
                :class="[
                    'rounded-xl px-4 py-2 text-xs font-black transition',
                    viewMode === tab.value ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-500 hover:bg-slate-200',
                ]"
                @click="viewMode = tab.value"
            >
                {{ tab.label }}
            </button>
        </div>

        <div v-if="viewMode === 'markdown'" class="rounded-2xl border border-slate-200 bg-slate-50 p-5">
            <pre class="custom-scrollbar max-h-[680px] overflow-y-auto whitespace-pre-wrap break-words text-sm leading-8 text-slate-800">{{ markdownContent }}</pre>
        </div>

        <div v-else-if="viewMode === 'preview'" class="rounded-2xl border border-slate-200 bg-[#f7f7f7] p-4">
            <div class="wechat-preview-container" v-html="htmlContent"></div>
        </div>

        <div v-else-if="viewMode === 'html'" class="relative overflow-hidden rounded-2xl bg-[#1f2937] p-5">
            <div class="absolute top-0 right-0 rounded-bl-xl bg-slate-700 px-3 py-1 text-[10px] text-slate-300">
                HTML
            </div>
            <pre class="custom-scrollbar max-h-[680px] overflow-y-auto whitespace-pre-wrap break-words font-mono text-xs leading-7 text-slate-100">{{ htmlContent }}</pre>
        </div>

        <div v-else class="space-y-5">
            <section v-if="topicCandidates.length" class="rounded-2xl border border-amber-100 bg-amber-50/70 p-5">
                <h4 class="mb-4 text-sm font-black text-amber-800">热点候选</h4>
                <div class="space-y-3">
                    <div v-for="(item, index) in topicCandidates" :key="index" class="rounded-xl bg-white p-4">
                        <div class="flex items-start justify-between gap-4">
                            <div class="font-black text-slate-900">{{ item.title }}</div>
                            <div class="shrink-0 rounded-full bg-amber-100 px-2 py-1 text-xs font-black text-amber-700">
                                {{ item.fit_score || '-' }}
                            </div>
                        </div>
                        <p v-if="item.angle" class="mt-2 text-sm leading-6 text-slate-600">{{ item.angle }}</p>
                        <p v-if="item.reason" class="mt-2 text-xs leading-5 text-slate-400">{{ item.reason }}</p>
                        <p v-if="item.fact_check_note" class="mt-2 text-xs font-bold leading-5 text-red-500">{{ item.fact_check_note }}</p>
                    </div>
                </div>
            </section>

            <section class="grid gap-4 md:grid-cols-2">
                <div v-for="(article, index) in articles" :key="index" class="rounded-2xl border border-slate-100 bg-slate-50 p-5">
                    <div class="mb-2 text-xs font-black text-blue-600">{{ article.slot || '单篇' }}</div>
                    <div class="font-black leading-6 text-slate-900">{{ article.title }}</div>
                    <p v-if="article.digest" class="mt-2 text-xs leading-5 text-slate-500">{{ article.digest }}</p>
                    <p v-if="article.wechat_cover_idea" class="mt-3 text-xs leading-5 text-slate-400">封面：{{ article.wechat_cover_idea }}</p>
                    <p v-if="article.strategy_notes" class="mt-3 text-xs leading-5 text-slate-500">策略：{{ article.strategy_notes }}</p>
                </div>
            </section>

            <section v-if="styleProfile || riskNotes.length" class="rounded-2xl border border-slate-100 bg-white p-5">
                <div v-if="styleProfile">
                    <h4 class="mb-2 text-sm font-black text-slate-800">可沉淀风格</h4>
                    <p class="text-sm leading-7 text-slate-600">{{ styleProfile }}</p>
                </div>
                <div v-if="riskNotes.length" class="mt-5">
                    <h4 class="mb-2 text-sm font-black text-red-600">风险提示</h4>
                    <ul class="list-disc space-y-1 pl-5 text-sm leading-7 text-red-500">
                        <li v-for="(note, index) in riskNotes" :key="index">{{ note }}</li>
                    </ul>
                </div>
            </section>
        </div>
    </div>
</template>

<script>
export default {
    name: 'CopywritingOutput',
    props: {
        data: { type: [Object, String], required: true },
        record: { type: Object, default: () => ({}) },
    },
    data() {
        return {
            viewMode: 'markdown',
            tabs: [
                { value: 'markdown', label: '文章' },
                { value: 'preview', label: '预览' },
                { value: 'html', label: 'HTML' },
                { value: 'strategy', label: '选题与风格' },
            ],
        };
    },
    computed: {
        output() {
            if (!this.data) return {};
            if (typeof this.data === 'string') {
                try {
                    return JSON.parse(this.data);
                } catch (e) {
                    return { Markdown: this.data, Html: this.data };
                }
            }
            return this.data;
        },
        articles() {
            return Array.isArray(this.output.Articles) ? this.output.Articles : [];
        },
        topicCandidates() {
            return Array.isArray(this.output.TopicCandidates) ? this.output.TopicCandidates : [];
        },
        riskNotes() {
            return Array.isArray(this.output.RiskNotes) ? this.output.RiskNotes : [];
        },
        styleProfile() {
            return String(this.output.StyleProfile || '');
        },
        mainTitle() {
            return String(this.output.Title || this.articles[0]?.title || '');
        },
        mainDigest() {
            return String(this.output.Digest || this.articles[0]?.digest || '');
        },
        markdownContent() {
            if (this.output.Markdown) return String(this.output.Markdown);
            if (this.output.Script) return String(this.output.Script);
            if (this.articles.length) {
                return this.articles.map(item => `# ${item.title || ''}\n\n${item.markdown || ''}`).join('\n\n---\n\n');
            }
            return '';
        },
        htmlContent() {
            if (this.output.Html) return String(this.output.Html);
            if (this.output.html) return String(this.output.html);
            return this.markdownContent.replace(/\n/g, '<br>');
        },
        themeLabel() {
            const labels = {
                clean_wechat: '清爽蓝',
                warm_editorial: '暖色编辑',
                green_note: '绿色笔记',
                bold_black: '黑白强调',
                blue_card: '蓝色卡片',
            };
            return labels[this.output.Theme] || labels.clean_wechat;
        },
    },
    methods: {
        async copyText(text) {
            if (!text) return;
            try {
                await navigator.clipboard.writeText(text);
            } catch (e) {
                const textarea = document.createElement('textarea');
                textarea.value = text;
                document.body.appendChild(textarea);
                textarea.select();
                document.execCommand('copy');
                document.body.removeChild(textarea);
            }
        },
        copyRichHtml() {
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
                selection.removeAllRanges();
            } finally {
                document.body.removeChild(container);
            }
        },
        saveGeneratedStyle() {
            const inputData = this.record?.input_data || {};
            const profile = this.styleProfile || inputData.style_requirements || '';
            if (!profile) {
                alert('本次结果没有可保存的风格描述。');
                return;
            }

            const key = 'wechat_article_style_profiles_v1';
            const name = inputData.style_name || `公众号风格 ${new Date().toLocaleDateString()}`;
            let list = [];
            try {
                list = JSON.parse(localStorage.getItem(key) || '[]');
                if (!Array.isArray(list)) list = [];
            } catch (e) {
                list = [];
            }

            const next = {
                name,
                requirements: profile,
                layout_theme: this.output.Theme || inputData.layout_theme || 'clean_wechat',
                updated_at: new Date().toISOString(),
            };
            list = [next, ...list.filter(item => item.name !== name)].slice(0, 30);
            localStorage.setItem(key, JSON.stringify(list));
            alert('风格已保存，下次可在输入区选择。');
        },
    },
};
</script>

<style scoped>
.custom-scrollbar::-webkit-scrollbar {
    width: 6px;
}
.custom-scrollbar::-webkit-scrollbar-track {
    background: rgba(148, 163, 184, 0.18);
    border-radius: 999px;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
    background: rgba(100, 116, 139, 0.45);
    border-radius: 999px;
}
.wechat-preview-container {
    max-width: 677px;
    margin: 0 auto;
    background: #fff;
    padding: 20px;
    box-shadow: 0 8px 30px rgba(15, 23, 42, 0.08);
}
</style>
