<template>
    <div class="mx-auto max-w-6xl p-6">
        <div class="mb-8 flex items-center gap-3">
            <div
                class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-[#2D5CFE]"
            >
                <Clock class="h-6 w-6" />
            </div>
            <h2 class="text-2xl font-bold text-slate-800">余额消耗明细</h2>
        </div>

        <div class="mb-4 flex flex-col gap-3 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm md:flex-row md:items-end">
            <label class="flex-1">
                <span class="text-xs font-bold text-slate-500">起始日期</span>
                <input v-model="startDate" type="date" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-blue-400" />
            </label>
            <label class="flex-1">
                <span class="text-xs font-bold text-slate-500">截止日期</span>
                <input v-model="endDate" type="date" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-blue-400" />
            </label>
            <button @click="fetchRecords(1)" :disabled="loading" class="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-bold text-white disabled:opacity-50">
                {{ loading ? '查询中' : '查询' }}
            </button>
        </div>

        <div
            class="overflow-hidden rounded-[2rem] border border-gray-100 bg-white shadow-[0_10px_30px_rgba(0,0,0,0.02)]"
        >
            <table class="min-w-full divide-y divide-gray-100">
                <thead class="bg-slate-50/50">
                    <tr>
                        <th
                            class="px-8 py-5 text-left text-sm font-bold text-slate-500"
                        >
                            模型名称
                        </th>
                        <th
                            class="px-8 py-5 text-left text-sm font-bold text-slate-500"
                        >
                            运行时间
                        </th>
                        <th
                            class="px-8 py-5 text-left text-sm font-bold text-slate-500"
                        >
                            状态
                        </th>
                        <th
                            class="px-8 py-5 text-right text-sm font-bold text-slate-500"
                        >
                            消耗余额
                        </th>
                        <th
                            class="px-8 py-5 text-center text-sm font-bold text-slate-500"
                        >
                            操作
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-50">
                    <tr
                        v-for="record in records"
                        :key="record.id"
                        class="transition-colors hover:bg-slate-50/30"
                    >
                        <td class="px-8 py-6 font-bold text-slate-800">
                            <div class="flex items-center gap-3">
                                <span class="text-lg">🧠</span>
                                <div>
                                  <div>{{ record.source_label || record.model_name }}</div>
                                  <div v-if="record.detail" class="mt-1 text-xs font-medium text-slate-400">{{ record.detail }}</div>
                                </div>
                            </div>
                        </td>

                      <td class="px-8 py-6 text-sm font-medium text-slate-500">
                        {{ formatTime(record.time) }}
                      </td>


                      <td class="px-8 py-6">
                            <span :class="statusBadgeClass(record.status)">
                                {{ statusText(record.status) }}
                            </span>
                        </td>

                        <td class="px-8 py-5 text-right whitespace-nowrap">
                            <div v-if="record.status === 2" class="inline-flex items-center justify-end gap-1.5 text-sm font-bold text-[#FFB800]">
                                <Coins class="h-4 w-4" />
                                <span>-{{ record.cost }} 余额</span>
                            </div>
                            <span v-else-if="record.status === -2" class="text-xs font-bold text-amber-500">待结算 {{ record.cost }} 余额</span>
                            <span v-else class="text-sm font-medium text-slate-300">--</span>
                        </td>

                        <td class="px-8 py-6">
                            <button
                                v-if="record.record_kind !== 'consumption' && record.status === 2"
                                @click="goToDetail(record)"
                                class="rounded-lg bg-blue-500 px-4 py-2 text-sm font-bold text-white shadow-sm shadow-blue-500/30 transition-all hover:bg-blue-600"
                            >
                                查看结果
                            </button>
                            <span v-if="record.record_kind === 'consumption'" class="text-xs font-medium text-slate-400">扣费完成</span>
                            <span
                                v-else-if="record.record_kind !== 'consumption'"
                                class="text-xs font-medium text-slate-400"
                                >{{ record.status === -2 ? '余额不足，结果已留存' : '生成中/失败' }}</span
                            >
                        </td>
                    </tr>
                </tbody>
            </table>

            <div
                v-if="totalPages > 1"
                class="flex items-center justify-between border-t border-gray-100 bg-slate-50/50 px-8 py-4"
            >
                <button
                    @click="fetchRecords(currentPage - 1)"
                    :disabled="currentPage <= 1"
                    class="rounded-xl bg-white px-4 py-2 text-sm font-bold text-slate-600 shadow-sm transition-all hover:bg-slate-50 hover:text-[#2D5CFE] disabled:opacity-50"
                >
                    上一页
                </button>
                <span class="text-sm font-bold text-slate-500"
                    >{{ currentPage }} / {{ totalPages }}</span
                >
                <button
                    @click="fetchRecords(currentPage + 1)"
                    :disabled="currentPage >= totalPages"
                    class="rounded-xl bg-white px-4 py-2 text-sm font-bold text-slate-600 shadow-sm transition-all hover:bg-slate-50 hover:text-[#2D5CFE] disabled:opacity-50"
                >
                    下一页
                </button>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import axios from 'axios';
import { useRouter } from 'vue-router';
import { Clock, Coins } from 'lucide-vue-next';

const records = ref([]);
const currentPage = ref(1);
const totalPages = ref(1);
const router = useRouter();
const today = new Date().toISOString().slice(0, 10);
const startDate = ref(today);
const endDate = ref(today);

// 🚨 救命的函数 1：把数字状态转成文字
const statusText = (s) => {
    return { 2: '成功', 1: '进行中', [-1]: '失败', [-2]: '待充值结算' }[s] || '未知';
};

// 🚨 救命的函数 2：把状态变成漂亮的颜色徽章（报错就是因为它丢了）
const statusBadgeClass = (s) => {
    const base = 'px-3 py-1 rounded-full text-xs font-black uppercase ';
    if (s === 2) return base + 'bg-green-100 text-green-600';
    if (s === 1) return base + 'bg-blue-100 text-blue-600 animate-pulse';
    if (s === -2) return base + 'bg-amber-100 text-amber-700';
    return base + 'bg-red-100 text-red-600';
};
// 🚨 新增函数 3：格式化 W3C 时间为友好格式
const formatTime = (w3cTime) => {
  if (!w3cTime) return '';
  try {
    const date = new Date(w3cTime);
    // 格式化为：YYYY-MM-DD HH:mm:ss
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');
    const seconds = String(date.getSeconds()).padStart(2, '0');
    return `${year}-${month}-${day} ${hours}:${minutes}:${seconds}`;
  } catch (e) {
    console.error('时间格式化错误:', e);
    return w3cTime; // 如果解析失败，返回原始值
  }
};
// 获取数据的请求
const loading = ref(false); // 增加 loading 状态



const fetchRecords = async (page = 1) => {
  loading.value = true; // 开始加载
  try {
    const res = await axios.get('/user/ai/workflow/records', {
      params: {
        page,
        start_date: startDate.value,
        end_date: endDate.value,
      },
    });
    if (res.data.code === 200) {
      const result = res.data.data;
      records.value = result.data;
      currentPage.value = result.current_page;
      totalPages.value = result.last_page;

      // 🚀 体验优化：翻页后自动滚动到列表顶部
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }
  } catch (error) {
    console.error('获取记录失败:', error);
  } finally {
    loading.value = false; // 结束加载
  }
};

// 跳转到详情页
const goToDetail = (record) => {
    router.push({
        name: 'AiRecordDetail',  // 使用路由名称而不是路径
        query: { id: record.id },
    });
};

// 页面一加载就去拉取第一页数据
onMounted(() => {
    fetchRecords();
});
</script>
