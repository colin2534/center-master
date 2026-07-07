<script setup lang="ts">
import {
  AlertTriangle,
  ArrowRight,
  Bell,
  BookOpen,
  CheckCircle2,
  ChevronRight,
  Clock,
  Database,
  FileText,
  Home,
  Image,
  KeyRound,
  Menu,
  Mic2,
  MoreHorizontal,
  Play,
  Plus,
  RefreshCcw,
  Search,
  Settings,
  Sparkles,
  Upload,
  User,
  Users,
  Video,
  Wallet,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

type PreviewMode = 'dashboard' | 'video' | 'mobile';

const activeMode = ref<PreviewMode>('dashboard');

const previewTabs: { key: PreviewMode; label: string }[] = [
  { key: 'dashboard', label: '运营控制台' },
  { key: 'video', label: '视频工作台' },
  { key: 'mobile', label: '移动端' },
];

const sidebarItems = [
  { title: '工作台', icon: Home, active: true },
  { title: '内容生产', icon: Sparkles },
  { title: '视频工厂', icon: Video },
  { title: '资产库', icon: Database },
  { title: '声音与配音', icon: Mic2 },
  { title: '模型接入', icon: KeyRound },
  { title: '账单设置', icon: Wallet },
  { title: '系统设置', icon: Settings },
];

const metricCards = [
  { label: '今日生成', value: '32', unit: '条内容', trend: '+18%', icon: Sparkles, tone: 'teal' },
  { label: '待确认任务', value: '7', unit: '个镜头', trend: '3 个失败', icon: Clock, tone: 'amber' },
  { label: '本月消耗', value: '128.40', unit: '元', trend: '预算正常', icon: Wallet, tone: 'blue' },
  { label: '可用余额', value: '286.60', unit: '元', trend: '自动提醒', icon: CheckCircle2, tone: 'emerald' },
];

const productionCards = [
  {
    title: '图文内容生产',
    desc: '公众号、小红书、小绿书、闲鱼文案',
    icon: FileText,
    count: '12 个草稿',
    accent: 'bg-teal-500',
  },
  {
    title: '短视频生产',
    desc: '绘本、宣传片、短剧、数字人口播',
    icon: Video,
    count: '5 个项目',
    accent: 'bg-blue-500',
  },
  {
    title: '图片与素材',
    desc: '提示词模板、角色资产、风格锚点',
    icon: Image,
    count: '89 个素材',
    accent: 'bg-amber-500',
  },
  {
    title: '声音与配音',
    desc: '声音广场、克隆音色、旁白生成',
    icon: Mic2,
    count: '16 个音色',
    accent: 'bg-rose-500',
  },
];

const recentTasks = [
  { name: '绘本视频：学会拒绝的小狐狸', status: '已完成', time: '10 分钟前', good: true },
  { name: '宣传片：和字里的新疆同心路', status: '待复核', time: '42 分钟前', good: false },
  { name: '闲鱼资料商品：自动发货话术', status: '生成中', time: '1 小时前', good: true },
  { name: '公众号首篇：热点拆解英语表达', status: '草稿', time: '昨天', good: true },
];

const workflowSteps = [
  { title: '脚本输入', desc: '标题、正文、时长、受众', done: true },
  { title: '分镜拆解', desc: '旁白、镜头、资产关系', done: true },
  { title: '画面确认', desc: '首帧图、宫格图、重生成', done: true, active: true },
  { title: '视频生成', desc: '模型、时长、运镜、参考图', done: false },
  { title: '组装输出', desc: '配音、字幕、BGM、导出', done: false },
];

const storyboardCards = [
  { code: 'S27', title: '现代社区生活', status: '已确认', color: 'from-teal-100 to-sky-100' },
  { code: 'S28', title: '巴扎日常交流', status: '待重生', color: 'from-amber-100 to-orange-100' },
  { code: 'S29', title: '信息传递', status: '生成中', color: 'from-blue-100 to-indigo-100' },
  { code: 'S30', title: '时代连接', status: '草稿', color: 'from-slate-100 to-zinc-100' },
];

const mobileTasks = [
  { title: '确认 S29 第一帧图', status: '待处理', icon: Image },
  { title: '重新生成宣传片镜头', status: '进行中', icon: Video },
  { title: '检查充值订单状态', status: '已完成', icon: Wallet },
];

const activeTitle = computed(() => previewTabs.find((item) => item.key === activeMode.value)?.label || '');
</script>

<template>
  <div class="min-h-screen bg-[#f5f7fb] text-slate-950">
    <div class="flex min-h-screen">
      <aside class="hidden w-[284px] shrink-0 bg-[#101828] text-white xl:block">
        <div class="border-b border-white/10 px-6 py-6">
          <div class="flex items-center gap-3">
            <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-teal-400 text-slate-950">
              <Sparkles :size="21" />
            </div>
            <div>
              <div class="text-base font-black">新媒体工作台</div>
              <div class="text-xs text-slate-400">AI Content OS</div>
            </div>
          </div>
        </div>

        <nav class="px-4 py-5">
          <div class="mb-3 px-3 text-xs font-bold uppercase tracking-[0.18em] text-slate-500">Workspace</div>
          <button
            v-for="item in sidebarItems"
            :key="item.title"
            class="mb-1 flex w-full items-center justify-between rounded-lg px-3 py-2.5 text-sm font-semibold transition"
            :class="item.active ? 'bg-white text-slate-950 shadow-sm' : 'text-slate-400 hover:bg-white/8 hover:text-white'"
          >
            <span class="flex items-center gap-3">
              <component :is="item.icon" :size="18" />
              <span>{{ item.title }}</span>
            </span>
            <ChevronRight v-if="item.active" :size="15" />
          </button>
        </nav>

        <div class="mx-4 mt-8 rounded-lg border border-white/10 bg-white/6 p-4">
          <div class="text-xs font-bold text-slate-400">当前余额</div>
          <div class="mt-2 flex items-end justify-between gap-3">
            <div class="text-2xl font-black">¥286.60</div>
            <button class="rounded-md bg-teal-400 px-3 py-1.5 text-xs font-black text-slate-950">充值</button>
          </div>
        </div>
      </aside>

      <main class="min-w-0 flex-1">
        <header class="sticky top-0 z-20 border-b border-slate-200 bg-white/90 backdrop-blur">
          <div class="flex items-center justify-between gap-4 px-4 py-4 lg:px-8">
            <div class="flex min-w-0 items-center gap-3">
              <button class="flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 xl:hidden">
                <Menu :size="20" />
              </button>
              <div class="min-w-0">
                <div class="truncate text-lg font-black">{{ activeTitle }}</div>
                <div class="truncate text-xs text-slate-500">设计预览，不影响现有业务页面</div>
              </div>
            </div>

            <div class="hidden min-w-[320px] items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-400 lg:flex">
              <Search :size="17" />
              <span>搜索项目、素材、分镜、订单</span>
            </div>

            <div class="flex items-center gap-2">
              <button class="hidden rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-bold text-slate-700 sm:block">新建项目</button>
              <button class="flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600">
                <Bell :size="19" />
              </button>
              <button class="flex h-10 w-10 items-center justify-center rounded-lg bg-slate-950 text-white">
                <User :size="19" />
              </button>
            </div>
          </div>
          <div class="flex gap-2 overflow-x-auto px-4 pb-4 lg:px-8">
            <button
              v-for="tab in previewTabs"
              :key="tab.key"
              class="shrink-0 rounded-lg px-4 py-2 text-sm font-black transition"
              :class="activeMode === tab.key ? 'bg-slate-950 text-white' : 'border border-slate-200 bg-white text-slate-600'"
              @click="activeMode = tab.key"
            >
              {{ tab.label }}
            </button>
          </div>
        </header>

        <section v-if="activeMode === 'dashboard'" class="px-4 py-6 lg:px-8">
          <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <article v-for="card in metricCards" :key="card.label" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
              <div class="flex items-start justify-between gap-4">
                <div>
                  <div class="text-sm font-bold text-slate-500">{{ card.label }}</div>
                  <div class="mt-3 flex items-end gap-2">
                    <span class="text-3xl font-black tracking-tight">{{ card.value }}</span>
                    <span class="pb-1 text-sm font-bold text-slate-500">{{ card.unit }}</span>
                  </div>
                </div>
                <div class="flex h-11 w-11 items-center justify-center rounded-lg bg-slate-100 text-slate-700">
                  <component :is="card.icon" :size="21" />
                </div>
              </div>
              <div class="mt-4 text-xs font-bold" :class="card.tone === 'amber' ? 'text-amber-600' : 'text-teal-700'">{{ card.trend }}</div>
            </article>
          </div>

          <div class="mt-5 grid gap-5 xl:grid-cols-[minmax(0,1fr)_360px]">
            <section>
              <div class="mb-3 flex items-center justify-between">
                <h2 class="text-lg font-black">生产入口</h2>
                <button class="flex items-center gap-1 text-sm font-bold text-teal-700">
                  全部能力
                  <ArrowRight :size="16" />
                </button>
              </div>
              <div class="grid gap-4 md:grid-cols-2">
                <article v-for="card in productionCards" :key="card.title" class="group rounded-lg border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                  <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                      <div class="flex items-center gap-3">
                        <div class="flex h-10 w-10 items-center justify-center rounded-lg text-white" :class="card.accent">
                          <component :is="card.icon" :size="20" />
                        </div>
                        <h3 class="truncate text-base font-black">{{ card.title }}</h3>
                      </div>
                      <p class="mt-4 text-sm leading-6 text-slate-500">{{ card.desc }}</p>
                    </div>
                    <ChevronRight class="mt-2 text-slate-300 transition group-hover:text-slate-700" :size="20" />
                  </div>
                  <div class="mt-5 flex items-center justify-between border-t border-slate-100 pt-4">
                    <span class="text-xs font-bold text-slate-400">最近资产</span>
                    <span class="text-sm font-black text-slate-700">{{ card.count }}</span>
                  </div>
                </article>
              </div>
            </section>

            <aside class="space-y-5">
              <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <div class="mb-4 flex items-center justify-between">
                  <h2 class="text-base font-black">最近项目</h2>
                  <MoreHorizontal :size="19" class="text-slate-400" />
                </div>
                <div class="space-y-3">
                  <div v-for="task in recentTasks" :key="task.name" class="rounded-lg border border-slate-100 bg-slate-50 p-3">
                    <div class="line-clamp-1 text-sm font-black">{{ task.name }}</div>
                    <div class="mt-2 flex items-center justify-between gap-2 text-xs">
                      <span class="font-bold" :class="task.good ? 'text-teal-700' : 'text-amber-700'">{{ task.status }}</span>
                      <span class="text-slate-400">{{ task.time }}</span>
                    </div>
                  </div>
                </div>
              </section>

              <section class="rounded-lg border border-slate-200 bg-[#101828] p-5 text-white shadow-sm">
                <div class="flex items-center gap-2 text-sm font-black">
                  <AlertTriangle :size="18" class="text-amber-300" />
                  模型状态
                </div>
                <div class="mt-4 space-y-3 text-sm">
                  <div class="flex items-center justify-between">
                    <span class="text-slate-300">Chat 默认</span>
                    <span class="font-black text-teal-300">已连接</span>
                  </div>
                  <div class="flex items-center justify-between">
                    <span class="text-slate-300">GPT Image 2</span>
                    <span class="font-black text-teal-300">可用</span>
                  </div>
                  <div class="flex items-center justify-between">
                    <span class="text-slate-300">Happy Horse</span>
                    <span class="font-black text-amber-300">余额关注</span>
                  </div>
                </div>
              </section>
            </aside>
          </div>
        </section>

        <section v-else-if="activeMode === 'video'" class="grid min-h-[calc(100vh-129px)] gap-0 xl:grid-cols-[280px_minmax(0,1fr)_360px]">
          <aside class="border-r border-slate-200 bg-white p-5">
            <div class="mb-5 flex items-center justify-between">
              <div>
                <div class="text-lg font-black">宣传片生成</div>
                <div class="text-xs text-slate-500">项目：和字里的同心路</div>
              </div>
              <button class="flex h-9 w-9 items-center justify-center rounded-lg bg-slate-100 text-slate-700">
                <Plus :size="18" />
              </button>
            </div>
            <div class="space-y-2">
              <button
                v-for="(step, index) in workflowSteps"
                :key="step.title"
                class="flex w-full gap-3 rounded-lg border p-3 text-left transition"
                :class="step.active ? 'border-teal-300 bg-teal-50' : 'border-slate-100 bg-white hover:bg-slate-50'"
              >
                <span
                  class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-black"
                  :class="step.done ? 'bg-teal-600 text-white' : 'bg-slate-100 text-slate-400'"
                >
                  {{ index + 1 }}
                </span>
                <span class="min-w-0">
                  <span class="block text-sm font-black">{{ step.title }}</span>
                  <span class="mt-1 block text-xs leading-5 text-slate-500">{{ step.desc }}</span>
                </span>
              </button>
            </div>
          </aside>

          <section class="min-w-0 p-5 lg:p-8">
            <div class="mb-5 flex flex-col justify-between gap-3 lg:flex-row lg:items-center">
              <div>
                <h1 class="text-2xl font-black tracking-tight">画面确认</h1>
                <p class="mt-1 text-sm text-slate-500">批量审阅首帧图和宫格参考，确认后进入视频生成。</p>
              </div>
              <div class="flex gap-2">
                <button class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-black text-slate-700">
                  <Upload :size="17" />
                  导入素材
                </button>
                <button class="flex items-center gap-2 rounded-lg bg-slate-950 px-4 py-2 text-sm font-black text-white">
                  <Play :size="17" />
                  批量生成视频
                </button>
              </div>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
              <article v-for="card in storyboardCards" :key="card.code" class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="aspect-video bg-gradient-to-br" :class="card.color">
                  <div class="flex h-full items-center justify-center">
                    <div class="w-[72%] rounded-lg border border-white/70 bg-white/55 p-5 text-center backdrop-blur">
                      <div class="text-xs font-black uppercase tracking-[0.24em] text-slate-500">{{ card.code }}</div>
                      <div class="mt-2 text-lg font-black text-slate-900">{{ card.title }}</div>
                    </div>
                  </div>
                </div>
                <div class="p-4">
                  <div class="flex items-start justify-between gap-3">
                    <div>
                      <h3 class="font-black">{{ card.code }} {{ card.title }}</h3>
                      <p class="mt-1 text-sm leading-6 text-slate-500">镜头保持真实生活质感，避免不可控文字和敏感服饰细节。</p>
                    </div>
                    <span
                      class="shrink-0 rounded-md px-2 py-1 text-xs font-black"
                      :class="card.status === '已确认' ? 'bg-teal-50 text-teal-700' : card.status === '待重生' ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-600'"
                    >
                      {{ card.status }}
                    </span>
                  </div>
                  <div class="mt-4 flex flex-wrap gap-2">
                    <button class="rounded-md border border-slate-200 px-3 py-2 text-xs font-black text-slate-700">编辑提示词</button>
                    <button class="flex items-center gap-1 rounded-md border border-slate-200 px-3 py-2 text-xs font-black text-slate-700">
                      <RefreshCcw :size="14" />
                      重新生成
                    </button>
                    <button class="rounded-md bg-teal-600 px-3 py-2 text-xs font-black text-white">确认</button>
                  </div>
                </div>
              </article>
            </div>
          </section>

          <aside class="hidden border-l border-slate-200 bg-white p-5 xl:block">
            <section>
              <div class="mb-4 flex items-center justify-between">
                <h2 class="text-base font-black">项目预览</h2>
                <MoreHorizontal :size="18" class="text-slate-400" />
              </div>
              <div class="overflow-hidden rounded-lg border border-slate-200 bg-slate-950">
                <div class="aspect-video bg-gradient-to-br from-slate-800 via-slate-900 to-teal-950"></div>
                <div class="border-t border-white/10 p-4 text-white">
                  <div class="text-sm font-black">00:58 / 04:30</div>
                  <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-white/10">
                    <div class="h-full w-[22%] rounded-full bg-teal-400"></div>
                  </div>
                </div>
              </div>
            </section>

            <section class="mt-6">
              <h2 class="mb-4 text-base font-black">资产面板</h2>
              <div class="space-y-3">
                <div class="rounded-lg border border-slate-200 p-3">
                  <div class="flex items-center gap-3">
                    <BookOpen :size="18" class="text-teal-700" />
                    <div>
                      <div class="text-sm font-black">旁白稿</div>
                      <div class="text-xs text-slate-500">43 段，已生成语音</div>
                    </div>
                  </div>
                </div>
                <div class="rounded-lg border border-slate-200 p-3">
                  <div class="flex items-center gap-3">
                    <Image :size="18" class="text-blue-700" />
                    <div>
                      <div class="text-sm font-black">首帧图</div>
                      <div class="text-xs text-slate-500">43 张，3 张待修改</div>
                    </div>
                  </div>
                </div>
                <div class="rounded-lg border border-slate-200 p-3">
                  <div class="flex items-center gap-3">
                    <Mic2 :size="18" class="text-rose-700" />
                    <div>
                      <div class="text-sm font-black">宣传片男声</div>
                      <div class="text-xs text-slate-500">Fish Audio 已连接</div>
                    </div>
                  </div>
                </div>
              </div>
            </section>
          </aside>
        </section>

        <section v-else class="px-4 py-8 lg:px-8">
          <div class="mx-auto grid max-w-6xl gap-8 lg:grid-cols-[minmax(0,1fr)_390px] lg:items-start">
            <div>
              <div class="mb-5">
                <h1 class="text-2xl font-black">移动端审阅体验</h1>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">
                  移动端聚焦确认、预览、轻编辑和重新生成，不承担复杂参数配置。
                </p>
              </div>

              <div class="grid gap-4 md:grid-cols-3">
                <article class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                  <Image class="text-teal-700" :size="24" />
                  <h3 class="mt-4 font-black">大预览</h3>
                  <p class="mt-2 text-sm leading-6 text-slate-500">图片和视频优先占据屏幕主体，减少来回跳转。</p>
                </article>
                <article class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                  <CheckCircle2 class="text-blue-700" :size="24" />
                  <h3 class="mt-4 font-black">快速确认</h3>
                  <p class="mt-2 text-sm leading-6 text-slate-500">待处理项集中显示，确认和重生按钮固定在底部。</p>
                </article>
                <article class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                  <FileText class="text-amber-700" :size="24" />
                  <h3 class="mt-4 font-black">卡片列表</h3>
                  <p class="mt-2 text-sm leading-6 text-slate-500">表格在手机上改成卡片，保留关键状态和操作。</p>
                </article>
              </div>
            </div>

            <div class="mx-auto w-full max-w-[390px] rounded-[28px] border border-slate-300 bg-slate-950 p-3 shadow-2xl">
              <div class="overflow-hidden rounded-[22px] bg-[#f5f7fb]">
                <div class="flex items-center justify-between border-b border-slate-200 bg-white px-4 py-3">
                  <button class="flex h-9 w-9 items-center justify-center rounded-lg bg-slate-100">
                    <Menu :size="18" />
                  </button>
                  <div class="text-center">
                    <div class="text-sm font-black">视频工厂</div>
                    <div class="text-[11px] text-slate-500">3 个待处理</div>
                  </div>
                  <button class="flex h-9 w-9 items-center justify-center rounded-lg bg-slate-950 text-white">
                    <User :size="17" />
                  </button>
                </div>

                <div class="p-4">
                  <div class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="aspect-[4/5] bg-gradient-to-br from-teal-100 via-sky-100 to-amber-100">
                      <div class="flex h-full items-center justify-center px-8 text-center">
                        <div>
                          <div class="text-xs font-black uppercase tracking-[0.22em] text-slate-500">S29</div>
                          <div class="mt-2 text-xl font-black text-slate-950">信息传递</div>
                          <div class="mt-3 text-sm leading-6 text-slate-600">光线从手机滑向远方，画面不出现可读文字。</div>
                        </div>
                      </div>
                    </div>
                    <div class="p-4">
                      <div class="flex items-center justify-between">
                        <div>
                          <div class="font-black">S29 第一帧图</div>
                          <div class="mt-1 text-xs text-slate-500">待确认</div>
                        </div>
                        <span class="rounded-md bg-amber-50 px-2 py-1 text-xs font-black text-amber-700">待处理</span>
                      </div>
                    </div>
                  </div>

                  <div class="mt-4 space-y-2">
                    <div v-for="task in mobileTasks" :key="task.title" class="flex items-center justify-between rounded-lg border border-slate-200 bg-white p-3">
                      <div class="flex min-w-0 items-center gap-3">
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-700">
                          <component :is="task.icon" :size="17" />
                        </div>
                        <div class="min-w-0">
                          <div class="truncate text-sm font-black">{{ task.title }}</div>
                          <div class="mt-0.5 text-xs text-slate-500">{{ task.status }}</div>
                        </div>
                      </div>
                      <ChevronRight :size="17" class="text-slate-300" />
                    </div>
                  </div>
                </div>

                <div class="sticky bottom-0 grid grid-cols-2 gap-2 border-t border-slate-200 bg-white p-3">
                  <button class="rounded-lg border border-slate-200 px-3 py-3 text-sm font-black text-slate-700">重新生成</button>
                  <button class="rounded-lg bg-slate-950 px-3 py-3 text-sm font-black text-white">确认通过</button>
                </div>
              </div>
            </div>
          </div>
        </section>
      </main>
    </div>
  </div>
</template>
