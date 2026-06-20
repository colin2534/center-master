<script setup lang="ts">
import { useRouter } from 'vue-router';
import { Copy, Image as ImageIcon, Sparkles, Wand2 } from 'lucide-vue-next';

const router = useRouter();

const templates = [
  {
    title: '小红书教育封面',
    scene: '公域种草',
    color: 'from-rose-50 via-white to-cyan-50',
    badge: '强钩子 + 留标题区',
    prompt: '一张小红书教育类首图：一位7岁孩子坐在家里书桌前，用平板和线上外教一对一练英语口语，妈妈在旁边看学习反馈。画面真实、有生活感、干净明亮，主体靠前，右侧留出可放标题的空白区域，适合添加“孩子不敢开口怎么办”这类标题。不要出现水印、乱码文字和夸张广告元素。',
  },
  {
    title: '朋友圈真实配图',
    scene: '私域信任',
    color: 'from-emerald-50 via-white to-sky-50',
    badge: '日常感 + 人味',
    prompt: '一张适合微信朋友圈的真实生活配图：晚饭后，孩子在家里安静地上一节25分钟线上外教课，平板屏幕里有外教微笑互动，桌面有绘本和铅笔，妈妈在旁边不打扰地看着。画面温暖自然，像真实家长随手记录，不像商业海报，不要文字和水印。',
  },
  {
    title: '闲鱼服务主图',
    scene: '交易转化',
    color: 'from-amber-50 via-white to-orange-50',
    badge: '清楚可信 + 咨询导向',
    prompt: '一张闲鱼服务类商品主图：展示在线英语外教一对一服务，画面包含平板上课界面、课程教材、清爽的桌面和亲和的学习氛围。突出“线上外教1对1、固定老师、微信上课、省心”的可信感。构图清晰，适合作为商品首图，不要过度低价广告感，不要水印和乱码文字。',
  },
  {
    title: '儿童绘本分镜',
    scene: '短视频内容号',
    color: 'from-lime-50 via-white to-teal-50',
    badge: '角色大 + 轮廓清晰',
    prompt: '高清横屏16:9儿童英语绘本动画风格分镜图：小狐狸穿黄色上衣、蓝色背带裤、红白格围巾，站在温暖森林小路上，表情有点累但可爱。主体角色占画面高度45%-60%，五官大而清楚，使用干净明确的深棕色或深灰色轮廓线，角色颜色鲜明，第一眼能被看到。背景保持温馨森林绘本感，但略柔和、略虚化、低对比，角色背后留一块相对干净的深绿色或低饱和背景区域，避免花草树干和强光压住主体。不要过度水彩晕染，不要泥版画质感，不要让角色融入背景，不要文字和水印。',
  },
  {
    title: '鱼哥专业IP配图',
    scene: '品牌名片',
    color: 'from-slate-50 via-white to-blue-50',
    badge: '专业 + 克制',
    prompt: '一张低调专业的新媒体教育IP配图：一位年轻男性教育创业者在简洁办公室里查看学员学习数据和课程反馈，桌面有电脑、笔记本和英语教材。整体气质克制、可信、专业，不要太商务老套，不要夸张摆拍，不要文字和水印。',
  },
  {
    title: '课程体系解释图',
    scene: '半公域讲解',
    color: 'from-violet-50 via-white to-cyan-50',
    badge: '结构清晰 + 可解释',
    prompt: '一张适合公众号或视频号的课程体系解释配图：在线英语学习成长阶梯，从启蒙、预备、进阶到飞跃，配合孩子上课、外教互动、课后反馈的小场景插画。画面清晰、可信、轻教育科技感，适合后续叠加文字说明，不要乱码文字和水印。',
  },
];

async function copyPrompt(prompt: string) {
  await navigator.clipboard.writeText(prompt);
}

function useTemplate(prompt: string) {
  router.push({
    path: '/ai/image',
    query: { prompt },
  });
}
</script>

<template>
  <div class="min-h-screen bg-slate-50 p-6 text-slate-900 md:p-10">
    <div class="mx-auto max-w-7xl space-y-6">
      <header class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
          <div class="inline-flex items-center gap-2 rounded-full bg-cyan-50 px-3 py-1 text-xs font-black text-cyan-700">
            <Wand2 :size="14" />
            提示词模板
          </div>
          <h1 class="mt-3 text-3xl font-black tracking-tight">提示词模板</h1>
          <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">
            先用固定模板降低试错。这里的效果图目前是占位预览，后续可以逐步替换成实测高表现模板和真实生成样张。
          </p>
        </div>
        <button
          class="inline-flex items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-white px-5 py-3 text-sm font-black text-slate-700 shadow-sm transition hover:border-cyan-200 hover:text-cyan-700"
          @click="router.push('/ai/image')"
        >
          <Sparkles :size="18" />
          返回常规生成
        </button>
      </header>

      <div class="grid gap-5 lg:grid-cols-2 xl:grid-cols-3">
        <article
          v-for="template in templates"
          :key="template.title"
          class="overflow-hidden rounded-[2rem] border border-slate-100 bg-white shadow-sm"
        >
          <div :class="['relative aspect-[4/3] bg-gradient-to-br p-5', template.color]">
            <div class="absolute left-5 top-5 rounded-full bg-white/90 px-3 py-1 text-xs font-black text-slate-600 shadow-sm">
              {{ template.scene }}
            </div>
            <div class="flex h-full items-center justify-center">
              <div class="w-[78%] rounded-[1.5rem] border border-white/80 bg-white/75 p-5 shadow-sm backdrop-blur">
                <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-950 text-white">
                  <ImageIcon :size="24" />
                </div>
                <div class="text-xl font-black">{{ template.title }}</div>
                <div class="mt-2 text-sm font-bold text-cyan-700">{{ template.badge }}</div>
                <div class="mt-4 h-2 w-24 rounded-full bg-cyan-200"></div>
                <div class="mt-2 h-2 w-36 rounded-full bg-slate-200"></div>
              </div>
            </div>
          </div>

          <div class="space-y-4 p-5">
            <div>
              <div class="text-xs font-black text-slate-400">模板提示词</div>
              <p class="mt-2 line-clamp-5 text-sm leading-7 text-slate-600">{{ template.prompt }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
              <button
                class="inline-flex items-center gap-2 rounded-xl bg-slate-950 px-4 py-2.5 text-xs font-black text-white transition hover:bg-slate-800"
                @click="useTemplate(template.prompt)"
              >
                <Sparkles :size="14" />
                带入生成
              </button>
              <button
                class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-black text-slate-600 transition hover:border-cyan-200 hover:text-cyan-700"
                @click="copyPrompt(template.prompt)"
              >
                <Copy :size="14" />
                复制提示词
              </button>
            </div>
          </div>
        </article>
      </div>
    </div>
  </div>
</template>
