<script setup lang="ts">
import axios from 'axios';
import {
  BookOpen,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  ClipboardPlus,
  Download,
  ExternalLink,
  FileText,
  FolderOpen,
  FolderPlus,
  LibraryBig,
  LoaderCircle,
  MoreHorizontal,
  PenLine,
  Play,
  Search,
  Trash2,
  X,
} from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';

type Folder = { id: number; name: string; color: string; materials_count?: number };
type Material = {
  id: number;
  source_platform: string;
  source_url?: string;
  media_url?: string;
  content_type: string;
  title?: string;
  author_name?: string;
  cover_url?: string;
  tags?: string[];
  hashtags?: string[];
  metrics: Record<string, number>;
  published_at?: string;
  created_at?: string;
  original_text?: string;
  transcript?: string;
  cleaned_text?: string;
  transcription_status?: string;
  transcription_error?: string;
  folder_id?: number | null;
  folder?: Folder | null;
};
type Form = { source_platform: string; content_type: string; title: string; source_url: string; author_name: string; original_text: string; folder_id: number | null };

const router = useRouter();
const loading = ref(false);
const saving = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const importingIds = ref<number[]>([]);
const materials = ref<Material[]>([]);
const folders = ref<Folder[]>([]);
const folderId = ref<string | number>('all');
const platform = ref('all');
const keyword = ref('');
const pagination = ref({ current_page: 1, last_page: 1, total: 0 });
const selected = ref<Material | null>(null);
const previewFailed = ref(false);
const previewStatus = ref<'idle' | 'missing' | 'processing' | 'ready' | 'failed'>('idle');
const previewUrl = ref('');
const previewMessage = ref('');
const previewPreparing = ref(false);
const formOpen = ref(false);
const foldersOpen = ref(false);
const folderName = ref('');
const activePreviewSrc = computed(() => previewUrl.value || selected.value?.media_url || '');
const isPreviewCaching = computed(() => previewStatus.value === 'processing' || previewPreparing.value);

const blankForm = (): Form => ({ source_platform: 'manual', content_type: 'video', title: '', source_url: '', author_name: '', original_text: '', folder_id: null });
const form = ref<Form>(blankForm());
const platformLabel: Record<string, string> = { manual: '手动收录', xiaohongshu: '小红书', douyin: '抖音', wechat: '公众号', bilibili: 'B站', tiktok: 'TikTok' };
const typeLabel: Record<string, string> = { video: '视频', image_text: '图文', text: '文字', live_clip: '直播切片' };
const compact = (value?: number) => (!value ? '0' : value >= 10000 ? `${(value / 10000).toFixed(1)}w` : String(value));
const dateText = (value?: string) => (value ? new Date(value.replace(' ', 'T')).toLocaleDateString('zh-CN', { month: 'short', day: 'numeric' }) : '未记录日期');
const hasContent = computed(() => materials.value.length > 0);
const selectedTags = computed(() => [...(selected.value?.tags || []), ...(selected.value?.hashtags || [])].filter(Boolean));

async function loadFolders() {
  const response = await axios.get('/user/content-material-folders');
  folders.value = response.data?.data?.items || [];
}

async function loadMaterials(page = 1) {
  loading.value = true;
  errorMessage.value = '';
  try {
    const response = await axios.get('/user/content-materials', {
      params: {
        page,
        per_page: 18,
        status: 'library',
        platform: platform.value === 'all' ? undefined : platform.value,
        folder_id: folderId.value === 'all' ? undefined : folderId.value,
        q: keyword.value.trim() || undefined,
      },
    });
    const data = response.data?.data || {};
    materials.value = data.items || [];
    pagination.value = data.pagination || pagination.value;
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '素材库暂时无法读取，请稍后重试。';
  } finally {
    loading.value = false;
  }
}

function openCreate() {
  form.value = blankForm();
  formOpen.value = true;
}

async function createMaterial() {
  if (!form.value.title.trim()) {
    errorMessage.value = '请填写素材标题。';
    return;
  }
  saving.value = true;
  try {
    const response = await axios.post('/user/content-materials', {
      ...form.value,
      title: form.value.title.trim(),
      source_url: form.value.source_url || null,
      author_name: form.value.author_name || null,
      original_text: form.value.original_text || null,
      source_method: 'manual',
    });
    await axios.post(`/user/content-materials/${response.data?.data?.id}/review`, { status: 'library', folder_id: form.value.folder_id });
    formOpen.value = false;
    await loadMaterials(1);
    await loadFolders();
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '素材收录失败，请检查内容后重试。';
  } finally {
    saving.value = false;
  }
}

async function openDetail(item: Material) {
  resetPreview();
  const response = await axios.get(`/user/content-materials/${item.id}`);
  selected.value = response.data?.data || item;
  if (selected.value?.media_url) refreshPreviewStatus();
  if (['pending', 'processing'].includes(selected.value?.transcription_status || '')) {
    setTimeout(refreshTranscription, 1200);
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
    if (['pending', 'processing'].includes(selected.value?.transcription_status || '')) {
      setTimeout(refreshTranscription, 3500);
    }
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '转录状态读取失败。';
  }
}

async function moveFolder(item: Material, value: string | number | null) {
  const next = value === '' || value === null ? null : Number(value);
  try {
    const response = await axios.put(`/user/content-materials/${item.id}`, { folder_id: next });
    selected.value = response.data?.data || selected.value;
    await loadMaterials(pagination.value.current_page);
    await loadFolders();
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '分类更新失败。';
  }
}

async function deleteMaterial(item: Material) {
  if (!window.confirm(`确定删除“${item.title || '这条素材'}”吗？`)) return;
  await axios.delete(`/user/content-materials/${item.id}`);
  selected.value = null;
  await loadMaterials(pagination.value.current_page);
  await loadFolders();
}

async function createFolder() {
  if (!folderName.value.trim()) return;
  await axios.post('/user/content-material-folders', { name: folderName.value.trim() });
  folderName.value = '';
  await loadFolders();
}

async function deleteFolder(folder: Folder) {
  if (!window.confirm(`删除文件夹“${folder.name}”？其中内容会保留为未分类。`)) return;
  await axios.delete(`/user/content-material-folders/${folder.id}`);
  if (folderId.value === folder.id) folderId.value = 'all';
  await loadFolders();
  await loadMaterials(1);
}

function useForStorybook(item: Material) {
  router.push({ path: '/tools/animated-storybook-video', query: { material: String(item.id) } });
}

function createCopywriting(item: Material) {
  router.push({ path: '/copywriting/create', query: { material: String(item.id) } });
}

async function directToCopywriting(item: Material) {
  if (importingIds.value.includes(item.id)) return;
  importingIds.value = [...importingIds.value, item.id];
  errorMessage.value = '';
  successMessage.value = '';
  try {
    const response = await axios.post('/user/copywriting-documents/direct-import', { material_id: item.id });
    successMessage.value = response.data?.message || '已加入文案库，可在文案中心继续编辑和使用。';
  } catch (error: any) {
    errorMessage.value = error?.response?.data?.message || '加入文案库失败，请稍后重试。';
  } finally {
    importingIds.value = importingIds.value.filter((id) => id !== item.id);
  }
}

let timer: number | undefined;
watch(keyword, () => {
  clearTimeout(timer);
  timer = window.setTimeout(() => loadMaterials(1), 300);
});
watch([folderId, platform], () => loadMaterials(1));
onMounted(async () => {
  await Promise.all([loadFolders(), loadMaterials()]);
});
</script>

<template>
  <main class="mx-auto max-w-7xl space-y-5 px-4 py-6 md:px-7 md:py-8">
    <header class="flex flex-col gap-4 border-b border-slate-200 pb-6 lg:flex-row lg:items-end lg:justify-between">
      <div>
        <p class="flex items-center gap-2 text-xs font-black text-cyan-700"><LibraryBig :size="15" /> 素材中心</p>
        <h1 class="mt-2 text-2xl font-black text-slate-950 md:text-3xl">素材库</h1>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">这里只保存已审核入库的素材。对标账号同步出的作品，请先在“对标账号”中筛选、分类后再入库。</p>
      </div>
      <div class="flex gap-2">
        <button class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700" @click="foldersOpen = true">
          <FolderPlus :size="16" /> 文件夹管理
        </button>
        <button class="inline-flex items-center gap-2 rounded-lg bg-slate-950 px-4 py-2.5 text-sm font-black text-white" @click="openCreate">
          <ClipboardPlus :size="16" /> 收录素材
        </button>
      </div>
    </header>

    <p v-if="errorMessage" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700">{{ errorMessage }}</p>
    <p v-if="successMessage" class="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-700"><CheckCircle2 :size="16" />{{ successMessage }}</p>

    <section class="border border-slate-200 bg-white">
      <div class="flex flex-col gap-3 border-b border-slate-100 p-4 xl:flex-row xl:items-center xl:justify-between">
        <div class="flex flex-wrap gap-2">
          <button class="rounded-md px-3 py-1.5 text-xs font-black" :class="folderId === 'all' ? 'bg-slate-950 text-white' : 'bg-slate-100 text-slate-600'" @click="folderId = 'all'">全部已入库</button>
          <button class="rounded-md px-3 py-1.5 text-xs font-black" :class="folderId === 'unfiled' ? 'bg-slate-950 text-white' : 'bg-slate-100 text-slate-600'" @click="folderId = 'unfiled'">未分类</button>
          <button
            v-for="folder in folders"
            :key="folder.id"
            class="rounded-md px-3 py-1.5 text-xs font-black"
            :class="folderId === folder.id ? 'text-white' : 'bg-slate-100 text-slate-600'"
            :style="folderId === folder.id ? { backgroundColor: folder.color || '#0f172a' } : {}"
            @click="folderId = folder.id"
          >
            {{ folder.name }}
          </button>
        </div>
        <div class="flex gap-2">
          <label class="relative">
            <Search :size="15" class="absolute left-3 top-2.5 text-slate-400" />
            <input v-model="keyword" class="h-9 w-56 rounded-md border border-slate-200 pl-9 pr-3 text-sm" placeholder="搜索标题、作者或文案" />
          </label>
          <select v-model="platform" class="h-9 rounded-md border border-slate-200 bg-white px-3 text-sm">
            <option value="all">全部平台</option>
            <option value="douyin">抖音</option>
            <option value="xiaohongshu">小红书</option>
            <option value="manual">手动收录</option>
          </select>
        </div>
      </div>

      <div v-if="loading" class="grid min-h-80 place-items-center text-sm font-bold text-slate-400">
        <span class="flex items-center gap-2"><LoaderCircle class="animate-spin" :size="18" />正在读取素材库</span>
      </div>
      <div v-else-if="!hasContent" class="grid min-h-80 place-items-center px-6 text-center">
        <div>
          <FolderOpen class="mx-auto text-slate-300" :size="38" />
          <h2 class="mt-4 font-black text-slate-800">这个文件夹还没有已入库素材</h2>
          <p class="mt-2 text-sm text-slate-500">先在对标账号中同步和审核，或者手动收录一条素材。</p>
        </div>
      </div>
      <div v-else class="divide-y divide-slate-100">
        <article
          v-for="item in materials"
          :key="item.id"
          class="grid grid-cols-[52px_minmax(0,1fr)] gap-3 p-4 transition hover:bg-slate-50 md:grid-cols-[56px_minmax(0,1fr)_120px_130px_250px] md:items-center"
        >
          <button class="grid h-13 w-13 place-items-center overflow-hidden rounded-md bg-slate-100 text-slate-400" @click="openDetail(item)">
            <img v-if="item.cover_url" :src="item.cover_url" class="h-full w-full object-cover" />
            <Play v-else-if="item.content_type === 'video'" :size="18" />
            <FileText v-else :size="18" />
          </button>
          <button class="min-w-0 text-left" @click="openDetail(item)">
            <h2 class="line-clamp-2 break-words text-sm font-black leading-5 text-slate-900">{{ item.title || '未命名素材' }}</h2>
            <p class="mt-1 truncate text-xs text-slate-400">{{ item.author_name || '未记录作者' }} · {{ platformLabel[item.source_platform] || item.source_platform }} · {{ dateText(item.published_at || item.created_at) }}</p>
          </button>
          <div class="hidden min-w-0 md:block">
            <span v-if="item.folder" class="inline-flex max-w-full truncate rounded px-2 py-1 text-xs font-bold" :style="{ backgroundColor: `${item.folder.color || '#0891b2'}18`, color: item.folder.color || '#0e7490' }">{{ item.folder.name }}</span>
            <span v-else class="text-xs text-slate-400">未分类</span>
          </div>
          <div class="hidden text-xs text-slate-500 md:flex md:gap-2">
            <span>赞 {{ compact(item.metrics?.likes) }}</span>
            <span>藏 {{ compact(item.metrics?.collects) }}</span>
            <span>评 {{ compact(item.metrics?.comments) }}</span>
          </div>
          <div class="col-span-2 flex flex-wrap items-center justify-end gap-2 md:col-span-1 md:flex-nowrap">
            <button class="inline-flex h-9 items-center gap-1.5 rounded-md border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 hover:border-cyan-300 hover:text-cyan-700 disabled:opacity-50" :disabled="importingIds.includes(item.id)" @click="directToCopywriting(item)">
              <LoaderCircle v-if="importingIds.includes(item.id)" class="animate-spin" :size="14" />
              <CheckCircle2 v-else :size="14" />
              直接入文案库
            </button>
            <button class="inline-flex h-9 items-center gap-1.5 rounded-md bg-cyan-700 px-3 text-xs font-bold text-white hover:bg-cyan-800" @click="createCopywriting(item)"><PenLine :size="14" />创建文案</button>
            <button class="grid h-9 w-9 shrink-0 place-items-center rounded-md border border-slate-200 text-slate-500 hover:bg-white hover:text-slate-900" title="查看素材详情" @click="openDetail(item)"><MoreHorizontal :size="16" /></button>
          </div>
        </article>
      </div>

      <footer v-if="pagination.last_page > 1" class="flex items-center justify-between border-t border-slate-100 p-4 text-sm">
        <span class="text-slate-400">共 {{ pagination.total }} 条</span>
        <div class="flex items-center gap-2">
          <button class="rounded border p-1.5 disabled:opacity-30" :disabled="pagination.current_page <= 1" @click="loadMaterials(pagination.current_page - 1)"><ChevronLeft :size="16" /></button>
          <span class="text-xs font-bold text-slate-500">{{ pagination.current_page }} / {{ pagination.last_page }}</span>
          <button class="rounded border p-1.5 disabled:opacity-30" :disabled="pagination.current_page >= pagination.last_page" @click="loadMaterials(pagination.current_page + 1)"><ChevronRight :size="16" /></button>
        </div>
      </footer>
    </section>

    <Teleport to="body">
      <div v-if="foldersOpen" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/40 p-4" @click.self="foldersOpen = false">
        <section class="w-full max-w-md bg-white shadow-2xl">
          <header class="flex items-center justify-between border-b p-5">
            <h2 class="font-black">文件夹管理</h2>
            <button class="p-1 text-slate-400" @click="foldersOpen = false"><X :size="18" /></button>
          </header>
          <form class="flex gap-2 p-5" @submit.prevent="createFolder">
            <input v-model="folderName" class="min-w-0 flex-1 rounded-md border border-slate-200 px-3 py-2 text-sm" placeholder="例如：儿童英语绘本" />
            <button class="rounded-md bg-slate-950 px-3 text-sm font-bold text-white">新建</button>
          </form>
          <div class="max-h-64 divide-y overflow-y-auto">
            <div v-for="folder in folders" :key="folder.id" class="flex items-center justify-between px-5 py-3">
              <span class="flex items-center gap-2 text-sm font-bold"><i class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: folder.color || '#0891b2' }" />{{ folder.name }}</span>
              <button class="p-1 text-rose-500" @click="deleteFolder(folder)"><Trash2 :size="15" /></button>
            </div>
          </div>
        </section>
      </div>
    </Teleport>

    <Teleport to="body">
      <div v-if="formOpen" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/40 p-4" @click.self="formOpen = false">
        <form class="w-full max-w-2xl bg-white shadow-2xl" @submit.prevent="createMaterial">
          <header class="flex items-center justify-between border-b p-5">
            <div>
              <h2 class="font-black">收录素材</h2>
              <p class="mt-1 text-xs text-slate-500">手动收录后直接进入素材库。</p>
            </div>
            <button type="button" class="p-1 text-slate-400" @click="formOpen = false"><X :size="18" /></button>
          </header>
          <div class="grid gap-4 p-5 md:grid-cols-2">
            <label class="text-sm font-bold">来源平台<select v-model="form.source_platform" class="mt-1.5 w-full rounded-md border p-2"><option value="manual">手动收录</option><option value="douyin">抖音</option><option value="xiaohongshu">小红书</option></select></label>
            <label class="text-sm font-bold">分类文件夹<select v-model="form.folder_id" class="mt-1.5 w-full rounded-md border p-2"><option :value="null">未分类</option><option v-for="folder in folders" :key="folder.id" :value="folder.id">{{ folder.name }}</option></select></label>
            <label class="text-sm font-bold md:col-span-2">素材标题<input v-model="form.title" class="mt-1.5 w-full rounded-md border p-2" /></label>
            <label class="text-sm font-bold md:col-span-2">原始链接<input v-model="form.source_url" class="mt-1.5 w-full rounded-md border p-2" /></label>
            <label class="text-sm font-bold">作者<input v-model="form.author_name" class="mt-1.5 w-full rounded-md border p-2" /></label>
            <label class="text-sm font-bold">内容类型<select v-model="form.content_type" class="mt-1.5 w-full rounded-md border p-2"><option value="video">视频</option><option value="image_text">图文</option><option value="text">文字</option></select></label>
            <label class="text-sm font-bold md:col-span-2">原始文案<textarea v-model="form.original_text" rows="4" class="mt-1.5 w-full rounded-md border p-2"></textarea></label>
          </div>
          <footer class="flex justify-end gap-2 border-t p-5">
            <button type="button" class="rounded-md px-4 py-2 text-sm font-bold" @click="formOpen = false">取消</button>
            <button class="rounded-md bg-slate-950 px-4 py-2 text-sm font-bold text-white" :disabled="saving"><LoaderCircle v-if="saving" class="inline animate-spin" :size="15" /> 收录入库</button>
          </footer>
        </form>
      </div>
    </Teleport>

    <Teleport to="body">
      <div v-if="selected" class="fixed inset-0 z-50 flex justify-end bg-slate-950/35" @click.self="selected = null">
        <aside class="flex h-full w-full max-w-2xl flex-col bg-white shadow-2xl">
          <header class="flex items-start justify-between border-b p-5">
            <div class="min-w-0">
              <p class="text-xs font-bold text-cyan-700">{{ platformLabel[selected.source_platform] || selected.source_platform }} · {{ typeLabel[selected.content_type] || selected.content_type }}</p>
              <h2 class="mt-2 line-clamp-2 text-lg font-black">{{ selected.title || '未命名素材' }}</h2>
              <p class="mt-1 text-xs text-slate-500">{{ selected.author_name || '未记录作者' }}</p>
            </div>
            <button class="p-1 text-slate-400" @click="selected = null"><X :size="18" /></button>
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

            <label class="block text-sm font-bold text-slate-700">
              所属文件夹
              <select :value="selected.folder_id || ''" class="mt-1.5 w-full rounded-md border p-2" @change="moveFolder(selected, ($event.target as HTMLSelectElement).value)">
                <option value="">未分类</option>
                <option v-for="folder in folders" :key="folder.id" :value="folder.id">{{ folder.name }}</option>
              </select>
            </label>
            <a v-if="selected.source_url" :href="selected.source_url" target="_blank" class="inline-flex items-center gap-1 text-sm font-bold text-cyan-700"><ExternalLink :size="15" />打开原作品</a>

            <section>
              <h3 class="text-sm font-black">原始标题、描述与标签</h3>
              <div class="mt-2 space-y-3 rounded-lg bg-slate-50 p-4">
                <p class="text-sm font-black leading-6 text-slate-900">{{ selected.title || '未命名素材' }}</p>
                <p class="whitespace-pre-wrap text-sm leading-7 text-slate-700">{{ selected.original_text || '原作品未提供文字描述。' }}</p>
                <div v-if="selectedTags.length" class="flex flex-wrap gap-2">
                  <span v-for="tag in selectedTags" :key="tag" class="rounded-full bg-white px-2 py-1 text-xs font-bold text-slate-500">#{{ tag.replace(/^#/, '') }}</span>
                </div>
              </div>
            </section>

            <section>
              <h3 class="text-sm font-black">转录口播</h3>
              <p class="mt-2 whitespace-pre-wrap rounded-lg bg-slate-50 p-4 text-sm leading-7 text-slate-700">{{ selected.cleaned_text || selected.transcript || '暂未转录。已完成转录的内容会随素材一起保存在这里，可作为对标创作脚本来源。' }}</p>
              <p v-if="selected.transcription_error" class="mt-2 text-xs text-rose-600">{{ selected.transcription_error }}</p>
            </section>
          </div>
          <footer class="flex flex-wrap gap-2 border-t p-4">
            <button class="inline-flex items-center gap-2 rounded-md border border-slate-200 bg-white px-3 py-2 text-sm font-bold text-slate-700 disabled:opacity-50" :disabled="importingIds.includes(selected.id)" @click="directToCopywriting(selected)">
              <LoaderCircle v-if="importingIds.includes(selected.id)" class="animate-spin" :size="16" />
              <CheckCircle2 v-else :size="16" />直接入文案库
            </button>
            <button class="inline-flex items-center gap-2 rounded-md bg-cyan-700 px-3 py-2 text-sm font-bold text-white" @click="createCopywriting(selected)"><PenLine :size="16" />创建文案</button>
            <button class="inline-flex items-center gap-2 rounded-md bg-slate-950 px-3 py-2 text-sm font-bold text-white" @click="useForStorybook(selected)"><BookOpen :size="16" />导入动画绘本</button>
            <button class="ml-auto rounded-md p-2 text-rose-500" @click="deleteMaterial(selected)"><Trash2 :size="17" /></button>
          </footer>
        </aside>
      </div>
    </Teleport>
  </main>
</template>
