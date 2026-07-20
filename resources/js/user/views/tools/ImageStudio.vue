<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  Copy,
  Download,
  History,
  Image as ImageIcon,
  Loader2,
  Sparkles,
  Wand2,
} from 'lucide-vue-next';

type ImageResult = {
  url: string;
  prompt: string;
  model: string;
  size: string;
  billed_amount?: number;
  request_id?: string;
  created_at: string;
};

const route = useRoute();
const router = useRouter();

const prompt = ref('');
const model = ref('gpt-image-2-official');
const size = ref('1024x1024');
const quality = ref('medium');
const purpose = ref('general');
const loading = ref(false);
const error = ref('');
const results = ref<ImageResult[]>([]);
const history = ref<ImageResult[]>([]);

const historyKey = 'jingbei_image_studio_history_v1';

const purposeOptions = [
  {
    value: 'general',
    label: '通用',
    hint: '保持主体清晰、构图干净、商业可用，不要出现水印和乱码文字。',
  },
  {
    value: 'xhs_cover',
    label: '小红书封面',
    hint: '适合小红书首图，画面有明确视觉钩子，主体靠前，留出可放标题的干净区域。',
  },
  {
    value: 'moments',
    label: '朋友圈配图',
    hint: '真实生活感，不做硬广海报，像朋友日常分享中的高质量配图。',
  },
  {
    value: 'xianyu',
    label: '闲鱼主图',
    hint: '突出商品或服务利益点，画面清楚可信，避免过度广告感。',
  },
  {
    value: 'storybook',
    label: '绘本分镜',
    hint: '温馨儿童绘本风格，角色轮廓清晰，表情有情绪，适合16:9横屏视频分镜。',
  },
];

const selectedPurpose = computed(() => purposeOptions.find((item) => item.value === purpose.value) || purposeOptions[0]);
const finalPrompt = computed(() => {
  const base = prompt.value.trim();
  if (!base) return '';
  return `${base}\n\n用途要求：${selectedPurpose.value.hint}`;
});

const canGenerate = computed(() => finalPrompt.value.length >= 5 && !loading.value);

function loadHistory() {
  try {
    const saved = localStorage.getItem(historyKey);
    history.value = saved ? JSON.parse(saved) : [];
  } catch {
    history.value = [];
  }
}

function saveHistory(items: ImageResult[]) {
  history.value = [...items, ...history.value].slice(0, 30);
  localStorage.setItem(historyKey, JSON.stringify(history.value));
}

function applyQueryPrompt() {
  const queryPrompt = route.query.prompt;
  if (typeof queryPrompt === 'string' && queryPrompt.trim()) {
    prompt.value = queryPrompt;
  }
}

async function generateImage() {
  if (!canGenerate.value) return;

  loading.value = true;
  error.value = '';
  results.value = [];

  try {
    const response = await fetch('/user/image-studio/generate', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify({
        prompt: finalPrompt.value,
        model: model.value,
        size: size.value,
        quality: quality.value,
        response_format: 'url',
      }),
    });

    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.code !== 200) {
      throw new Error(data.msg || '图片生成失败，请稍后重试');
    }

    const createdAt = new Date().toISOString();
    const generated = (data.data?.images || []).map((item: { url: string }) => ({
      url: item.url,
      prompt: data.data.prompt || finalPrompt.value,
      model: data.data.model || model.value,
      size: data.data.size || size.value,
      billed_amount: data.data.billed_amount,
      request_id: data.data.request_id,
      created_at: createdAt,
    }));

    results.value = generated;
    saveHistory(generated);
  } catch (e: any) {
    error.value = e?.message || '图片生成失败，请稍后重试';
  } finally {
    loading.value = false;
  }
}

async function copyText(text: string) {
  await navigator.clipboard.writeText(text);
}

async function downloadImage(item: ImageResult) {
  try {
    const response = await fetch(item.url);
    const blob = await response.blob();
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `jingbei-image-${Date.now()}.png`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
  } catch {
    window.open(item.url, '_blank');
  }
}

function openTemplates() {
  router.push('/ai/image/templates');
}

onMounted(() => {
  loadHistory();
  applyQueryPrompt();
});

watch(() => route.query.prompt, applyQueryPrompt);
</script>

<template>
  <div class="min-h-screen bg-slate-50 p-6 text-slate-900 md:p-10">
    <div class="mx-auto max-w-7xl space-y-6">
      <header class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
          <div class="inline-flex items-center gap-2 rounded-full bg-cyan-50 px-3 py-1 text-xs font-black text-cyan-700">
            <Sparkles :size="14" />
            图片生成
          </div>
          <h1 class="mt-3 text-3xl font-black tracking-tight">图片生成</h1>
          <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">
            使用当前账号的默认 API Key 生成图片，结果会进入本地历史，适合小红书封面、朋友圈配图、闲鱼主图和绘本分镜的快速试稿。
          </p>
        </div>
        <button
          class="inline-flex items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-white px-5 py-3 text-sm font-black text-slate-700 shadow-sm transition hover:border-cyan-200 hover:text-cyan-700"
          @click="openTemplates"
        >
          <ImageIcon :size="18" />
          提示词模板
        </button>
      </header>

      <div class="grid gap-6 xl:grid-cols-[420px_1fr]">
        <section class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
          <div class="mb-4 flex items-center gap-2 text-sm font-black">
            <Wand2 :size="18" class="text-cyan-600" />
            生成设置
          </div>

          <label class="block text-xs font-black text-slate-400">用途</label>
          <div class="mt-2 grid grid-cols-2 gap-2">
            <button
              v-for="item in purposeOptions"
              :key="item.value"
              class="rounded-2xl border px-3 py-2 text-sm font-bold transition"
              :class="purpose === item.value ? 'border-cyan-300 bg-cyan-50 text-cyan-700' : 'border-slate-200 text-slate-500 hover:border-slate-300'"
              @click="purpose = item.value"
            >
              {{ item.label }}
            </button>
          </div>

          <label class="mt-5 block text-xs font-black text-slate-400">提示词</label>
          <textarea
            v-model="prompt"
            rows="10"
            class="mt-2 w-full resize-none rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm leading-7 outline-none transition focus:border-cyan-300 focus:bg-white"
            placeholder="描述你想生成的图片。比如：一位5岁小女孩在家用平板上一对一跟外教练口语，画面真实温暖，妈妈在旁边轻松地看反馈..."
          ></textarea>

          <div class="mt-5 grid grid-cols-2 gap-3">
            <label class="block">
              <span class="text-xs font-black text-slate-400">模型</span>
              <select v-model="model" class="mt-2 w-full rounded-2xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none">
                <option value="gpt-image-2-official">gpt-image-2-official（ToAPIs）</option>
                <option value="gpt-image-2">gpt-image-2</option>
                <option value="gpt-image-1">gpt-image-1</option>
              </select>
            </label>
            <label class="block">
              <span class="text-xs font-black text-slate-400">尺寸</span>
              <select v-model="size" class="mt-2 w-full rounded-2xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none">
                <option value="1024x1024">1:1 正方形</option>
                <option value="1024x1536">2:3 竖图</option>
                <option value="1536x1024">3:2 横图</option>
              </select>
            </label>
          </div>

          <label class="mt-5 block">
            <span class="text-xs font-black text-slate-400">质量</span>
            <select v-model="quality" class="mt-2 w-full rounded-2xl border border-slate-200 bg-white px-3 py-3 text-sm font-bold outline-none">
              <option value="auto">自动</option>
              <option value="high">高质量</option>
              <option value="medium">中等</option>
              <option value="low">低消耗草稿</option>
            </select>
          </label>

          <div class="mt-5 rounded-2xl bg-slate-50 p-4 text-xs leading-6 text-slate-500">
            <div class="font-black text-slate-700">实际发送提示词会自动追加用途约束：</div>
            <div class="mt-1">{{ selectedPurpose.hint }}</div>
          </div>

          <button
            class="mt-5 flex w-full items-center justify-center gap-2 rounded-2xl bg-slate-950 px-5 py-4 text-sm font-black text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:bg-slate-300"
            :disabled="!canGenerate"
            @click="generateImage"
          >
            <Loader2 v-if="loading" :size="18" class="animate-spin" />
            <Sparkles v-else :size="18" />
            {{ loading ? '生成中...' : '生成图片' }}
          </button>

          <div v-if="error" class="mt-4 rounded-2xl border border-red-100 bg-red-50 p-4 text-sm font-bold text-red-600">
            {{ error }}
          </div>
        </section>

        <section class="space-y-6">
          <div class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-center justify-between gap-3">
              <div class="flex items-center gap-2 text-sm font-black">
                <ImageIcon :size="18" class="text-cyan-600" />
                生成结果
              </div>
              <div class="text-xs font-bold text-slate-400">每次生成 1 张，保证扣费清晰</div>
            </div>

            <div v-if="loading" class="flex min-h-[420px] items-center justify-center rounded-3xl bg-slate-50">
              <div class="text-center">
                <Loader2 :size="34" class="mx-auto animate-spin text-cyan-600" />
                <div class="mt-4 text-sm font-black text-slate-500">图片生成中</div>
              </div>
            </div>

            <div v-else-if="results.length" class="grid gap-5 md:grid-cols-2">
              <article v-for="item in results" :key="item.url" class="overflow-hidden rounded-3xl border border-slate-100 bg-slate-50">
                <img :src="item.url" alt="生成结果" class="aspect-square w-full bg-white object-contain" />
                <div class="space-y-3 p-4">
                  <div class="text-xs leading-5 text-slate-500 line-clamp-3">{{ item.prompt }}</div>
                  <div class="flex flex-wrap gap-2">
                    <button class="inline-flex items-center gap-1 rounded-xl bg-cyan-600 px-3 py-2 text-xs font-black text-white" @click="downloadImage(item)">
                      <Download :size="14" />
                      下载
                    </button>
                    <button class="inline-flex items-center gap-1 rounded-xl bg-white px-3 py-2 text-xs font-black text-slate-600" @click="copyText(item.url)">
                      <Copy :size="14" />
                      复制链接
                    </button>
                    <button class="inline-flex items-center gap-1 rounded-xl bg-white px-3 py-2 text-xs font-black text-slate-600" @click="copyText(item.prompt)">
                      <Copy :size="14" />
                      复制提示词
                    </button>
                  </div>
                </div>
              </article>
            </div>

            <div v-else class="flex min-h-[420px] items-center justify-center rounded-3xl bg-slate-50 text-center">
              <div>
                <ImageIcon :size="42" class="mx-auto text-slate-300" />
                <div class="mt-4 text-sm font-black text-slate-500">生成结果会显示在这里</div>
                <div class="mt-2 text-xs text-slate-400">先从一个明确场景开始，少写抽象词，多写画面细节。</div>
              </div>
            </div>
          </div>

          <div class="rounded-[2rem] border border-slate-100 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-center gap-2 text-sm font-black">
              <History :size="18" class="text-cyan-600" />
              本地历史
            </div>
            <div v-if="history.length" class="grid gap-4 md:grid-cols-3">
              <button
                v-for="item in history"
                :key="item.created_at + item.url"
                class="overflow-hidden rounded-2xl border border-slate-100 bg-slate-50 text-left transition hover:border-cyan-200"
                @click="results = [item]"
              >
                <img :src="item.url" alt="历史图片" class="aspect-square w-full object-cover" />
                <div class="p-3 text-xs leading-5 text-slate-500 line-clamp-2">{{ item.prompt }}</div>
              </button>
            </div>
            <div v-else class="rounded-2xl bg-slate-50 p-6 text-center text-sm font-bold text-slate-400">
              暂无历史
            </div>
          </div>
        </section>
      </div>
    </div>
  </div>
</template>
