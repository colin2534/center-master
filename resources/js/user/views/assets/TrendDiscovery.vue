<script setup lang="ts">
import axios from 'axios';
import {
  ArrowDown,
  ArrowUp,
  Clock3,
  ExternalLink,
  Flame,
  Hash,
  Layers3,
  RefreshCw,
  Search,
  TrendingUp,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

type TrendItem = {
  id: number;
  topic_id: number;
  rank: number;
  previous_rank: number | null;
  rank_delta: number | null;
  title: string;
  summary: string;
  url: string;
  heat: number | null;
  heat_label: string | null;
  duration_minutes: number;
  platform_count: number;
  cross_platform_score: number;
  keyword_groups: string[];
  keywords: string[];
};

type TrendCard = {
  key: string;
  platform: string;
  title: string;
  list_label: string;
  updated_at: string | null;
  error: string;
  items: TrendItem[];
};

type TrendGroup = {
  key: string;
  label: string;
  cards: TrendCard[];
};

type DashboardStats = {
  active_topics: number;
  rising_topics: number;
  cross_platform_topics: number;
  keyword_hit_topics: number;
};

const loading = ref(false);
const refreshingPlatform = ref('');
const errorMessage = ref('');
const updatedAt = ref('');
const query = ref('');
const selectedKeywordGroup = ref('全部');
const groups = ref<TrendGroup[]>([]);
const keywordGroups = ref<string[]>([]);
const expandedCards = ref(new Set<string>());
const stats = ref<DashboardStats>({
  active_topics: 0,
  rising_topics: 0,
  cross_platform_topics: 0,
  keyword_hit_topics: 0,
});

const statCards = computed(() => [
  { label: '当前热点', value: stats.value.active_topics, icon: Flame, tone: 'text-rose-600 bg-rose-50' },
  { label: '正在上升', value: stats.value.rising_topics, icon: TrendingUp, tone: 'text-emerald-600 bg-emerald-50' },
  { label: '跨平台热点', value: stats.value.cross_platform_topics, icon: Layers3, tone: 'text-blue-600 bg-blue-50' },
  { label: '关键词命中', value: stats.value.keyword_hit_topics, icon: Hash, tone: 'text-amber-600 bg-amber-50' },
]);

const filteredGroups = computed(() => {
  const needle = query.value.trim().toLowerCase();

  return groups.value.map(group => ({
    ...group,
    cards: group.cards.map(card => ({
      ...card,
      items: card.items.filter(item => {
        const matchesSearch = !needle
          || `${item.title} ${item.summary} ${item.keywords.join(' ')}`.toLowerCase().includes(needle);
        const matchesKeyword = selectedKeywordGroup.value === '全部'
          || item.keyword_groups.includes(selectedKeywordGroup.value);
        return matchesSearch && matchesKeyword;
      }),
    })).filter(card => card.items.length > 0 || (!needle && selectedKeywordGroup.value === '全部')),
  })).filter(group => group.cards.length > 0);
});

async function loadDashboard(refresh = false, platform = '') {
  if (platform) refreshingPlatform.value = platform;
  else loading.value = true;
  errorMessage.value = '';

  try {
    const response = await axios.get('/user/content-trends', {
      params: {
        refresh: refresh ? 1 : undefined,
        platforms: platform || undefined,
      },
    });
    const data = response.data?.data || {};

    if (platform) {
      const replacement = (data.groups || []).flatMap((group: TrendGroup) => group.cards || [])[0];
      if (replacement) {
        groups.value = groups.value.map(group => ({
          ...group,
          cards: group.cards.map(card => card.key === replacement.key ? replacement : card),
        }));
      }
    } else {
      groups.value = data.groups || [];
      keywordGroups.value = data.keyword_groups || [];
      stats.value = data.stats || stats.value;
      updatedAt.value = data.updated_at || '';
    }
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '热点榜暂时无法读取，请稍后重试。';
  } finally {
    loading.value = false;
    refreshingPlatform.value = '';
  }
}

function visibleItems(card: TrendCard) {
  return expandedCards.value.has(card.key) ? card.items : card.items.slice(0, 7);
}

function toggleCard(cardKey: string) {
  const next = new Set(expandedCards.value);
  if (next.has(cardKey)) next.delete(cardKey);
  else next.add(cardKey);
  expandedCards.value = next;
}

function rankTone(rank: number) {
  if (rank === 1) return 'text-rose-600';
  if (rank === 2) return 'text-orange-500';
  if (rank === 3) return 'text-amber-500';
  return 'text-slate-400';
}

function formatHeat(item: TrendItem) {
  if (item.heat !== null && Number.isFinite(item.heat)) {
    if (item.heat >= 100000000) return `${(item.heat / 100000000).toFixed(1)}亿`;
    if (item.heat >= 10000) return `${(item.heat / 10000).toFixed(item.heat >= 100000 ? 0 : 1)}万`;
    return Math.round(item.heat).toLocaleString();
  }
  return item.heat_label || '';
}

function formatDuration(minutes: number) {
  if (minutes < 1) return '刚上榜';
  if (minutes < 60) return `${minutes}分钟`;
  if (minutes < 1440) return `${Math.floor(minutes / 60)}小时`;
  return `${Math.floor(minutes / 1440)}天`;
}

function formatTime(value: string | null) {
  if (!value) return '等待首次同步';
  const date = new Date(value.replace(' ', 'T'));
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat('zh-CN', {
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);
}

function platformMark(platform: string) {
  const marks: Record<string, string> = {
    douyin: '抖',
    xiaohongshu: '红',
    bilibili: 'B',
    zhihu: '知',
    weibo: '微',
    baidu: '百',
    tieba: '贴',
    sspai: '少',
    toutiao: '头',
    thepaper: '澎',
    '36kr': '36',
    ithome: 'IT',
    juejin: '掘',
    huxiu: '虎',
  };
  return marks[platform] || platform.slice(0, 1).toUpperCase();
}

onMounted(() => loadDashboard());
</script>

<template>
  <main class="min-h-full w-full bg-slate-50/70 px-3 py-4 sm:px-4 lg:px-5">
    <header class="w-full border-b border-slate-200 pb-4">
      <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
        <div>
          <p class="text-xs font-black text-cyan-700">素材中心</p>
          <h1 class="mt-1 text-2xl font-black text-slate-950">热点发现</h1>
          <p class="mt-1.5 text-sm text-slate-500">多平台榜单集中浏览，持续记录排名变化、上榜时长、跨平台热度和关键词命中。</p>
        </div>
        <div class="flex flex-col gap-2 sm:flex-row">
          <label class="relative block min-w-0 sm:w-72">
            <Search :size="16" class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input
              v-model="query"
              class="h-10 w-full rounded-md border border-slate-200 bg-white pl-9 pr-3 text-sm outline-none transition focus:border-cyan-500 focus:ring-2 focus:ring-cyan-100"
              placeholder="搜索热点或关键词"
            />
          </label>
          <button
            class="inline-flex h-10 items-center justify-center gap-2 rounded-md bg-slate-950 px-4 text-sm font-bold text-white disabled:cursor-not-allowed disabled:bg-slate-300"
            :disabled="loading"
            @click="loadDashboard(true)"
          >
            <RefreshCw :size="16" :class="loading ? 'animate-spin' : ''" />
            刷新全部榜单
          </button>
        </div>
      </div>

      <div class="mt-4 flex flex-col gap-3 2xl:flex-row 2xl:items-center 2xl:justify-between">
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
          <div v-for="item in statCards" :key="item.label" class="flex min-w-32 items-center gap-3 rounded-md border border-slate-200 bg-white px-3 py-2.5">
            <span class="grid size-8 place-items-center rounded-md" :class="item.tone"><component :is="item.icon" :size="16" /></span>
            <div><div class="text-lg font-black leading-none text-slate-950">{{ item.value }}</div><div class="mt-1 text-[11px] text-slate-500">{{ item.label }}</div></div>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button
            v-for="tag in ['全部', ...keywordGroups]"
            :key="tag"
            class="rounded-full px-3 py-1.5 text-xs font-bold transition"
            :class="selectedKeywordGroup === tag ? 'bg-cyan-600 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:ring-cyan-300'"
            @click="selectedKeywordGroup = tag"
          >
            {{ tag }}
          </button>
        </div>
      </div>
    </header>

    <div v-if="errorMessage" class="mt-4 w-full rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700">
      {{ errorMessage }}
    </div>

    <section
      v-if="loading && !groups.length"
      class="mt-4 grid w-full gap-3 [grid-template-columns:repeat(auto-fit,minmax(330px,1fr))]"
    >
      <div v-for="index in 8" :key="index" class="h-[390px] animate-pulse rounded-md border border-slate-200 bg-white">
        <div class="h-12 border-b border-slate-100 bg-slate-50" />
      </div>
    </section>

    <section v-else class="mt-5 w-full space-y-6">
      <section v-for="group in filteredGroups" :key="group.key">
        <div class="mb-2.5 flex items-center justify-between">
          <h2 class="text-sm font-black text-slate-700">{{ group.label }}</h2>
          <span v-if="updatedAt" class="text-[11px] text-slate-400">最近更新 {{ formatTime(updatedAt) }}</span>
        </div>

        <div class="grid w-full items-start gap-3 [grid-template-columns:repeat(auto-fit,minmax(330px,1fr))]">
          <article v-for="card in group.cards" :key="card.key" class="overflow-hidden rounded-md border border-slate-200 bg-white shadow-sm">
            <header class="flex h-12 items-center justify-between border-b border-slate-100 px-3.5">
              <div class="flex min-w-0 items-center gap-2">
                <span class="grid size-7 shrink-0 place-items-center rounded-md bg-slate-950 text-[10px] font-black text-white">{{ platformMark(card.platform) }}</span>
                <h3 class="truncate text-sm font-black text-slate-950">{{ card.title }}</h3>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs font-bold text-slate-500">{{ card.list_label }}</span>
                <button
                  class="grid size-7 place-items-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-cyan-700 disabled:cursor-not-allowed"
                  :disabled="refreshingPlatform === card.platform"
                  title="刷新这个榜单"
                  @click="loadDashboard(true, card.platform)"
                >
                  <RefreshCw :size="14" :class="refreshingPlatform === card.platform ? 'animate-spin' : ''" />
                </button>
              </div>
            </header>

            <div v-if="card.error && !card.items.length" class="grid min-h-64 place-items-center px-6 text-center">
              <div>
                <Flame :size="24" class="mx-auto text-amber-500" />
                <p class="mt-3 text-xs leading-5 text-slate-500">{{ card.error }}</p>
                <button class="mt-3 text-xs font-black text-cyan-700" @click="loadDashboard(true, card.platform)">重新读取</button>
              </div>
            </div>

            <ol v-else class="min-h-64 divide-y divide-slate-100 px-3">
              <li v-for="item in visibleItems(card)" :key="item.id" class="group py-2.5">
                <div class="flex items-start gap-2">
                  <span class="w-5 shrink-0 pt-0.5 text-center text-sm font-black" :class="rankTone(item.rank)">{{ item.rank }}</span>
                  <div class="min-w-0 flex-1">
                    <a
                      v-if="item.url"
                      :href="item.url"
                      target="_blank"
                      rel="noopener"
                      class="line-clamp-2 text-[13px] font-medium leading-5 text-slate-800 transition hover:text-cyan-700"
                    >
                      {{ item.title }}
                    </a>
                    <p v-else class="line-clamp-2 text-[13px] font-medium leading-5 text-slate-800">{{ item.title }}</p>
                    <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[10px] text-slate-400">
                      <span v-if="item.rank_delta && item.rank_delta > 0" class="inline-flex items-center font-bold text-emerald-600"><ArrowUp :size="10" />{{ item.rank_delta }}</span>
                      <span v-else-if="item.rank_delta && item.rank_delta < 0" class="inline-flex items-center font-bold text-rose-500"><ArrowDown :size="10" />{{ Math.abs(item.rank_delta) }}</span>
                      <span class="inline-flex items-center gap-0.5"><Clock3 :size="10" />{{ formatDuration(item.duration_minutes) }}</span>
                      <span v-if="item.platform_count > 1" class="font-bold text-blue-600">{{ item.platform_count }}个平台</span>
                      <span v-if="item.keyword_groups.length" class="max-w-24 truncate font-bold text-amber-600">{{ item.keyword_groups[0] }}</span>
                    </div>
                  </div>
                  <div v-if="formatHeat(item)" class="max-w-16 shrink-0 pt-0.5 text-right text-[10px] font-bold text-slate-400">{{ formatHeat(item) }}</div>
                </div>
              </li>
            </ol>

            <footer class="flex h-10 items-center justify-between border-t border-slate-100 px-3.5 text-[11px] text-slate-400">
              <span>{{ formatTime(card.updated_at) }}</span>
              <button v-if="card.items.length > 7" class="inline-flex items-center gap-1 font-bold text-slate-500 hover:text-cyan-700" @click="toggleCard(card.key)">
                {{ expandedCards.has(card.key) ? '收起' : `查看全部 ${card.items.length}` }}
                <ExternalLink :size="11" />
              </button>
            </footer>
          </article>
        </div>
      </section>

      <div v-if="!filteredGroups.length" class="grid min-h-64 place-items-center rounded-md border border-dashed border-slate-300 bg-white text-sm text-slate-500">
        当前筛选条件下没有匹配的热点。
      </div>
    </section>
  </main>
</template>
