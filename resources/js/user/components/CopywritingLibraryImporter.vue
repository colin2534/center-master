<script setup lang="ts">
import axios from 'axios';
import { FileText, LoaderCircle, Search, X } from 'lucide-vue-next';
import { ref, watch } from 'vue';

export type CopywritingLibraryItem = {
  id: number;
  title: string;
  content: string;
  platform?: string | null;
  category?: string | null;
  status: 'draft' | 'library';
};

const props = withDefaults(
  defineProps<{
    open: boolean;
    destructive?: boolean;
  }>(),
  {
    destructive: false,
  },
);

const emit = defineEmits<{
  close: [];
  import: [item: CopywritingLibraryItem];
}>();

const keyword = ref('');
const loading = ref(false);
const error = ref('');
const items = ref<CopywritingLibraryItem[]>([]);

async function load() {
  loading.value = true;
  error.value = '';
  try {
    const response = await axios.get('/user/copywriting-documents', {
      params: { status: 'library', per_page: 100, q: keyword.value.trim() || undefined },
    });
    items.value = response.data?.data?.items || [];
  } catch (err: any) {
    error.value = err?.response?.data?.message || '文案库读取失败，请稍后重试。';
  } finally {
    loading.value = false;
  }
}

function choose(item: CopywritingLibraryItem) {
  emit('import', item);
  emit('close');
}

watch(
  () => props.open,
  (open) => {
    if (open) load();
  },
);
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="fixed inset-0 z-[120] flex items-end bg-slate-950/45 sm:items-center sm:justify-center sm:p-6" @click.self="emit('close')">
      <section class="max-h-[88vh] w-full overflow-hidden border border-slate-200 bg-white shadow-2xl sm:max-w-3xl">
        <header class="flex items-start justify-between border-b border-slate-200 px-5 py-4">
          <div>
            <div class="flex items-center gap-2 text-xs font-black text-cyan-700"><FileText :size="15" />文案中心</div>
            <h2 class="mt-1 text-lg font-black text-slate-950">从文案库导入</h2>
            <p class="mt-1 text-xs leading-5 text-slate-500">仅显示已经审核入库、可以直接用于创作的文案。<span v-if="destructive">导入后将替换当前脚本并清理旧的生成结果。</span></p>
          </div>
          <button class="grid h-9 w-9 place-items-center text-slate-400 hover:bg-slate-100" title="关闭" @click="emit('close')"><X :size="18" /></button>
        </header>

        <div class="border-b border-slate-200 p-4">
          <div class="flex gap-2">
            <input v-model="keyword" class="min-w-0 flex-1 border border-slate-300 px-3 py-2 text-sm outline-none focus:border-cyan-500" placeholder="搜索标题或正文" @keyup.enter="load" />
            <button class="inline-flex items-center gap-2 border border-slate-300 px-4 py-2 text-xs font-black text-slate-700 hover:bg-slate-50" @click="load"><Search :size="14" />查询</button>
          </div>
          <p v-if="error" class="mt-2 text-xs font-bold text-rose-600">{{ error }}</p>
        </div>

        <div class="max-h-[58vh] overflow-y-auto p-4">
          <div v-if="loading" class="flex min-h-44 items-center justify-center text-sm font-bold text-slate-400"><LoaderCircle :size="18" class="mr-2 animate-spin" />正在读取文案库</div>
          <div v-else-if="!items.length" class="flex min-h-44 flex-col items-center justify-center text-center">
            <FileText :size="30" class="text-slate-300" />
            <p class="mt-3 text-sm font-bold text-slate-500">文案库里还没有符合条件的文案</p>
            <a href="#/copywriting/library" class="mt-2 text-xs font-black text-cyan-700" @click="emit('close')">前往文案库</a>
          </div>
          <div v-else class="divide-y border border-slate-200">
            <article v-for="item in items" :key="item.id" class="flex flex-col gap-3 p-4 hover:bg-slate-50 sm:flex-row sm:items-start sm:justify-between">
              <div class="min-w-0">
                <div class="flex flex-wrap gap-2 text-[10px] font-black text-slate-500">
                  <span v-if="item.platform" class="bg-cyan-50 px-2 py-1 text-cyan-700">{{ item.platform }}</span
                  ><span v-if="item.category" class="bg-slate-100 px-2 py-1">{{ item.category }}</span>
                </div>
                <h3 class="mt-2 text-sm font-black text-slate-950">{{ item.title || `文案 #${item.id}` }}</h3>
                <p class="mt-1 line-clamp-3 text-xs leading-5 text-slate-500">{{ item.content }}</p>
              </div>
              <button class="shrink-0 bg-slate-950 px-4 py-2 text-xs font-black text-white disabled:bg-slate-300" :disabled="!item.content?.trim()" @click="choose(item)">导入脚本</button>
            </article>
          </div>
        </div>
      </section>
    </div>
  </Teleport>
</template>
