<script setup lang="ts">
import axios from 'axios';
import {
  CheckCircle2,
  Download,
  ExternalLink,
  FileText,
  FolderPlus,
  LibraryBig,
  LoaderCircle,
  Pause,
  Pencil,
  Play,
  Plus,
  RefreshCw,
  Trash2,
  Users,
  X,
} from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';

type Platform = 'xiaohongshu' | 'douyin' | 'wechat';
type Folder = { id: number; name: string; color: string };
type Source = {
  id: number;
  platform: Platform;
  name: string;
  external_id?: string;
  source_url?: string;
  avatar_url?: string;
  folder_id?: number | null;
  enabled: boolean;
  sync_frequency: 'manual' | 'daily' | 'weekly';
  last_synced_at?: string;
  last_error?: string;
  profile_data: { followers?: number; description?: string };
  materials_count: number;
};
type Material = {
  id: number;
  title?: string;
  author_name?: string;
  cover_url?: string;
  source_url?: string;
  media_url?: string;
  content_type: string;
  metrics: Record<string, number>;
  folder_id?: number | null;
  original_text?: string;
  transcript?: string;
  cleaned_text?: string;
  transcription_status?: string;
  transcription_error?: string;
  tags?: string[];
  hashtags?: string[];
};

const router = useRouter();
const route = useRoute();
const fixedPlatform = computed<Platform | null>(() => {
  const value = route.meta.platform;
  return value === 'douyin' || value === 'xiaohongshu' || value === 'wechat' ? value : null;
});
const activePlatform = ref<Platform>(fixedPlatform.value || 'douyin');
const loading = ref(false);
const queueLoading = ref(false);
const saving = ref(false);
const resolvingWechat = ref(false);
const syncingId = ref<number | null>(null);
const reviewingId = ref<number | null>(null);
const transcribing = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const sources = ref<Source[]>([]);
const folders = ref<Folder[]>([]);
const pending = ref<Material[]>([]);
const sourceFilter = ref<number | string>('all');
const reviewFolders = ref<Record<number, number | null>>({});
const addOpen = ref(false);
const foldersOpen = ref(false);
const selected = ref<Material | null>(null);
const previewFailed = ref(false);
const previewStatus = ref<'idle' | 'missing' | 'processing' | 'ready' | 'failed'>('idle');
const previewUrl = ref('');
const previewMessage = ref('');
const previewPreparing = ref(false);
const editingSource = ref<Source | null>(null);
const folderName = ref('');
const resolvedWechatKeyword = ref('');
const activePreviewSrc = computed(() => previewUrl.value || selected.value?.media_url || '');
const isPreviewCaching = computed(() => previewStatus.value === 'processing' || previewPreparing.value);

const form = ref({
  platform: 'douyin' as Platform,
  name: '',
  source_url: '',
  external_id: '',
  folder_id: null as number | null,
  sync_frequency: 'manual',
  initial_limit: 12,
});

const meta = {
  xiaohongshu: { label: '小红书', accent: 'bg-rose-500' },
  douyin: { label: '抖音', accent: 'bg-slate-900' },
  wechat: { label: '公众号', accent: 'bg-emerald-600' },
};

const visibleSources = computed(() => sources.value.filter((source) => source.platform === activePlatform.value));
const pageTitle = computed(() => fixedPlatform.value ? `对标${meta[fixedPlatform.value].label}` : '对标账号');
const emptyTitle = computed(() => `还没有${pageTitle.value}`);
const addButtonText = computed(() => fixedPlatform.value === 'wechat' ? '添加公众号' : '添加账号');
const syncActionText = computed(() => activePlatform.value === 'wechat' ? '同步文章' : '同步作品');
const pendingHint = computed(() => activePlatform.value === 'wechat'
  ? '保留公众号文章标题、摘要、正文、封面和原文链接，筛选后可审核入库。'
  : '保留原始标题、描述、标签与视频，可再单独转录口播。');
const compact = (value?: number) => (!value ? '0' : value >= 10000 ? `${(value / 10000).toFixed(1)}w` : String(value));
const timeText = (value?: string) =>
  value ? new Date(value.replace(' ', 'T')).toLocaleString('zh-CN', { month: 'numeric', day: 'numeric', hour: '2-digit', minute: '2-digit' }) : '尚未同步';
const syncSummary = (sync: any) => {
  const added = Number(sync?.new_count ?? sync?.count ?? 0);
  const fetched = Number(sync?.fetched_count ?? sync?.count ?? added);
  const updated = Number(sync?.updated_count ?? Math.max(0, fetched - added));
  return `本次新增 ${added} 条${updated > 0 ? `，重复更新 ${updated} 条` : ''}`;
};

function extractDouyinSecUid(value: string) {
  const text = decodeURIComponent(value || '').trim();
  return (
    text.match(/\/user\/([^/?#]+)/)?.[1] ||
    text.match(/(?:sec_uid|sec_user_id)=([^&]+)/)?.[1] ||
    (text.startsWith('MS4w') ? text : '')
  );
}

function extractWechatGhUsername(value: string) {
  const text = decodeURIComponent(value || '').trim();
  return (
    text.match(/(gh_[A-Za-z0-9_-]+)/)?.[1] ||
    text.match(/(?:gh_username|gh_id)=([^&]+)/)?.[1] ||
    (text.startsWith('gh_') ? text : '')
  );
}

async function resolveWechatAccount() {
  errorMessage.value = '';
  successMessage.value = '';
  const keyword = (form.value.name || form.value.source_url || '').trim();
  if (!keyword) {
    errorMessage.value = '请输入公众号名称，或粘贴公众号任意一篇文章链接。';
    return;
  }

  resolvingWechat.value = true;
  try {
    const response = await axios.post('/user/content-sources/resolve-wechat', { keyword });
    const data = response.data?.data || {};
    if (!data.external_id) {
      throw new Error('empty_external_id');
    }
    form.value.external_id = data.external_id;
    form.value.name = data.name && data.name !== data.external_id ? data.name : form.value.name;
    resolvedWechatKeyword.value = keyword;
    successMessage.value = `已识别公众号：${data.name || data.external_id}`;
  } catch (error: any) {
    form.value.external_id = '';
    resolvedWechatKeyword.value = '';
    errorMessage.value = error?.response?.data?.message || '没有识别到公众号标识，请换用公众号文章链接后重试。';
  } finally {
    resolvingWechat.value = false;
  }
}

function resetForm() {
  editingSource.value = null;
  form.value = {
    platform: activePlatform.value,
    name: '',
    source_url: '',
    external_id: '',
    folder_id: null,
    sync_frequency: 'manual',
    initial_limit: 12,
  };
  resolvedWechatKeyword.value = '';
}

async function loadFolders() {
  const response = await axios.get('/user/content-material-folders');
  folders.value = response.data?.data?.items || [];
}

async function loadSources() {
  loading.value = true;
  try {
    const response = await axios.get('/user/content-sources');
    sources.value = response.data?.data?.items || [];
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '对标账号读取失败。';
  } finally {
    loading.value = false;
  }
}

async function loadPending() {
  queueLoading.value = true;
  try {
    const response = await axios.get('/user/content-materials', {
      params: {
        status: 'inbox',
        source_method: 'benchmark_account',
        platform: activePlatform.value,
        content_source_id: sourceFilter.value === 'all' ? undefined : sourceFilter.value,
        per_page: 100,
      },
    });
    pending.value = response.data?.data?.items || [];
    pending.value.forEach((material) => {
      reviewFolders.value[material.id] = material.folder_id || null;
    });
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '待审核作品读取失败。';
  } finally {
    queueLoading.value = false;
  }
}

function openEdit(source: Source) {
  editingSource.value = source;
  form.value = {
    platform: source.platform,
    name: source.name,
    source_url: source.source_url || '',
    external_id: source.external_id || '',
    folder_id: source.folder_id || null,
    sync_frequency: source.sync_frequency,
    initial_limit: 12,
  };
  resolvedWechatKeyword.value = source.platform === 'wechat'
    ? (source.source_url || source.name || source.external_id || '')
    : '';
  addOpen.value = true;
}

async function saveSource() {
  errorMessage.value = '';
  successMessage.value = '';
  saving.value = true;
  try {
    const payload = { ...form.value };
    if (payload.platform === 'douyin' && !payload.external_id) {
      payload.external_id = extractDouyinSecUid(payload.source_url);
    }
    if (payload.platform === 'douyin' && !payload.external_id) {
      errorMessage.value = '抖音账号需要填写 sec_user_id，或粘贴包含 /user/MS4w... 的主页链接。';
      return;
    }
    if (payload.platform === 'wechat' && !payload.external_id) {
      errorMessage.value = '请先通过公众号名称或文章链接识别公众号，再添加对标公众号。';
      return;
    }
    if (payload.platform === 'wechat') {
      const currentKeyword = (payload.source_url || payload.name || '').trim();
      if (currentKeyword && resolvedWechatKeyword.value && currentKeyword !== resolvedWechatKeyword.value) {
        errorMessage.value = '公众号名称或文章链接已变更，请重新点击“识别公众号”后再添加。';
        return;
      }
    }

    const response = editingSource.value
      ? await axios.put(`/user/content-sources/${editingSource.value.id}`, payload)
      : await axios.post('/user/content-sources', payload);
    const item = editingSource.value ? response.data?.data : response.data?.data?.item;
    if (item) {
      sources.value = editingSource.value ? sources.value.map((source) => (source.id === item.id ? item : source)) : [item, ...sources.value];
    }
    const sync = response.data?.data?.sync;
    const autoTranscriptionHint = Number(sync?.auto_transcription_count || 0) > 0
      ? `，已自动提交 ${sync.auto_transcription_count} 条口播转录`
      : '';
    successMessage.value = editingSource.value
      ? '对标账号已更新。'
      : sync?.success
        ? `账号已添加，${syncSummary(sync)}，扣费 ¥${Number(sync.fee || 0).toFixed(2)}${autoTranscriptionHint}，请在下方审核入库。`
        : `账号已保存，首次同步未完成：${sync?.message || '请稍后手动同步。'}`;
    addOpen.value = false;
    editingSource.value = null;
    await Promise.all([loadSources(), loadPending()]);
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '账号保存失败。';
  } finally {
    saving.value = false;
  }
}

async function syncSource(source: Source) {
  syncingId.value = source.id;
  errorMessage.value = '';
  successMessage.value = '';
  try {
    const response = await axios.post(`/user/content-sources/${source.id}/sync`, { limit: 12 });
    const item = response.data?.data?.item;
    if (item) sources.value = sources.value.map((current) => (current.id === item.id ? item : current));
    const autoTranscriptionCount = Number(response.data?.data?.auto_transcription_count || 0);
    const autoTranscriptionHint = autoTranscriptionCount > 0 ? `，已自动提交 ${autoTranscriptionCount} 条口播转录` : '';
    successMessage.value = `${syncSummary(response.data?.data)}，扣费 ¥${Number(response.data?.data?.fee || 0).toFixed(2)}${autoTranscriptionHint}，请在下方审核入库。`;
    await loadPending();
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '同步失败。';
  } finally {
    syncingId.value = null;
  }
}

async function toggleSource(source: Source) {
  const response = await axios.put(`/user/content-sources/${source.id}`, { enabled: !source.enabled });
  if (response.data?.data) sources.value = sources.value.map((current) => (current.id === source.id ? response.data.data : current));
}

async function updateSourceFolder(source: Source, value: string) {
  const response = await axios.put(`/user/content-sources/${source.id}`, { folder_id: value ? Number(value) : null });
  if (response.data?.data) sources.value = sources.value.map((current) => (current.id === source.id ? response.data.data : current));
}

async function deleteSource(source: Source) {
  if (!window.confirm(`删除对标账号“${source.name}”？待审核作品会一并清理，已入库素材会保留。`)) return;
  try {
    await axios.delete(`/user/content-sources/${source.id}`);
    sources.value = sources.value.filter((current) => current.id !== source.id);
    if (sourceFilter.value === source.id) sourceFilter.value = 'all';
    await loadPending();
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '账号删除失败。';
  }
}

async function deleteMaterial(item: Material) {
  if (!window.confirm(`删除素材 #${item.id}「${item.title || '未命名作品'}」？`)) return;
  try {
    await axios.delete(`/user/content-materials/${item.id}`);
    pending.value = pending.value.filter((current) => current.id !== item.id);
    delete reviewFolders.value[item.id];
    if (selected.value?.id === item.id) selected.value = null;
    await loadSources();
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '素材删除失败。';
  }
}

async function approve(item: Material) {
  reviewingId.value = item.id;
  try {
    await axios.post(`/user/content-materials/${item.id}/review`, { status: 'library', folder_id: reviewFolders.value[item.id] || null });
    pending.value = pending.value.filter((current) => current.id !== item.id);
    await Promise.all([loadSources(), loadFolders()]);
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '入库失败。';
  } finally {
    reviewingId.value = null;
  }
}

async function openDetail(item: Material) {
  resetPreview();
  try {
    const response = await axios.get(`/user/content-materials/${item.id}`);
    selected.value = response.data?.data || item;
    if (selected.value?.media_url) refreshPreviewStatus();
    if (['pending', 'processing'].includes(selected.value?.transcription_status || '')) {
      setTimeout(refreshTranscription, 1200);
    }
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '采集详情读取失败。';
  }
}

async function startTranscription() {
  if (!selected.value || transcribing.value) return;
  transcribing.value = true;
  try {
    const response = await axios.post(`/user/content-materials/${selected.value.id}/transcription`);
    selected.value = response.data?.data || selected.value;
    setTimeout(refreshTranscription, 2500);
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '口播转录暂时无法开始。';
  } finally {
    transcribing.value = false;
  }
}

function resetPreview() {
  previewFailed.value = false;
  previewStatus.value = 'idle';
  previewUrl.value = '';
  previewMessage.value = '';
  previewPreparing.value = false;
}

async function preparePreview() {
  const current = selected.value;
  if (!current || previewPreparing.value) return;
  previewPreparing.value = true;
  try {
    const response = await axios.post(`/user/content-materials/${current.id}/preview-cache`);
    const data = response.data?.data || {};
    previewStatus.value = data.status || 'processing';
    previewMessage.value = data.message || '';
    await refreshPreviewStatus();
  } catch (error: any) {
    previewStatus.value = 'failed';
    previewMessage.value = error?.response?.data?.message || '视频缓存暂时无法开始。';
  } finally {
    previewPreparing.value = false;
  }
}

async function refreshPreviewStatus() {
  const current = selected.value;
  if (!current) return;
  try {
    const response = await axios.get(`/user/content-materials/${current.id}/preview-status`);
    const data = response.data?.data || {};
    previewStatus.value = data.status || 'missing';
    previewUrl.value = data.preview_url || '';
    previewMessage.value = data.message || '';
    if (previewStatus.value === 'ready' && previewUrl.value) previewFailed.value = false;
    if (previewStatus.value === 'processing') {
      setTimeout(refreshPreviewStatus, 2500);
    }
  } catch (error: any) {
    previewStatus.value = 'failed';
    previewMessage.value = error?.response?.data?.message || '视频缓存状态读取失败。';
  }
}

async function refreshTranscription() {
  const current = selected.value;
  if (!current || !['pending', 'processing'].includes(current.transcription_status || '')) return;
  try {
    const response = await axios.get(`/user/content-materials/${current.id}/transcription`);
    if (response.data?.data) selected.value = response.data.data;
    if (['pending', 'processing'].includes(selected.value?.transcription_status || '')) setTimeout(refreshTranscription, 3500);
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '口播转录状态读取失败。';
  }
}

async function createFolder() {
  if (!folderName.value.trim()) return;
  await axios.post('/user/content-material-folders', { name: folderName.value.trim() });
  folderName.value = '';
  await loadFolders();
}

async function deleteFolder(folder: Folder) {
  if (!window.confirm(`删除文件夹“${folder.name}”？账号和已入库素材会保留为未分类。`)) return;
  await axios.delete(`/user/content-material-folders/${folder.id}`);
  await Promise.all([loadFolders(), loadSources(), loadPending()]);
}

watch(sourceFilter, loadPending);
watch(activePlatform, () => {
  if (!visibleSources.value.some((source) => source.id === sourceFilter.value)) {
    sourceFilter.value = 'all';
  }
  loadPending();
});
watch(fixedPlatform, (platform) => {
  if (platform) activePlatform.value = platform;
});
onMounted(async () => {
  if (fixedPlatform.value) activePlatform.value = fixedPlatform.value;
  await Promise.all([loadFolders(), loadSources(), loadPending()]);
});
</script>

<template>
  <main class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
    <header class="flex flex-col gap-4 border-b pb-6 lg:flex-row lg:items-end lg:justify-between">
      <div>
        <p class="text-xs font-black text-cyan-700">素材中心</p>
        <h1 class="mt-2 text-2xl font-black sm:text-3xl">{{ pageTitle }}</h1>
        <p class="mt-2 text-sm text-slate-500">同步后直接在本页筛选、查看完整采集信息并审核入库。</p>
      </div>
      <div class="flex gap-2">
        <button class="inline-flex items-center gap-2 rounded-lg border px-4 py-2.5 text-sm font-bold" @click="foldersOpen = true">
          <FolderPlus :size="16" />文件夹管理
        </button>
        <button class="inline-flex items-center gap-2 rounded-lg bg-slate-950 px-4 py-2.5 text-sm font-bold text-white" @click="resetForm(); addOpen = true">
          <Plus :size="17" />{{ addButtonText }}
        </button>
      </div>
    </header>

    <p v-if="errorMessage" class="rounded-lg bg-rose-50 p-4 text-sm font-bold text-rose-700">{{ errorMessage }}</p>
    <p v-if="successMessage" class="rounded-lg bg-emerald-50 p-4 text-sm font-bold text-emerald-700">{{ successMessage }}</p>

    <section>
      <div class="flex flex-wrap gap-2">
        <template v-if="!fixedPlatform">
          <button
            v-for="platform in (['douyin', 'xiaohongshu', 'wechat'] as Platform[])"
            :key="platform"
            class="flex h-10 items-center gap-2 rounded-lg border px-4 text-sm font-bold"
            :class="activePlatform === platform ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-600'"
            @click="activePlatform = platform"
          >
            <span class="h-2 w-2 rounded-full" :class="meta[platform].accent" />{{ meta[platform].label }}
          </button>
        </template>
        <button class="ml-auto inline-flex h-10 items-center gap-2 rounded-lg border px-4 text-sm font-bold" @click="router.push('/materials/library')">
          <LibraryBig :size="16" />进入素材库
        </button>
      </div>

      <div v-if="loading" class="grid min-h-40 place-items-center"><LoaderCircle class="animate-spin" :size="24" /></div>
      <div v-else-if="!visibleSources.length" class="mt-5 grid min-h-48 place-items-center border border-dashed text-center">
        <div>
          <Users class="mx-auto text-slate-300" :size="36" />
          <h2 class="mt-3 font-black">{{ emptyTitle }}</h2>
        </div>
      </div>
      <div v-else class="mt-5 grid gap-4 xl:grid-cols-2">
        <article v-for="source in visibleSources" :key="source.id" class="border bg-white p-5">
          <div class="flex gap-4">
            <div class="grid h-12 w-12 place-items-center overflow-hidden rounded-full bg-slate-100">
              <img v-if="source.avatar_url" :src="source.avatar_url" class="h-full w-full object-cover" />
              <Users v-else :size="20" />
            </div>
            <div class="min-w-0 flex-1">
              <h2 class="truncate font-black">{{ source.name }}</h2>
              <p class="mt-1 text-xs text-slate-500">{{ compact(source.profile_data.followers) }} 粉丝</p>
              <p v-if="source.profile_data.description" class="mt-2 line-clamp-2 text-sm text-slate-500">{{ source.profile_data.description }}</p>
            </div>
          </div>
          <label class="mt-4 block text-xs font-bold text-slate-500">
            默认入库文件夹
            <select :value="source.folder_id || ''" class="ml-2 rounded border px-2 py-1" @change="updateSourceFolder(source, ($event.target as HTMLSelectElement).value)">
              <option value="">未分类</option>
              <option v-for="folder in folders" :key="folder.id" :value="folder.id">{{ folder.name }}</option>
            </select>
          </label>
          <div class="mt-4 flex items-center justify-between border-t pt-4">
            <span class="text-xs text-slate-500">已采集 {{ source.materials_count }} 条 · {{ timeText(source.last_synced_at) }}</span>
            <div class="flex gap-2">
              <button class="border p-2" title="编辑" @click="openEdit(source)"><Pencil :size="15" /></button>
              <button class="border p-2" @click="toggleSource(source)"><Pause v-if="source.enabled" :size="15" /><Play v-else :size="15" /></button>
              <button class="inline-flex items-center gap-1 bg-slate-950 px-3 py-2 text-xs font-bold text-white" :disabled="syncingId === source.id" @click="syncSource(source)">
                <RefreshCw :size="14" :class="{ 'animate-spin': syncingId === source.id }" />{{ syncActionText }}
              </button>
              <button class="border border-rose-100 p-2 text-rose-600" @click="deleteSource(source)"><Trash2 :size="15" /></button>
            </div>
          </div>
          <p v-if="source.last_error" class="mt-3 text-xs text-rose-600">{{ source.last_error }}</p>
        </article>
      </div>
    </section>

    <section class="border bg-white">
      <header class="flex flex-col gap-3 border-b p-5 md:flex-row md:items-center md:justify-between">
        <div>
          <h2 class="font-black">同步待审核</h2>
          <p class="mt-1 text-sm text-slate-500">{{ pendingHint }}</p>
        </div>
        <select v-model="sourceFilter" class="rounded-md border px-3 py-2 text-sm">
          <option value="all">全部账号</option>
          <option v-for="source in visibleSources" :key="source.id" :value="source.id">{{ source.name }}</option>
        </select>
      </header>

      <div v-if="queueLoading" class="grid min-h-40 place-items-center"><LoaderCircle class="animate-spin" :size="22" /></div>
      <div v-else-if="!pending.length" class="grid min-h-40 place-items-center text-center">
        <div>
          <CheckCircle2 class="mx-auto text-emerald-500" :size="30" />
          <p class="mt-3 text-sm font-bold">当前没有待审核作品</p>
        </div>
      </div>
      <div v-else class="divide-y">
        <article v-for="item in pending" :key="item.id" class="grid grid-cols-[52px_minmax(0,1fr)] gap-3 p-4 md:grid-cols-[56px_minmax(0,1fr)_180px_auto] md:items-center">
          <div class="grid h-13 w-13 place-items-center overflow-hidden rounded-md bg-slate-100">
            <img v-if="item.cover_url" :src="item.cover_url" class="h-full w-full object-cover" />
            <Play v-else :size="17" />
          </div>
          <button class="min-w-0 text-left" @click="openDetail(item)">
            <p class="mb-1 text-[11px] font-bold text-slate-400">ID #{{ item.id }}</p>
            <h3 class="line-clamp-2 text-sm font-black leading-5">{{ item.title || '未命名作品' }}</h3>
            <p class="mt-1 truncate text-xs text-slate-400">{{ item.author_name || '未记录作者' }} · 赞 {{ compact(item.metrics?.likes) }} · 藏 {{ compact(item.metrics?.collects) }}</p>
          </button>
          <select v-model="reviewFolders[item.id]" class="rounded-md border px-3 py-2 text-sm">
            <option :value="null">未分类</option>
            <option v-for="folder in folders" :key="folder.id" :value="folder.id">{{ folder.name }}</option>
          </select>
          <div class="flex gap-2">
            <button class="border p-2 text-slate-500" title="查看采集内容" @click="openDetail(item)"><FileText :size="16" /></button>
            <button class="bg-emerald-600 px-3 py-2 text-sm font-bold text-white disabled:opacity-50" :disabled="reviewingId === item.id" @click="approve(item)">
              <LoaderCircle v-if="reviewingId === item.id" class="inline animate-spin" :size="15" />审核入库
            </button>
            <button class="border border-rose-100 p-2 text-rose-600" title="删除素材" @click="deleteMaterial(item)"><Trash2 :size="16" /></button>
          </div>
        </article>
      </div>
    </section>

    <Teleport to="body">
      <div v-if="foldersOpen" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/40 p-4" @click.self="foldersOpen = false">
        <section class="w-full max-w-md bg-white shadow-2xl">
          <header class="flex justify-between border-b p-5">
            <h2 class="font-black">文件夹管理</h2>
            <button @click="foldersOpen = false"><X :size="18" /></button>
          </header>
          <form class="flex gap-2 p-5" @submit.prevent="createFolder">
            <input v-model="folderName" class="min-w-0 flex-1 border p-2" placeholder="例如：儿童英语绘本" />
            <button class="bg-slate-950 px-3 text-sm font-bold text-white">新建</button>
          </form>
          <div class="max-h-64 divide-y overflow-y-auto">
            <div v-for="folder in folders" :key="folder.id" class="flex items-center justify-between px-5 py-3">
              <span class="text-sm font-bold">{{ folder.name }}</span>
              <button class="text-xs text-rose-600" @click="deleteFolder(folder)">删除</button>
            </div>
          </div>
        </section>
      </div>
    </Teleport>

    <Teleport to="body">
      <div v-if="addOpen" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/40 p-4" @click.self="addOpen = false">
        <form class="w-full max-w-lg bg-white shadow-2xl" @submit.prevent="saveSource">
          <header class="flex items-center justify-between border-b p-5">
            <div>
              <h2 class="font-black">{{ editingSource ? `编辑${pageTitle}` : addButtonText }}</h2>
              <p class="mt-1 text-xs text-slate-500">账号分类会作为新同步作品的默认入库文件夹。</p>
            </div>
            <button type="button" @click="addOpen = false"><X :size="18" /></button>
          </header>
          <div class="space-y-4 p-5">
            <div v-if="!fixedPlatform" class="grid grid-cols-2 gap-2">
              <button
                v-for="platform in (['douyin', 'xiaohongshu', 'wechat'] as Platform[])"
                :key="platform"
                type="button"
                class="border py-2 text-sm font-bold"
                :disabled="!!editingSource"
                :class="form.platform === platform ? 'bg-slate-950 text-white' : ''"
                @click="form.platform = platform"
              >
                {{ meta[platform].label }}
              </button>
            </div>
            <template v-if="form.platform === 'wechat'">
              <div class="rounded-xl border border-emerald-100 bg-emerald-50/70 p-4">
                <p class="text-sm font-black text-emerald-950">01 输入公众号名称或文章链接</p>
                <p class="mt-1 text-xs leading-5 text-emerald-800">先输入公众号名称识别；文章链接可辅助识别，但部分短链无法反推出公众号标识。识别成功后再添加同步。</p>
                <label class="mt-3 block text-sm font-bold">
                  公众号名称
                  <input v-model.trim="form.name" class="mt-1.5 w-full border p-2 font-normal" placeholder="例如：侃英语" />
                </label>
                <label class="mt-3 block text-sm font-bold">
                  公众号文章链接（推荐）
                  <input v-model.trim="form.source_url" class="mt-1.5 w-full border p-2 font-normal" placeholder="https://mp.weixin.qq.com/s/..." />
                </label>
                <button
                  type="button"
                  class="mt-3 inline-flex h-10 items-center justify-center bg-emerald-700 px-4 text-sm font-black text-white disabled:opacity-60"
                  :disabled="resolvingWechat"
                  @click="resolveWechatAccount"
                >
                  {{ resolvingWechat ? '正在识别公众号' : '02 识别公众号' }}
                </button>
              </div>
              <div class="rounded-xl border p-4" :class="form.external_id ? 'border-emerald-200 bg-white' : 'border-dashed border-slate-300 bg-slate-50'">
                <p class="text-sm font-black">03 确认识别结果</p>
                <div v-if="form.external_id" class="mt-3 space-y-1 text-sm">
                  <p><span class="text-slate-500">公众号：</span><b>{{ form.name || form.external_id }}</b></p>
                  <p class="break-all text-xs text-slate-500">系统标识：{{ form.external_id }}</p>
                </div>
                <p v-else class="mt-2 text-sm text-slate-500">尚未识别公众号。识别成功后，这里会显示公众号名称和系统标识。</p>
              </div>
            </template>
            <template v-else>
              <label class="block text-sm font-bold">账号显示名称（可选）<input v-model.trim="form.name" class="mt-1.5 w-full border p-2 font-normal" /></label>
              <label class="block text-sm font-bold">账号主页链接<input v-model.trim="form.source_url" class="mt-1.5 w-full border p-2 font-normal" :required="!form.external_id" /></label>
              <label class="block text-sm font-bold">
                账号标识（抖音为 sec_user_id，可自动从 /user/MS4w... 链接识别）
                <input v-model.trim="form.external_id" class="mt-1.5 w-full border p-2 font-normal" />
              </label>
            </template>
            <label class="block text-sm font-bold">
              默认入库文件夹
              <select v-model="form.folder_id" class="mt-1.5 w-full border p-2 font-normal">
                <option :value="null">未分类</option>
                <option v-for="folder in folders" :key="folder.id" :value="folder.id">{{ folder.name }}</option>
              </select>
            </label>
            <div class="grid grid-cols-2 gap-3">
              <label class="block text-sm font-bold">
                首次同步
                <select v-model.number="form.initial_limit" class="mt-1.5 w-full border p-2 font-normal">
                  <option :value="8">最近 8 条</option>
                  <option :value="12">最近 12 条</option>
                  <option :value="20">最近 20 条</option>
                </select>
              </label>
              <label class="block text-sm font-bold">
                后续同步
                <select v-model="form.sync_frequency" class="mt-1.5 w-full border p-2 font-normal">
                  <option value="manual">手动同步</option>
                  <option value="daily">每日同步</option>
                  <option value="weekly">每周同步</option>
                </select>
              </label>
            </div>
          </div>
          <footer class="flex justify-end gap-2 border-t p-5">
            <button type="button" class="px-4 py-2 text-sm" @click="addOpen = false">取消</button>
            <button class="bg-slate-950 px-4 py-2 text-sm font-bold text-white" :disabled="saving">
              <LoaderCircle v-if="saving" class="inline animate-spin" :size="15" />{{ editingSource ? '保存修改' : '添加并同步' }}
            </button>
          </footer>
        </form>
      </div>
    </Teleport>

    <Teleport to="body">
      <div v-if="selected" class="fixed inset-0 z-50 flex justify-end bg-slate-950/35" @click.self="selected = null">
        <aside class="flex h-full w-full max-w-2xl flex-col bg-white shadow-2xl">
          <header class="flex items-start justify-between border-b p-5">
            <div class="min-w-0">
              <p class="text-xs font-bold text-cyan-700">采集详情</p>
              <h2 class="mt-2 line-clamp-2 text-lg font-black">{{ selected.title || '未命名作品' }}</h2>
              <p class="mt-1 text-xs text-slate-500">{{ selected.author_name || '未记录作者' }}</p>
            </div>
            <button class="text-slate-400" @click="selected = null"><X :size="18" /></button>
          </header>
          <div class="flex-1 space-y-5 overflow-y-auto p-5">
            <section v-if="selected.content_type === 'video'">
              <h3 class="text-sm font-black">站内视频预览</h3>
              <div class="relative mt-3 aspect-video overflow-hidden rounded-xl bg-slate-950">
                <video
                  v-if="activePreviewSrc && !previewFailed"
                  :src="activePreviewSrc"
                  :poster="selected.cover_url"
                  controls
                  preload="metadata"
                  class="h-full w-full bg-slate-950 object-contain"
                  @error="previewFailed = true"
                />
                <div v-if="isPreviewCaching && !previewUrl && !previewFailed" class="pointer-events-none absolute left-3 top-3 inline-flex items-center gap-2 rounded-full bg-slate-950/75 px-3 py-1.5 text-xs font-bold text-white">
                  <LoaderCircle class="animate-spin" :size="14" />
                  后台缓存中，可先尝试播放原视频
                </div>
                <div v-if="previewStatus === 'failed' || previewFailed" class="absolute inset-0 grid place-items-center text-center text-sm font-bold text-white">
                  <img v-if="selected.cover_url" :src="selected.cover_url" class="absolute inset-0 h-full w-full object-contain opacity-45" />
                  <div class="relative z-10 rounded-lg bg-slate-950/70 px-4 py-3">
                    <LoaderCircle v-if="previewStatus === 'processing' || previewPreparing || previewStatus === 'missing' || previewStatus === 'idle'" class="mx-auto mb-2 animate-spin" :size="22" />
                    {{ previewStatus === 'failed' || previewFailed ? (previewMessage || '当前视频地址暂时无法在站内预览。') : (previewMessage || '正在缓存视频，请稍等。') }}
                  </div>
                </div>
              </div>
              <div class="mt-2 flex items-center justify-between gap-3">
                <p class="text-xs text-slate-400">优先直接播放原视频地址；站内缓存完成后会自动切换为稳定预览。</p>
                <div class="flex shrink-0 items-center gap-3">
                  <a v-if="activePreviewSrc" :href="activePreviewSrc" target="_blank" class="inline-flex items-center gap-1 text-xs font-bold text-cyan-700"><Download :size="14" />下载视频</a>
                  <button v-if="previewStatus === 'failed' || previewFailed" class="text-xs font-bold text-cyan-700" @click="resetPreview(); preparePreview()">重新缓存</button>
                </div>
              </div>
            </section>
            <p v-else-if="selected.media_url" class="rounded-lg bg-amber-50 p-3 text-xs text-amber-800">当前视频地址暂时无法在站内预览，可打开原作品查看。</p>
            <a v-if="selected.source_url" :href="selected.source_url" target="_blank" class="inline-flex items-center gap-1 text-sm font-bold text-cyan-700"><ExternalLink :size="15" />打开原作品</a>
            <section>
              <h3 class="text-sm font-black">原始标题、描述与标签</h3>
              <div class="mt-3 rounded-lg bg-slate-50 p-4">
                <p class="whitespace-pre-wrap text-sm leading-7 text-slate-700">{{ selected.original_text || '原作品未提供文字描述。' }}</p>
                <div v-if="(selected.tags?.length || 0) + (selected.hashtags?.length || 0)" class="mt-3 flex flex-wrap gap-2">
                  <span v-for="tag in [...(selected.tags || []), ...(selected.hashtags || [])]" :key="tag" class="rounded-full bg-white px-2 py-1 text-xs font-bold text-slate-500">#{{ tag.replace(/^#/, '') }}</span>
                </div>
              </div>
            </section>
            <section>
              <div class="flex items-center justify-between gap-3">
                <h3 class="text-sm font-black">字幕与口播转录</h3>
                <button
                  v-if="!selected.transcript && selected.content_type === 'video' && !['pending', 'processing'].includes(selected.transcription_status || '')"
                  :disabled="transcribing"
                  class="inline-flex items-center gap-1 bg-slate-950 px-3 py-2 text-xs font-bold text-white disabled:cursor-not-allowed disabled:opacity-60"
                  @click="startTranscription"
                >
                  <LoaderCircle v-if="transcribing" class="animate-spin" :size="14" />{{ transcribing ? '正在提交' : '转录口播' }}
                </button>
                <span v-else-if="['pending', 'processing'].includes(selected.transcription_status || '')" class="inline-flex items-center gap-1 text-xs font-bold text-amber-700">
                  <LoaderCircle class="animate-spin" :size="14" />正在转录
                </span>
              </div>
              <p class="mt-3 whitespace-pre-wrap rounded-lg bg-slate-50 p-4 text-sm leading-7 text-slate-700">
                {{
                  selected.cleaned_text ||
                  selected.transcript ||
                  (selected.media_url ? '点击“转录口播”后，识别出的字幕和口播文案会保存在这里。' : '当前作品没有可访问的视频地址，暂时无法转录。')
                }}
              </p>
              <p v-if="selected.transcription_error" class="mt-2 text-xs text-rose-600">{{ selected.transcription_error }}</p>
            </section>
          </div>
        </aside>
      </div>
    </Teleport>
  </main>
</template>
