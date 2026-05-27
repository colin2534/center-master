<script setup lang="ts">
import axios from 'axios';
import { Copy, KeyRound, Plus, Power, RefreshCw, Trash2 } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

type ApiKey = {
  id: number;
  name: string;
  key_prefix: string;
  status: string;
  daily_limit?: number;
  monthly_limit?: number;
  image_generation_limit?: number;
  last_used_at?: string;
  created_at?: string;
};

type GatewayModel = {
  model: string;
  type: string;
  billing_multiplier?: number;
  request_price?: number;
  image_price?: number;
};

const keys = ref<ApiKey[]>([]);
const models = ref<GatewayModel[]>([]);
const limit = ref<any>({});
const logs = ref<any[]>([]);
const summary = ref<any>({});
const loading = ref(false);
const newKeyName = ref('OpenAI Compatible Key');
const oneTimeKey = ref('');
const baseUrl = computed(() => `${location.origin}/v1`);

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

const createKey = async () => {
  const res = await axios.post('/user/api-keys', { name: newKeyName.value || 'Default Key' });
  oneTimeKey.value = res.data.data.plain_key;
  await loadData();
};

const copyText = async (text: string) => {
  await navigator.clipboard.writeText(text);
};

const toggleKey = async (key: ApiKey) => {
  const action = key.status === 'active' ? 'disable' : 'enable';
  await axios.patch(`/user/api-keys/${key.id}/${action}`);
  await loadData();
};

const resetKey = async (key: ApiKey) => {
  if (!confirm('重置后旧 Key 会立即失效，新 Key 只显示一次。继续吗？')) return;
  const res = await axios.post(`/user/api-keys/${key.id}/reset`);
  oneTimeKey.value = res.data.data.plain_key;
  await loadData();
};

const deleteKey = async (key: ApiKey) => {
  if (!confirm('删除后该 Key 无法继续调用。确认删除吗？')) return;
  await axios.delete(`/user/api-keys/${key.id}`);
  await loadData();
};

onMounted(loadData);
</script>

<template>
  <div class="mx-auto max-w-6xl p-4 md:p-8">
    <header class="mb-6 flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
      <div>
        <h1 class="text-2xl font-black text-slate-950">模型中转</h1>
        <p class="mt-1 text-sm text-slate-500">把下面的 Base URL 和鲸贝 Key 填到插件、OpenClaw 或 Hermes。</p>
      </div>
      <button class="inline-flex items-center justify-center gap-2 rounded-xl bg-slate-950 px-4 py-3 text-sm font-bold text-white" @click="createKey">
        <Plus :size="18" /> 生成 Key
      </button>
    </header>

    <section class="mb-6 grid gap-4 md:grid-cols-4">
      <div class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="text-xs font-bold text-slate-400">中转余额</div>
        <div class="mt-2 text-2xl font-black text-slate-950">{{ Number(limit.balance || 0).toLocaleString() }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="text-xs font-bold text-slate-400">总请求</div>
        <div class="mt-2 text-2xl font-black text-slate-950">{{ summary.request_count || 0 }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="text-xs font-bold text-slate-400">Chat 请求</div>
        <div class="mt-2 text-2xl font-black text-slate-950">{{ summary.chat_count || 0 }}</div>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="text-xs font-bold text-slate-400">图片请求</div>
        <div class="mt-2 text-2xl font-black text-slate-950">{{ summary.image_count || 0 }}</div>
      </div>
    </section>

    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5">
      <div class="mb-4 flex items-center justify-between">
        <div>
          <div class="text-sm font-black text-slate-900">可用模型</div>
          <div class="mt-1 text-xs text-slate-400">插件里填写下列模型名即可调用。</div>
        </div>
      </div>
      <div v-if="models.length" class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
        <div v-for="item in models" :key="item.model" class="rounded-xl border border-slate-100 bg-slate-50 p-4">
          <div class="flex items-center justify-between gap-3">
            <div class="min-w-0 font-mono text-sm font-black text-slate-900">{{ item.model }}</div>
            <span class="shrink-0 rounded-full bg-white px-2 py-1 text-[11px] font-bold text-slate-500">{{ item.type }}</span>
          </div>
          <div class="mt-3 text-xs text-slate-400">计费倍率 {{ item.billing_multiplier || 1 }}x</div>
        </div>
      </div>
      <div v-else class="rounded-xl bg-slate-50 p-5 text-sm text-slate-400">暂未开放模型。</div>
    </section>

    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5">
      <div class="mb-3 text-sm font-black text-slate-800">插件配置</div>
      <div class="grid gap-3 md:grid-cols-[1fr_auto]">
        <div class="rounded-xl bg-slate-50 p-4 font-mono text-sm text-slate-700">Base URL: {{ baseUrl }}</div>
        <button class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold" @click="copyText(baseUrl)">复制</button>
      </div>
      <div class="mt-3 text-xs text-slate-500">API Key 使用下方生成的 `sk-platform-...`，不是服务端主密钥。</div>
    </section>

    <section v-if="oneTimeKey" class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-5">
      <div class="mb-2 text-sm font-black text-amber-900">新 Key 只显示一次</div>
      <div class="flex flex-col gap-3 md:flex-row">
        <div class="min-w-0 flex-1 break-all rounded-xl bg-white p-4 font-mono text-sm text-amber-950">{{ oneTimeKey }}</div>
        <button class="inline-flex items-center justify-center gap-2 rounded-xl bg-amber-500 px-4 py-3 text-sm font-bold text-white" @click="copyText(oneTimeKey)">
          <Copy :size="17" /> 复制
        </button>
      </div>
    </section>

    <section class="mb-6 rounded-2xl border border-slate-200 bg-white">
      <div class="flex items-center justify-between border-b border-slate-100 p-5">
        <div class="font-black text-slate-900">API Key 列表</div>
        <input v-model="newKeyName" class="w-64 rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-cyan-400" placeholder="Key 名称" />
      </div>
      <div class="divide-y divide-slate-100">
        <div v-for="key in keys" :key="key.id" class="flex flex-col gap-4 p-5 md:flex-row md:items-center md:justify-between">
          <div class="min-w-0">
            <div class="flex items-center gap-2 font-bold text-slate-900">
              <KeyRound :size="17" class="text-cyan-600" /> {{ key.name }}
              <span class="rounded-full px-2 py-0.5 text-xs" :class="key.status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'">{{ key.status }}</span>
            </div>
            <div class="mt-1 font-mono text-xs text-slate-500">{{ key.key_prefix }}</div>
            <div class="mt-1 text-xs text-slate-400">最后使用：{{ key.last_used_at || '暂无' }}</div>
          </div>
          <div class="flex flex-wrap gap-2">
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
        <div v-if="!keys.length && !loading" class="p-8 text-center text-sm text-slate-400">还没有 API Key。</div>
      </div>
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
              <td class="px-5 py-3 text-slate-500">{{ log.created_at }}</td>
              <td class="px-5 py-3 font-mono">{{ log.model }}</td>
              <td class="px-5 py-3">{{ log.request_type }}</td>
              <td class="px-5 py-3">{{ log.status }}</td>
              <td class="px-5 py-3">{{ log.billed_amount }}</td>
              <td class="px-5 py-3">{{ log.latency_ms || 0 }}ms</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
