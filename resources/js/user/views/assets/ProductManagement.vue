<script setup lang="ts">
import axios from 'axios';
import { Archive, CircleDollarSign, Edit3, LoaderCircle, Megaphone, Package, Plus, Search, Trash2, X } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

type ProductStatus = 'active' | 'inactive';
type Product = {
  id: number;
  name: string;
  description?: string;
  selling_points?: string[];
  price_text?: string;
  conversion_action?: string;
  status: ProductStatus;
  copywriting_documents_count?: number;
};

const emptyForm = () => ({
  name: '',
  description: '',
  selling_points_text: '',
  price_text: '',
  conversion_action: '',
  status: 'active' as ProductStatus,
});

const products = ref<Product[]>([]);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const formError = ref('');
const keyword = ref('');
const editing = ref<Product | null>(null);
const formOpen = ref(false);
const form = ref(emptyForm());

const filtered = computed(() => products.value.filter((item) =>
  `${item.name} ${item.description || ''}`.toLowerCase().includes(keyword.value.trim().toLowerCase()),
));

async function load() {
  loading.value = true;
  error.value = '';
  try {
    products.value = (await axios.get('/user/products')).data?.data?.items || [];
  } catch (e: any) {
    error.value = e?.response?.data?.message || '商品读取失败。';
  } finally {
    loading.value = false;
  }
}

function openCreate() {
  editing.value = null;
  form.value = emptyForm();
  formError.value = '';
  formOpen.value = true;
}

function openEdit(item: Product) {
  editing.value = item;
  form.value = {
    name: item.name,
    description: item.description || '',
    selling_points_text: (item.selling_points || []).join('\n'),
    price_text: item.price_text || '',
    conversion_action: item.conversion_action || '',
    status: item.status,
  };
  formError.value = '';
  formOpen.value = true;
}

function closeForm() {
  if (saving.value) return;
  formOpen.value = false;
  formError.value = '';
}

async function save() {
  if (!form.value.name.trim()) {
    formError.value = '商品名称不能为空。';
    return;
  }

  saving.value = true;
  formError.value = '';
  const payload: any = {
    ...form.value,
    name: form.value.name.trim(),
    selling_points: form.value.selling_points_text.split('\n').map((value) => value.trim()).filter(Boolean),
  };
  delete payload.selling_points_text;

  try {
    if (editing.value) await axios.put(`/user/products/${editing.value.id}`, payload);
    else await axios.post('/user/products', payload);
    formOpen.value = false;
    await load();
  } catch (e: any) {
    formError.value = e?.response?.data?.message || e?.response?.data?.errors?.name?.[0] || '商品保存失败，请稍后重试。';
  } finally {
    saving.value = false;
  }
}

async function toggle(item: Product) {
  await axios.put(`/user/products/${item.id}`, { status: item.status === 'active' ? 'inactive' : 'active' });
  await load();
}

async function remove(item: Product) {
  if (!confirm(`确定删除“${item.name}”吗？`)) return;
  try {
    await axios.delete(`/user/products/${item.id}`);
    await load();
  } catch (e: any) {
    error.value = e?.response?.data?.message || '商品删除失败。';
  }
}

onMounted(load);
</script>

<template>
  <main class="products-page space-y-5 px-4 py-6 md:px-7 md:py-8">
    <header class="flex flex-col gap-4 border-b border-slate-200 pb-6 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <p class="text-xs font-bold text-cyan-700">资产知识库</p>
        <h1 class="mt-2 text-2xl font-bold text-slate-950 md:text-3xl">商品管理</h1>
        <p class="mt-2 text-sm text-slate-500">沉淀商品事实、卖点、价格和转化动作，供文案生成时按需关联。</p>
      </div>
      <button class="inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-slate-950 px-4 text-sm font-semibold text-white hover:bg-slate-800" @click="openCreate">
        <Plus :size="16" /> 新增商品
      </button>
    </header>

    <p v-if="error" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm font-semibold text-rose-700">{{ error }}</p>

    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white">
      <div class="list-toolbar flex flex-col gap-3 border-b border-slate-200 p-4 sm:flex-row sm:items-center sm:justify-between">
        <b class="text-sm text-slate-900">商品列表</b>
        <label class="relative">
          <Search class="absolute left-3 top-2.5 text-slate-400" :size="15" />
          <input v-model="keyword" class="h-9 w-full rounded-lg border border-slate-200 pl-9 pr-3 text-sm outline-none focus:border-cyan-700 focus:ring-2 focus:ring-cyan-100 sm:w-64" placeholder="搜索商品" />
        </label>
      </div>

      <div v-if="loading" class="grid min-h-64 place-items-center text-slate-400"><LoaderCircle class="animate-spin" /></div>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[900px] text-left text-sm">
          <thead class="bg-slate-50 text-xs text-slate-500">
            <tr><th class="px-5 py-3">商品</th><th class="px-5 py-3">核心卖点</th><th class="px-5 py-3">价格</th><th class="px-5 py-3">转化动作</th><th class="px-5 py-3">状态</th><th class="px-5 py-3 text-right">操作</th></tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="item in filtered" :key="item.id">
              <td class="px-5 py-4"><p class="font-bold text-slate-900">{{ item.name }}</p><p class="mt-1 max-w-sm line-clamp-2 text-xs text-slate-500">{{ item.description || '未填写商品简介' }}</p></td>
              <td class="px-5 py-4"><div class="flex max-w-md flex-wrap gap-1"><span v-for="point in item.selling_points || []" :key="point" class="rounded bg-cyan-50 px-2 py-1 text-xs font-semibold text-cyan-700">{{ point }}</span></div></td>
              <td class="px-5 py-4 font-semibold text-slate-800">{{ item.price_text || '-' }}</td>
              <td class="px-5 py-4 text-slate-600">{{ item.conversion_action || '-' }}</td>
              <td class="px-5 py-4"><button class="inline-flex items-center gap-1 text-xs font-semibold" :class="item.status === 'active' ? 'text-emerald-700' : 'text-slate-400'" @click="toggle(item)"><Archive :size="14" />{{ item.status === 'active' ? '启用' : '停用' }}</button></td>
              <td class="px-5 py-4"><div class="flex justify-end gap-1"><button class="rounded-lg p-2 text-slate-500 hover:bg-slate-100" title="编辑" @click="openEdit(item)"><Edit3 :size="16" /></button><button class="rounded-lg p-2 text-rose-500 hover:bg-rose-50 disabled:opacity-30" title="删除" :disabled="!!item.copywriting_documents_count" @click="remove(item)"><Trash2 :size="16" /></button></div></td>
            </tr>
            <tr v-if="!filtered.length"><td colspan="6" class="px-5 py-14 text-center text-slate-400"><Package class="mx-auto mb-3" />暂无商品</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <Teleport to="body">
      <div v-if="formOpen" class="fixed inset-0 z-50 flex items-end justify-center bg-slate-950/40 p-0 backdrop-blur-[2px] sm:items-center sm:p-4" @click.self="closeForm">
        <form
          role="dialog"
          aria-modal="true"
          aria-labelledby="product-dialog-title"
          class="flex max-h-[94dvh] w-full max-w-[760px] flex-col overflow-hidden rounded-t-lg bg-white shadow-2xl sm:max-h-[90vh] sm:rounded-lg"
          @submit.prevent="save"
        >
          <header class="flex shrink-0 items-start justify-between border-b border-slate-200 bg-white px-5 py-4 sm:px-6">
            <div class="flex items-start gap-3">
              <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-cyan-50 text-cyan-700"><Package :size="18" /></div>
              <div>
                <h2 id="product-dialog-title" class="text-base font-bold text-slate-950">{{ editing ? '编辑商品' : '新增商品' }}</h2>
                <p class="mt-1 text-xs leading-5 text-slate-500">商品信息会作为 AI 内容生成的事实依据，请以真实可验证的信息为准。</p>
              </div>
            </div>
            <button type="button" class="rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700" title="关闭" @click="closeForm"><X :size="18" /></button>
          </header>

          <div class="overflow-y-auto">
            <p v-if="formError" class="mx-5 mt-4 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm font-medium text-rose-700 sm:mx-6">{{ formError }}</p>

            <section class="border-b border-slate-100 px-5 py-5 sm:px-6">
              <div class="mb-4 flex items-center gap-2"><Package :size="16" class="text-cyan-700" /><h3 class="text-sm font-bold text-slate-900">基础信息</h3></div>
              <div class="grid gap-4">
                <label class="field-label">
                  <span>商品名称 <i class="not-italic text-rose-500">*</i></span>
                  <input v-model="form.name" class="field-control" placeholder="例如：鲸贝英语固定外教一对一课程" @input="formError = ''" />
                </label>
                <label class="field-label">
                  <span>商品简介</span>
                  <textarea v-model="form.description" rows="4" class="field-control resize-y" placeholder="说明适合人群、服务内容、交付方式和主要价值。"></textarea>
                </label>
                <label class="field-label">
                  <span>核心卖点</span>
                  <textarea v-model="form.selling_points_text" rows="6" class="field-control resize-y" placeholder="每行填写一个卖点，建议使用具体、可验证的表达。"></textarea>
                  <small class="font-normal text-slate-400">每行一个，生成文案时会作为独立卖点调用。</small>
                </label>
              </div>
            </section>

            <section class="px-5 py-5 sm:px-6">
              <div class="mb-4 flex items-center gap-2"><Megaphone :size="16" class="text-amber-600" /><h3 class="text-sm font-bold text-slate-900">转化信息</h3></div>
              <div class="grid gap-4 sm:grid-cols-2">
                <label class="field-label">
                  <span class="flex items-center gap-1.5"><CircleDollarSign :size="14" class="text-slate-400" />价格说明</span>
                  <input v-model="form.price_text" class="field-control" placeholder="例如：3698元/105次课" />
                </label>
                <div class="field-label">
                  <span>商品状态</span>
                  <div class="grid h-[42px] grid-cols-2 rounded-lg border border-slate-200 bg-slate-50 p-1">
                    <button type="button" class="rounded-md text-sm font-semibold transition-colors" :class="form.status === 'active' ? 'bg-white text-emerald-700 shadow-sm' : 'text-slate-400'" @click="form.status = 'active'">启用</button>
                    <button type="button" class="rounded-md text-sm font-semibold transition-colors" :class="form.status === 'inactive' ? 'bg-white text-slate-700 shadow-sm' : 'text-slate-400'" @click="form.status = 'inactive'">停用</button>
                  </div>
                </div>
                <label class="field-label sm:col-span-2">
                  <span>转化动作</span>
                  <textarea v-model="form.conversion_action" rows="3" class="field-control resize-y" placeholder="例如：私信课程顾问，发送孩子年龄、年级和英语基础，预约体验课。"></textarea>
                </label>
              </div>
            </section>
          </div>

          <footer class="sticky bottom-0 flex shrink-0 flex-col-reverse gap-2 border-t border-slate-200 bg-white px-5 py-4 sm:flex-row sm:justify-end sm:px-6">
            <button type="button" class="h-10 rounded-lg border border-slate-200 px-5 text-sm font-semibold text-slate-600 hover:bg-slate-50" @click="closeForm">取消</button>
            <button class="inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-slate-950 px-5 text-sm font-semibold text-white hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-50" :disabled="saving">
              <LoaderCircle v-if="saving" class="animate-spin" :size="15" />
              {{ saving ? '正在保存' : (editing ? '保存修改' : '创建商品') }}
            </button>
          </footer>
        </form>
      </div>
    </Teleport>
  </main>
</template>

<style scoped>
.products-page { color:#191a24; }
.products-page header h1 { font-size:25px; font-weight:750; }
.products-page > header > button { background:#d51455; }
.products-page > header > button:hover { background:#b90f49; }
.products-page .text-cyan-700 { color:#b91850; }
.products-page .bg-cyan-50 { background:#fce7ef; }
.products-page > section { border-color:#d9d9e0; box-shadow:0 1px 3px rgb(20 20 40 / 7%); }
.products-page .list-toolbar { padding:18px; }
.products-page thead { background:#f5f5f7; color:#555765; }
.products-page tbody tr:hover { background:#faf8fa; }
.products-page tbody td { vertical-align:top; }
.field-label {
  display: grid;
  gap: 7px;
  color: #334155;
  font-size: 13px;
  font-weight: 600;
}
.field-control {
  width: 100%;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #fff;
  padding: 10px 12px;
  color: #0f172a;
  font-size: 14px;
  line-height: 1.5;
  outline: none;
  transition: border-color 150ms ease, box-shadow 150ms ease;
}
.field-control::placeholder { color: #94a3b8; }
.field-control:focus {
  border-color: #c72c6d;
  box-shadow: 0 0 0 3px rgba(199, 44, 109, 0.12);
}
</style>
