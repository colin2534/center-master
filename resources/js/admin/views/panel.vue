<script lang="ts">
import { defineComponent } from 'vue';
import { User, Home, ChevronDown, Settings, Users, FileText, KeyRound, BarChart3, Loader2, ReceiptText, WalletCards, Mic2 } from 'lucide-vue-next';
import { ApiPath } from '@/plugins/path';
import type { ApiResponse } from '@/plugins/Api';

interface UserInfo {
  user_id: number;
  phone: string;
  name: string;
  avatar: string | null;
}

interface MenuItemChild {
  title: string;
  icon: any;
  route: string;
}

interface MenuItem {
  title: string;
  icon: any;
  route?: string;
  isHome?: boolean;
  children?: MenuItemChild[];
}

export default defineComponent({
  name: 'AdminPanel',
  components: {
    User,
    Home,
    ChevronDown,
    Settings,
    Users,
    FileText,
    KeyRound,
    BarChart3,
    Loader2,
    ReceiptText,
    WalletCards,
    Mic2,
  },
  data() {
    return {
      // 用户信息
      userInfo: null as UserInfo | null,
      loading: true,
      // 菜单展开状态
      expandedMenus: ['AI网站', '用户管理', '系统设置'] as string[],
      // 菜单数据
      menuItems: [
        {
          title: '首页',
          icon: Home,
          route: '/',
          isHome: true,
        },
        {
          title: 'AI网站',
          icon: KeyRound,
          children: [
            { title: 'AI网关', icon: KeyRound, route: '/ai-gateway' },
            { title: '模型中转', icon: Settings, route: '/api-integrations' },
            { title: '声音广场', icon: Mic2, route: '/voice-gallery' },
          ],
        },
        {
          title: '订单流水',
          icon: ReceiptText,
          route: '/orders',
        },
        {
          title: '充值设置',
          icon: WalletCards,
          route: '/recharge-settings',
        },
        {
          title: '用户管理',
          icon: Users,
          children: [
            { title: '用户列表', icon: FileText, route: '/user/list' },
            { title: '用户统计', icon: BarChart3, route: '/user/stats' },
          ],
        },
        {
          title: '系统设置',
          icon: Settings,
          children: [
            { title: '基础设置', icon: Settings, route: '/setting/basic' },
            { title: '修改密码', icon: Settings, route: '/setting/password' },
            { title: '权限管理', icon: Users, route: '/setting/permission' },
          ],
        },
      ] as MenuItem[],
    };
  },
  methods: {
    // 切换菜单展开/收起
    toggleMenu(title: string) {
      const index = this.expandedMenus.indexOf(title);
      if (index > -1) {
        this.expandedMenus.splice(index, 1);
      } else {
        this.expandedMenus.push(title);
      }
    },
    // 判断菜单是否展开
    isExpanded(title: string) {
      return this.expandedMenus.includes(title);
    },
    // 获取用户信息
    fetchUserInfo() {
      this.loading = true;
      this.$api.Request(
        {
          url: ApiPath.admin.info,
          method: 'GET',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.userInfo = response.data;
          }
        },
        () => {
          // 请求失败，可能是未登录，保持 null
        },
        () => {
          this.loading = false;
        },
      );
    },
  },
  mounted() {
    this.fetchUserInfo();
  },
});
</script>

<template>
  <div class="admin-shell flex h-screen bg-gray-50">
    <!-- 左侧边栏 -->
    <aside class="sticky top-4 m-4 mr-0 flex h-[calc(100vh-2rem)] w-64 flex-col overflow-hidden rounded-2xl bg-white shadow-sm">
      <!-- 用户信息展示 -->
      <div class="border-b border-gray-100 p-6 text-center">
        <!-- 加载状态 -->
        <template v-if="loading">
          <div class="mx-auto mb-3 flex h-20 w-20 items-center justify-center rounded-full bg-blue-100">
            <Loader2 :size="40" class="animate-spin text-blue-500" />
          </div>
          <div class="mx-auto mb-2 h-5 w-24 animate-pulse rounded bg-gray-200"></div>
          <div class="mx-auto h-4 w-32 animate-pulse rounded bg-gray-200"></div>
        </template>
        <!-- 已登录状态 -->
        <template v-else-if="userInfo">
          <!-- 头像 -->
          <div class="mx-auto mb-3 flex h-20 w-20 items-center justify-center rounded-full bg-blue-100">
            <img v-if="userInfo.avatar" :src="userInfo.avatar" class="h-full w-full rounded-full object-cover" />
            <User v-else :size="40" class="text-blue-500" />
          </div>
          <!-- 用户名 -->
          <h2 class="text-lg font-semibold text-gray-800">{{ userInfo.name }}</h2>
          <!-- 手机号 -->
          <p class="mt-1 text-sm text-gray-500">
            {{ userInfo.phone }}
          </p>
        </template>
        <!-- 未登录或获取失败 -->
        <template v-else>
          <div class="mx-auto mb-3 flex h-20 w-20 items-center justify-center rounded-full bg-gray-100">
            <User :size="40" class="text-gray-400" />
          </div>
          <h2 class="text-lg font-semibold text-gray-800">未登录</h2>
          <p class="mt-1 text-sm text-gray-500">请先登录</p>
        </template>
      </div>

      <!-- 导航菜单 -->
      <nav class="flex-1 overflow-y-auto px-3 py-4">
        <ul class="space-y-1">
          <li v-for="item in menuItems" :key="item.title">
            <!-- 首页或无子菜单项 -->
            <router-link v-if="item.isHome || !item.children" :to="item.route || '/'" class="flex items-center gap-3 rounded-lg px-4 py-3 text-gray-700 transition-colors hover:bg-blue-50">
              <component :is="item.icon" :size="20" class="text-gray-600" />
              <span class="text-sm font-medium">{{ item.title }}</span>
            </router-link>

            <!-- 可展开的一级菜单 -->
            <div v-else>
              <button @click="toggleMenu(item.title)" class="flex w-full items-center justify-between rounded-lg px-4 py-3 text-gray-700 transition-colors hover:bg-blue-50">
                <div class="flex items-center gap-3">
                  <component :is="item.icon" :size="20" class="text-gray-600" />
                  <span class="text-sm font-medium">{{ item.title }}</span>
                </div>
                <ChevronDown :size="16" class="text-gray-500 transition-transform duration-200" :class="{ 'rotate-180': isExpanded(item.title) }" />
              </button>
              <!-- 二级菜单 -->
              <ul v-show="isExpanded(item.title)" class="mt-1 ml-4 space-y-1">
                <li v-for="child in item.children" :key="child.title">
                  <router-link :to="child.route" class="block rounded-lg px-4 py-2 text-sm text-gray-600 transition-colors hover:bg-blue-50 hover:text-blue-600">
                    {{ child.title }}
                  </router-link>
                </li>
              </ul>
            </div>
          </li>
        </ul>
      </nav>
    </aside>

    <!-- 右侧内容区 -->
    <main class="admin-content m-4 ml-0 min-w-0 flex-1 overflow-y-auto rounded-l-2xl bg-gray-50 p-8">
      <router-view />
    </main>
  </div>
</template>

<style scoped>
@media(max-width:760px){
  .admin-shell{display:block;height:auto;min-height:100vh}
  .admin-shell>aside{position:relative;top:0;margin:0;width:100%;height:auto;border-radius:0;box-shadow:none}
  .admin-shell>aside>div{display:none}
  .admin-shell nav{padding:8px}
  .admin-shell nav>ul{display:flex;gap:8px;overflow-x:auto}
  .admin-shell nav>ul>li{flex-shrink:0}
  .admin-shell nav ul ul{margin-left:0}
  .admin-content{margin:0;padding:8px;border-radius:0;overflow:visible}
}
/* 滚动条样式优化 */
aside nav::-webkit-scrollbar {
  width: 4px;
}

aside nav::-webkit-scrollbar-track {
  background: transparent;
}

aside nav::-webkit-scrollbar-thumb {
  background: #e5e7eb;
  border-radius: 2px;
}

aside nav::-webkit-scrollbar-thumb:hover {
  background: #d1d5db;
}
</style>
