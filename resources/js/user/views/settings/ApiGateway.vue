<script setup lang="ts">
import axios from 'axios';
import { CheckCircle2, Copy, KeyRound, Plus, Power, RefreshCw, Star, Trash2 } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

type ApiKey = {
  id: number;
  name: string;
  key_prefix: string;
  plain_key?: string | null;
  is_default: boolean;
  status: string;
  daily_limit?: number;
  monthly_limit?: number;
  image_generation_limit?: number;
  last_used_at?: string;
  created_at?: string;
};

type GatewayModel = {
  model: string;
  label?: string;
  type: string;
  description?: string;
  default?: boolean;
  experimental?: boolean;
  request_price?: number;
  image_price?: number;
};

const keys = ref<ApiKey[]>([]);
const models = ref<GatewayModel[]>([]);
const limit = ref<any>({});
const logs = ref<any[]>([]);
const summary = ref<any>({});
const loading = ref(false);
const newKeyName = ref('插件 API Key');
const oneTimeKey = ref('');
const notice = ref('');
const baseUrl = computed(() => `${location.origin}/v1`);
const modelGroups = computed(() => [
  { type: 'chat', label: 'Chat / 文本', items: models.value.filter((item) => item.type === 'chat') },
  { type: 'image', label: '图片', items: models.value.filter((item) => item.type === 'image') },
  { type: 'video', label: '视频', items: models.value.filter((item) => item.type === 'video') },
  { type: 'audio', label: '音频', items: models.value.filter((item) => item.type === 'audio') },
]);

const loadData = async () => {
  loading.value = true;
  try {
    const [keyRes, usageRes] = await Promise.all([
      axios.get('/user/api-keys'),
      axios.get('/user/api-usage'),
    ]);
    keys.value = keyRes.data.data.keys || [];
    models.value = keyRes.data.data.models || [];
    limit.value = keyRes.data.data.limit || {};
    logs.value = usageRes.data.data.logs || [];
    summary.value = usageRes.data.data.summary || {};
  } finally {
    loading.value = false;
  }
};

const showNotice = (message: string) => {
  notice.value = message;
  window.setTimeout(() => {
    if (notice.value === message) notice.value = '';
  }, 2200);
};

const createKey = async () => {
  const res = await axios.post('/user/api-keys', { name: newKeyName.value || 'API Key' });
  oneTimeKey.value = res.data.data.plain_key;
  await loadData();
  showNotice('API Key 已生成');
};

const copyText = async (text: string, message = '已复制') => {
  await navigator.clipboard.writeText(text);
  showNotice(message);
};

const copyKey = async (key: ApiKey) => {
  if (!key.plain_key) {
    alert('这个 Key 是旧版本生成的，无法直接复制完整内容。请先重置该 Key，再复制新 Key。');
    return;
  }

  await copyText(key.plain_key, '完整 API Key 已复制');
};

const toggleKey = async (key: ApiKey) => {
  const action = key.status === 'active' ? 'disable' : 'enable';
  await axios.patch(`/user/api-keys/${key.id}/${action}`);
  await loadData();
};

const setDefaultKey = async (key: ApiKey) => {
  if (key.is_default) return;
  await axios.patch(`/user/api-keys/${key.id}/default`);
  await loadData();
  showNotice('默认 API Key 已更新');
};

const resetKey = async (key: ApiKey) => {
  if (!confirm('重置后旧 Key 会立刻失效，插件里也需要同步替换。继续吗？')) return;
  const res = await axios.post(`/user/api-keys/${key.id}/reset`);
  oneTimeKey.value = res.data.data.plain_key;
  await loadData();
};

const deleteKey = async (key: ApiKey) => {
  if (key.is_default) {
    alert('默认 API Key 不能删除，请先设置其他 Key 为默认。');
    return;
  }

  if (!confirm('删除后该 Key 无法继续调用。确认删除吗？')) return;
  try {
    await axios.delete(`/user/api-keys/${key.id}`);
    await loadData();
  } catch (error: any) {
    alert(error?.response?.data?.message || '删除失败');
  }
};

const formatTime = (value?: string) => {
  if (!value) return '暂无';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return date.toLocaleString();
};

onMounted(loadData);
</script>

<template>
  <div class="mx-auto max-w-6xl p-4 md:p-8">
    <div v-if="notice" class="fixed right-6 top-6 z-50 rounded-xl bg-slate-950 px-4 py-3 text-sm font-bold text-white shadow-xl">
      {{ notice }}
    </div>

    <header class="mb-6 flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div>
        <h1 class="text-2xl font-black text-slate-950">模型中转</h1>
        <p class="mt-1 text-sm text-slate-500">把 Base URL 和默认 API Key 填到插件、OpenClaw 或 Hermes 里使用。</p>
      </div>
      <button class="inline-flex items-center justify-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-bold text-white" @click="createKey">
        <Plus :size="18" /> 生成 Key
      </button>
    </header>

    <section class="mb-6 grid gap-4 md:grid-cols-4">
      <div class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="text-xs font-bold text-slate-400">账户余额</div>
        <div class="mt-2 text-2xl font-black text-slate-950">{{ Number(limit.balance || 0).toLocaleString() }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="text-xs font-bold text-slate-400">总请求</div>
        <div class="mt-2 text-2xl font-black text-slate-950">{{ summary.request_count || 0 }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="text-xs font-bold text-slate-400">图片请求</div>
        <div class="mt-2 text-2xl font-black text-slate-950">{{ summary.image_count || 0 }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="text-xs font-bold text-slate-400">累计扣费</div>
        <div class="mt-2 text-2xl font-black text-slate-950">{{ Number(summary.billed_amount || 0).toFixed(4) }}</div>
      </div>
    </section>

    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5">
      <div class="mb-3 text-sm font-black text-slate-800">插件配置</div>
      <div class="grid gap-3 md:grid-cols-[1fr_auto]">
        <div class="rounded-xl bg-slate-50 p-4 font-mono text-sm text-slate-700">Base URL: {{ baseUrl }}</div>
        <button class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold" @click="copyText(baseUrl, 'Base URL 已复制')">复制</button>
      </div>
      <div class="mt-3 text-xs text-slate-500">默认 API Key 是用户身份标识。新用户会自动生成一个默认 Key。</div>
    </section>

    <section v-if="oneTimeKey" class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-5">
      <div class="mb-2 flex items-center gap-2 text-sm font-black text-amber-900">
        <CheckCircle2 :size="17" /> 新 Key 已生成
      </div>
      <div class="flex flex-col gap-3 md:flex-row">
        <div class="min-w-0 flex-1 break-all rounded-xl bg-white p-4 font-mono text-sm text-amber-950">{{ oneTimeKey }}</div>
        <button class="inline-flex items-center justify-center gap-2 rounded-xl bg-amber-500 px-4 py-3 text-sm font-bold text-white" @click="copyText(oneTimeKey, '新 API Key 已复制')">
          <Copy :size="17" /> 复制
        </button>
      </div>
    </section>

    <section class="mb-6 rounded-2xl border border-slate-200 bg-white">
      <div class="flex flex-col gap-3 border-b border-slate-100 p-5 md:flex-row md:items-center md:justify-between">
        <div>
          <div class="font-black text-slate-900">API Key 列表</div>
          <div class="mt-1 text-xs text-slate-400">默认 Key 不能删除；需要删除时先把其他 Key 设为默认。</div>
        </div>
        <input v-model="newKeyName" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-400 md:w-64" placeholder="Key 名称" />
      </div>
      <div class="divide-y divide-slate-100">
        <div v-for="key in keys" :key="key.id" class="flex flex-col gap-4 p-5 md:flex-row md:items-center md:justify-between">
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2 font-bold text-slate-900">
              <KeyRound :size="17" class="text-cyan-600" /> {{ key.name }}
              <span v-if="key.is_default" class="inline-flex items-center gap-1 rounded-full bg-cyan-50 px-2 py-0.5 text-xs font-bold text-cyan-700">
                <Star :size="12" /> 默认
              </span>
              <span class="rounded-full px-2 py-0.5 text-xs" :class="key.status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'">{{ key.status }}</span>
            </div>
            <div class="mt-1 font-mono text-xs text-slate-500">{{ key.plain_key || key.key_prefix }}</div>
            <div class="mt-1 text-xs text-slate-400">最后使用：{{ formatTime(key.last_used_at) }}</div>
          </div>
          <div class="flex flex-wrap gap-2">
            <button class="inline-flex items-center gap-1 rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold" @click="copyKey(key)">
              <Copy :size="15" /> 复制
            </button>
            <button class="inline-flex items-center gap-1 rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold disabled:opacity-40" :disabled="key.is_default" @click="setDefaultKey(key)">
              <Star :size="15" /> 设为默认
            </button>
            <button class="inline-flex items-center gap-1 rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold" @click="toggleKey(key)">
              <Power :size="15" /> {{ key.status === 'active' ? '停用' : '启用' }}
            </button>
            <button class="inline-flex items-center gap-1 rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold" @click="resetKey(key)">
              <RefreshCw :size="15" /> 重置
            </button>
            <button class="inline-flex items-center gap-1 rounded-xl border border-red-100 px-3 py-2 text-xs font-bold text-red-600" @click="deleteKey(key)">
              <Trash2 :size="15" /> 删除
            </button>
          </div>
        </div>
        <div v-if="!keys.length && !loading" class="p-8 text-center text-sm text-slate-400">暂无 API Key，系统会自动初始化默认 Key。</div>
      </div>
    </section>

    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5">
      <div class="mb-4 flex items-center justify-between">
        <div>
          <div class="text-sm font-black text-slate-900">可用模型</div>
          <div class="mt-1 text-xs text-slate-400">插件里填写下列模型名即可调用。</div>
        </div>
      </div>
      <div v-if="models.length" class="space-y-6">
        <div v-for="group in modelGroups" :key="group.type" v-show="group.items.length">
          <div class="mb-3 text-sm font-black text-slate-800">{{ group.label }}</div>
          <div class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
        <div v-for="item in group.items" :key="item.model" class="rounded-xl border border-slate-100 bg-slate-50 p-4">
          <div class="flex items-center justify-between gap-3">
            <div class="min-w-0">
              <div class="text-sm font-black text-slate-900">{{ item.label || item.model }}</div>
              <div class="mt-1 font-mono text-xs text-slate-400">{{ item.model }}</div>
            </div>
          </div>
          <div class="mt-3 flex flex-wrap gap-2">
            <span v-if="item.default" class="rounded-full bg-cyan-50 px-2 py-1 text-[11px] font-bold text-cyan-700">默认</span>
            <span v-if="item.experimental" class="rounded-full bg-amber-50 px-2 py-1 text-[11px] font-bold text-amber-700">实验中</span>
          </div>
          <div v-if="item.description" class="mt-3 text-xs leading-5 text-slate-500">{{ item.description }}</div>
        </div>
          </div>
        </div>
      </div>
      <div v-else class="rounded-xl bg-slate-50 p-5 text-sm text-slate-400">暂未开放模型。</div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white">
      <div class="border-b border-slate-100 p-5 font-black text-slate-900">最近调用</div>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-left text-sm">
          <thead class="bg-slate-50 text-xs text-slate-500">
            <tr>
              <th class="px-5 py-3">时间</th>
              <th class="px-5 py-3">模型</th>
              <th class="px-5 py-3">类型</th>
              <th class="px-5 py-3">状态</th>
              <th class="px-5 py-3">扣费</th>
              <th class="px-5 py-3">耗时</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="log in logs" :key="log.id">
              <td class="px-5 py-3 text-slate-500">{{ formatTime(log.created_at) }}</td>
              <td class="px-5 py-3 font-mono">{{ log.model }}</td>
              <td class="px-5 py-3">{{ log.request_type }}</td>
              <td class="px-5 py-3">{{ log.status }}</td>
              <td class="px-5 py-3">{{ log.billed_amount }}</td>
              <td class="px-5 py-3">{{ log.latency_ms || 0 }}ms</td>
            </tr>
            <tr v-if="!logs.length">
              <td class="px-5 py-8 text-center text-slate-400" colspan="6">暂无调用记录</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
