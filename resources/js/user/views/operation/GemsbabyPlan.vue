<script setup lang="ts">
import {
  ArrowRight,
  BarChart3,
  CheckCircle2,
  ClipboardList,
  MessageCircle,
  Package,
  PenLine,
  Radar,
  Repeat2,
  Sparkles,
  Target,
} from 'lucide-vue-next';
import { useRouter } from 'vue-router';

const router = useRouter();

const priorities = [
  {
    title: '第一优先级：小红书',
    role: '公域获客',
    reason: '先用对标和热点验证选题，测试封面、标题、痛点和评论区咨询量。',
    action: '生成小红书图文',
    type: 'xiaohongshu_bomb',
    prompt: '鲸贝英语｜小红书种草图文。目标用户：4-15岁孩子妈妈，重点围绕真人外教一对一、菲教性价比、固定老师、高频25分钟、孩子不敢开口、课内成绩和真实交流的冲突。请生成可发布的小红书图文草稿，包含标题、封面文字、正文、标签、评论区引导和6图图片逻辑。',
  },
  {
    title: '第二优先级：闲鱼',
    role: '搜索承接和成交',
    reason: '闲鱼有明确需求用户，适合低价体验课、问询承接和详情页转化。',
    action: '改写闲鱼详情',
    type: 'public_domain_xianyu_rewrite',
    prompt: '英语外教一对一体验课，6.6元体验一节。请围绕鲸贝英语的产品资产改写成闲鱼详情页，强调适合孩子英语启蒙、口语提升、固定外教、微信上课、25分钟课堂、助教服务，表达要像真实卖家，不要像硬广。',
  },
  {
    title: '第三优先级：朋友圈/私聊',
    role: '私域信任承接',
    reason: '朋友圈负责持续存在感，私聊负责诊断、异议处理和推动试听。',
    action: '生成朋友圈文案',
    type: 'private_domain_moments',
    prompt: '鲸贝英语朋友圈。主题：很多孩子英语卷了很久，真正卡住的不是单词量，而是不敢和真人开口。请生成一条像真人发的朋友圈，轻轻带到固定外教和高频25分钟，不要硬广。',
  },
];

const channelGroups = [
  {
    name: '私域',
    platforms: '微信、企业微信、朋友圈、私聊、社群',
    goal: '建立可信人设和长期影响，让线索进入一对一诊断。',
    content: '朋友圈观察、家长问题答疑、试听反馈复盘、私聊承接话术。',
    metric: '私聊数、试听预约数、成交转化率、复购意向。',
  },
  {
    name: '半公域',
    platforms: '公众号、视频号、小绿书',
    goal: '系统解释产品、方法和信任逻辑，承接公域后导流微信。',
    content: '避坑长文、案例拆解、外教选择方法、课程体系解释。',
    metric: '阅读完成、收藏、加微、咨询关键词。',
  },
  {
    name: '公域',
    platforms: '小红书、闲鱼、抖音、B站',
    goal: '获取陌生流量，测试钩子，把有效选题放大。',
    content: '小红书图文、闲鱼详情、短视频脚本、评论区截流话术。',
    metric: '曝光、点击、收藏、评论、私信、加微、试听。',
  },
];

const sprintTasks = [
  '每天采集小红书/闲鱼对标素材，保留高互动、高相关、高转化潜力内容。',
  '每天生产3条小红书草稿、2条朋友圈、1条闲鱼详情或标题优化。',
  '发布后记录曝光、点赞、收藏、评论、私信、加微、试听和成交。',
  '每周复盘高数据选题，把有效钩子改成多版本继续发或投流放大。',
];

const metricRows = [
  ['流量', '曝光、点击、完读、停留', '判断选题和封面是否有效'],
  ['互动', '点赞、收藏、评论、求推荐', '判断情绪和痛点是否命中'],
  ['线索', '私信、加微、咨询关键词', '判断内容是否能导流'],
  ['转化', '试听、付款、复购、转介绍', '判断项目是否真正变现'],
];

const openWorkflow = (type: string, prompt: string) => {
  router.push({
    path: '/ai/workflow',
    query: { type, project: 'gemsbaby_english', prompt },
  });
};
</script>

<template>
  <div class="mx-auto max-w-7xl space-y-6 px-4 py-4 sm:px-6 lg:px-8 lg:py-8">
    <section class="overflow-hidden rounded-3xl bg-slate-950 text-white">
      <div class="grid gap-6 p-6 lg:grid-cols-[1.15fr_0.85fr] lg:p-8">
        <div>
          <div class="inline-flex items-center gap-2 rounded-full bg-cyan-400/10 px-4 py-2 text-sm font-bold text-cyan-200">
            <Radar :size="16" /> 鲸贝英语落地项目
          </div>
          <h1 class="mt-5 text-3xl font-black tracking-normal sm:text-4xl">
            三域渠道 + 27支点，先跑通内容到线索的闭环
          </h1>
          <p class="mt-4 max-w-3xl text-sm leading-7 text-slate-300 sm:text-base">
            当前阶段不追求全平台铺满，先用小红书验证选题，用闲鱼承接搜索需求，用朋友圈和私聊建立信任。所有内容都围绕一个目标：明确产品和用户，拿到线索，验证成交。
          </p>
        </div>

        <div class="rounded-3xl bg-white p-5 text-slate-900">
          <div class="flex items-center gap-3">
            <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-cyan-50 text-cyan-600">
              <Target :size="26" />
            </div>
            <div>
              <div class="text-sm font-bold text-slate-500">本周执行目标</div>
              <div class="text-xl font-black">跑出第一批有效线索</div>
            </div>
          </div>
          <div class="mt-5 grid gap-3 text-sm text-slate-600">
            <div class="flex gap-2"><CheckCircle2 class="mt-0.5 text-emerald-500" :size="17" /> 完成产品资产库默认挂载</div>
            <div class="flex gap-2"><CheckCircle2 class="mt-0.5 text-emerald-500" :size="17" /> 生产可发布的小红书/闲鱼/朋友圈草稿</div>
            <div class="flex gap-2"><CheckCircle2 class="mt-0.5 text-emerald-500" :size="17" /> 记录线索量、试听量和成交反馈</div>
          </div>
        </div>
      </div>
    </section>

    <section class="grid gap-4 lg:grid-cols-3">
      <article
        v-for="item in priorities"
        :key="item.title"
        class="rounded-3xl border border-slate-100 bg-white p-5 shadow-sm"
      >
        <div class="flex items-start justify-between gap-3">
          <div>
            <div class="text-xs font-black text-cyan-600">{{ item.role }}</div>
            <h2 class="mt-2 text-xl font-black text-slate-900">{{ item.title }}</h2>
          </div>
          <Sparkles class="text-cyan-500" :size="22" />
        </div>
        <p class="mt-4 min-h-16 text-sm leading-7 text-slate-600">{{ item.reason }}</p>
        <button
          class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-2xl bg-slate-950 px-4 py-3 text-sm font-bold text-white transition hover:bg-slate-800"
          @click="openWorkflow(item.type, item.prompt)"
        >
          {{ item.action }} <ArrowRight :size="17" />
        </button>
      </article>
    </section>

    <section class="rounded-3xl border border-slate-100 bg-white p-5 shadow-sm sm:p-6">
      <div class="mb-5 flex items-center gap-3">
        <Package class="text-cyan-600" :size="24" />
        <div>
          <h2 class="text-xl font-black text-slate-900">三大渠道执行规划</h2>
          <p class="mt-1 text-sm text-slate-500">每个平台内容要重写，不机械搬运。</p>
        </div>
      </div>

      <div class="grid gap-4 lg:grid-cols-3">
        <div v-for="group in channelGroups" :key="group.name" class="rounded-2xl bg-slate-50 p-5">
          <div class="text-lg font-black text-slate-900">{{ group.name }}</div>
          <div class="mt-2 text-xs font-bold text-cyan-700">{{ group.platforms }}</div>
          <div class="mt-4 space-y-3 text-sm leading-7 text-slate-600">
            <p><span class="font-bold text-slate-900">任务：</span>{{ group.goal }}</p>
            <p><span class="font-bold text-slate-900">内容：</span>{{ group.content }}</p>
            <p><span class="font-bold text-slate-900">指标：</span>{{ group.metric }}</p>
          </div>
        </div>
      </div>
    </section>

    <section class="grid gap-6 lg:grid-cols-[0.95fr_1.05fr]">
      <div class="rounded-3xl border border-slate-100 bg-white p-5 shadow-sm sm:p-6">
        <div class="mb-5 flex items-center gap-3">
          <ClipboardList class="text-cyan-600" :size="24" />
          <h2 class="text-xl font-black text-slate-900">每日SOP</h2>
        </div>
        <ol class="space-y-3">
          <li v-for="(task, index) in sprintTasks" :key="task" class="flex gap-3 rounded-2xl bg-slate-50 p-4 text-sm leading-7 text-slate-700">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-cyan-600 text-xs font-black text-white">{{ index + 1 }}</span>
            <span>{{ task }}</span>
          </li>
        </ol>
      </div>

      <div class="rounded-3xl border border-slate-100 bg-white p-5 shadow-sm sm:p-6">
        <div class="mb-5 flex items-center gap-3">
          <BarChart3 class="text-cyan-600" :size="24" />
          <h2 class="text-xl font-black text-slate-900">数据复盘口径</h2>
        </div>
        <div class="overflow-hidden rounded-2xl border border-slate-100">
          <div
            v-for="row in metricRows"
            :key="row[0]"
            class="grid gap-3 border-b border-slate-100 p-4 text-sm last:border-b-0 sm:grid-cols-[80px_1fr_1fr]"
          >
            <div class="font-black text-slate-900">{{ row[0] }}</div>
            <div class="text-slate-600">{{ row[1] }}</div>
            <div class="text-slate-500">{{ row[2] }}</div>
          </div>
        </div>
      </div>
    </section>

    <section class="rounded-3xl border border-cyan-100 bg-cyan-50 p-5 sm:p-6">
      <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
          <h2 class="text-xl font-black text-slate-900">建议今天先执行</h2>
          <p class="mt-1 text-sm text-slate-600">先从小红书生成3条图文草稿，再把其中最适合转化的一条改成闲鱼详情页和朋友圈承接文案。</p>
        </div>
        <div class="flex flex-wrap gap-3">
          <button class="inline-flex items-center gap-2 rounded-2xl bg-white px-4 py-3 text-sm font-bold text-slate-800 shadow-sm" @click="router.push('/assets/product')">
            <PenLine :size="17" /> 产品资产库
          </button>
          <button class="inline-flex items-center gap-2 rounded-2xl bg-cyan-600 px-4 py-3 text-sm font-bold text-white shadow-sm hover:bg-cyan-700" @click="openWorkflow(priorities[0].type, priorities[0].prompt)">
            <Repeat2 :size="17" /> 开始生成
          </button>
          <button class="inline-flex items-center gap-2 rounded-2xl bg-slate-950 px-4 py-3 text-sm font-bold text-white shadow-sm hover:bg-slate-800" @click="openWorkflow('private_domain_moments', priorities[2].prompt)">
            <MessageCircle :size="17" /> 朋友圈承接
          </button>
        </div>
      </div>
    </section>
  </div>
</template>
