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
const internalBrand = window.__INTERNAL_BRAND__ === true;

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
const shareLink = computed(() => Account.info.share_link || '');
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
  <div class="dashboard">
    <header class="page-heading"><div><span class="eyebrow">YOUR CREATIVE SPACE</span><h1>工作台</h1><p>{{ internalBrand ? '诺盾AI工作台' : '鲸贝新媒体运营工作台' }}</p></div></header>
    <section class="welcome"><div><span class="eyebrow">WELCOME BACK</span><h2>欢迎回来，开始今天的创作</h2><p>在这里管理素材、内容与创作任务。</p></div><button class="primary" @click="router.push('/ai/workflow')">开始创作 <ArrowRight :size="16" /></button></section>
    <section class="metrics" aria-label="账户概况">
      <div><span>账户余额</span><strong>¥ {{ balance.toLocaleString() }}</strong><button v-if="!internalBrand" @click="router.push('/ai/workflow/recharge')">账户管理 →</button></div>
      <div><span>今日消耗</span><strong>¥ {{ todayCost.toLocaleString() }}</strong><small>最近记录估算</small></div>
      <div><span>本月消耗</span><strong>¥ {{ monthCost.toLocaleString() }}</strong><small>最近记录估算</small></div>
      <div v-if="!internalBrand"><span>邀请奖励</span><strong>¥ {{ referralReward.toFixed(2) }}</strong><small>累计推荐奖励</small></div>
    </section>
    <section class="section"><div class="section-heading"><h2>常用入口</h2></div><div class="actions"><button v-for="action in quickActions" :key="action.title" class="action" @click="router.push(action.route)"><Sparkles :size="17"/><b>{{ action.title }}</b><span>{{ action.desc }}</span></button></div></section>
    <div class="columns"><section class="section"><div class="section-heading"><h2>最近生成</h2><button @click="router.push('/ai/records')">查看记录 →</button></div><div class="panel records"><p v-if="loading" class="empty">加载中…</p><p v-else-if="records.length === 0" class="empty">暂无生成记录</p><button v-for="record in records.slice(0, 5)" v-else :key="record.id" class="record" @click="router.push('/ai/records')"><span class="record-name">{{ record.model_name }}</span><span>{{ statusText(record.status) }}</span><span>{{ formatTime(record.time) }}</span><span>-{{ record.cost || 0 }}</span></button></div></section>
    <section v-if="!internalBrand" class="section"><div class="section-heading"><h2>邀请与分享</h2></div><div class="panel invite"><h3>邀请朋友使用，充值成功奖励 2 元余额</h3><p>当前累计推荐奖励：{{ referralReward.toFixed(2) }} 元</p><p class="share-link">{{ shareLink || '暂无分享链接' }}</p><button :disabled="!shareLink" @click="copyShareLink">{{ copied ? '已复制' : '复制邀请链接' }}</button></div></section></div>
    <section class="next"><span>先完善产品资产，再进入私域、半公域、公域内容生产。</span><button @click="router.push('/assets/product')">完善产品资产 →</button></section>
  </div>
</template>

<style scoped>
.dashboard{padding:26px 28px 48px;color:#29273e}.page-heading{margin-bottom:18px}.page-heading h1{font-size:23px;line-height:1.3;font-weight:600;margin:6px 0}.page-heading p,.welcome p{font-size:13px;color:#777387;margin:0}.eyebrow{font-size:10px;letter-spacing:.16em;color:#947a90}.welcome{min-height:112px;display:flex;align-items:center;justify-content:space-between;gap:18px;padding:20px 24px;background:linear-gradient(110deg,#fff0f6,#f4effc);border:1px solid #f2dfeb;border-radius:8px}.welcome h2{font-size:17px;font-weight:600;margin:5px 0}.primary{display:flex;align-items:center;gap:10px;background:#d43278;color:white;border:0;border-radius:6px;padding:9px 14px;white-space:nowrap}.metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));margin-top:14px;border:1px solid #eceaf0;border-radius:8px;background:white}.metrics>div{padding:15px 20px;min-width:0}.metrics>div+div{border-left:1px solid #f0eef3}.metrics span,.metrics small{display:block;font-size:12px;color:#777387}.metrics strong{display:block;font-size:20px;font-weight:500;margin:6px 0}.metrics button,.section-heading button,.next button{color:#c72c6d;font-size:12px}.section{margin-top:22px;min-width:0}.section-heading{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px}.section-heading h2{font-weight:600;font-size:15px}.actions{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.action{text-align:left;min-width:0;min-height:92px;background:white;border:1px solid #eceaf0;border-radius:8px;padding:14px 17px;transition:border-color .16s,transform .16s}.action:hover{border-color:#d8b3d0;transform:translateY(-2px)}.action svg{color:#6556bb}.action b,.action span{display:block}.action b{font-size:14px;margin:6px 0 2px;font-weight:600}.action span{font-size:12px;color:#777387}.columns{display:grid;grid-template-columns:1.7fr 1fr;gap:12px}.panel{background:white;border:1px solid #eceaf0;border-radius:8px}.record{display:grid;grid-template-columns:1.5fr .8fr 1fr auto;gap:10px;width:100%;padding:13px 18px;text-align:left;font-size:12px;color:#777387;border-bottom:1px solid #f1eff4}.record:last-child{border:0}.record:hover{background:#faf7fa}.record-name{color:#514e65;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.empty{padding:24px;text-align:center;color:#777387;font-size:13px}.invite{padding:18px}.invite h3{font-size:14px;font-weight:600}.invite p{font-size:12px;color:#777387;margin:9px 0}.share-link{overflow-wrap:anywhere}.invite button{border:1px solid #ead9e5;color:#b62d6a;border-radius:6px;padding:7px 12px;font-size:12px}.invite button:disabled{opacity:.5}.next{display:flex;justify-content:space-between;gap:12px;padding:18px 0;color:#777387;font-size:12px}button:focus-visible{outline:2px solid #6556bb;outline-offset:2px}@media(max-width:1023px){.dashboard{padding:22px}}@media(max-width:700px){.dashboard{padding:18px 16px}.metrics,.actions{grid-template-columns:repeat(2,minmax(0,1fr))}.metrics>div:nth-child(3){border-left:0;border-top:1px solid #f0eef3}.metrics>div:nth-child(4){border-top:1px solid #f0eef3}.columns{grid-template-columns:1fr}.record{grid-template-columns:1fr auto}.record span:nth-child(3){display:none}.welcome{padding:16px}.next{flex-direction:column}.next button{text-align:left}}@media(prefers-reduced-motion:reduce){.action{transition:none}}
</style>

<style scoped>
.dashboard { color: #191a24; }
.page-heading h1 { font-size: 25px; font-weight: 750; color: #17171c; }
.page-heading p, .welcome p { color: #555765; font-weight: 500; }
.eyebrow { color: #746276; font-weight: 600; }
.welcome { background: #fff7fa; border-color: #efc4d4; }
.welcome h2 { color: #20202a; font-weight: 700; }
.primary { background: #d51455; font-weight: 650; }
.metrics, .panel, .action { border-color: #d9d9e0; box-shadow: 0 1px 3px rgb(20 20 40 / 7%); }
.metrics span, .metrics small, .action span, .record, .invite p, .next { color: #555765; }
.metrics strong { color: #17171c; font-weight: 700; font-size: 22px; }
.section-heading h2, .action b, .invite h3 { color: #1f2028; font-weight: 700; }
.action svg { color: #5547b1; stroke-width: 2.2; }
.record-name { color: #333541; font-weight: 600; }
</style>
