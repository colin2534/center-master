<script setup lang="ts">
import axios from 'axios';
import { computed, onMounted, ref, watch } from 'vue';
import { Database, FileText, RefreshCw, Search, Settings } from 'lucide-vue-next';

type SourceMeta = {
  id: string;
  name: string;
  root: string;
  root_source?: string;
  path_config?: string;
  available: boolean;
  count?: number;
};

type Material = {
  id: string;
  source: string;
  source_name: string;
  material_type: 'draft' | 'candidate';
  title: string;
  description: string;
  author?: string;
  keyword?: string;
  source_url?: string;
  score?: number | null;
  metrics?: Record<string, any>;
  image_count?: number;
  image_url?: string;
  cover_url?: string;
  summary?: string;
};

const props = defineProps<{
  source: 'xhs' | 'xianyu';
  workflowType: string;
}>();

const emit = defineEmits<{
  (event: 'use-material', payload: { prompt: string; title: string; material: Material }): void;
}>();

const loading = ref(false);
const savingPath = ref(false);
const error = ref('');
const notice = ref('');
const sources = ref<SourceMeta[]>([]);
const materials = ref<Material[]>([]);
const query = ref('');
const materialType = ref('all');
const isLocalBrowser = computed(() => {
  if (typeof window === 'undefined') return false;
  return ['localhost', '127.0.0.1', '::1'].includes(window.location.hostname);
});

const sourceConfig = computed(() => {
  if (props.source === 'xianyu') {
    return {
      title: '闲鱼本地采集素材',
      intro: '先用闲鱼插件完成商品采集、图片保留和草稿管理；这里读取插件 data 结果，筛选后直接进入闲鱼改写。',
      action: '用这条改写闲鱼',
      target: 'xianyu',
    };
  }

  return {
    title: '小红书本地爆款素材',
    intro: '先用小红书插件采集搜索列表、筛选候选爆款和详情；这里读取插件 data 结果，筛选后直接进入小红书图文二创。',
    action: '用这条生成小红书',
    target: 'xhs',
  };
});

const currentSource = computed(() => sources.value.find((item) => item.id === props.source));

const fetchMaterials = async () => {
  loading.value = true;
  error.value = '';
  notice.value = '';
  try {
    const response = await axios.get('/user/local-materials', {
      params: {
        source: props.source,
        type: materialType.value,
        q: query.value,
        limit: 80,
      },
    });
    sources.value = response.data?.data?.sources || [];
    materials.value = response.data?.data?.items || [];
  } catch (e: any) {
    error.value = e.response?.data?.message || e.message || '读取本地插件数据失败';
  } finally {
    loading.value = false;
  }
};

const readMetric = (metrics: Record<string, any> | undefined, keys: string[]) => {
  if (!metrics) return null;
  for (const key of keys) {
    if (metrics[key] !== undefined && metrics[key] !== null && metrics[key] !== '') {
      return metrics[key];
    }
  }
  return null;
};

const metricText = (item: Material) => {
  const likes = readMetric(item.metrics, ['likes', 'like_count', 'likeCount', 'liked_count']);
  const collects = readMetric(item.metrics, ['collects', 'collect_count', 'favorite_count', 'favoriteCount']);
  const comments = readMetric(item.metrics, ['comments', 'comment_count', 'commentCount']);
  return [
    likes !== null ? `赞 ${likes}` : '',
    collects !== null ? `藏 ${collects}` : '',
    comments !== null ? `评 ${comments}` : '',
  ].filter(Boolean).join(' · ');
};

const buildPrompt = (material: Material) => {
  const isXianyu = props.source === 'xianyu';
  const platform = isXianyu ? '闲鱼' : '小红书';
  const outputRequirement = isXianyu
    ? '输出闲鱼商品发布草稿：标题、详情描述、图片二创建议、评论/咨询承接话术。'
    : '输出小红书图文草稿：标题备选、封面文案、正文、图片逻辑、评论区引导、私信承接话术。';

  return [
    `请基于以下${platform}本地采集素材，先判断它对“鲸贝英语在线外教一对一”是否适配，再做二创生产。`,
    '',
    `素材标题：${material.title || ''}`,
    `素材正文/描述：${material.description || ''}`,
    material.keyword ? `采集关键词：${material.keyword}` : '',
    material.score ? `素材评分：${material.score}` : '',
    metricText(material) ? `互动数据：${metricText(material)}` : '',
    material.source_url ? `来源链接：${material.source_url}` : '',
    '',
    '产品背景：鲸贝英语提供全年龄段在线外教一对一，当前主线是4-15岁青少儿，但成人口语、雅思/IELTS、商务英语也可以作为闲鱼支线承接。主打固定外教、免预约排课、微信内上课、专属督学跟进，目标是让学习者从会做题走向会交流。',
    isXianyu
      ? '闲鱼适配规则：按素材原文的人群走。如果素材是成人/雅思/商务英语，不要强行改成小初孩子，也不要判断为不建议沿用；应保留成人场景并挂载固定外教、微信上课、助教排课、按需求练口语等卖点。少儿素材则走孩子家长咨询承接。'
      : '小红书适配规则：主账号优先青少儿家长视角；成人/雅思/商务素材可以保留机制，但需要单独判断是否适合当前账号定位。',
    '二创要求：保留素材里可复用的钩子、情绪点、生活场景和转化逻辑；不要照搬原文；不要编造学员效果、成交数据和夸张承诺；表达要像真人运营者，不要官话。',
    outputRequirement,
  ].filter(Boolean).join('\n');
};

const useMaterial = (material: Material) => {
  emit('use-material', {
    title: material.title,
    material,
    prompt: buildPrompt(material),
  });
};

const setPath = async () => {
  if (!isLocalBrowser.value) {
    error.value = '线上网页不能直接读取你电脑里的本地插件路径。请在本机网站服务里使用本地素材读取；如果要在线上使用，需要插件把采集数据同步/上传到服务器。';
    return;
  }
  const current = currentSource.value?.root || '';
  const next = window.prompt(`设置${sourceConfig.value.title}路径`, current);
  if (next === null) return;
  const root = next.trim();
  if (!root) {
    error.value = '路径不能为空';
    return;
  }

  savingPath.value = true;
  error.value = '';
  notice.value = '';
  try {
    const response = await axios.post('/user/local-materials/path', {
      source: props.source,
      root,
    });
    if (response.data?.status !== 'success') {
      throw new Error(response.data?.message || '路径保存失败');
    }
    await fetchMaterials();
    if (response.data?.message) {
      notice.value = response.data.message;
    }
  } catch (e: any) {
    error.value = e.response?.data?.message || e.message || '路径保存失败';
  } finally {
    savingPath.value = false;
  }
};

watch(() => props.source, fetchMaterials);
onMounted(fetchMaterials);
</script>

<template>
  <section class="mb-8 rounded-[2rem] border border-slate-100 bg-slate-50 p-5">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
      <div>
        <div class="inline-flex items-center gap-2 rounded-full bg-white px-3 py-1.5 text-xs font-black text-slate-500 ring-1 ring-slate-100">
          <Database :size="14" /> 插件数据
        </div>
        <h3 class="mt-3 text-lg font-black text-slate-950">{{ sourceConfig.title }}</h3>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">{{ sourceConfig.intro }}</p>
      </div>
      <button
        class="inline-flex items-center justify-center gap-2 rounded-2xl bg-slate-950 px-4 py-3 text-sm font-black text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
        :disabled="loading"
        @click="fetchMaterials"
      >
        <RefreshCw :size="16" :class="{ 'animate-spin': loading }" /> 重新读取
      </button>
    </div>

    <div v-if="!isLocalBrowser" class="mt-4 rounded-2xl border border-amber-100 bg-amber-50 p-3 text-sm font-bold leading-6 text-amber-700">
      线上网页不能直接读取你电脑里的本地插件路径。请在本机网站服务里使用本地素材读取；后续如果要在线上使用，需要插件把采集数据同步/上传到服务器。
    </div>

    <div class="mt-4 grid gap-3 lg:grid-cols-[1fr_auto]">
      <div class="rounded-2xl bg-white p-3 ring-1 ring-slate-100">
        <div class="text-[11px] font-black text-slate-400">当前读取路径</div>
        <div class="mt-1 break-all text-xs font-bold text-slate-600">{{ currentSource?.root || '未配置路径' }}</div>
      </div>
      <button
        class="inline-flex items-center justify-center gap-2 rounded-2xl bg-white px-4 py-3 text-xs font-black text-slate-500 ring-1 ring-slate-100 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
        :disabled="savingPath || !isLocalBrowser"
        @click="setPath"
      >
        <Settings :size="14" /> {{ savingPath ? '保存中' : '设置路径' }}
      </button>
    </div>

    <div class="mt-4 flex flex-col gap-3 md:flex-row">
      <div class="flex flex-1 items-center gap-2 rounded-2xl bg-white px-3 py-2 ring-1 ring-slate-100">
        <Search :size="17" class="text-slate-400" />
        <input
          v-model="query"
          class="w-full bg-transparent text-sm font-bold outline-none placeholder:text-slate-400"
          placeholder="搜索标题、正文、作者、关键词"
          @keydown.enter="fetchMaterials"
        />
      </div>
      <div class="grid grid-cols-3 gap-2 md:w-72">
        <button
          v-for="item in [{ id: 'all', name: '全部' }, { id: 'draft', name: '草稿' }, { id: 'candidate', name: '候选' }]"
          :key="item.id"
          class="rounded-xl px-3 py-2 text-xs font-black transition"
          :class="materialType === item.id ? 'bg-cyan-600 text-white' : 'bg-white text-slate-500 ring-1 ring-slate-100 hover:bg-slate-50'"
          @click="materialType = item.id; fetchMaterials()"
        >
          {{ item.name }}
        </button>
      </div>
    </div>

    <div v-if="error" class="mt-4 rounded-2xl border border-red-100 bg-red-50 p-3 text-sm font-bold text-red-600">{{ error }}</div>
    <div v-if="notice" class="mt-4 rounded-2xl border border-emerald-100 bg-emerald-50 p-3 text-sm font-bold text-emerald-700">{{ notice }}</div>

    <div v-if="!loading && materials.length === 0" class="mt-4 rounded-2xl bg-white p-5 text-center text-sm font-bold text-slate-400">
      暂未读取到素材。请先在插件里完成采集，或检查上方路径是否正确。
    </div>

    <div v-else class="mt-4 grid max-h-[420px] gap-3 overflow-y-auto pr-1 md:grid-cols-2">
      <div v-for="item in materials" :key="`${item.source}-${item.id}`" class="rounded-2xl bg-white p-3 ring-1 ring-slate-100">
        <div class="flex gap-3">
          <div class="h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-slate-100">
            <img v-if="item.image_url || item.cover_url" :src="item.image_url || item.cover_url" class="h-full w-full object-cover" />
            <div v-else class="flex h-full w-full items-center justify-center text-slate-300">
              <FileText :size="22" />
            </div>
          </div>
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-black text-slate-500">{{ item.material_type === 'candidate' ? '候选' : '草稿' }}</span>
              <span v-if="item.score" class="rounded-full bg-cyan-50 px-2 py-0.5 text-[10px] font-black text-cyan-700">分 {{ item.score }}</span>
              <span v-if="metricText(item)" class="text-[10px] font-bold text-slate-400">{{ metricText(item) }}</span>
            </div>
            <div class="mt-2 line-clamp-2 text-sm font-black leading-5 text-slate-900">{{ item.title }}</div>
            <div class="mt-1 line-clamp-2 text-xs leading-5 text-slate-500">{{ item.summary || item.description || '暂无正文' }}</div>
          </div>
        </div>
        <button class="mt-3 w-full rounded-xl bg-cyan-600 px-3 py-2 text-xs font-black text-white hover:bg-cyan-500" @click="useMaterial(item)">
          {{ sourceConfig.action }}
        </button>
      </div>
    </div>
  </section>
</template>
