<template>
    <div class="space-y-6 rounded-3xl border border-slate-100 bg-slate-50/70 p-6">
        <div>
            <div class="mb-3 text-sm font-black text-slate-800">选题来源</div>
            <div class="grid grid-cols-2 gap-3">
                <button
                    type="button"
                    :class="modeButtonClass('hotspots')"
                    @click="updateData({ source_mode: 'hotspots' })"
                >
                    今日热点候选
                </button>
                <button
                    type="button"
                    :class="modeButtonClass('material')"
                    @click="updateData({ source_mode: 'material' })"
                >
                    素材 / 二创
                </button>
            </div>
        </div>

        <div v-if="modelValue.source_mode === 'hotspots'" class="space-y-3">
            <label class="block text-sm font-black text-slate-800">热点方向</label>
            <textarea
                :value="modelValue.topic_direction"
                @input="updateData({ topic_direction: $event.target.value })"
                class="min-h-[120px] w-full rounded-2xl border border-slate-200 bg-white p-4 text-sm leading-7 outline-none transition focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10"
                placeholder="例如：教育政策、亲子沟通、AI学习、热门影视、社会情绪、英语表达拆解。留空则让 AI 给出可追方向。"
            ></textarea>
        </div>

        <div v-else class="space-y-3">
            <label class="block text-sm font-black text-slate-800">素材内容</label>
            <textarea
                :value="modelValue.source_material"
                @input="updateData({ source_material: $event.target.value })"
                class="min-h-[180px] w-full rounded-2xl border border-slate-200 bg-white p-4 text-sm leading-7 outline-none transition focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10"
                placeholder="粘贴文章、段落、选题方向、公众号参考文、或需要二创的原始素材。"
            ></textarea>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
                <label class="mb-2 block text-sm font-black text-slate-800">文章类型</label>
                <select
                    :value="modelValue.article_type"
                    @change="updateData({ article_type: $event.target.value })"
                    class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-blue-500"
                >
                    <option value="hot_english_commentary">首篇：热点英语观点文</option>
                    <option value="bilingual_reading">次篇：双语阅读</option>
                    <option value="product_conversion">三篇：鲸贝外教课宣传</option>
                    <option value="service_account_bundle">服务号三篇套装</option>
                    <option value="custom_rewrite">自定义二创文章</option>
                </select>
            </div>

            <div>
                <label class="mb-2 block text-sm font-black text-slate-800">排版模板</label>
                <select
                    :value="modelValue.layout_theme"
                    @change="updateData({ layout_theme: $event.target.value })"
                    class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-blue-500"
                >
                    <option value="clean_wechat">清爽蓝</option>
                    <option value="warm_editorial">暖色编辑</option>
                    <option value="green_note">绿色笔记</option>
                    <option value="bold_black">黑白强调</option>
                    <option value="blue_card">蓝色卡片</option>
                </select>
            </div>
        </div>

        <div>
            <label class="mb-2 block text-sm font-black text-slate-800">目标读者</label>
            <input
                type="text"
                :value="modelValue.target_reader"
                @input="updateData({ target_reader: $event.target.value })"
                class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-blue-500"
                placeholder="例如：25-45 岁关注孩子英语学习的妈妈"
            />
        </div>

        <div class="rounded-3xl border border-blue-100 bg-white p-5">
            <div class="mb-4 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                <div>
                    <div class="text-sm font-black text-slate-800">风格要求</div>
                    <p class="mt-1 text-xs text-slate-400">调满意后保存成固定风格，下次直接复用。</p>
                </div>
                <div class="flex flex-col gap-2 md:flex-row">
                    <select
                        :value="modelValue.style_name"
                        @change="applySavedStyle($event.target.value)"
                        class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600 outline-none focus:border-blue-500"
                    >
                        <option value="">选择已保存风格</option>
                        <option v-for="style in savedStyles" :key="style.name" :value="style.name">
                            {{ style.name }}
                        </option>
                    </select>
                    <button
                        type="button"
                        class="rounded-xl bg-slate-950 px-4 py-2 text-xs font-black text-white transition hover:bg-slate-800"
                        @click="saveCurrentStyle"
                    >
                        保存风格
                    </button>
                </div>
            </div>

            <div class="mb-3">
                <input
                    type="text"
                    :value="modelValue.style_name"
                    @input="updateData({ style_name: $event.target.value })"
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm outline-none focus:border-blue-500"
                    placeholder="给这个风格起个名字，例如：侃英语式热点观点"
                />
            </div>

            <textarea
                :value="modelValue.style_requirements"
                @input="updateData({ style_requirements: $event.target.value })"
                class="min-h-[150px] w-full rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm leading-7 outline-none transition focus:border-blue-500 focus:bg-white focus:ring-4 focus:ring-blue-500/10"
                placeholder="例如：首句要有观点和立场；热点切入自然；英文知识占 10%；不要官话；像一个懂教育也懂互联网情绪的人在写。"
            ></textarea>

            <div class="mt-3 flex items-center justify-between">
                <label class="flex items-center gap-2 text-xs font-bold text-slate-500">
                    <input
                        type="checkbox"
                        :checked="isRememberStyle"
                        class="rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                        @change="updateData({ remember_style: $event.target.checked })"
                    />
                    本次生成后继续沿用这个风格
                </label>
                <button
                    v-if="modelValue.style_name"
                    type="button"
                    class="text-xs font-bold text-red-500 hover:text-red-600"
                    @click="deleteCurrentStyle"
                >
                    删除该风格
                </button>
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
            savedStyles: [],
        };
    },
    computed: {
        isRememberStyle() {
            return this.modelValue.remember_style === true || this.modelValue.remember_style === 'true';
        },
    },
    created() {
        this.loadSavedStyles();
        this.updateData({
            source_mode: this.modelValue.source_mode || 'material',
            article_type: this.modelValue.article_type || 'hot_english_commentary',
            layout_theme: this.modelValue.layout_theme || 'clean_wechat',
            target_reader: this.modelValue.target_reader || '25-45 岁关注孩子英语学习的妈妈',
            topic_direction: this.modelValue.topic_direction || '',
            source_material: this.modelValue.source_material || this.modelValue.prompt || '',
            style_requirements: this.modelValue.style_requirements || '',
            style_name: this.modelValue.style_name || '',
            remember_style: this.modelValue.remember_style ?? true,
        });
    },
    methods: {
        modeButtonClass(mode) {
            const active = this.modelValue.source_mode === mode;
            return [
                'rounded-2xl px-4 py-4 text-sm font-black transition',
                active
                    ? 'bg-blue-600 text-white shadow-lg shadow-blue-100'
                    : 'border border-slate-200 bg-white text-slate-500 hover:border-blue-200 hover:text-blue-600',
            ];
        },
        updateData(updates) {
            const next = { ...this.modelValue, ...updates };
            next.prompt = this.buildPrompt(next);
            this.$emit('update:modelValue', next);
        },
        buildPrompt(data) {
            if ((data.source_mode || 'material') === 'hotspots') {
                return String(data.topic_direction || '查找今日可追热点候选').trim();
            }

            return String(data.source_material || data.topic_direction || data.url || '').trim();
        },
        storageKey() {
            return 'wechat_article_style_profiles_v1';
        },
        loadSavedStyles() {
            try {
                const raw = localStorage.getItem(this.storageKey());
                const list = raw ? JSON.parse(raw) : [];
                this.savedStyles = Array.isArray(list) ? list : [];
            } catch (e) {
                this.savedStyles = [];
            }
        },
        persistSavedStyles() {
            localStorage.setItem(this.storageKey(), JSON.stringify(this.savedStyles.slice(0, 30)));
        },
        applySavedStyle(name) {
            const style = this.savedStyles.find(item => item.name === name);
            if (!style) {
                this.updateData({ style_name: name });
                return;
            }
            this.updateData({
                style_name: style.name,
                style_requirements: style.requirements,
                layout_theme: style.layout_theme || this.modelValue.layout_theme || 'clean_wechat',
            });
        },
        saveCurrentStyle() {
            const name = String(this.modelValue.style_name || '').trim();
            const requirements = String(this.modelValue.style_requirements || '').trim();
            if (!name || !requirements) {
                alert('请先填写风格名称和风格要求。');
                return;
            }

            const nextStyle = {
                name,
                requirements,
                layout_theme: this.modelValue.layout_theme || 'clean_wechat',
                updated_at: new Date().toISOString(),
            };

            const others = this.savedStyles.filter(item => item.name !== name);
            this.savedStyles = [nextStyle, ...others];
            this.persistSavedStyles();
        },
        deleteCurrentStyle() {
            const name = String(this.modelValue.style_name || '').trim();
            if (!name) return;
            this.savedStyles = this.savedStyles.filter(item => item.name !== name);
            this.persistSavedStyles();
            this.updateData({ style_name: '', style_requirements: '' });
        },
    },
};
</script>
