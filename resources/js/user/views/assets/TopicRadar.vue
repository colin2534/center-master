<script setup lang="ts">
import axios from 'axios';
import {
  Activity,
  ArrowUpRight,
  Check,
  CircleDot,
  Crosshair,
  Eye,
  Flame,
  Plus,
  RefreshCw,
  Search,
  Settings2,
  Sparkles,
  Target,
  Trash2,
  TrendingUp,
  X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';

type RadarRule = {
  id: number;
  name: string;
  keywords: string[];
  excluded_keywords: string[];
  platforms: string[];
  recommended_formats: string[];
  minimum_interactions: number;
  lookback_days: number;
  enabled: boolean;
  candidates_count: number;
  last_run_at: string | null;
};

type Candidate = {
  id: number;
  entity_type?: 'candidate' | 'topic';
  rule_id: number;
  rule_name: string;
  content_material_id: number | null;
  source_type: 'material' | 'trend';
  source_platform: string;
  title: string;
  summary: string;
  source_url: string;
  author_name: string;
  total_score: number;
  relative_ratio: number | null;
  growth_rate: number | null;
  tier: 'T0' | 'T1' | 'T2' | 'T3';
  evidence: Record<string, any>;
  recommendation_reason: string;
  adaptation_direction: string;
  recommended_formats: string[];
  status: 'pending' | 'worth_following' | 'watching' | 'irrelevant' | 'adopted';
  last_seen_at: string;
};

type RadarRunStep = {
  step_key: string;
  status: string;
  output_count: number;
  error: string | null;
};

type RadarRun = {
  id: number;
  status: string;
  progress: number;
  scanned: number;
  selected: number;
  steps: RadarRunStep[];
};

const rules = ref<RadarRule[]>([]);
const candidates = ref<Candidate[]>([]);
const discoveries = ref<any[]>([]);
const stats = ref({ today_candidates: 0, priority_candidates: 0, abnormal_posts: 0, adopted_candidates: 0 });
const loading = ref(false);
const scanning = ref(false);
const refreshingRuns = ref(false);
const saving = ref(false);
const errorMessage = ref('');
const scanSummary = ref('');
const activeRuns = ref<RadarRun[]>([]);
const showAdvanced = ref(false);
const dataStats = ref({ materials: 0, sources: 0, trend_topics: 0 });
const query = ref('');
const activeTab = ref<'all' | 'hot' | 'recommended' | 'abnormal' | 'adopted'>('all');
const selectedRuleId = ref<number | null>(null);
const discoveryLimit = ref(30);
const scanRuleId = ref<number | null>(null);
const ruleDialogOpen = ref(false);
const editingRuleId = ref<number | null>(null);
let pollTimer: number | null = null;

const form = reactive({
  name: '',
  keywords: '',
  excluded_keywords: '',
  platforms: ['douyin', 'xiaohongshu'] as string[],
  recommended_formats: ['短视频口播', '小红书图文'] as string[],
  minimum_interactions: 0,
  lookback_days: 30,
  enabled: true,
});

const statCards = computed(() => [
  { label: '今日候选', value: stats.value.today_candidates, icon: Sparkles, tone: 'bg-cyan-50 text-cyan-700' },
  { label: '重点推荐', value: stats.value.priority_candidates, icon: Flame, tone: 'bg-rose-50 text-rose-700' },
  { label: '异常作品', value: stats.value.abnormal_posts, icon: TrendingUp, tone: 'bg-emerald-50 text-emerald-700' },
  { label: '已采用', value: stats.value.adopted_candidates, icon: Check, tone: 'bg-amber-50 text-amber-700' },
]);

const filteredCandidates = computed(() => {
  const needle = query.value.trim().toLowerCase();
  return candidates.value.filter((item) => {
    if (selectedRuleId.value && item.rule_id !== selectedRuleId.value) return false;
    if (activeTab.value === 'abnormal' && (item.relative_ratio === null || item.relative_ratio < 2)) return false;
    if (activeTab.value === 'adopted' && item.status !== 'adopted') return false;
    if (activeTab.value === 'recommended' && (item.status === 'irrelevant' || item.status === 'adopted')) return false;
    return !needle || `${item.title} ${item.rule_name} ${item.author_name}`.toLowerCase().includes(needle);
  });
});
const visibleDiscoveries = computed(() => {
  const needle = query.value.trim().toLowerCase();
  return discoveries.value.filter(item => (activeTab.value === 'hot' ? item.source_type === 'hot_list' : item.source_type !== 'hot_list')
    && (!selectedRuleId.value || item.rule_id === selectedRuleId.value)
    && (!needle || `${item.title || ''} ${item.author_name || ''} ${item.summary || ''}`.toLowerCase().includes(needle)));
});
const displayedDiscoveries = computed(() => visibleDiscoveries.value.slice(0, discoveryLimit.value));
watch([selectedRuleId, activeTab, query], () => { discoveryLimit.value = 30; });

async function loadDashboard() {
  loading.value = true;
  errorMessage.value = '';
  try {
    const response = await axios.get('/user/topic-radar');
    const data = response.data?.data || {};
    rules.value = data.rules || [];
    candidates.value = data.candidates || [];
    discoveries.value = data.discoveries || [];
    stats.value = data.stats || stats.value;
    dataStats.value = data.data_stats || dataStats.value;
    activeRuns.value = data.runs || [];
    if (!scanRuleId.value || !rules.value.some(rule => rule.id === scanRuleId.value)) {
      scanRuleId.value = rules.value[0]?.id || null;
    }
    if (activeRuns.value.some(run => ['queued', 'running'].includes(run.status))) {
      void pollRuns();
    }
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '选题雷达暂时无法读取，请稍后重试。';
  } finally {
    loading.value = false;
  }
}

async function scan(ruleId?: number) {
  scanning.value = true;
  errorMessage.value = '';
  scanSummary.value = '';
  try {
    const response = await axios.post('/user/topic-radar/scan', ruleId ? { rule_id: ruleId } : {});
    const result = response.data?.data || {};
    activeRuns.value = result.runs || [result];
    scanSummary.value = '本次扫描任务已提交，正在从各平台发现并整理选题。';
    await pollRuns();
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '扫描失败，请检查监控主题后重试。';
    scanning.value = false;
  }
}

function scanSelectedRule() {
  if (scanRuleId.value) void scan(scanRuleId.value);
}

function stopPolling() {
  if (pollTimer !== null) window.clearTimeout(pollTimer);
  pollTimer = null;
}

async function pollRuns() {
  stopPolling();
  if (!activeRuns.value.length) return;

  try {
    activeRuns.value = await Promise.all(activeRuns.value.map(async (run) => {
      const response = await axios.get(`/user/topic-radar/runs/${run.id}`);
      return response.data?.data || run;
    }));

    const running = activeRuns.value.some(run => ['queued', 'running'].includes(run.status));
    if (running) {
      scanning.value = true;
      pollTimer = window.setTimeout(pollRuns, 2500);
      return;
    }

    scanning.value = false;
    const scanned = activeRuns.value.reduce((sum, run) => sum + Number(run.scanned || 0), 0);
    const selected = activeRuns.value.reduce((sum, run) => sum + Number(run.selected || 0), 0);
    const partial = activeRuns.value.some(run => ['partial', 'partial_success', 'failed'].includes(run.status));
    scanSummary.value = partial
      ? (scanned ? `发现 ${scanned} 条作品、整理 ${selected} 个选题；部分来源失败，可重试。` : '本次扫描未获得结果，部分来源失败，可重试失败来源。')
      : `扫描已完成，共发现 ${scanned} 条作品、整理 ${selected} 个候选选题。`;
    await loadDashboard();
  } catch (error: any) {
    scanning.value = false;
    errorMessage.value = error?.response?.data?.message || '扫描进度读取失败，请点击刷新后重试。';
  }
}

async function refreshRuns() {
  if (refreshingRuns.value) return;
  refreshingRuns.value = true;
  try {
    await pollRuns();
  } finally {
    refreshingRuns.value = false;
  }
}

async function retryFailedSources(run: RadarRun) {
  const stepKeys = (run.steps || []).filter(step => step.status === 'failed').map(step => step.step_key);
  if (!stepKeys.length) return;

  const response = await axios.post(`/user/topic-radar/runs/${run.id}/retry`, { step_keys: stepKeys });
  const updated = response.data?.data;
  if (updated) activeRuns.value = activeRuns.value.map(item => item.id === run.id ? updated : item);
  scanning.value = true;
  scanSummary.value = '失败来源已重新排队。';
  await pollRuns();
}

function openCreateRule() {
  editingRuleId.value = null;
  showAdvanced.value = false;
  Object.assign(form, {
    name: '', keywords: '', excluded_keywords: '', platforms: ['douyin', 'xiaohongshu'],
    recommended_formats: ['短视频口播', '小红书图文'], minimum_interactions: 0, lookback_days: 30, enabled: true,
  });
  ruleDialogOpen.value = true;
}

function openEditRule(rule: RadarRule) {
  editingRuleId.value = rule.id;
  Object.assign(form, {
    name: rule.name,
    keywords: rule.keywords.join('，'),
    excluded_keywords: (rule.excluded_keywords || []).join('，'),
    platforms: [...(rule.platforms || [])],
    recommended_formats: [...(rule.recommended_formats || [])],
    minimum_interactions: rule.minimum_interactions,
    lookback_days: rule.lookback_days,
    enabled: rule.enabled,
  });
  ruleDialogOpen.value = true;
}

function splitWords(value: string) {
  return value.split(/[，,\n]/).map(item => item.trim()).filter(Boolean);
}

async function saveRule() {
  if (!form.name.trim() || splitWords(form.keywords).length === 0) {
    errorMessage.value = '请填写主题名称和至少一个关键词。';
    return;
  }
  saving.value = true;
  try {
    const payload = {
      ...form,
      name: form.name.trim(),
      keywords: splitWords(form.keywords),
      excluded_keywords: splitWords(form.excluded_keywords),
    };
    if (editingRuleId.value) await axios.put(`/user/topic-radar/rules/${editingRuleId.value}`, payload);
    else await axios.post('/user/topic-radar/rules', payload);
    ruleDialogOpen.value = false;
    await loadDashboard();
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '监控主题保存失败。';
  } finally {
    saving.value = false;
  }
}

async function deleteRule(rule: RadarRule) {
  if (!window.confirm(`确定删除监控主题“${rule.name}”吗？`)) return;
  await axios.delete(`/user/topic-radar/rules/${rule.id}`);
  if (selectedRuleId.value === rule.id) selectedRuleId.value = null;
  await loadDashboard();
}

async function updateStatus(candidate: Candidate, status: Candidate['status']) {
  const collection = candidate.entity_type === 'topic' ? 'topics' : 'candidates';
  await axios.put(`/user/topic-radar/${collection}/${candidate.id}/status`, { status });
  candidate.status = status;
  await loadDashboard();
}

function toggleChoice(list: string[], value: string) {
  const index = list.indexOf(value);
  if (index >= 0) list.splice(index, 1);
  else list.push(value);
}

function tierClass(tier: string) {
  return tier === 'T3' ? 'bg-rose-600 text-white' : tier === 'T2' ? 'bg-orange-100 text-orange-700' : tier === 'T1' ? 'bg-cyan-100 text-cyan-700' : 'bg-slate-100 text-slate-500';
}

function platformName(platform: string) {
  return ({ douyin: '抖音', xiaohongshu: '小红书', wechat: '公众号', weibo: '微博', zhihu: '知乎' } as Record<string, string>)[platform] || platform || '多平台';
}

function runStatus(status: string) {
  return ({ queued: '排队中', running: '扫描中', completed: '已完成', partial: '部分完成', partial_success: '部分完成', failed: '失败', skipped: '已跳过', pending: '等待中' } as Record<string, string>)[status] || status;
}

function stepName(step: string) {
  return ({ source_douyin: '抖音', source_xiaohongshu: '小红书', source_wechat: '公众号', source_hot_lists: '热榜', source_tracked_accounts: '对标账号', normalize: '整理', score: '评分', cluster: '聚合' } as Record<string, string>)[step] || step;
}

function sourceName(source: string) {
  return ({ keyword: '关键词搜索', hot_list: '热榜', tracked_account: '对标账号' } as Record<string, string>)[source] || '素材';
}

function metricName(metric: string) {
  return ({ likes: '点赞', comments: '评论', shares: '分享', collects: '收藏', plays: '播放', reads: '阅读' } as Record<string, string>)[metric] || metric;
}

function formatTime(value: string | null) {
  if (!value) return '尚未扫描';
  const date = new Date(value.replace(' ', 'T'));
  return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat('zh-CN', { month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' }).format(date);
}

onMounted(loadDashboard);
onBeforeUnmount(stopPolling);
</script>

<template>
  <main class="radar-page min-h-full w-full px-3 py-4 sm:px-4 lg:px-5">
    <header class="border-b border-slate-200 pb-4">
      <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
        <div>
          <p class="flex items-center gap-2 text-xs font-black text-cyan-700"><Crosshair :size="15" /> 素材中心</p>
          <h1 class="mt-1 text-2xl font-black text-slate-950">选题雷达</h1>
        </div>
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
          <button class="inline-flex h-10 items-center justify-center gap-2 rounded-md border border-slate-200 bg-white px-4 text-sm font-bold text-slate-700" @click="openCreateRule">
            <Plus :size="16" /> 新建监控主题
          </button>
          <select v-model="scanRuleId" class="h-10 min-w-44 rounded-md border border-slate-200 bg-white px-3 text-sm font-bold text-slate-700 outline-none focus:border-cyan-500">
            <option :value="null" disabled>选择扫描主题</option>
            <option v-for="rule in rules" :key="rule.id" :value="rule.id">{{ rule.name }}</option>
          </select>
          <button class="radar-primary inline-flex h-10 items-center justify-center gap-2 rounded-md px-4 text-sm font-bold text-white disabled:bg-slate-300" :disabled="scanning || !scanRuleId" @click="scanSelectedRule">
            <RefreshCw :size="16" :class="scanning ? 'animate-spin' : ''" /> {{ scanning ? '正在扫描' : '扫描当前主题' }}
          </button>
        </div>
      </div>
      <div class="mt-4 grid grid-cols-2 gap-2 md:grid-cols-4">
        <div v-for="item in statCards" :key="item.label" class="flex items-center gap-3 rounded-md border border-slate-200 bg-white px-3 py-2.5">
          <span class="grid size-8 place-items-center rounded-md" :class="item.tone"><component :is="item.icon" :size="16" /></span>
          <div><div class="text-lg font-black leading-none text-slate-950">{{ item.value }}</div><div class="mt-1 text-[11px] text-slate-500">{{ item.label }}</div></div>
        </div>
      </div>
    </header>

    <div v-if="errorMessage" class="mt-4 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700">{{ errorMessage }}</div>
    <div v-if="scanSummary" class="mt-4 flex items-start gap-2 rounded-md border border-cyan-200 bg-cyan-50 px-4 py-3 text-sm font-bold leading-6 text-cyan-800"><Check :size="16" class="mt-1 shrink-0" /> {{ scanSummary }}</div>
    <section v-if="activeRuns.length" class="mt-3 grid gap-2 lg:grid-cols-2">
      <div class="flex items-center justify-between lg:col-span-2">
        <h2 class="text-sm font-black text-slate-900">扫描任务</h2>
        <button :disabled="refreshingRuns" class="inline-flex h-8 items-center gap-1.5 border border-slate-200 bg-white px-2.5 text-xs font-bold text-slate-600 disabled:cursor-wait disabled:opacity-60" @click="refreshRuns">
          <RefreshCw :size="13" :class="refreshingRuns ? 'animate-spin' : ''" /> {{ refreshingRuns ? '刷新中' : '刷新进度' }}
        </button>
      </div>
      <div v-for="run in activeRuns" :key="run.id" class="border border-slate-200 bg-white px-3 py-3">
        <div class="flex items-center justify-between gap-3">
          <div class="min-w-0">
            <div class="text-xs font-black text-slate-900">扫描任务 #{{ run.id }}</div>
            <div class="mt-1 text-[11px] text-slate-500">{{ runStatus(run.status) }} · {{ run.progress || 0 }}%</div>
          </div>
          <button
            v-if="(run.steps || []).some(step => step.status === 'failed')"
            class="h-8 shrink-0 border border-rose-200 px-2.5 text-xs font-bold text-rose-700"
            @click="retryFailedSources(run)"
          >重试失败来源</button>
        </div>
        <div class="mt-2 h-1.5 overflow-hidden bg-slate-100">
          <div class="h-full bg-cyan-600 transition-all" :style="{ width: `${run.progress || 0}%` }" />
        </div>
        <div class="mt-2 flex flex-wrap gap-1.5">
          <span
            v-for="step in run.steps || []"
            :key="step.step_key"
            class="border px-2 py-1 text-[11px]"
            :class="step.status === 'failed' ? 'border-rose-200 bg-rose-50 text-rose-700' : step.status === 'completed' ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 text-slate-500'"
          :title="step.error || ''">{{ stepName(step.step_key) }} · {{ runStatus(step.status) }}<template v-if="step.status === 'completed'"> {{ step.output_count }}</template></span>
        </div>
        <p v-for="step in (run.steps || []).filter(item => item.error)" :key="`${step.step_key}-error`" class="mt-2 text-xs text-rose-700">{{ stepName(step.step_key) }}：{{ step.error }}</p>
      </div>
    </section>

    <section class="mt-4 grid gap-4 xl:grid-cols-[280px_minmax(0,1fr)]">
      <aside class="self-start rounded-md border border-slate-200 bg-white">
        <div class="flex h-12 items-center justify-between border-b border-slate-100 px-3.5">
          <div class="flex items-center gap-2 text-sm font-black text-slate-900"><Target :size="16" /> 监控主题</div>
          <button class="grid size-8 place-items-center rounded-md text-slate-500 hover:bg-slate-100" title="新建监控主题" @click="openCreateRule"><Plus :size="16" /></button>
        </div>
        <button class="flex w-full items-center justify-between border-b border-slate-100 px-3.5 py-3 text-left" :class="selectedRuleId === null ? 'bg-cyan-50 text-cyan-800' : 'text-slate-700'" @click="selectedRuleId = null">
          <span class="text-sm font-bold">全部主题</span><span class="text-xs">{{ candidates.length }}</span>
        </button>
        <div v-if="!rules.length" class="px-4 py-8 text-center text-sm text-slate-400">先创建一个监控主题，雷达才知道该寻找什么。</div>
        <div v-for="rule in rules" :key="rule.id" class="group border-b border-slate-100 last:border-0" :class="selectedRuleId === rule.id ? 'bg-cyan-50/70' : ''">
          <button class="w-full px-3.5 py-3 text-left" @click="selectedRuleId = rule.id">
            <div class="flex items-start justify-between gap-2">
              <span class="text-sm font-black text-slate-900">{{ rule.name }}</span>
              <span class="text-[11px] font-bold text-slate-400">{{ rule.candidates_count || 0 }}</span>
            </div>
            <p class="mt-1 line-clamp-2 text-xs leading-5 text-slate-500">{{ rule.keywords.join(' · ') }}</p>
            <div class="mt-2 flex items-center justify-between text-[11px] text-slate-400">
              <span>{{ formatTime(rule.last_run_at) }}</span>
              <span class="flex gap-1 opacity-100 xl:opacity-0 xl:group-hover:opacity-100">
                <span class="grid size-6 place-items-center rounded hover:bg-white" title="编辑" @click.stop="openEditRule(rule)"><Settings2 :size="13" /></span>
                <span class="grid size-6 place-items-center rounded hover:bg-white" title="删除" @click.stop="deleteRule(rule)"><Trash2 :size="13" /></span>
              </span>
            </div>
          </button>
        </div>
      </aside>

      <div class="min-w-0">
        <div class="flex flex-col gap-3 border-b border-slate-200 pb-3 lg:flex-row lg:items-center lg:justify-between">
          <div class="flex gap-1 overflow-x-auto">
            <button v-for="tab in [{ key: 'all', label: '全部原始作品' }, { key: 'hot', label: '综合热榜' }, { key: 'recommended', label: '今日推荐' }, { key: 'abnormal', label: '异常作品' }, { key: 'adopted', label: '已采用' }]" :key="tab.key" class="h-9 shrink-0 rounded-md px-3 text-sm font-bold" :class="activeTab === tab.key ? 'bg-[#d43278] text-white' : 'text-slate-600 hover:bg-white'" @click="activeTab = tab.key as any">{{ tab.label }}</button>
          </div>
          <label class="relative block w-full lg:w-72">
            <Search :size="15" class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input v-model="query" class="h-9 w-full rounded-md border border-slate-200 bg-white pl-9 pr-3 text-sm outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-100" placeholder="搜索候选选题" />
          </label>
        </div>

        <div v-if="loading" class="mt-3 space-y-2"><div v-for="n in 5" :key="n" class="h-36 animate-pulse rounded-md border border-slate-200 bg-white" /></div>
        <div v-else-if="activeTab === 'all' || activeTab === 'hot'" class="mt-3 space-y-2">
          <p class="text-xs text-slate-500">{{ activeTab === 'hot' ? '综合热榜与主题不一定相关' : '原始作品未按评分或关键词匹配度剔除，综合热榜单独展示' }}；共 {{ visibleDiscoveries.length }} 条（最多展示最近 1000 条）。</p>
          <article v-for="item in displayedDiscoveries" :key="item.id" class="rounded-md border border-slate-200 bg-white px-4 py-3">
            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500"><b>{{ platformName(item.source_platform) }}</b><span>{{ sourceName(item.source_type) }}</span><span v-if="item.search_keyword">搜索词：{{ item.search_keyword }}</span><span>{{ item.rule_name }}</span><span>{{ item.published_at || '发布时间未知' }}</span></div>
            <h2 class="mt-2 text-sm font-bold text-slate-950">{{ item.title || '无标题' }}</h2><p v-if="item.summary" class="mt-1 text-sm text-slate-600">{{ item.summary }}</p>
            <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-slate-500"><span>{{ item.author_name || '作者未知' }}</span><span v-for="(value, key) in item.metrics || {}" :key="key">{{ metricName(String(key)) }}: {{ value }}</span><a v-if="item.source_url" :href="item.source_url" target="_blank" rel="noopener noreferrer" class="font-bold text-cyan-700">查看原文 ↗</a></div>
          </article>
          <button v-if="displayedDiscoveries.length < visibleDiscoveries.length" class="w-full rounded-md border border-slate-200 bg-white px-4 py-3 text-sm font-bold text-slate-700 hover:bg-slate-50" @click="discoveryLimit += 30">加载更多（已显示 {{ displayedDiscoveries.length }} / {{ visibleDiscoveries.length }}）</button>
          <p v-if="!visibleDiscoveries.length" class="rounded-md border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">暂无原始作品，请创建主题并开始扫描。</p>
        </div>
        <div v-else-if="!filteredCandidates.length" class="mt-3 grid min-h-72 place-items-center rounded-md border border-dashed border-slate-300 bg-white px-6 text-center">
          <div><CircleDot :size="30" class="mx-auto text-slate-300" /><p class="mt-3 text-sm font-black text-slate-700">当前筛选下暂无候选</p><p class="mt-1 text-xs text-slate-400">创建主题并扫描，或换一个筛选条件。</p></div>
        </div>
        <div v-else class="mt-3 space-y-2">
          <article v-for="item in filteredCandidates" :key="item.id" class="rounded-md border border-slate-200 bg-white px-3.5 py-3 shadow-sm">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
              <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="rounded px-2 py-1 text-[11px] font-black" :class="tierClass(item.tier)">{{ item.tier }} · {{ Math.round(item.total_score) }}分</span>
                  <span class="text-xs font-bold text-slate-500">{{ platformName(item.source_platform) }}</span>
                  <span class="text-xs text-slate-400">{{ item.rule_name }}</span>
                  <span v-if="item.source_type === 'trend'" class="rounded bg-violet-50 px-2 py-1 text-[11px] font-bold text-violet-700">热榜信号</span>
                </div>
                <h2 class="mt-2 text-base font-black leading-6 text-slate-950">{{ item.title }}</h2>
                <p class="mt-1 text-sm leading-6 text-slate-600">{{ item.recommendation_reason }}</p>
                <div class="mt-2 flex flex-wrap gap-2 text-xs">
                  <span v-if="item.relative_ratio !== null" class="inline-flex items-center gap-1 rounded bg-emerald-50 px-2 py-1 font-bold text-emerald-700"><Activity :size="13" /> 账号常态 {{ item.relative_ratio }}×</span>
                  <span v-if="item.growth_rate !== null" class="inline-flex items-center gap-1 rounded bg-cyan-50 px-2 py-1 font-bold text-cyan-700"><TrendingUp :size="13" /> +{{ Math.round(item.growth_rate) }}/小时</span>
                  <span v-for="keyword in item.evidence?.keyword_hits || []" :key="keyword" class="rounded bg-slate-100 px-2 py-1 text-slate-600"># {{ keyword }}</span>
                </div>
                <p class="mt-2 border-l-2 border-cyan-500 pl-2 text-xs leading-5 text-slate-500">{{ item.adaptation_direction }}</p>
              </div>
              <div class="flex shrink-0 flex-wrap gap-1.5 lg:w-48 lg:justify-end">
                <button class="inline-flex h-8 items-center gap-1 rounded-md border border-slate-200 px-2.5 text-xs font-bold text-slate-600" @click="updateStatus(item, 'watching')"><Eye :size="13" /> 继续观察</button>
                <button class="inline-flex h-8 items-center gap-1 rounded-md border border-cyan-200 bg-cyan-50 px-2.5 text-xs font-bold text-cyan-700" @click="updateStatus(item, 'worth_following')"><Target :size="13" /> 值得跟进</button>
                <button class="inline-flex h-8 items-center gap-1 rounded-md bg-slate-950 px-2.5 text-xs font-bold text-white" @click="updateStatus(item, 'adopted')"><Check :size="13" /> 已采用</button>
                <a v-if="item.source_url" :href="item.source_url" target="_blank" class="inline-flex h-8 items-center gap-1 rounded-md px-2.5 text-xs font-bold text-slate-500"><ArrowUpRight :size="13" /> 查看原文</a>
              </div>
            </div>
          </article>
        </div>
      </div>
    </section>

    <div v-if="ruleDialogOpen" class="fixed inset-0 z-50 flex items-end justify-center bg-slate-950/40 p-0 sm:items-center sm:p-4" role="dialog" aria-modal="true">
      <section class="max-h-[92vh] w-full overflow-y-auto rounded-t-lg bg-white shadow-2xl sm:max-w-2xl sm:rounded-lg">
        <header class="sticky top-0 z-10 flex items-center justify-between border-b border-slate-200 bg-white px-4 py-3">
          <div><h2 class="text-base font-black text-slate-950">{{ editingRuleId ? '编辑监控主题' : '新建监控主题' }}</h2><p class="mt-0.5 text-xs text-slate-400">保存主题后由你手动发起扫描；创建或编辑不会自动产生采集费用。</p></div>
          <button class="grid size-8 place-items-center rounded-md text-slate-500 hover:bg-slate-100" @click="ruleDialogOpen = false"><X :size="17" /></button>
        </header>
        <div class="space-y-4 p-4">
          <label class="block"><span class="text-xs font-black text-slate-700">你想持续寻找什么内容？</span><input v-model="form.name" class="mt-1.5 h-10 w-full rounded-md border border-slate-200 px-3 text-sm outline-none focus:border-cyan-500" placeholder="例如：儿童英语绘本" /></label>
          <label class="block"><span class="text-xs font-black text-slate-700">可能出现在标题或文案里的词</span><textarea v-model="form.keywords" rows="3" class="mt-1.5 w-full rounded-md border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-500" placeholder="英语绘本，小狐狸，儿童情绪教育" /><span class="mt-1 block text-[11px] text-slate-400">多个词用逗号分开。只要命中其中一个即可进入评分，不需要同时出现。</span></label>
          <div><span class="text-xs font-black text-slate-700">去哪些数据里找？</span><div class="mt-1.5 flex flex-wrap gap-2"><button v-for="platform in [{ value: 'douyin', label: '抖音' }, { value: 'xiaohongshu', label: '小红书' }, { value: 'wechat', label: '公众号' }]" :key="platform.value" class="h-9 rounded-md border px-3 text-xs font-bold" :class="form.platforms.includes(platform.value) ? 'border-cyan-500 bg-cyan-50 text-cyan-700' : 'border-slate-200 text-slate-500'" @click="toggleChoice(form.platforms, platform.value)">{{ platform.label }}</button></div></div>
          <div><span class="text-xs font-black text-slate-700">推荐创作形式</span><div class="mt-1.5 flex flex-wrap gap-2"><button v-for="format in ['短视频口播', '小红书图文', '动画绘本', '公众号文章']" :key="format" class="h-9 rounded-md border px-3 text-xs font-bold" :class="form.recommended_formats.includes(format) ? 'border-cyan-500 bg-cyan-50 text-cyan-700' : 'border-slate-200 text-slate-500'" @click="toggleChoice(form.recommended_formats, format)">{{ format }}</button></div></div>
          <button class="flex w-full items-center justify-between rounded-md border border-slate-200 bg-slate-50 px-3 py-2.5 text-left text-xs font-black text-slate-700" @click="showAdvanced = !showAdvanced"><span>高级设置</span><span class="text-slate-400">{{ showAdvanced ? '收起' : '展开' }}</span></button>
          <div v-if="showAdvanced" class="grid gap-4 rounded-md border border-slate-200 bg-slate-50/60 p-3 sm:grid-cols-2">
            <label class="block"><span class="text-xs font-black text-slate-700">排除词</span><input v-model="form.excluded_keywords" class="mt-1.5 h-10 w-full rounded-md border border-slate-200 bg-white px-3 text-sm outline-none focus:border-cyan-500" placeholder="成人，搬运，影视剪辑" /></label>
            <label class="block"><span class="text-xs font-black text-slate-700">回看范围</span><select v-model="form.lookback_days" class="mt-1.5 h-10 w-full rounded-md border border-slate-200 bg-white px-3 text-sm"><option :value="7">最近 7 天</option><option :value="14">最近 14 天</option><option :value="30">最近 30 天</option><option :value="90">最近 90 天</option></select></label>
          </div>
        </div>
        <footer class="sticky bottom-0 flex items-center justify-end gap-2 border-t border-slate-200 bg-white px-4 py-3"><button class="h-9 rounded-md px-4 text-sm font-bold text-slate-600" @click="ruleDialogOpen = false">取消</button><button class="radar-primary h-9 rounded-md px-4 text-sm font-bold text-white disabled:bg-slate-300" :disabled="saving" @click="saveRule">{{ saving ? '保存中' : '保存主题' }}</button></footer>
      </section>
    </div>
  </main>
</template>

<style scoped>
.radar-page{background:#f7f7fa;color:#29273e;padding:24px 28px}.radar-page h1{font-size:23px;font-weight:700}.radar-primary{background:#d43278}.radar-primary:hover:not(:disabled){background:#b72c67}.radar-primary:disabled{background:#d7d5dd}.radar-page button:focus-visible,.radar-page select:focus-visible,.radar-page input:focus-visible,.radar-page textarea:focus-visible{outline:2px solid #d43278;outline-offset:2px}.radar-page [class~="bg-violet-50"]{background:#e9fffe;color:#374151}.radar-page [class~="bg-cyan-600"]{background:#25f4ee}.radar-page [class~="border-cyan-500"]{border-color:#d43278}.radar-page [class~="border-cyan-200"]{border-color:#dedde4}.radar-page [class~="border-cyan-500"]{border-color:#d43278}.radar-page [class~="bg-cyan-50"]{background:#e9fffe}.radar-page [class~="bg-slate-950"][class~="text-white"]{background:#d43278}.radar-page [class~="shadow-sm"]{box-shadow:none}@media(max-width:760px){.radar-page{padding:16px 12px}}
</style>
