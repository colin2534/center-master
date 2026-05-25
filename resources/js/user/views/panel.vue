<script lang="ts">
import {
  User,
  Home,
  ClipboardList,
  Bot,
  ChevronDown,
  ShoppingCart,
  Package,
  Palette,
  Video,
  Image,
  FileText,
  User2,
  PenTool,
  MessageSquare,
  ListOrdered,
  LucideSettings2,
  // 👇 🚨 下面四个是为新菜单（获客流量联盟）新增的图标
  Database, // 用于：AI+个人知识库
  Share2, // 用于：AI+半公域
  Users, // 用于：AI+私域
  Smartphone, Camera // 用于：AI+公域
} from 'lucide-vue-next';
import { defineComponent } from 'vue';
import { Account } from '@/user/account';

export default defineComponent({
  name: 'UserCenterPanel',
  components: {
    User,
    ChevronDown,
  },
  setup() {
    return {
      userInfo: Account,
    };
  },
  data() {
    return {
      // 菜单展开状态
      expandedMenus: [
        '测评',
        'AI+获客流量联盟', // 👈 仅改名
        'AI+半公域', // 👈 新增默认展开
      ] as string[],
      // 菜单数据
      menuItems: [
        { title: '首页', icon: Home, route: '/', isHome: true },
        {
          title: '测评',
          icon: ClipboardList,
          children: [
            {
              title: '采购',
              icon: ShoppingCart,
              children: [
                { title: '商店', route: '/shop' },
                { title: '订单', route: '/order/list' },
                { title: '收货地址', route: '/address/list' },
              ],
            },
            {
              title: '测评卡',
              icon: LucideSettings2,
              children: [
                { title: '管理', route: '/testcard/query' },
                { title: '分组', route: '/testcard/group' },
                { title: '登录页定制', route: '/testcard/setting' },
              ],
            },
            { title: 'AI 心镜', icon: Package, route: '/archive/list' },
          ],
        },
        {
          title: 'AI+获客流量联盟', // 👈 仅改名
          icon: Bot,
          children: [
            // ================= 👇 在原有基础之上，最前面添加这四个新版块 👇 =================
            {
              title: 'AI+个人知识库',
              icon: Database,
              route: '/ai/personal-info',
            },
            {
              title: 'AI+私域',
              icon: Users,
              children: [
                { title: '朋友圈', route: '/ai/workflow?type=private_domain_moments' },
                // 未来如果要加“社群话术生成”、“私信挽回”，直接在这里加一行就行！
                {
                  title: '形象照一键生成',
                  icon: Camera,
                  // 🚀 必须用 route，并且指向 /ai/workflow?type=你的配置键名
                  route: '/ai/workflow?type=GenRolePicture'
                },
              ],
            },
            {
              title: 'AI+半公域',
              icon: Share2,
              children: [
                { title: '小绿书', route: '/ai/workflow?type=half_public_xiaohongshu' },
                { title: '公众号', route: '/ai/workflow?type=half_public_wechat' },
                { title: '视频号', route: '/ai/workflow?type=half_public_video_channel_script' },
              ],
            },
            {
              title: 'AI+公域',
              icon: Smartphone,
              children: [
                { title: '小红书', route: '/ai/workflow?type=xiaohongshu_bomb' },
                { title: '抖音', route: '/ai/workflow?type=public_domain_douyin_script' },
              ],
            },

            // ================= 👆 新增结束 👆 =================

            // ================= 👇 原有内容一字不改，全部保留 👇 =================
            { title: '视频生成', icon: Video, route: '/ai/video' },
            { title: '图片生成', icon: Image, route: '/ai/image' },
            // 注释掉移植到AI+获课下面
            // { title: '公众号文章生成', icon: FileText, route: '/ai/article' },

            { title: '数字人分身', icon: User2, route: '/ai/digital-human' },
            { title: '文案爬取及对标创作', icon: PenTool,route: '/ai/workflow?type=copywriting_extract', },
            { title: 'AI 微信客服', icon: MessageSquare, route: '/ai/wechat' },
            { title: '算力消耗明细', icon: FileText, route: '/ai/records' },


          ],

        },

      ] as any[],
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
    isExpanded(title: string): boolean {
      return this.expandedMenus.includes(title);
    },
    logOut() {
      this.$api.Request({
        url: this.$path.userCenter.account.logout,
        method: 'GET'
      }, () => {
        location.href = '/';
      });
    },
  },
});
</script>

<template>
  <div class="flex h-screen bg-mist-50">
    <aside class="sticky top-4 m-4 mr-0 flex h-[calc(100vh-2rem)] w-64 flex-col rounded-2xl bg-[#E3F2FD] shadow-sm">
      <div class="p-6 text-center">
        <div class="mx-auto mb-3 flex h-20 w-20 items-center justify-center rounded-full bg-gray-200">
          <User :size="40" class="text-gray-400" />
        </div>
        <h2 class="text-lg font-semibold text-gray-800">
          {{ userInfo.info.nick_name }}
        </h2>
        <button class="cursor-pointer rounded bg-amber-400 px-3 py-1 text-[12px] text-white transition-colors hover:bg-amber-800" @click="logOut">退出登录</button>
        <div class="mt-3 rounded-lg bg-blue-600 p-3 text-white">
          <p class="text-sm">
            {{ userInfo.info.group_name }}
          </p>
          <p class="text-sm">算力：{{ userInfo.info.wallet.workflow_points }}</p>
          <div class="mt-2 flex items-center justify-center text-xs">
            <button class="cursor-pointer rounded bg-cyan-500 px-3 py-1 transition-colors hover:bg-blue-400" @click="$router.push('/ai/workflow/recharge')">快速充值</button>
          </div>
        </div>
      </div>

      <nav class="flex-1 overflow-y-auto px-3 pb-4">
        <ul class="space-y-1">
          <li v-for="item in menuItems" :key="item.title">
            <router-link v-if="item.isHome || !item.children" :to="item.route" class="flex items-center gap-3 rounded-lg px-4 py-3 text-gray-700 transition-colors hover:bg-white/60">
              <component :is="item.icon" :size="20" class="text-gray-600" />
              <span class="text-sm font-medium">{{ item.title }}</span>
            </router-link>

            <div v-else>
              <button @click="toggleMenu(item.title)" class="flex w-full items-center justify-between rounded-lg px-4 py-3 text-gray-700 transition-colors hover:bg-white/60">
                <div class="flex items-center gap-3">
                  <component :is="item.icon" :size="20" class="text-gray-600" />
                  <span class="text-sm font-medium">{{ item.title }}</span>
                </div>
                <ChevronDown :size="16" class="text-gray-500 transition-transform duration-200" :class="{ 'rotate-180': isExpanded(item.title) }" />
              </button>

              <ul v-show="isExpanded(item.title)" class="mt-1 ml-4 space-y-1">
                <li v-for="child in item.children" :key="child.title">
                  <div v-if="child.children">
                    <button @click.stop="toggleMenu(child.title)" class="flex w-full items-center justify-between rounded-lg px-4 py-2 text-sm text-gray-600 transition-colors hover:bg-white/60 hover:text-blue-600">
                      <div class="flex items-center gap-3">
                        <component :is="child.icon" :size="18" class="text-cyan-500" />
                        <span class="font-medium">{{ child.title }}</span>
                      </div>
                      <ChevronDown :size="14" class="transition-transform duration-200" :class="{ 'rotate-180': isExpanded(child.title) }" />
                    </button>

                    <ul v-show="isExpanded(child.title)" class="mt-1 ml-9 space-y-1 border-l border-blue-100">
                      <li v-for="three in child.children" :key="three.title">
                        <router-link :to="three.route" class="block rounded-md px-4 py-1.5 text-xs text-gray-500 transition-colors hover:bg-blue-50/50 hover:text-blue-600">
                          {{ three.title }}
                        </router-link>
                      </li>
                    </ul>
                  </div>

                  <router-link v-else :to="child.route" class="block rounded-lg px-4 py-2 text-sm text-gray-600 transition-colors hover:bg-white/60 hover:text-blue-600">
                    <div class="flex items-center gap-3">
                      <component :is="child.icon" :size="20" class="text-cyan-500" />
                      <span class="text-sm font-medium text-fuchsia-950">{{ child.title }}</span>
                    </div>
                  </router-link>
                </li>
              </ul>
            </div>
          </li>
        </ul>
      </nav>
    </aside>

    <main class="m-4 ml-0 flex-1 overflow-y-auto rounded-l-2xl pl-5">
      <router-view :key="$route.fullPath" />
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
  background: #bbdefb;
  border-radius: 2px;
}

aside nav::-webkit-scrollbar-thumb:hover {
  background: #90caf9;
}
</style>
