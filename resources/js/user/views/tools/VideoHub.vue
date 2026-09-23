<script setup lang="ts">
import { useRouter } from 'vue-router';
import { BookOpen, Clapperboard, Film, Lock, Megaphone, PlayCircle, Sparkles, Video } from 'lucide-vue-next';

const router = useRouter();

const videoTypes = [
  {
    title: '绘本生成',
    status: '已接入',
    icon: BookOpen,
    route: '/tools/storybook-video',
    desc: '适合英语绘本、情绪教育、亲子启蒙类内容。先走静态分镜图、双语字幕、音色朗读、BGM、封面片尾和发布素材包。',
    points: ['脚本拆分', '资产一致性', '分镜图确认', '静态合成'],
    enabled: true,
  },
  {
    title: '短剧生成',
    status: '已接入',
    icon: Film,
    route: '/tools/short-drama-video',
    desc: '按完整短剧生产流程组织，支持项目、章节、分镜准备、角色场景道具服装资产、镜头工作室、任务中心和剪辑输出。',
    points: ['剧本拆解', '资产管理', '镜头工作室', '剪辑输出'],
    enabled: true,
  },
  {
    title: '动画绘本',
    status: '测试中',
    icon: Video,
    route: '/tools/animated-storybook-video',
    desc: '复制绘本生成流程，在分镜图确认后增加首帧图生视频。重点测试低头、眼神、肩膀、手部和呼吸等角色表演，不把推近当作主要动作。',
    points: ['分镜生图', '角色表演动画', '动画确认', '混音组装'],
    enabled: true,
  },
  {
    title: '本地绘本工作台',
    status: '本机 H3',
    icon: Video,
    route: '/tools/local-storybook-video',
    desc: '复用动画绘本资产与分镜流程，先生成逐镜情绪配音，再按真实音频时长调用本机 H3，审核后逐镜超分至 2K。',
    points: ['分镜配音', '时长规划', '本机 H3', '分镜超分'],
    enabled: true,
  },
  {
    title: '宣传片生成',
    status: '已接入',
    icon: Megaphone,
    route: '/tools/promotion-video',
    desc: '沉淀宣传片完整制作流程：Brief、旁白脚本、风格资产、分镜控制表、首帧与宫格参考、图生视频、配音音乐和交付制作包。',
    points: ['策划拆解', '分镜控制表', '首帧宫格', '制作包导出'],
    enabled: true,
  },
  {
    title: '线索类短视频',
    status: '已接入',
    icon: Clapperboard,
    route: '/tools/lead-video',
    desc: '一条项目对应一条竖屏短视频，复用短剧的脚本拆解、资产一致性、分镜工作室、任务中心和剪辑输出流程。',
    points: ['文案库导入', '钩子拆解', '分镜与资产', '转化动作'],
    enabled: true,
  },
];

function openType(route: string) {
  if (!route) return;
  router.push(route);
}
</script>

<template>
  <div class="min-h-screen bg-slate-50 p-6 text-slate-900 md:p-10">
    <div class="mx-auto max-w-7xl space-y-6">
      <header class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
          <div class="inline-flex items-center gap-2 rounded-full bg-cyan-50 px-3 py-1 text-xs font-black text-cyan-700">
            <PlayCircle :size="14" />
            附加小工具
          </div>
          <h1 class="mt-3 text-3xl font-black tracking-tight">视频生成</h1>
          <p class="mt-2 max-w-3xl text-sm leading-7 text-slate-500">这里不再使用旧的扣子 API 视频模板。视频生产按类型进入独立工作台，每个工作台保存自己的脚本、资产、分镜、生成参数和发布素材。</p>
        </div>
      </header>

      <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5">
        <article v-for="item in videoTypes" :key="item.title" class="group overflow-hidden rounded-[2rem] border border-slate-100 bg-white shadow-sm transition" :class="item.enabled ? 'hover:-translate-y-0.5 hover:border-cyan-200 hover:shadow-md' : 'opacity-70'">
          <div class="border-b border-slate-100 bg-gradient-to-br from-slate-950 via-slate-900 to-cyan-900 p-5 text-white">
            <div class="flex items-start justify-between gap-4">
              <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-white/10">
                <component :is="item.icon" :size="24" />
              </div>
              <span class="rounded-full bg-white/15 px-3 py-1 text-xs font-black">{{ item.status }}</span>
            </div>
            <h2 class="mt-5 text-2xl font-black">{{ item.title }}</h2>
            <p class="mt-3 min-h-[72px] text-sm leading-6 text-white/75">{{ item.desc }}</p>
          </div>

          <div class="space-y-5 p-5">
            <div class="flex flex-wrap gap-2">
              <span v-for="point in item.points" :key="point" class="rounded-full bg-slate-50 px-3 py-1 text-xs font-black text-slate-500">
                {{ point }}
              </span>
            </div>
            <button
              class="inline-flex w-full items-center justify-center gap-2 rounded-2xl px-4 py-3 text-sm font-black transition"
              :class="item.enabled ? 'bg-cyan-600 text-white hover:bg-cyan-700' : 'cursor-not-allowed bg-slate-100 text-slate-400'"
              :disabled="!item.enabled"
              @click="openType(item.route)"
            >
              <Sparkles v-if="item.enabled" :size="17" />
              <Lock v-else :size="17" />
              {{ item.enabled ? '进入工作台' : '后续接入' }}
            </button>
          </div>
        </article>
      </div>
    </div>
  </div>
</template>
