<script lang="ts">
import { defineComponent } from 'vue'
import {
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
} from 'lucide-vue-next'
import { ApiPath } from '@/plugins/path'
import type { ApiResponse } from '@/plugins/Api'

interface UserInfo {
  user_id: number
  phone: string
  name: string
  avatar: string | null
}

interface MenuItemChild {
  title: string
  icon: any
  route: string
}

interface MenuItem {
  title: string
  icon: any
  route?: string
  isHome?: boolean
  children?: MenuItemChild[]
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
  },
  data() {
    return {
      // 用户信息
      userInfo: null as UserInfo | null,
      loading: true,
      // 菜单展开状态
      expandedMenus: ['用户管理', '系统设置'] as string[],
      // 菜单数据
      menuItems: [
        {
          title: '首页',
          icon: Home,
          route: '/',
          isHome: true,
        },
        {
          title: 'AI网关',
          icon: KeyRound,
          route: '/ai-gateway',
        },
        {
          title: '订单流水',
          icon: ReceiptText,
          route: '/orders',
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
            { title: '权限管理', icon: Users, route: '/setting/permission' },
          ],
        },
      ] as MenuItem[],
    }
  },
  methods: {
    // 切换菜单展开/收起
    toggleMenu(title: string) {
      const index = this.expandedMenus.indexOf(title)
      if (index > -1) {
        this.expandedMenus.splice(index, 1)
      } else {
        this.expandedMenus.push(title)
      }
    },
    // 判断菜单是否展开
    isExpanded(title: string) {
      return this.expandedMenus.includes(title)
    },
    // 获取用户信息
    fetchUserInfo() {
      this.loading = true
      this.$api.Request(
        {
          url: ApiPath.admin.info,
          method: 'GET',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.userInfo = response.data
          }
        },
        () => {
          // 请求失败，可能是未登录，保持 null
        },
        () => {
          this.loading = false
        }
      )
    },
  },
  mounted() {
    this.fetchUserInfo()
  },
})
</script>

<template>
  <div class="flex h-screen bg-gray-50">
    <!-- 左侧边栏 -->
    <aside class="w-64 bg-white rounded-2xl m-4 mr-0 flex flex-col shadow-sm sticky top-4 h-[calc(100vh-2rem)] overflow-hidden">
      <!-- 用户信息展示 -->
      <div class="p-6 text-center border-b border-gray-100">
        <!-- 加载状态 -->
        <template v-if="loading">
          <div class="w-20 h-20 mx-auto rounded-full bg-blue-100 flex items-center justify-center mb-3">
            <Loader2 :size="40" class="text-blue-500 animate-spin" />
          </div>
          <div class="h-5 w-24 mx-auto bg-gray-200 rounded animate-pulse mb-2"></div>
          <div class="h-4 w-32 mx-auto bg-gray-200 rounded animate-pulse"></div>
        </template>
        <!-- 已登录状态 -->
        <template v-else-if="userInfo">
          <!-- 头像 -->
          <div class="w-20 h-20 mx-auto rounded-full bg-blue-100 flex items-center justify-center mb-3">
            <img v-if="userInfo.avatar" :src="userInfo.avatar" class="w-full h-full rounded-full object-cover" />
            <User v-else :size="40" class="text-blue-500" />
          </div>
          <!-- 用户名 -->
          <h2 class="text-lg font-semibold text-gray-800">{{ userInfo.name }}</h2>
          <!-- 手机号 -->
          <p class="text-sm text-gray-500 mt-1">
            {{ userInfo.phone }}
          </p>
        </template>
        <!-- 未登录或获取失败 -->
        <template v-else>
          <div class="w-20 h-20 mx-auto rounded-full bg-gray-100 flex items-center justify-center mb-3">
            <User :size="40" class="text-gray-400" />
          </div>
          <h2 class="text-lg font-semibold text-gray-800">未登录</h2>
          <p class="text-sm text-gray-500 mt-1">
            请先登录
          </p>
        </template>
      </div>

      <!-- 导航菜单 -->
      <nav class="flex-1 overflow-y-auto px-3 py-4">
        <ul class="space-y-1">
          <li v-for="item in menuItems" :key="item.title">
            <!-- 首页或无子菜单项 -->
            <router-link
              v-if="item.isHome || !item.children"
              :to="item.route"
              class="flex items-center gap-3 px-4 py-3 text-gray-700 rounded-lg hover:bg-blue-50 transition-colors"
            >
              <component :is="item.icon" :size="20" class="text-gray-600" />
              <span class="text-sm font-medium">{{ item.title }}</span>
            </router-link>

            <!-- 可展开的一级菜单 -->
            <div v-else>
              <button
                @click="toggleMenu(item.title)"
                class="w-full flex items-center justify-between px-4 py-3 text-gray-700 rounded-lg hover:bg-blue-50 transition-colors"
              >
                <div class="flex items-center gap-3">
                  <component :is="item.icon" :size="20" class="text-gray-600" />
                  <span class="text-sm font-medium">{{ item.title }}</span>
                </div>
                <ChevronDown
                  :size="16"
                  class="text-gray-500 transition-transform duration-200"
                  :class="{ 'rotate-180': isExpanded(item.title) }"
                />
              </button>
              <!-- 二级菜单 -->
              <ul
                v-show="isExpanded(item.title)"
                class="ml-4 mt-1 space-y-1"
              >
                <li v-for="child in item.children" :key="child.title">
                  <router-link
                    :to="child.route"
                    class="block px-4 py-2 text-sm text-gray-600 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors"
                  >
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
    <main class="flex-1 overflow-y-auto bg-gray-50 rounded-l-2xl m-4 ml-0 p-8">
      <router-view />
    </main>
  </div>
</template>

<style scoped>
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
