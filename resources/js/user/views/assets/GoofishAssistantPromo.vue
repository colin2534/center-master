<script setup lang="ts">
import axios from 'axios';
import InternalAssistantDownload from '../../components/InternalAssistantDownload.vue';
import { Download, FilePenLine, FolderLock, Image, KeyRound, RefreshCw, Search, Wallet } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';

type Subscription = { active: boolean; expires_at: string | null; price: number; duration_days: number };
type Device = { id: number; name: string; active: boolean; last_used_at: string | null };
const router = useRouter();
const route = useRoute();
const subscription = ref<Subscription | null>(null);
const balance = ref<number | null>(null);
const devices = ref<Device[]>([]);
const loading = ref(false);
const buying = ref(false);
const authorizing = ref(false);
const revoking = ref<number | null>(null);
const notice = ref('');
const error = ref('');
const accountError = ref('');
const deviceError = ref('');
const code = ref(typeof route.query.code === 'string' ? route.query.code.toUpperCase() : '');
const pluginConnection = route.query.connect === '1';
const expiryText = computed(() => subscription.value?.expires_at ? new Date(subscription.value.expires_at).toLocaleString() : '尚未开通');
const canAuthorize = computed(() => subscription.value?.active && code.value.trim().length === 8 && !authorizing.value && !loading.value && !buying.value);
const money = (value: number) => Number(value).toFixed(2);
const failureMessage = (e: any, fallback: string) => e?.response?.data?.message || e?.response?.data?.error?.message || fallback;

async function load() {
  loading.value = true;
  error.value = '';
  accountError.value = '';
  deviceError.value = '';
  const results = await Promise.allSettled([
    axios.get('/user/goofish-assistant/subscription'),
    axios.get('/user/api-keys'),
    axios.get('/user/goofish-assistant/devices'),
  ]);
  if (results[0].status === 'fulfilled' && results[0].value.data.status === 'success') {
    subscription.value = results[0].value.data.data;
  } else {
    error.value = '会员状态加载失败，请刷新重试。';
  }
  if (results[1].status === 'fulfilled' && results[1].value.data.status === 'success') {
    balance.value = Number(results[1].value.data.data.limit?.balance ?? 0);
  } else {
    balance.value = null;
    accountError.value = '余额暂时无法读取，请刷新后再开通。';
  }
  if (results[2].status === 'fulfilled' && results[2].value.data.status === 'success') {
    devices.value = results[2].value.data.data;
  } else {
    deviceError.value = '设备列表加载失败，请刷新重试。';
  }
  loading.value = false;
}

async function purchase() {
  if (!subscription.value || buying.value || loading.value || error.value || balance.value === null) return;
  const { price, duration_days, active } = subscription.value;
  if (balance.value < price) {
    notice.value = '余额不足，请先充值，然后返回本页开通。';
    return;
  }
  if (!window.confirm(`确认从账户余额扣除 ${money(price)} 元${active ? '续费' : '开通'}闲鱼助手 ${duration_days} 天？${active ? '有效期将在当前到期日后顺延。' : ''}`)) return;
  buying.value = true;
  notice.value = '';
  try {
    const response = await axios.post('/user/goofish-assistant/subscription');
    if (response.data.status !== 'success') throw new Error('开通失败');
    subscription.value = response.data.data;
    notice.value = code.value ? '会员已开通，点击下方“授权当前插件”即可连接。' : `${active ? '续费' : '开通'}成功。请打开本地闲鱼插件登录，或在下方填写设备授权码。`;
    await load();
    buying.value = false;
    if (pluginConnection && code.value && subscription.value?.active) await authorize();
  } catch (e: any) {
    notice.value = failureMessage(e, '开通未完成，请刷新会员状态后再尝试。');
  } finally {
    buying.value = false;
  }
}

async function authorize() {
  if (!canAuthorize.value) return;
  authorizing.value = true;
  notice.value = '';
  try {
    const response = await axios.post('/user/goofish-assistant/device-authorizations', { code: code.value.trim().toUpperCase() });
    if (response.data.status !== 'success') throw new Error('授权失败');
    notice.value = '授权成功，返回本地闲鱼插件即可使用。';
    code.value = '';
    await load();
  } catch (e: any) {
    notice.value = failureMessage(e, '授权码不存在或已过期，请在插件重新登录并获取新授权码。');
  } finally {
    authorizing.value = false;
  }
}

async function revoke(device: Device) {
  if (revoking.value !== null || !window.confirm(`确认取消“${device.name}”的设备授权？该设备需要重新登录。`)) return;
  revoking.value = device.id;
  try {
    await axios.delete(`/user/goofish-assistant/devices/${device.id}`);
    notice.value = '设备授权已取消。';
    await load();
  } catch (e: any) {
    notice.value = failureMessage(e, '取消授权失败，请稍后重试。');
  } finally {
    revoking.value = null;
  }
}

async function requestDownload() {
  try {
    await navigator.clipboard.writeText('你好，我想使用鲸贝闲鱼助手，请发送插件下载包和安装说明。');
    notice.value = '索取下载包的话术已复制，请发送给管理员。';
  } catch {
    notice.value = '请联系管理员索取闲鱼助手下载包和安装说明。';
  }
}

const features = [
  { icon: Search, title: '商品素材采集', text: '在闲鱼页面整理商品文案与图片，为后续编辑准备素材。' },
  { icon: FolderLock, title: '本地素材与草稿', text: '素材和草稿留在自己的电脑，便于筛选、整理与持续复用。' },
  { icon: FilePenLine, title: 'AI 文案改写', text: '结合商品信息调整标题与详情文案，减少重复编辑。' },
  { icon: Image, title: '图片二创', text: '对参考商品图片进行编辑与二次创作，结果用于自己的草稿。' },
];
onMounted(async () => {
  await load();
  if (pluginConnection && canAuthorize.value && !error.value) await authorize();
});
</script>

<template>
  <div class="min-h-full bg-[#f3f8f9] text-[#102a31]">
    <div class="mx-auto max-w-[1480px] space-y-6 p-5 lg:p-8">
      <InternalAssistantDownload product="goofish" />
      <div v-if="notice" role="status" aria-live="polite" class="rounded-md border border-cyan-200 bg-[#d9f0f2] p-4 text-sm">{{ notice }}</div>
      <section class="grid gap-6 border-b border-slate-200 pb-6 lg:grid-cols-[1.1fr_1fr]">
        <div>
          <span class="text-sm font-bold text-[#087f8c]">本地插件 · 采集、整理与二创</span>
          <h1 class="mt-3 text-[28px] font-bold">闲鱼助手</h1>
          <p class="mt-3 max-w-2xl text-sm leading-7 text-[#60767b]">把商品素材采集、文案改写与图片二创放进一条本地流程。网站账户统一管理会员与 AI 消费，素材保存在自己的电脑。</p>
          <div class="mt-5 flex flex-wrap gap-3">
            <button class="inline-flex items-center gap-2 rounded-md border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold" @click="requestDownload"><Download :size="17" />索取插件下载包</button>
            <button class="inline-flex items-center gap-2 rounded-md border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold" @click="router.push('/ai/workflow?type=public_domain_xianyu_rewrite')"><FilePenLine :size="17" />网页文案改写</button>
          </div>
        </div>
        <div class="rounded-lg border border-slate-200 bg-white p-5">
          <div class="flex items-center justify-between gap-3"><h2 class="text-lg font-bold">会员与授权</h2><button aria-label="刷新会员与设备状态" class="inline-flex items-center gap-1 text-sm text-[#087f8c] disabled:opacity-50" :disabled="loading || buying || authorizing || revoking !== null" @click="load"><RefreshCw :size="15" />刷新</button></div>
          <p v-if="loading" role="status" class="mt-3 text-sm text-[#60767b]">正在读取账户状态…</p>
          <p v-if="error" role="alert" class="mt-3 text-sm text-red-700">{{ error }}</p>
          <template v-if="subscription">
            <div class="mt-4 flex flex-wrap items-baseline gap-2"><strong class="text-2xl">¥{{ money(subscription.price) }}</strong><span class="text-sm text-[#60767b]">/ {{ subscription.duration_days }} 天</span><span class="rounded bg-[#d9f0f2] px-2 py-1 text-xs text-[#087f8c]">{{ subscription.active ? '已开通' : '未开通或已到期' }}</span></div>
            <p class="mt-2 break-words text-sm text-[#60767b]">有效期：{{ expiryText }}</p>
            <p class="mt-1 text-sm text-[#60767b]">账户余额：{{ balance === null ? '暂未获取' : `¥${money(balance)}` }}</p>
            <p v-if="accountError" role="alert" class="mt-2 text-sm text-red-700">{{ accountError }}</p>
            <div class="mt-4 flex flex-wrap gap-3">
              <button class="inline-flex items-center justify-center gap-2 rounded-md bg-[#087f8c] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#066c77] disabled:opacity-50" :disabled="loading || buying || authorizing || Boolean(error) || balance === null || balance < subscription.price" @click="purchase"><Wallet :size="17" />{{ buying ? '正在处理…' : subscription.active ? '续费会员' : '开通会员' }}</button>
              <button class="rounded-md border border-slate-300 px-4 py-2.5 text-sm" @click="router.push('/ai/workflow/recharge')">余额充值</button>
            </div>
            <p v-if="balance !== null && balance < subscription.price" class="mt-2 text-sm text-amber-700">余额不足，请先充值。</p>
            <p class="mt-3 text-xs leading-6 text-[#60767b]">会员费用从网站余额扣除。续费顺延有效期；AI 文案和图片调用另行计费。</p>
          </template>
          <form class="mt-4 border-t border-slate-200 pt-4" @submit.prevent="authorize">
            <label for="goofish-device-code" class="text-sm font-semibold">连接当前插件</label>
            <div class="mt-2 flex flex-col gap-2 sm:flex-row"><input id="goofish-device-code" v-model="code" aria-describedby="goofish-code-help" maxlength="8" autocomplete="off" placeholder="输入插件显示的 8 位授权码" class="min-w-0 flex-1 rounded-md border border-slate-300 px-3 py-2.5 text-sm uppercase" /><button type="submit" class="inline-flex items-center justify-center gap-2 rounded-md bg-[#087f8c] px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50" :disabled="!canAuthorize || Boolean(error)"><KeyRound :size="16" />{{ authorizing ? '授权中…' : '授权当前插件' }}</button></div>
            <p id="goofish-code-help" class="mt-2 text-xs leading-6 text-[#60767b]">安装插件后点击登录，获取设备授权码。先开通会员，再授权；成功后直接返回插件。</p>
          </form>
        </div>
      </section>
      <section><h2 class="mb-4 text-lg font-bold">从素材到草稿，减少重复搬运</h2><div class="grid gap-px overflow-hidden rounded-lg border border-slate-200 bg-slate-200 sm:grid-cols-2 xl:grid-cols-4"><article v-for="item in features" :key="item.title" class="bg-white p-5"><component :is="item.icon" :size="22" class="text-[#087f8c]" /><h3 class="mt-3 font-semibold">{{ item.title }}</h3><p class="mt-2 text-sm leading-6 text-[#60767b]">{{ item.text }}</p></article></div></section>
      <section class="rounded-lg border border-slate-200 bg-white p-5"><h2 class="text-lg font-bold">三步开始使用</h2><div class="mt-4 grid gap-5 sm:grid-cols-3"><div><span class="text-xs font-bold text-[#087f8c]">01 / 安装</span><p class="mt-1 text-sm text-[#60767b]">索取下载包，按说明安装并启动本地插件。</p></div><div><span class="text-xs font-bold text-[#087f8c]">02 / 开通与授权</span><p class="mt-1 text-sm text-[#60767b]">在本页开通会员，填写插件的设备授权码。</p></div><div><span class="text-xs font-bold text-[#087f8c]">03 / 开始工作</span><p class="mt-1 text-sm text-[#60767b]">回到插件采集素材、编辑草稿与制作内容。</p></div></div></section>
      <section class="rounded-lg border border-slate-200 bg-white p-5"><h2 class="text-lg font-bold">已授权设备</h2><p v-if="deviceError" role="alert" class="mt-3 text-sm text-red-700">{{ deviceError }}</p><p v-else-if="!loading && !devices.length" class="mt-3 text-sm text-[#60767b]">还没有已授权设备。完成上方授权后，设备会显示在这里。</p><div class="mt-3 divide-y divide-slate-200"><div v-for="device in devices" :key="device.id" class="flex flex-wrap items-center justify-between gap-3 py-3"><div class="min-w-0"><p class="break-all text-sm font-semibold">{{ device.name }}</p><p class="text-xs text-[#60767b]">{{ device.active ? '已授权' : '已取消授权' }} · {{ device.last_used_at ? `最近使用：${new Date(device.last_used_at).toLocaleString()}` : '尚无使用记录' }}</p></div><button v-if="device.active" class="rounded-md border border-slate-300 px-3 py-2 text-sm disabled:opacity-50" :disabled="loading || revoking !== null" @click="revoke(device)">{{ revoking === device.id ? '处理中…' : '取消授权' }}</button></div></div></section>
    </div>
  </div>
</template>
