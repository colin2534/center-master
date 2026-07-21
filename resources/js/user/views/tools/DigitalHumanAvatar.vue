<script setup lang="ts">
import axios from 'axios';
import { Copy, Plus, RefreshCw, Search, Trash2, UserRound } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

type AvatarItem = {
  id: string;
  name: string;
  provider: string;
  avatar_id: string;
  preview_image_url?: string;
  preview_video_url?: string;
  note?: string;
  source?: string;
  created_at?: string;
};

type ApiItem = Record<string, any>;

const storageKey = 'digital-human-avatars-v1';
const tab = ref<'create' | 'manage'>('create');
const loadingPublic = ref(false);
const publicAvatars = ref<ApiItem[]>([]);
const publicSearch = ref('');
const avatars = ref<AvatarItem[]>([]);
const notice = ref('');
const error = ref('');
const form = ref({
  name: '',
  provider: 'heygen',
  avatar_id: '',
  preview_image_url: '',
  preview_video_url: '',
  note: '',
});

const filteredPublicAvatars = computed(() => {
  const q = publicSearch.value.trim().toLowerCase();
  const list = publicAvatars.value.slice(0, 80);
  if (!q) return list;
  return list.filter((item) => [item.name, item.id, item.avatar_id, item.gender]
    .some((value) => String(value || '').toLowerCase().includes(q)));
});

const canSave = computed(() => Boolean(form.value.name.trim() && form.value.avatar_id.trim()));

function itemId(item: ApiItem) {
  return String(item.avatar_id || item.id || item.look_id || '');
}

function itemName(item: ApiItem) {
  return String(item.name || item.display_name || item.title || '未命名形象');
}

function showNotice(message: string) {
  notice.value = message;
  window.setTimeout(() => {
    if (notice.value === message) notice.value = '';
  }, 2200);
}

function loadLocalAvatars() {
  try {
    const raw = localStorage.getItem(storageKey);
    avatars.value = raw ? JSON.parse(raw) : [];
  } catch {
    avatars.value = [];
  }
}

function saveLocalAvatars() {
  localStorage.setItem(storageKey, JSON.stringify(avatars.value));
  window.dispatchEvent(new CustomEvent('digital-human-avatars-updated'));
}

function selectPublicAvatar(item: ApiItem) {
  form.value.name = itemName(item);
  form.value.provider = 'heygen';
  form.value.avatar_id = itemId(item);
  form.value.preview_image_url = String(item.preview_image_url || item.thumbnail_url || '');
  form.value.preview_video_url = String(item.preview_video_url || '');
  form.value.note = '公共数字人形象';
  showNotice('已填入形象信息');
}

async function loadPublicAvatars() {
  loadingPublic.value = true;
  error.value = '';
  try {
    const response = await axios.get('/user/digital-human/avatars');
    publicAvatars.value = response.data?.data?.avatars || [];
  } catch (err: any) {
    error.value = err?.response?.data?.msg || err?.message || '数字人形象读取失败';
  } finally {
    loadingPublic.value = false;
  }
}

function saveAvatar() {
  if (!canSave.value) return;
  const payload: AvatarItem = {
    id: `avatar_${Date.now()}`,
    name: form.value.name.trim(),
    provider: form.value.provider.trim() || 'heygen',
    avatar_id: form.value.avatar_id.trim(),
    preview_image_url: form.value.preview_image_url.trim(),
    preview_video_url: form.value.preview_video_url.trim(),
    note: form.value.note.trim(),
    source: 'manual',
    created_at: new Date().toISOString(),
  };
  avatars.value = [payload, ...avatars.value.filter((item) => item.avatar_id !== payload.avatar_id)];
  saveLocalAvatars();
  form.value = { name: '', provider: 'heygen', avatar_id: '', preview_image_url: '', preview_video_url: '', note: '' };
  tab.value = 'manage';
  showNotice('数字人形象已保存');
}

function deleteAvatar(id: string) {
  avatars.value = avatars.value.filter((item) => item.id !== id);
  saveLocalAvatars();
  showNotice('数字人形象已删除');
}

async function copyText(value: string) {
  await navigator.clipboard.writeText(value);
  showNotice('形象 ID 已复制');
}

onMounted(() => {
  loadLocalAvatars();
  loadPublicAvatars();
});
</script>

<template>
  <main class="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
    <div v-if="notice" class="fixed right-6 top-6 z-50 rounded-xl bg-slate-950 px-4 py-3 text-sm font-bold text-white shadow-xl">{{ notice }}</div>

    <header class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div>
        <p class="text-xs font-black text-cyan-700">附加小工具 / 数字人</p>
        <h1 class="mt-2 text-2xl font-black text-slate-950 md:text-3xl">数字人形象</h1>
        <p class="mt-2 max-w-3xl text-sm leading-7 text-slate-500">
          维护可用于口播合成的数字人形象。当前先支持保存第三方形象 ID；后续确定更合适的 API 后，再接入视频上传训练和形象创建任务。
        </p>
      </div>
      <div class="flex rounded-xl border border-slate-200 bg-white p-1">
        <button class="rounded-lg px-4 py-2 text-sm font-black" :class="tab === 'create' ? 'bg-slate-950 text-white' : 'text-slate-500'" @click="tab = 'create'">数字人创建</button>
        <button class="rounded-lg px-4 py-2 text-sm font-black" :class="tab === 'manage' ? 'bg-slate-950 text-white' : 'text-slate-500'" @click="tab = 'manage'">数字人管理</button>
      </div>
    </header>

    <p v-if="error" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-700">{{ error }}</p>

    <section v-if="tab === 'create'" class="grid gap-6 xl:grid-cols-[0.9fr_1.1fr]">
      <form class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" @submit.prevent="saveAvatar">
        <div class="mb-5 flex items-center gap-3">
          <span class="grid h-11 w-11 place-items-center rounded-xl bg-cyan-50 text-cyan-600"><UserRound :size="22" /></span>
          <div>
            <h2 class="font-black">创建形象档案</h2>
            <p class="mt-1 text-xs text-slate-500">先保存可调用的形象 ID，作为后续合成的资产。</p>
          </div>
        </div>
        <div class="space-y-4">
          <label class="block text-sm font-bold">形象名称<input v-model="form.name" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-normal" placeholder="例如：英语老师 Lily" /></label>
          <label class="block text-sm font-bold">服务商<select v-model="form.provider" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-normal"><option value="heygen">HeyGen</option><option value="custom">其他 API</option></select></label>
          <label class="block text-sm font-bold">形象 ID<input v-model="form.avatar_id" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 font-mono text-sm font-normal" placeholder="avatar_id / look_id" /></label>
          <label class="block text-sm font-bold">预览图片 URL<input v-model="form.preview_image_url" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-normal" placeholder="可选" /></label>
          <label class="block text-sm font-bold">预览视频 URL<input v-model="form.preview_video_url" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-normal" placeholder="可选" /></label>
          <label class="block text-sm font-bold">备注<textarea v-model="form.note" rows="3" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm font-normal" placeholder="适合的账号、场景、人物风格等" /></label>
          <button class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-950 px-4 py-3.5 text-sm font-black text-white disabled:bg-slate-300" :disabled="!canSave">
            <Plus :size="17" />保存数字人形象
          </button>
        </div>
      </form>

      <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
          <div>
            <h2 class="font-black">可选公共形象</h2>
            <p class="mt-1 text-sm text-slate-500">用于测试调用链，正式商用前再筛选 API 和授权策略。</p>
          </div>
          <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold" @click="loadPublicAvatars">
            <RefreshCw :size="16" :class="{ 'animate-spin': loadingPublic }" />刷新
          </button>
        </div>
        <div class="relative mt-4">
          <Search class="absolute left-3 top-3.5 text-slate-400" :size="16" />
          <input v-model="publicSearch" class="w-full rounded-xl border border-slate-200 py-3 pl-9 pr-3 text-sm" placeholder="搜索形象名称或 ID" />
        </div>
        <div class="mt-4 grid max-h-[620px] gap-3 overflow-y-auto pr-1 md:grid-cols-2">
          <button v-for="item in filteredPublicAvatars" :key="itemId(item)" class="rounded-xl border border-slate-200 p-3 text-left hover:border-cyan-400 hover:bg-cyan-50" @click="selectPublicAvatar(item)">
            <img v-if="item.preview_image_url" :src="item.preview_image_url" class="mb-3 h-32 w-full rounded-lg object-cover" />
            <b class="block truncate text-sm">{{ itemName(item) }}</b>
            <span class="mt-1 block truncate font-mono text-xs text-slate-400">{{ itemId(item) }}</span>
          </button>
          <p v-if="!filteredPublicAvatars.length" class="rounded-xl bg-slate-50 p-6 text-center text-sm text-slate-400 md:col-span-2">暂无可选形象。</p>
        </div>
      </section>
    </section>

    <section v-else class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
      <div class="flex items-center justify-between gap-3">
        <div>
          <h2 class="font-black">已保存形象</h2>
          <p class="mt-1 text-sm text-slate-500">数字人合成会从这里读取形象。</p>
        </div>
        <button class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold" @click="tab = 'create'">新增形象</button>
      </div>
      <div v-if="avatars.length" class="mt-5 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <article v-for="avatar in avatars" :key="avatar.id" class="rounded-xl border border-slate-200 p-4">
          <img v-if="avatar.preview_image_url" :src="avatar.preview_image_url" class="mb-3 h-40 w-full rounded-lg object-cover" />
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <h3 class="truncate font-black">{{ avatar.name }}</h3>
              <p class="mt-1 text-xs font-bold uppercase text-cyan-700">{{ avatar.provider }}</p>
              <p class="mt-2 truncate font-mono text-xs text-slate-400">{{ avatar.avatar_id }}</p>
            </div>
            <div class="flex gap-1">
              <button class="rounded-lg p-2 text-cyan-700 hover:bg-cyan-50" title="复制 ID" @click="copyText(avatar.avatar_id)"><Copy :size="16" /></button>
              <button class="rounded-lg p-2 text-rose-600 hover:bg-rose-50" title="删除" @click="deleteAvatar(avatar.id)"><Trash2 :size="16" /></button>
            </div>
          </div>
          <p v-if="avatar.note" class="mt-3 line-clamp-3 text-sm leading-6 text-slate-500">{{ avatar.note }}</p>
          <video v-if="avatar.preview_video_url" :src="avatar.preview_video_url" controls class="mt-3 w-full rounded-lg"></video>
        </article>
      </div>
      <p v-else class="mt-5 rounded-xl bg-slate-50 p-10 text-center text-sm font-bold text-slate-400">还没有保存数字人形象。</p>
    </section>
  </main>
</template>
