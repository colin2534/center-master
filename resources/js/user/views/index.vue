<script setup lang="ts">
import axios from 'axios';
import {
  ArrowRight,
  BarChart3,
  Coins,
  Copy,
  FileClock,
  PiggyBank,
  Plus,
  Sparkles,
  Wallet,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { Account } from '@/user/account';

type WorkflowRecord = {
  id: number;
  model_name: string;
  status: number;
  cost: number;
  time: string;
};

const router = useRouter();
const records = ref<WorkflowRecord[]>([]);
const loading = ref(false);
const copied = ref(false);

const balance = computed(() => Number(Account.info.wallet?.balance || 0));
const shareLink = computed(() => Account.info.share_link || `${window.location.origin}/user#/account/login?share=${Account.info.user_id || ''}`);
const referralReward = computed(() => Number(Account.info.referral_reward_total || 0));
const completedRecords = computed(() => records.value.filter((record) => record.status === 2));
const totalRecentCost = computed(() => completedRecords.value.reduce((sum, record) => sum + Number(record.cost || 0), 0));
const todayCost = computed(() => {
  const today = new Date().toDateString();
  return completedRecords.value
    .filter((record) => new Date(record.time).toDateString() === today)
    .reduce((sum, record) => sum + Number(record.cost || 0), 0);
});
const monthCost = computed(() => {
  const now = new Date();
  return completedRecords.value
    .filter((record) => {
      const date = new Date(record.time);
      return date.getFullYear() === now.getFullYear() && date.getMonth() === now.getMonth();
    })
    .reduce((sum, record) => sum + Number(record.cost || 0), 0);
});
const usageRate = computed(() => {
  const total = balance.value + totalRecentCost.value;
  if (!total) return 0;
  return Math.min(100, Math.round((totalRecentCost.value / total) * 100));
});

const quickActions = [
  { title: '产品资产', desc: '清洗产品信息与核心母题', route: '/assets/product' },
  { title: '朋友圈', desc: '生成私域信任与转化文案', route: '/ai/workflow?type=private_domain_moments' },
  { title: '小红书', desc: '生成公域种草图文', route: '/ai/workflow?type=xiaohongshu_bomb' },
  { title: '公众号', desc: '生成半公域长文内容', route: '/ai/workflow?type=half_public_wechat' },
];

const formatTime = (time: string) => {
  if (!time) return '';
  const date = new Date(time);
  if (Number.isNaN(date.getTime())) return time;
  return `${date.getMonth() + 1}/${date.getDate()} ${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
};

const statusText = (status: number) => {
  if (status === 2) return '成功';
  if (status === 1) return '生成中';
  if (status === -1) return '失败';
  return '未知';
};

const fetchRecords = async () => {
  loading.value = true;
  try {
    const res = await axios.get('/user/ai/workflow/records?page=1');
    if (res.data?.code === 200) {
      records.value = res.data.data?.data || [];
    }
  } finally {
    loading.value = false;
  }
};

const copyShareLink = async () => {
  if (!shareLink.value) return;
  await navigator.clipboard.writeText(shareLink.value);
  copied.value = true;
  window.setTimeout(() => {
    copied.value = false;
  }, 1600);
};

onMounted(fetchRecords);
</script>

<template>
  <div class="mx-auto max-w-7xl space-y-6 px-4 py-4 sm:px-6 lg:px-8 lg:py-8">
    <section class="overflow-hidden rounded-3xl bg-slate-950 text-white">
      <div class="grid gap-6 p-6 lg:grid-cols-[1.35fr_0.65fr] lg:p-8">
        <div class="space-y-6">
          <div>
            <p class="text-sm font-semibold text-cyan-200">鲸贝新媒体运营工作台</p>
            <h1 class="mt-2 text-2xl font-black tracking-normal sm:text-4xl">
              {{ Account.info.nick_name || '运营伙伴' }}，今天从一个高质量选题开始。
            </h1>
          </div>

          <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-2xl bg-white/10 p-4">
              <div class="flex items-center gap-2 text-sm text-slate-300">
                <Wallet :size="16" /> 当前余额
              </div>
              <div class="mt-2 text-2xl font-black">{{ balance.toLocaleString() }}</div>
              <div class="text-xs text-slate-400">账户余额</div>
            </div>
            <div class="rounded-2xl bg-white/10 p-4">
              <div class="flex items-center gap-2 text-sm text-slate-300">
                <BarChart3 :size="16" /> 今日消耗
              </div>
              <div class="mt-2 text-2xl font-black">{{ todayCost.toLocaleString() }}</div>
              <div class="text-xs text-slate-400">最近记录估算</div>
            </div>
            <div class="rounded-2xl bg-white/10 p-4">
              <div class="flex items-center gap-2 text-sm text-slate-300">
                <FileClock :size="16" /> 本月消耗
              </div>
              <div class="mt-2 text-2xl font-black">{{ monthCost.toLocaleString() }}</div>
              <div class="text-xs text-slate-400">最近记录估算</div>
            </div>
          </div>
        </div>

        <div class="rounded-3xl bg-white p-5 text-slate-900">
          <div class="flex items-center justify-between">
            <div>
              <div class="text-sm font-bold text-slate-500">消耗仪表盘</div>
              <div class="mt-1 text-3xl font-black">{{ usageRate }}%</div>
            </div>
            <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-cyan-50 text-cyan-600">
              <Coins :size="28" />
            </div>
          </div>
          <div class="mt-5 h-3 overflow-hidden rounded-full bg-slate-100">
            <div class="h-full rounded-full bg-cyan-500 transition-all" :style="{ width: usageRate + '%' }"></div>
          </div>
          <button
            class="mt-6 flex w-full items-center justify-center gap-2 rounded-2xl bg-slate-950 px-4 py-3 text-sm font-bold text-white transition hover:bg-slate-800"
            @click="router.push('/ai/workflow/recharge')"
          >
            <PiggyBank :size="18" /> 立即充值
          </button>
        </div>
      </div>
    </section>

    <section class="rounded-3xl border border-amber-100 bg-white p-5 shadow-sm sm:p-6">
      <div class="grid gap-4 lg:grid-cols-[1fr_auto] lg:items-center">
        <div>
          <div class="text-sm font-bold text-amber-600">专属分享链接</div>
          <h2 class="mt-1 text-xl font-black text-slate-900">邀请朋友使用，充值成功奖励 2 元余额</h2>
          <div class="mt-3 break-all rounded-2xl bg-slate-50 px-4 py-3 font-mono text-sm text-slate-700">
            {{ shareLink }}
          </div>
          <div class="mt-2 text-sm text-slate-500">当前累计推荐奖励：{{ referralReward.toFixed(2) }} 元</div>
        </div>
        <button
          class="inline-flex items-center justify-center gap-2 rounded-2xl bg-amber-500 px-5 py-3 text-sm font-bold text-white transition hover:bg-amber-600"
          @click="copyShareLink"
        >
          <Copy :size="18" /> {{ copied ? '已复制' : '复制链接' }}
        </button>
      </div>
    </section>

    <section class="grid gap-6 lg:grid-cols-[1fr_0.75fr]">
      <div class="rounded-3xl border border-slate-100 bg-white p-5 shadow-sm sm:p-6">
        <div class="mb-5 flex items-center justify-between">
          <div>
            <h2 class="text-xl font-black text-slate-900">常用入口</h2>
            <p class="mt-1 text-sm text-slate-500">围绕产品资产、渠道内容和27支点策略快速开始。</p>
          </div>
          <Sparkles class="text-cyan-500" :size="24" />
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <button
            v-for="action in quickActions"
            :key="action.title"
            class="group rounded-2xl border border-slate-100 p-4 text-left transition hover:border-cyan-200 hover:bg-cyan-50/50"
            @click="router.push(action.route)"
          >
            <div class="flex items-center justify-between gap-3">
              <div>
                <div class="font-bold text-slate-900">{{ action.title }}</div>
                <div class="mt-1 text-sm text-slate-500">{{ action.desc }}</div>
              </div>
              <ArrowRight class="shrink-0 text-slate-300 transition group-hover:translate-x-1 group-hover:text-cyan-600" :size="18" />
            </div>
          </button>
        </div>
      </div>

      <div class="rounded-3xl border border-slate-100 bg-white p-5 shadow-sm sm:p-6">
        <div class="mb-5 flex items-center justify-between">
          <div>
            <h2 class="text-xl font-black text-slate-900">最近生成</h2>
            <p class="mt-1 text-sm text-slate-500">查看最近内容和余额消耗。</p>
          </div>
          <button class="text-sm font-bold text-cyan-600" @click="router.push('/ai/records')">全部记录</button>
        </div>

        <div v-if="loading" class="space-y-3">
          <div v-for="i in 3" :key="i" class="h-16 animate-pulse rounded-2xl bg-slate-100"></div>
        </div>
        <div v-else-if="records.length === 0" class="rounded-2xl bg-slate-50 p-6 text-center text-sm text-slate-500">
          暂无生成记录
        </div>
        <div v-else class="space-y-3">
          <button
            v-for="record in records.slice(0, 5)"
            :key="record.id"
            class="flex w-full items-center justify-between gap-4 rounded-2xl bg-slate-50 p-4 text-left transition hover:bg-cyan-50"
            @click="router.push({ name: 'AiRecordDetail', query: { id: record.id } })"
          >
            <div class="min-w-0">
              <div class="truncate font-bold text-slate-800">{{ record.model_name }}</div>
              <div class="mt-1 text-xs text-slate-500">{{ formatTime(record.time) }} · {{ statusText(record.status) }}</div>
            </div>
            <div class="shrink-0 text-sm font-black text-amber-500">-{{ record.cost || 0 }}</div>
          </button>
        </div>
      </div>
    </section>

    <section class="rounded-3xl border border-dashed border-cyan-200 bg-cyan-50/60 p-5 sm:p-6">
      <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="text-lg font-black text-slate-900">下一步建议</h2>
          <p class="mt-1 text-sm text-slate-600">先完善产品资产，再进入私域、半公域、公域内容生产。</p>
        </div>
        <button
          class="inline-flex items-center justify-center gap-2 rounded-2xl bg-cyan-600 px-5 py-3 text-sm font-bold text-white transition hover:bg-cyan-700"
          @click="router.push('/assets/product')"
        >
          <Plus :size="18" /> 完善产品资产
        </button>
      </div>
    </section>
  </div>
</template>
