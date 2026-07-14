<script setup lang="ts">
import axios from 'axios';
import { computed, onMounted, reactive, ref } from 'vue';
import { Copy, Mic2, Pencil, RefreshCw, Save, Trash2 } from 'lucide-vue-next';

type VoiceItem = {
  id: number;
  name: string;
  voice_id: string;
  provider: string;
  category: string;
  description?: string | null;
  tags?: string[];
  sample_url?: string | null;
  sort_order: number;
  enabled: boolean;
  favorite_count?: number;
};

const items = ref<VoiceItem[]>([]);
const loading = ref(false);
const saving = ref(false);
const generatingSamples = ref(false);
const message = ref('');
const error = ref('');

const form = reactive({
  id: 0,
  name: '',
  voice_id: '',
  provider: 'fish_audio',
  category: '通用',
  description: '',
  tags_text: '',
  sample_url: '',
  sort_order: 100,
  enabled: true,
});

const title = computed(() => (form.id ? '编辑音色' : '新增音色'));

function blank() {
  Object.assign(form, {
    id: 0,
    name: '',
    voice_id: '',
    provider: 'fish_audio',
    category: '通用',
    description: '',
    tags_text: '',
    sample_url: '',
    sort_order: 100,
    enabled: true,
  });
}

function showMessage(text: string) {
  message.value = text;
  window.setTimeout(() => {
    if (message.value === text) message.value = '';
  }, 2200);
}

async function loadItems() {
  loading.value = true;
  error.value = '';
  try {
    const res = await axios.get('/api/admin/voice-gallery');
    items.value = res.data?.data?.items || [];
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '加载失败';
  } finally {
    loading.value = false;
  }
}

async function generateMissingSamples() {
  generatingSamples.value = true;
  error.value = '';
  try {
    const res = await axios.post('/api/admin/voice-gallery/generate-missing-samples');
    items.value = res.data?.data?.items || items.value;
    showMessage(`已生成 ${res.data?.data?.generated || 0} 个站内试听。`);
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '试听生成失败';
  } finally {
    generatingSamples.value = false;
  }
}

function editItem(item: VoiceItem) {
  Object.assign(form, {
    id: item.id,
    name: item.name,
    voice_id: item.voice_id,
    provider: item.provider || 'fish_audio',
    category: item.category || '通用',
    description: item.description || '',
    tags_text: (item.tags || []).join('，'),
    sample_url: item.sample_url || '',
    sort_order: item.sort_order || 100,
    enabled: item.enabled,
  });
}

function payload() {
  return {
    name: form.name.trim(),
    voice_id: form.voice_id.trim(),
    provider: form.provider.trim() || 'fish_audio',
    category: form.category.trim() || '通用',
    description: form.description.trim() || null,
    tags: form.tags_text
      .split(/[，,]/)
      .map((item) => item.trim())
      .filter(Boolean),
    sample_url: form.sample_url.trim() || null,
    sort_order: Number(form.sort_order || 100),
    enabled: Boolean(form.enabled),
  };
}

async function saveItem() {
  saving.value = true;
  error.value = '';
  try {
    const res = form.id
      ? await axios.patch(`/api/admin/voice-gallery/${form.id}`, payload())
      : await axios.post('/api/admin/voice-gallery', payload());
    items.value = res.data?.data?.items || items.value;
    blank();
    showMessage('声音广场已保存');
  } catch (e: any) {
    const validation = e?.response?.data?.errors;
    error.value = validation
      ? Object.values(validation).reduce<string[]>((messages, value) => messages.concat(Array.isArray(value) ? value.map(String) : [String(value)]), []).join('；')
      : e?.response?.data?.message || e?.message || '保存失败';
  } finally {
    saving.value = false;
  }
}

async function deleteItem(item: VoiceItem) {
  if (!confirm(`确认删除「${item.name}」？`)) return;
  error.value = '';
  try {
    const res = await axios.delete(`/api/admin/voice-gallery/${item.id}`);
    items.value = res.data?.data?.items || [];
    if (form.id === item.id) blank();
    showMessage('音色已删除');
  } catch (e: any) {
    error.value = e?.response?.data?.message || e?.message || '删除失败';
  }
}

async function copyId(text: string) {
  await navigator.clipboard.writeText(text);
  showMessage('音色 ID 已复制');
}

onMounted(loadItems);
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">声音广场</h1>
        <p class="mt-1 text-sm text-gray-500">维护用户端可直接选用或收藏的通用音色 ID。</p>
      </div>
      <div class="flex gap-2">
        <button class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white disabled:bg-gray-300" :disabled="generatingSamples" @click="generateMissingSamples"><RefreshCw :size="17" :class="{ 'animate-spin': generatingSamples }" />生成缺失试听</button>
        <button class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700" @click="loadItems"><RefreshCw :size="17" :class="{ 'animate-spin': loading }" /> 刷新</button>
      </div>
    </header>

    <p v-if="message" class="rounded-xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ message }}</p>
    <p v-if="error" class="rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{{ error }}</p>

    <div class="grid gap-6 xl:grid-cols-[1fr_420px]">
      <section class="overflow-hidden rounded-xl bg-white shadow-sm">
        <div class="border-b border-gray-100 p-5 font-semibold text-gray-900">音色列表</div>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[960px] text-left text-sm">
            <thead class="bg-gray-50 text-xs text-gray-500">
              <tr>
                <th class="px-5 py-3">名称</th>
                <th class="px-5 py-3">分类</th>
                <th class="px-5 py-3">音色 ID</th>
                <th class="px-5 py-3">标签</th>
                <th class="px-5 py-3">收藏</th>
                <th class="px-5 py-3">状态</th>
                <th class="px-5 py-3">操作</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="item in items" :key="item.id">
                <td class="px-5 py-4">
                  <div class="font-semibold text-gray-900">{{ item.name }}</div>
                  <div class="mt-1 line-clamp-2 max-w-[280px] text-xs leading-5 text-gray-400">{{ item.description }}</div>
                </td>
                <td class="px-5 py-4">{{ item.category }}</td>
                <td class="px-5 py-4">
                  <button class="inline-flex items-center gap-2 font-mono text-xs text-blue-600" @click="copyId(item.voice_id)">
                    {{ item.voice_id }} <Copy :size="13" />
                  </button>
                </td>
                <td class="px-5 py-4">
                  <div class="flex flex-wrap gap-1">
                    <span v-for="tag in item.tags || []" :key="tag" class="rounded-full bg-gray-100 px-2 py-1 text-xs font-semibold text-gray-500">{{ tag }}</span>
                  </div>
                </td>
                <td class="px-5 py-4">{{ item.favorite_count || 0 }}</td>
                <td class="px-5 py-4">
                  <span class="rounded-full px-2 py-1 text-xs font-semibold" :class="item.enabled ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500'">
                    {{ item.enabled ? '启用' : '停用' }}
                  </span>
                </td>
                <td class="px-5 py-4">
                  <div class="flex gap-2">
                    <button class="inline-flex items-center gap-1 rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-semibold" @click="editItem(item)">
                      <Pencil :size="14" /> 编辑
                    </button>
                    <button class="inline-flex items-center gap-1 rounded-lg border border-red-100 px-3 py-1.5 text-xs font-semibold text-red-600" @click="deleteItem(item)">
                      <Trash2 :size="14" /> 删除
                    </button>
                  </div>
                </td>
              </tr>
              <tr v-if="!items.length && !loading">
                <td colspan="7" class="px-5 py-10 text-center text-gray-400">暂无音色。</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <aside class="rounded-xl bg-white p-5 shadow-sm">
        <div class="mb-4 flex items-center gap-2 font-semibold text-gray-900">
          <Mic2 :size="18" /> {{ title }}
        </div>
        <div class="space-y-4">
          <label class="block text-sm">
            <span class="mb-1 block text-gray-500">名称</span>
            <input v-model="form.name" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" placeholder="童声绘本" />
          </label>
          <label class="block text-sm">
            <span class="mb-1 block text-gray-500">音色 ID</span>
            <input v-model="form.voice_id" class="w-full rounded-lg border border-gray-200 px-3 py-2 font-mono text-sm outline-none focus:border-blue-400" placeholder="Fish Audio reference_id" />
          </label>
          <div class="grid grid-cols-2 gap-3">
            <label class="block text-sm">
              <span class="mb-1 block text-gray-500">供应商</span>
              <input v-model="form.provider" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" />
            </label>
            <label class="block text-sm">
              <span class="mb-1 block text-gray-500">分类</span>
              <input v-model="form.category" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" />
            </label>
          </div>
          <label class="block text-sm">
            <span class="mb-1 block text-gray-500">说明</span>
            <textarea v-model="form.description" rows="3" class="w-full resize-none rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400"></textarea>
          </label>
          <label class="block text-sm">
            <span class="mb-1 block text-gray-500">标签</span>
            <input v-model="form.tags_text" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" placeholder="宣传片，男声，纪录片" />
          </label>
          <div class="rounded-lg bg-blue-50 px-3 py-3 text-xs leading-5 text-blue-700">
            保存新音色时会自动生成一段站内试听并存储。只有手动填入外部试听地址时，才会使用该地址。
          </div>
          <label class="block text-sm">
            <span class="mb-1 block text-gray-500">外部试听 URL（可选）</span>
            <input v-model="form.sample_url" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" placeholder="留空则自动生成并存储" />
          </label>
          <div class="grid grid-cols-2 gap-3">
            <label class="block text-sm">
              <span class="mb-1 block text-gray-500">排序</span>
              <input v-model.number="form.sort_order" type="number" class="w-full rounded-lg border border-gray-200 px-3 py-2 outline-none focus:border-blue-400" />
            </label>
            <label class="mt-7 inline-flex items-center gap-2 text-sm">
              <input v-model="form.enabled" type="checkbox" />
              启用
            </label>
          </div>
          <button class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white disabled:bg-gray-300" :disabled="saving" @click="saveItem">
            <Save :size="17" /> {{ saving ? '保存中' : '保存音色' }}
          </button>
          <button class="w-full rounded-lg border border-gray-200 px-4 py-2.5 text-sm font-semibold text-gray-600" @click="blank">清空表单</button>
        </div>
      </aside>
    </div>
  </div>
</template>
