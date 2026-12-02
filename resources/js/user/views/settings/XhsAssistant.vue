<script setup lang="ts">
import axios from 'axios';
import InternalAssistantDownload from '../../components/InternalAssistantDownload.vue';
import { CheckCircle2, Clipboard, ExternalLink, KeyRound, RefreshCw, Wallet } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';

type Subscription = {
  active: boolean;
  expires_at?: string | null;
  price: number;
  duration_days: number;
};

const router = useRouter();
const subscription = ref<Subscription>({
  active: false,
  expires_at: null,
  price: 15,
  duration_days: 30,
});
const balance = ref(0);
const authorizationKey = ref('');
const platformUrl = ref(location.origin);
const loading = ref(false);
const notice = ref('');

const expiryText = computed(() => {
  if (!subscription.value.expires_at) return '尚未开通';
  return new Date(subscription.value.expires_at).toLocaleString();
});

const showNotice = (message: string) => {
  notice.value = message;
  window.setTimeout(() => {
    if (notice.value === message) notice.value = '';
  }, 2400);
};

const loadData = async () => {
  loading.value = true;
  try {
    const [subscriptionResponse, keyResponse] = await Promise.all([
      axios.get('/user/xhs-assistant/subscription'),
      axios.get('/user/api-keys'),
    ]);
    subscription.value = subscriptionResponse.data.data;
    balance.value = Number(keyResponse.data.data.limit?.balance || 0);
  } finally {
    loading.value = false;
  }
};

const purchase = async () => {
  const action = subscription.value.active ? '续费' : '开通';
  if (!confirm(`确认使用账户余额 ${subscription.value.price} 元${action}小红书助手吗？`)) return;

  loading.value = true;
  try {
    const response = await axios.post('/user/xhs-assistant/subscription');
    subscription.value = response.data.data;
    await loadData();
    showNotice(`${action}成功`);
  } catch (error: any) {
    alert(error?.response?.data?.message || '开通失败，请稍后重试');
  } finally {
    loading.value = false;
  }
};

const issueAuthorization = async () => {
  try {
    const response = await axios.post('/user/xhs-assistant/authorization');
    authorizationKey.value = response.data.data.authorization_key;
    platformUrl.value = response.data.data.platform_url || location.origin;
    showNotice('专用授权码已准备好');
  } catch (error: any) {
    alert(error?.response?.data?.error?.message || '请先开通小红书助手会员');
  }
};

const copyAuthorization = async () => {
  await navigator.clipboard.writeText(authorizationKey.value);
  showNotice('专用授权码已复制');
};

onMounted(loadData);
</script>

<template>
  <div class="mx-auto w-full max-w-6xl p-4 md:p-8">
    <InternalAssistantDownload product="xhs" />
    <div v-if="notice" class="fixed right-6 top-6 z-50 rounded-lg bg-slate-950 px-4 py-3 text-sm font-bold text-white shadow-xl">
      {{ notice }}
    </div>

    <header class="mb-7 flex flex-col gap-4 border-b border-slate-200 pb-6 md:flex-row md:items-end md:justify-between">
      <div>
        <h1 class="text-2xl font-black text-slate-950">小红书助手</h1>
        <p class="mt-1 text-sm text-slate-500">手机号登录网站开通会员，本地插件使用专用授权码连接。</p>
      </div>
      <button
        class="inline-flex items-center justify-center gap-2 rounded-lg bg-slate-950 px-4 py-3 text-sm font-bold text-white disabled:opacity-50"
        :disabled="loading"
        @click="purchase"
      >
        <RefreshCw v-if="subscription.active" :size="17" />
        <CheckCircle2 v-else :size="17" />
        {{ subscription.active ? '续费 30 天' : '立即开通' }}
      </button>
    </header>

    <section class="grid gap-px overflow-hidden rounded-lg border border-slate-200 bg-slate-200 md:grid-cols-3">
      <div class="bg-white p-5">
        <div class="text-xs font-bold text-slate-400">会员状态</div>
        <div class="mt-2 text-xl font-black" :class="subscription.active ? 'text-emerald-600' : 'text-slate-500'">
          {{ subscription.active ? '使用中' : '未开通' }}
        </div>
      </div>
      <div class="bg-white p-5">
        <div class="text-xs font-bold text-slate-400">月费</div>
        <div class="mt-2 text-xl font-black text-slate-950">¥{{ subscription.price }}</div>
      </div>
      <div class="bg-white p-5">
        <div class="text-xs font-bold text-slate-400">账户余额</div>
        <div class="mt-2 flex items-center gap-2 text-xl font-black text-slate-950">
          <Wallet :size="19" /> ¥{{ balance.toFixed(2) }}
        </div>
      </div>
    </section>

    <section class="mt-6 border-y border-slate-200 bg-white py-6">
      <div class="flex flex-col gap-5 md:flex-row md:items-center md:justify-between">
        <div>
          <div class="text-sm font-black text-slate-900">有效期</div>
          <div class="mt-1 text-sm text-slate-500">{{ expiryText }}</div>
          <p class="mt-3 max-w-2xl text-sm leading-6 text-slate-600">
            会员有效期内可使用本地采集、草稿管理和发布辅助。AI 改写、图片分析与图片二创经过平台处理，并按实际调用从账户余额中扣费。
          </p>
        </div>
        <button class="shrink-0 rounded-lg border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700" @click="router.push('/ai/workflow/recharge')">
          充值账户
        </button>
      </div>
    </section>

    <section class="mt-6 rounded-lg border border-slate-200 bg-white p-5">
      <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
          <div class="flex items-center gap-2 font-black text-slate-900">
            <KeyRound :size="18" class="text-cyan-700" /> 插件专用授权
          </div>
          <p class="mt-2 text-sm text-slate-500">授权码仅用于小红书助手。停用或重新生成后，旧授权会立即失效。</p>
        </div>
        <button
          class="inline-flex items-center justify-center gap-2 rounded-lg bg-cyan-700 px-4 py-3 text-sm font-bold text-white disabled:opacity-40"
          :disabled="!subscription.active"
          @click="issueAuthorization"
        >
          <KeyRound :size="17" /> 获取专用授权码
        </button>
      </div>

      <div v-if="authorizationKey" class="mt-5 grid gap-3 border-t border-slate-100 pt-5">
        <div class="text-xs font-bold text-slate-400">平台地址</div>
        <div class="break-all rounded-lg bg-slate-50 p-3 font-mono text-sm text-slate-700">{{ platformUrl }}</div>
        <div class="text-xs font-bold text-slate-400">专用授权码</div>
        <div class="flex flex-col gap-3 md:flex-row">
          <div class="min-w-0 flex-1 break-all rounded-lg bg-slate-50 p-3 font-mono text-sm text-slate-700">{{ authorizationKey }}</div>
          <button class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-200 px-4 py-3 text-sm font-bold" @click="copyAuthorization">
            <Clipboard :size="17" /> 复制授权码
          </button>
        </div>
      </div>
    </section>

    <a
      class="mt-5 inline-flex items-center gap-2 text-sm font-bold text-cyan-700"
      href="http://127.0.0.1:8798"
      target="_blank"
      rel="noreferrer"
    >
      打开本地小红书草稿台 <ExternalLink :size="15" />
    </a>
  </div>
</template>
