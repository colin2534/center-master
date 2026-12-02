<script setup lang="ts">
import axios from 'axios';
import { Download, RefreshCw } from 'lucide-vue-next';
import { onMounted, ref } from 'vue';
const props = defineProps<{ product: 'xhs' | 'goofish' }>();
const allowed = ref(false);
const loading = ref(true);
const error = ref('');
const pack = ref<{ available: boolean; url: string; name: string } | null>(null);
async function load() {
  loading.value = true;
  error.value = '';
  try {
    const { data } = await axios.get('/user/internal-assistants');
    allowed.value = Boolean(data.can_download);
    pack.value = data.packages?.[props.product] || null;
  } catch {
    error.value = '内部版下载状态暂时无法读取';
  } finally { loading.value = false; }
}
onMounted(load);
</script>

<template>
  <section v-if="allowed" class="my-5 rounded-lg border border-[#087f8c]/20 bg-[#eaf2f3] p-4 text-[#102a31]">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div class="min-w-0">
        <h2 class="text-base font-semibold">{{ pack?.name || '内部员工版' }}</h2>
        <p class="mt-1 text-sm leading-6 text-[#60767b]">自配 API 地址、密钥及模型，无需鲸贝会员。解压后按安装说明操作；仅供内部使用。</p>
      </div>
      <a v-if="pack?.available" :href="pack.url" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-md bg-[#087f8c] px-4 py-2.5 text-sm font-semibold text-white"><Download :size="16" />下载内部版 ZIP</a>
      <span v-else class="text-sm text-[#60767b]">{{ loading ? '正在检查…' : '安装包暂未就绪' }}</span>
    </div>
    <div v-if="error" role="alert" class="mt-2 flex flex-wrap items-center gap-2 text-sm text-red-700">{{ error }}<button @click="load" class="inline-flex items-center gap-1"><RefreshCw :size="14" />重试</button></div>
  </section>
</template>
