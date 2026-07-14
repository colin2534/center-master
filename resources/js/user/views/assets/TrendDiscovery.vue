<script setup lang="ts">
import axios from 'axios';
import { ChevronRight, Flame, Lightbulb, RefreshCw, Search, Sparkles, TrendingUp } from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';

type Platform = 'xiaohongshu' | 'douyin';
type TrendItem = { rank:number; title:string; summary:string; heat:string|number|null; trend:string; url:string };

const platform = ref<Platform>('douyin');
const listType = ref('hot');
const query = ref('');
const industry = ref('全部');
const loading = ref(false);
const errorMessage = ref('');
const updatedAt = ref('');
const items = ref<TrendItem[]>([]);

const platformMenu = [
  { value: 'douyin', label: '抖音', description: '热搜、上升热点与搜索榜' },
  { value: 'xiaohongshu', label: '小红书', description: '实时热榜与创作灵感' },
] as const;
const listTypes = computed(() => platform.value === 'xiaohongshu'
  ? [{ value: 'hot', label: '实时热榜' }, { value: 'inspiration', label: '创作灵感' }]
  : [{ value: 'hot', label: '当前热搜' }, { value: 'rising', label: '上升热点' }, { value: 'search', label: '搜索热词' }]);
const industries = ['全部', '社会热点', '教育培训', '财经金融', '健康生活', '职场职业', '科技互联网', '影视娱乐', '旅行消费', '情感关系'];
const industryKeywords: Record<string, string[]> = {
  '社会热点': ['社会', '新闻', '政策', '公共', '事件', '法治', '民生'],
  '教育培训': ['教育', '学校', '孩子', '家长', '英语', '学习', '考试', '老师'],
  '财经金融': ['财经', '股票', '基金', '金融', '银行', '投资', '经济', '房价'],
  '健康生活': ['健康', '医疗', '养生', '运动', '减肥', '美食', '睡眠'],
  '职场职业': ['职场', '工作', '求职', '面试', '工资', '创业'],
  '科技互联网': ['AI', '人工智能', '科技', '互联网', '手机', '数码', '软件'],
  '影视娱乐': ['电影', '电视剧', '综艺', '明星', '音乐', '演出'],
  '旅行消费': ['旅行', '旅游', '酒店', '景区', '消费', '品牌'],
  '情感关系': ['情感', '爱情', '婚姻', '友情', '家庭', '心理'],
};
const filteredItems = computed(() => items.value.filter(item => {
  const haystack = `${item.title} ${item.summary}`.toLowerCase();
  const matchesQuery = !query.value.trim() || haystack.includes(query.value.trim().toLowerCase());
  const matchesIndustry = industry.value === '全部' || (industryKeywords[industry.value] || []).some(word => haystack.includes(word.toLowerCase()));
  return matchesQuery && matchesIndustry;
}));

function selectPlatform(next: Platform) { platform.value = next; listType.value = 'hot'; }
async function loadTrends(refresh = false) {
  loading.value = true; errorMessage.value = '';
  try {
    const response = await axios.get('/user/content-trends', { params: { platform: platform.value, list_type: listType.value, refresh: refresh || undefined } });
    const data = response.data?.data || {};
    items.value = data.items || [];
    updatedAt.value = data.updated_at || '';
  } catch (error: any) {
    items.value = [];
    errorMessage.value = error?.response?.data?.message || '热点榜暂时无法读取，请稍后刷新。';
  } finally { loading.value = false; }
}
watch([platform, listType], () => loadTrends());
onMounted(() => loadTrends());
</script>

<template>
  <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
    <header class="flex flex-col gap-4 border-b border-slate-200 pb-6 lg:flex-row lg:items-end lg:justify-between">
      <div><p class="text-xs font-black text-cyan-700">素材中心</p><h1 class="mt-2 text-2xl font-black text-slate-950 sm:text-3xl">热点发现</h1><p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">进入页面即读取平台当前热榜。热点仅供选题判断，不会自动进入素材库或直接发布。</p></div>
      <button class="inline-flex items-center justify-center gap-2 rounded-lg bg-slate-950 px-4 py-2.5 text-sm font-bold text-white disabled:bg-slate-300" :disabled="loading" @click="loadTrends(true)"><RefreshCw :size="16" :class="loading ? 'animate-spin' : ''" />刷新当前榜单</button>
    </header>

    <section class="mt-6 grid gap-5 lg:grid-cols-[210px_minmax(0,1fr)_250px]">
      <aside class="border border-slate-200 bg-white p-3 shadow-sm">
        <p class="px-2 pb-2 text-xs font-black text-slate-400">平台热点</p>
        <button v-for="item in platformMenu" :key="item.value" class="mb-1 w-full rounded-lg px-3 py-3 text-left transition" :class="platform === item.value ? 'bg-slate-950 text-white shadow-sm' : 'text-slate-700 hover:bg-slate-50'" @click="selectPlatform(item.value)">
          <div class="text-sm font-black">{{ item.label }}</div><div class="mt-1 text-[11px]" :class="platform === item.value ? 'text-slate-300' : 'text-slate-400'">{{ item.description }}</div>
        </button>
      </aside>

      <section class="min-w-0 border border-slate-200 bg-white shadow-sm">
        <header class="border-b border-slate-100 p-5">
          <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between"><div><h2 class="font-black text-slate-950">{{ platform === 'xiaohongshu' ? '小红书' : '抖音' }}热点</h2><p class="mt-1 text-xs text-slate-400">{{ updatedAt ? `最近读取：${updatedAt}` : '正在读取当前榜单' }}</p></div><label class="relative block w-full xl:w-60"><Search :size="15" class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" /><input v-model="query" class="w-full rounded-lg border border-slate-200 py-2 pl-9 pr-3 text-xs outline-none focus:border-cyan-400" placeholder="搜索当前榜单" /></label></div>
          <div class="mt-4 flex flex-wrap gap-2"><button v-for="item in listTypes" :key="item.value" class="rounded-full px-3 py-1.5 text-xs font-bold" :class="listType === item.value ? 'bg-cyan-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'" @click="listType=item.value">{{ item.label }}</button></div>
        </header>
        <div v-if="loading" class="grid min-h-80 place-items-center"><div class="text-center text-sm font-bold text-slate-500"><RefreshCw class="mx-auto mb-3 animate-spin text-cyan-600" :size="24" />正在读取平台当前热点</div></div>
        <div v-else-if="errorMessage" class="grid min-h-80 place-items-center p-8 text-center"><div><Flame class="mx-auto text-amber-500" :size="30" /><p class="mt-3 text-sm font-bold text-slate-700">{{ errorMessage }}</p><button class="mt-4 text-sm font-black text-cyan-700" @click="loadTrends(true)">重新读取</button></div></div>
        <div v-else-if="!filteredItems.length" class="grid min-h-80 place-items-center p-8 text-center text-sm text-slate-500">当前筛选条件下没有匹配热点。</div>
        <div v-else class="divide-y divide-slate-100"><article v-for="item in filteredItems" :key="`${item.rank}-${item.title}`" class="flex gap-4 px-5 py-4 transition hover:bg-slate-50"><span class="w-8 pt-0.5 text-center text-base font-black" :class="item.rank <= 3 ? 'text-rose-500' : 'text-slate-400'">{{ item.rank }}</span><div class="min-w-0 flex-1"><div class="flex flex-wrap items-center gap-2"><a v-if="item.url" :href="item.url" target="_blank" rel="noopener" class="font-black text-slate-900 hover:text-cyan-700">{{ item.title }}</a><h3 v-else class="font-black text-slate-900">{{ item.title }}</h3><span v-if="item.trend" class="rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-700">{{ item.trend }}</span></div><p v-if="item.summary" class="mt-1 line-clamp-2 text-xs leading-5 text-slate-500">{{ item.summary }}</p></div><div v-if="item.heat !== null && item.heat !== ''" class="shrink-0 text-right"><div class="text-xs font-black text-rose-500">{{ item.heat }}</div><div class="mt-1 text-[10px] text-slate-400">热度</div></div></article></div>
      </section>

      <aside class="space-y-5"><section class="border border-slate-200 bg-white p-5 shadow-sm"><div class="flex items-center gap-2"><Lightbulb class="text-cyan-600" :size="18" /><h2 class="font-black">行业初筛</h2></div><p class="mt-2 text-xs leading-5 text-slate-500">通用行业标签，仅用于站内初步筛选，不替代平台原始分类。</p><div class="mt-4 flex flex-wrap gap-2"><button v-for="tag in industries" :key="tag" class="rounded-full px-3 py-1.5 text-xs font-bold" :class="industry === tag ? 'bg-slate-950 text-white' : 'bg-slate-100 text-slate-600'" @click="industry = tag">{{ tag }}</button></div></section><section class="border border-cyan-100 bg-cyan-50 p-5"><div class="flex items-center gap-2 text-cyan-800"><Sparkles :size="17" /><span class="text-sm font-black">下一步</span></div><ol class="mt-3 space-y-2 text-xs leading-5 text-cyan-800"><li>01 选择值得跟进的热点</li><li>02 结合账号定位形成选题</li><li>03 审核后再进入素材库和创作工作台</li></ol><RouterLink to="/materials/library" class="mt-4 inline-flex items-center text-sm font-black text-cyan-800">查看素材库 <ChevronRight :size="15" /></RouterLink></section><section class="border border-slate-200 bg-white p-5 text-xs leading-5 text-slate-500"><div class="flex items-center gap-2 font-black text-slate-700"><TrendingUp :size="16" />榜单说明</div><p class="mt-2">热点列表会按平台短时缓存，手动刷新将重新读取最新可用数据，避免重复消耗接口请求。</p></section></aside>
    </section>
  </main>
</template>
