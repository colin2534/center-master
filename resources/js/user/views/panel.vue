<script setup lang="ts">
import axios from 'axios';
import { Bot, Camera, ChevronDown, Clock, Crosshair, Database, Download, FileText, FolderOpen, Home, Image, KeyRound, LibraryBig, LogOut, Menu as MenuIcon, MessageCircle, Mic2, Package, Radar, Settings, Sparkles, Smartphone, User, Users, Video, Wallet, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Account } from '@/user/account';

type MenuItem = {
  title: string;
  icon?: any;
  route?: string;
  badge?: string;
  children?: MenuItem[];
};

const router = useRouter();
const route = useRoute();
const mobileMenuOpen = ref(false);
const expandedMenus = ref<string[]>([]);

const menuItems: MenuItem[] = [
  { title: '工作台', icon: Home, route: '/' },
  { title: '模型中转', icon: KeyRound, route: '/settings/api-gateway' },
  {
    title: '资产知识库',
    icon: Database,
    children: [
      { title: '产品资产', icon: Package, route: '/assets/product' },
      { title: '商品管理', icon: Package, route: '/assets/products' },
      { title: '真人IP资产', icon: User, route: '/assets/real-ip', badge: '即将上线' },
    ],
  },
  {
    title: '素材中心',
    icon: LibraryBig,
    children: [
      { title: '视频文案提取', icon: FileText, route: '/materials/video-copy-extractor' },
      { title: '对标抖音', icon: Users, route: '/materials/douyin-benchmarks' },
      { title: '小红书采集助手', icon: Download, route: '/materials/xiaohongshu-benchmarks' },
      { title: '对标公众号', icon: FileText, route: '/materials/wechat-benchmarks' },
      { title: '选题雷达', icon: Crosshair, route: '/materials/topic-radar' },
      { title: '热点发现', icon: Radar, route: '/materials/trends' },
      { title: '素材库', icon: FolderOpen, route: '/materials/library' },
    ],
  },
  {
    title: '文案中心',
    icon: FileText,
    children: [
      { title: '文案库', icon: FileText, route: '/copywriting/library' },
    ],
  },
  {
    title: '全域营销',
    icon: Sparkles,
    children: [
      {
        title: '私域',
        icon: Users,
        children: [
          { title: '朋友圈', route: '/ai/workflow?type=private_domain_moments' },
          { title: '形象照生成', icon: Camera, route: '/ai/workflow?type=GenRolePicture' },
          { title: '社群内容', route: '/content/community', badge: '即将上线' },
          { title: '私聊话术', route: '/content/private-chat', badge: '即将上线' },
        ],
      },
      {
        title: '半公域',
        icon: MessageCircle,
        children: [
          { title: '公众号', route: '/ai/workflow?type=half_public_wechat' },
          { title: '视频号', route: '/ai/workflow?type=half_public_video_channel_script' },
          { title: '小绿书', route: '/ai/workflow?type=half_public_xiaohongshu' },
        ],
      },
      {
        title: '公域',
        icon: Smartphone,
        children: [
          { title: '小红书', route: '/ai/workflow?type=xiaohongshu_bomb' },
          { title: '闲鱼', route: '/marketing/goofish-assistant' },
          { title: '抖音', route: '/ai/workflow?type=public_domain_douyin_script' },
        ],
      },
    ],
  },
  {
    title: 'AI+新媒体',
    icon: Bot,
    children: [
      { title: '创作画布', icon: Sparkles, route: '/ai/canvas' },
      { title: '智能体', icon: Bot, route: '/ai/agents' },
      { title: '视频工作台', icon: Video, route: '/ai/video' },
      {
        title: '图片视频生成',
        icon: Image,
        children: [
          { title: '图片视频生成', route: '/ai/image' },
          { title: '提示词模板', route: '/ai/image/templates' },
        ],
      },
      {
        title: '数字人',
        icon: Mic2,
        children: [
          { title: '数字人形象', route: '/tools/digital-human/avatar' },
          { title: '口播工作台', route: '/tools/digital-human/talking-head' },
          { title: '数字人合成', route: '/tools/digital-human/synthesis' },
          { title: '数字人', route: '/ai/production/avatar' },
          { title: '数字人2', route: '/ai/production/avatar2' },
          { title: '音色管理', route: '/ai/production/voices' },
          { title: '声音合成', route: '/ai/production/speech' },
        ],
      },
      {
        title: '声音克隆',
        icon: Mic2,
        children: [
          { title: '声音克隆', route: '/tools/voice-clone' },
          { title: '语音合成', route: '/tools/speech-synthesis' },
          { title: '声音广场', route: '/tools/voice-gallery' },
        ],
      },
      { title: 'AI客服', icon: MessageCircle, route: '/tools/wechat-service' },
    ],
  },
  { title: '运行记录', icon: Clock, route: '/ai/records' },
  { title: '设置', icon: Settings, route: '/settings' },
];

const bottomItems = [
  { title: '工作台', icon: Home, route: '/' },
  { title: '资产', icon: Database, route: '/assets/product' },
  { title: '生成', icon: Sparkles, route: '/ai/workflow' },
  { title: '记录', icon: FileText, route: '/ai/records' },
  { title: '设置', icon: Settings, route: '/settings' },
];

const balance = computed(() => Number(Account.info.wallet?.balance || 0));

const isExpanded = (title: string) => expandedMenus.value.includes(title);

const toggleMenu = (title: string) => {
  if (isExpanded(title)) {
    expandedMenus.value = expandedMenus.value.filter((item) => item !== title);
  } else {
    expandedMenus.value.push(title);
  }
};

const isActiveRoute = (itemRoute?: string) => {
  if (!itemRoute) return false;
  const [path, query = ''] = itemRoute.split('?');
  if (path !== route.path) return false;
  if (!query) return true;
  return route.fullPath.includes(query);
};

const goTo = (itemRoute?: string) => {
  if (!itemRoute) return;
  mobileMenuOpen.value = false;
  router.push(itemRoute);
};

const logOut = async () => {
  try {
    await axios.get('/user/logout');
  } finally {
    location.href = '/';
  }
};
</script>

<template>
  <div class="workbench-shell min-h-screen bg-slate-50 text-slate-900">
    <header class="sticky top-0 z-40 border-b border-slate-200 bg-white/95 px-4 py-3 backdrop-blur lg:hidden">
      <div class="flex items-center justify-between gap-3">
        <button class="flex h-10 w-10 items-center justify-center rounded-2xl bg-slate-100 text-slate-700" @click="mobileMenuOpen = true">
          <MenuIcon :size="22" />
        </button>
        <div class="min-w-0 text-center">
          <div class="truncate text-sm font-black">鲸贝新媒体运营工作台</div>
          <div class="text-xs text-slate-500">余额 {{ balance.toLocaleString() }}</div>
        </div>
        <button class="flex h-10 w-10 items-center justify-center rounded-2xl bg-cyan-50 text-cyan-600" @click="router.push('/ai/workflow/recharge')">
          <Wallet :size="21" />
        </button>
      </div>
    </header>

    <aside class="workbench-sidebar fixed inset-y-0 left-0 z-40 hidden w-72 border-r border-slate-200 bg-white lg:flex lg:flex-col">
      <div class="border-b border-slate-100 p-5">
        <div class="flex items-center gap-3">
          <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-950 text-white">
            <Sparkles :size="24" />
          </div>
          <div class="min-w-0">
            <div class="brand-name">鲸贝 AI+</div>
            <div class="brand-subtitle">新媒体运营工作台</div>
          </div>
        </div>
      </div>

      <div class="sidebar-account border-b border-slate-100 p-5">
        <details class="account-menu">
        <summary class="account-summary flex items-center gap-3">
          <div class="flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-500">
            <User :size="24" />
          </div>
          <div class="min-w-0">
            <div class="truncate text-sm font-black">{{ Account.info.nick_name || '未命名用户' }}</div>
            <div class="truncate text-xs text-slate-500">{{ Account.info.group_name || '默认用户组' }}</div>
          </div>
          <ChevronDown :size="16" class="account-chevron" />
        </summary>
        <div class="account-details">
        <div class="mt-4 rounded-2xl bg-slate-950 p-4 text-white">
          <div class="flex items-center justify-between gap-3">
            <div>
              <div class="text-xs font-bold text-slate-400">当前余额</div>
              <div class="mt-1 text-2xl font-black">{{ balance.toLocaleString() }}</div>
            </div>
            <button class="rounded-xl bg-cyan-500 px-3 py-2 text-xs font-bold transition hover:bg-cyan-400" @click="router.push('/ai/workflow/recharge')">充值</button>
          </div>
        </div>
        <button class="account-logout" @click="logOut"><LogOut :size="16" />退出登录</button>
        </div>
        </details>
      </div>

      <nav class="flex-1 overflow-y-auto px-3 py-4">
        <ul class="space-y-1">
          <li v-for="item in menuItems" :key="item.title">
            <button v-if="!item.children" class="flex w-full items-center gap-3 rounded-2xl px-4 py-3 text-left text-sm font-bold transition" :class="isActiveRoute(item.route) ? 'bg-cyan-50 text-cyan-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950'" @click="goTo(item.route)">
              <component :is="item.icon" :size="19" />
              <span>{{ item.title }}</span>
            </button>

            <div v-else>
              <button class="flex w-full items-center justify-between rounded-2xl px-4 py-3 text-left text-sm font-bold text-slate-600 transition hover:bg-slate-50 hover:text-slate-950" @click="toggleMenu(item.title)">
                <span class="flex items-center gap-3">
                  <component :is="item.icon" :size="19" />
                  <span>{{ item.title }}</span>
                </span>
                <ChevronDown :size="16" class="transition" :class="{ 'rotate-180': isExpanded(item.title) }" />
              </button>

              <ul v-show="isExpanded(item.title)" class="mt-1 space-y-1 pl-3">
                <li v-for="child in item.children" :key="child.title">
                  <button
                    v-if="!child.children"
                    class="flex w-full items-center justify-between gap-3 rounded-xl px-4 py-2.5 text-left text-sm transition"
                    :class="isActiveRoute(child.route) ? 'bg-cyan-50 font-bold text-cyan-700' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900'"
                    @click="goTo(child.route)"
                  >
                    <span class="flex min-w-0 items-center gap-2">
                      <component v-if="child.icon" :is="child.icon" :size="16" />
                      <span class="menu-title">{{ child.title }}</span>
                    </span>
                    <span v-if="child.badge" class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-black text-amber-700">{{ child.badge }}</span>
                  </button>

                  <div v-else>
                    <button class="flex w-full items-center justify-between rounded-xl px-4 py-2.5 text-left text-sm font-bold text-slate-500 transition hover:bg-slate-50 hover:text-slate-900" @click="toggleMenu(child.title)">
                      <span class="flex items-center gap-2">
                        <component :is="child.icon" :size="16" />
                        <span>{{ child.title }}</span>
                      </span>
                      <ChevronDown :size="14" class="transition" :class="{ 'rotate-180': isExpanded(child.title) }" />
                    </button>
                    <ul v-show="isExpanded(child.title)" class="mt-1 space-y-1 border-l border-slate-100 pl-4">
                      <li v-for="three in child.children" :key="three.title">
                        <button class="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-left text-xs transition" :class="isActiveRoute(three.route) ? 'bg-cyan-50 font-bold text-cyan-700' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900'" @click="goTo(three.route)">
                          <span class="menu-title">{{ three.title }}</span>
                          <span v-if="three.badge" class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-black text-amber-700">{{ three.badge }}</span>
                        </button>
                      </li>
                    </ul>
                  </div>
                </li>
              </ul>
            </div>
          </li>
        </ul>
      </nav>

    </aside>

    <div v-if="mobileMenuOpen" class="fixed inset-0 z-50 lg:hidden">
      <div class="absolute inset-0 bg-slate-950/50" @click="mobileMenuOpen = false"></div>
      <aside class="absolute inset-y-0 left-0 flex w-[86vw] max-w-sm flex-col bg-white shadow-2xl">
        <div class="flex items-center justify-between border-b border-slate-100 p-4">
          <div>
            <div class="font-black">菜单</div>
            <div class="text-xs text-slate-500">选择运营任务</div>
          </div>
          <button class="flex h-10 w-10 items-center justify-center rounded-2xl bg-slate-100" @click="mobileMenuOpen = false">
            <X :size="22" />
          </button>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 py-4">
          <ul class="space-y-1">
            <li v-for="item in menuItems" :key="'mobile-' + item.title">
              <button v-if="!item.children" class="flex w-full items-center gap-3 rounded-2xl px-4 py-3 text-left text-sm font-bold transition" :class="isActiveRoute(item.route) ? 'bg-cyan-50 text-cyan-700' : 'text-slate-600 hover:bg-slate-50'" @click="goTo(item.route)">
                <component :is="item.icon" :size="19" />
                <span>{{ item.title }}</span>
              </button>
              <div v-else>
                <button class="flex w-full items-center justify-between rounded-2xl px-4 py-3 text-left text-sm font-bold text-slate-600 hover:bg-slate-50" @click="toggleMenu(item.title)">
                  <span class="flex items-center gap-3">
                    <component :is="item.icon" :size="19" />
                    <span>{{ item.title }}</span>
                  </span>
                  <ChevronDown :size="16" class="transition" :class="{ 'rotate-180': isExpanded(item.title) }" />
                </button>
                <ul v-show="isExpanded(item.title)" class="mt-1 space-y-1 pl-3">
                  <li v-for="child in item.children" :key="'mobile-child-' + child.title">
                    <button v-if="!child.children" class="flex w-full items-center justify-between gap-3 rounded-xl px-4 py-2.5 text-left text-sm text-slate-500 hover:bg-slate-50" @click="goTo(child.route)">
                      <span>{{ child.title }}</span>
                      <span v-if="child.badge" class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-black text-amber-700">{{ child.badge }}</span>
                    </button>
                    <div v-else>
                      <button class="flex w-full items-center justify-between rounded-xl px-4 py-2.5 text-left text-sm font-bold text-slate-500 hover:bg-slate-50" @click="toggleMenu(child.title)">
                        <span>{{ child.title }}</span>
                        <ChevronDown :size="14" class="transition" :class="{ 'rotate-180': isExpanded(child.title) }" />
                      </button>
                      <ul v-show="isExpanded(child.title)" class="mt-1 space-y-1 border-l border-slate-100 pl-4">
                        <li v-for="three in child.children" :key="'mobile-three-' + three.title">
                          <button class="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-left text-xs text-slate-500 hover:bg-slate-50" @click="goTo(three.route)">
                            <span>{{ three.title }}</span>
                            <span v-if="three.badge" class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-black text-amber-700">{{ three.badge }}</span>
                          </button>
                        </li>
                      </ul>
                    </div>
                  </li>
                </ul>
              </div>
            </li>
          </ul>
        </nav>
      </aside>
    </div>

    <main class="workbench-main pb-24 lg:ml-72 lg:pb-0">
      <router-view :key="$route.fullPath" />
    </main>

    <nav class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white/95 px-2 py-2 backdrop-blur lg:hidden">
      <div class="grid grid-cols-5 gap-1">
        <button v-for="item in bottomItems" :key="item.title" class="flex flex-col items-center justify-center gap-1 rounded-2xl px-2 py-2 text-[11px] font-bold transition" :class="isActiveRoute(item.route) ? 'bg-cyan-50 text-cyan-700' : 'text-slate-500'" @click="goTo(item.route)">
          <component :is="item.icon" :size="19" />
          <span>{{ item.title }}</span>
        </button>
      </div>
    </nav>
  </div>
</template>

<style scoped>
.workbench-shell { background: #f1f1f4; color: #191a24; }
@media (min-width: 1024px) {
  .workbench-sidebar { width: 240px; border-color: #eceaf0; }
  .workbench-main { margin-left: 240px; }
  .workbench-sidebar > div:first-child { padding: 20px 15px; }
  .workbench-sidebar .sidebar-account { order: 2; padding: 10px 15px; border-top: 1px solid #eceaf0; border-bottom: 0; }
  .workbench-sidebar .account-summary > div:first-child { width: 36px; height: 36px; flex-shrink: 0; }
  .workbench-sidebar .account-summary svg { width: 17px; height: 17px; }
  .workbench-sidebar .account-summary { cursor: pointer; list-style: none; border-radius: 7px; padding: 6px; }
  .workbench-sidebar .account-summary::-webkit-details-marker { display: none; }
  .workbench-sidebar .account-summary:hover { background: #f8f4f8; }
  .workbench-sidebar .account-chevron { margin-left: auto; flex-shrink: 0; color: #7d788a; }
  .workbench-sidebar .account-details > div { background: #f8f3f8; color: #514e65; padding: 8px 10px; margin-top: 8px; }
  .workbench-sidebar .account-details .text-2xl { font-size: 16px; line-height: 1.3; }
  .workbench-sidebar .account-details > div button { background: #d43278; }
  .workbench-sidebar .account-logout { display:flex; align-items:center; gap:8px; width:100%; padding:10px; margin-top:4px; color:#695d70; font-size:13px; border-radius:6px; text-align:left; }
  .workbench-sidebar .account-logout:hover { background:#f8edf2; color:#b72c67; }
  .workbench-sidebar nav { padding: 14px 12px; }
  .workbench-sidebar nav > ul { display: flex; flex-direction: column; gap: 5px; }
  .workbench-sidebar nav button { border-radius: 7px; font-weight: 600; padding-top: 10px; padding-bottom: 10px; color: #424450; }
  .workbench-sidebar nav > ul > li > button, .workbench-sidebar nav > ul > li > div > button { font-size: 16px; font-weight: 650; }
  .workbench-sidebar nav ul ul button { font-size: 13px; font-weight: 500; }
  .workbench-sidebar nav button.bg-cyan-50 { position: relative; color: #c91252; background: #fce7ef; box-shadow: inset 0 0 0 1px #f2aac1; }
  .workbench-sidebar nav button.bg-cyan-50::before { content: ''; position: absolute; left: 0; top: 8px; bottom: 8px; width: 3px; border-radius: 3px; background: #d91859; }
  .workbench-sidebar nav ul ul { margin-top: 3px; margin-bottom: 8px; }
  .workbench-sidebar nav ul ul button { padding-left: 10px; padding-right: 8px; }
  .workbench-sidebar nav ul ul ul { padding-left: 10px; }
  .workbench-sidebar .menu-title { white-space: normal; overflow-wrap: anywhere; line-height: 1.4; }
  .workbench-sidebar nav svg { flex-shrink: 0; }
  .workbench-sidebar > div:first-child .bg-slate-950 { background: #d43278; width: 36px; height: 36px; border-radius: 9px; }
  .workbench-sidebar .brand-name { font-size: 20px; line-height: 1.2; font-weight: 750; color:#171721; letter-spacing:.02em; }
  .workbench-sidebar .brand-subtitle { font-size: 12px; line-height: 1.4; margin-top: 3px; color:#777183; }
}
.workbench-sidebar .bg-cyan-50 { background-color: #fce9f1; }
.workbench-sidebar .text-cyan-700, .workbench-sidebar .text-cyan-600 { color: #c72c6d; }
@media (prefers-reduced-motion: reduce) { .workbench-shell * { transition-duration: 0.01ms !important; } }
</style>
