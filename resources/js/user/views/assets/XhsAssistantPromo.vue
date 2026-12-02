<script setup lang="ts">
import axios from 'axios';
import InternalAssistantDownload from '../../components/InternalAssistantDownload.vue';
import {
  ArrowRight,
  Check,
  Clipboard,
  Download,
  FilePenLine,
  FolderLock,
  Image,
  Search,
  Sparkles,
  Wallet,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';

const router = useRouter();
const active = ref(false);
const expiresAt = ref<string | null>(null);
const notice = ref('');

const membershipText = computed(() => {
  if (!active.value || !expiresAt.value) return '尚未开通使用权限';
  return `权限有效期至 ${new Date(expiresAt.value).toLocaleDateString()}`;
});

const loadStatus = async () => {
  try {
    const response = await axios.get('/user/xhs-assistant/subscription');
    active.value = Boolean(response.data.data.active);
    expiresAt.value = response.data.data.expires_at || null;
  } catch {
    active.value = false;
  }
};

const contactAdmin = async () => {
  await navigator.clipboard.writeText('你好，我想使用小红书采集与二创助手，请发送插件下载包和安装说明。');
  notice.value = '索取插件的话术已复制，请发送给管理员';
  window.setTimeout(() => {
    notice.value = '';
  }, 2600);
};

const features = [
  {
    icon: Search,
    color: 'text-red-600',
    title: '笔记与搜索页采集',
    text: '采集标题、正文、标签、作者、互动数据和图片，支持搜索结果候选池。',
  },
  {
    icon: FolderLock,
    color: 'text-cyan-700',
    title: '本地素材与草稿',
    text: '素材保存在自己的电脑，可筛图、整理、删除和持续积累，不依赖在线表格搬运。',
  },
  {
    icon: FilePenLine,
    color: 'text-violet-700',
    title: 'AI 原创改写',
    text: '学习选题、钩子与结构，重新组织标题和正文，并保留改写前版本。',
  },
  {
    icon: Image,
    color: 'text-amber-600',
    title: '图片分析与二创',
    text: '先分析图片作用和业务语境，再按提示做差异化二创，结果直接回到草稿。',
  },
];

const steps = [
  ['联系管理员', '索要插件下载包与安装说明'],
  ['开通权限', '钱包余额支付 15 元，获得 30 天权限'],
  ['填写授权码', '手机号登录后获取专用授权码'],
  ['开始采集', '在小红书页面打开扩展并进入本地草稿台'],
];

onMounted(loadStatus);
</script>

<template>
  <div class="min-h-full bg-[#f7f8fa] text-slate-950">
    <div class="mx-auto max-w-[1480px] px-5 lg:px-10"><InternalAssistantDownload product="xhs" /></div>
    <div v-if="notice" class="fixed right-6 top-6 z-50 rounded-lg bg-slate-950 px-4 py-3 text-sm font-bold text-white shadow-xl">
      {{ notice }}
    </div>

    <section class="border-b border-slate-200 bg-white">
      <div class="mx-auto w-full max-w-[1480px] px-5 py-10 lg:px-10 lg:py-14">
        <div class="flex flex-wrap items-center gap-2 text-sm font-bold text-red-600">
          <span class="rounded bg-red-50 px-2 py-1">本地插件</span>
          <span class="text-slate-400">采集、整理、二创、发布辅助</span>
        </div>
        <h1 class="mt-5 max-w-5xl text-3xl font-black leading-tight tracking-normal text-slate-950 md:text-5xl">
          小红书采集与二创助手
        </h1>
        <p class="mt-4 max-w-3xl text-base leading-8 text-slate-600 md:text-lg">
          把笔记采集、素材筛选、标题正文改写、图片二创和发布页填入放进一条本地流程。少做重复搬运，把时间留给选题判断和内容质量。
        </p>

        <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
          <button class="inline-flex items-center justify-center gap-2 rounded-lg bg-red-600 px-5 py-3.5 text-sm font-black text-white hover:bg-red-700" @click="contactAdmin">
            <Download :size="18" /> 联系管理员索要插件下载包
          </button>
          <button class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-5 py-3.5 text-sm font-black text-slate-800 hover:border-slate-500" @click="router.push('/settings/xhs-assistant')">
            <Wallet :size="18" /> {{ active ? '查看使用权限' : '开通使用权限' }}
          </button>
          <span class="text-sm font-medium text-slate-500">{{ membershipText }}</span>
        </div>
      </div>
    </section>

    <section class="border-b border-slate-200 bg-[#fff7f5]">
      <div class="mx-auto grid w-full max-w-[1480px] gap-8 px-5 py-8 lg:grid-cols-[260px_1fr] lg:px-10">
        <div>
          <div class="text-sm font-black text-red-600">使用价格</div>
          <div class="mt-2 flex items-end gap-2">
            <span class="text-4xl font-black">¥15</span>
            <span class="pb-1 text-sm font-bold text-slate-500">/ 30 天</span>
          </div>
          <p class="mt-2 text-sm leading-6 text-slate-500">从网站钱包余额扣除。AI 改写和图片二创按实际调用另行计费。</p>
        </div>
        <div class="grid gap-px overflow-hidden rounded-lg border border-red-100 bg-red-100 sm:grid-cols-3">
          <div class="bg-white p-5">
            <div class="text-xs font-bold text-slate-400">每天少做</div>
            <div class="mt-2 text-lg font-black">复制、下载、重命名</div>
          </div>
          <div class="bg-white p-5">
            <div class="text-xs font-bold text-slate-400">素材留在</div>
            <div class="mt-2 text-lg font-black">自己的电脑</div>
          </div>
          <div class="bg-white p-5">
            <div class="text-xs font-bold text-slate-400">一条链路完成</div>
            <div class="mt-2 text-lg font-black">采集到二次创作</div>
          </div>
        </div>
      </div>
    </section>

    <section class="mx-auto w-full max-w-[1480px] px-5 py-12 lg:px-10">
      <div class="grid gap-10 lg:grid-cols-[0.8fr_1.2fr]">
        <div>
          <div class="text-sm font-black text-cyan-700">解决的麻烦</div>
          <h2 class="mt-2 text-2xl font-black">对标不是收藏链接，而是把素材真正变成可用草稿</h2>
          <div class="mt-6 divide-y divide-slate-200 border-y border-slate-200">
            <div v-for="text in [
              '不用反复复制标题、正文、标签和图片，再手动建立文件夹。',
              '候选素材先筛选再入草稿，避免采集一堆最终不会使用的内容。',
              '改写和图片二创都接入网站账户，消费明细统一留在平台。',
            ]" :key="text" class="flex gap-3 py-4">
              <Check :size="18" class="mt-0.5 shrink-0 text-emerald-600" />
              <p class="text-sm leading-6 text-slate-600">{{ text }}</p>
            </div>
          </div>
        </div>

        <div class="grid gap-px overflow-hidden rounded-lg border border-slate-200 bg-slate-200 sm:grid-cols-2">
          <div v-for="item in features" :key="item.title" class="bg-white p-6">
            <component :is="item.icon" :size="24" :class="item.color" />
            <h3 class="mt-4 font-black">{{ item.title }}</h3>
            <p class="mt-2 text-sm leading-6 text-slate-500">{{ item.text }}</p>
          </div>
        </div>
      </div>
    </section>

    <section class="border-y border-slate-200 bg-white">
      <div class="mx-auto w-full max-w-[1480px] px-5 py-12 lg:px-10">
        <div class="mb-7 flex items-end justify-between gap-4">
          <div>
            <div class="text-sm font-black text-cyan-700">四步开始使用</div>
            <h2 class="mt-2 text-2xl font-black">安装一次，后面按固定流程工作</h2>
          </div>
          <Sparkles :size="28" class="text-red-500" />
        </div>
        <div class="grid gap-6 md:grid-cols-4">
          <div v-for="(step, index) in steps" :key="step[0]" class="border-t-2 border-slate-950 pt-4">
            <div class="text-xs font-black text-slate-400">0{{ index + 1 }}</div>
            <div class="mt-2 font-black">{{ step[0] }}</div>
            <p class="mt-2 text-sm leading-6 text-slate-500">{{ step[1] }}</p>
          </div>
        </div>
      </div>
    </section>

    <section class="bg-slate-950 text-white">
      <div class="mx-auto flex w-full max-w-[1480px] flex-col gap-5 px-5 py-10 lg:flex-row lg:items-center lg:justify-between lg:px-10">
        <div>
          <h2 class="text-2xl font-black">先把重复劳动拿掉，再认真做内容判断</h2>
          <p class="mt-2 text-sm text-slate-300">索要下载包后，管理员会提供安装与首次授权说明。</p>
        </div>
        <button class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-white px-5 py-3.5 text-sm font-black text-slate-950" @click="contactAdmin">
          <Clipboard :size="18" /> 联系管理员索要插件下载包 <ArrowRight :size="17" />
        </button>
      </div>
    </section>
  </div>
</template>
