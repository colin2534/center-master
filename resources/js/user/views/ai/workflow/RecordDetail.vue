<template>
  <div class="mx-auto max-w-4xl animate-in p-6 duration-500 fade-in md:p-10">
    <button
      @click="goBack"
      class="mb-8 flex items-center gap-2 text-sm font-bold text-slate-400 transition-all hover:text-[#2D5CFE]"
    >
      <span>←</span> 返回消耗明细
    </button>

    <div v-if="loading" class="py-20 text-center">
      <div
        class="mb-6 inline-block h-12 w-12 animate-spin rounded-full border-4 border-slate-100 border-t-[#2D5CFE]"
      ></div>
      <p class="font-medium text-slate-400">正在调取数据档案...</p>
    </div>

    <div
      v-else-if="error"
      class="rounded-3xl border border-red-100 bg-red-50 p-10 text-center shadow-sm"
    >
      <div class="mb-4 text-4xl">⚠️</div>
      <h3 class="text-lg font-bold text-red-600">{{ error }}</h3>
      <button
        @click="goBack"
        class="mt-6 rounded-xl bg-white px-6 py-2 text-sm font-bold text-slate-600 shadow-sm hover:text-[#2D5CFE]"
      >
        返回列表
      </button>
    </div>

    <div
      v-else-if="detail"
      class="rounded-[3rem] border border-gray-50 bg-white p-8 shadow-[0_30px_80px_rgba(0,0,0,0.04)] md:p-12"
    >
      <div
        class="mb-10 flex flex-col justify-between gap-4 border-b border-gray-100 pb-8 md:flex-row md:items-center"
      >
        <div>
          <h2 class="text-3xl font-black text-slate-900">
            {{ detail.name }}
          </h2>
          <div
            class="mt-3 flex items-center gap-3 text-sm font-bold text-slate-400"
          >
                        <span
                          class="rounded-full bg-slate-100 px-3 py-1 tracking-wider text-slate-500 uppercase"
                        >{{ detail.category }}</span
                        >
            <span>任务 ID: {{ detail.id }}</span>
          </div>
        </div>
        <div
          class="rounded-full border border-green-100 bg-green-50 px-6 py-2 text-sm font-black text-green-600 shadow-sm"
        >
          执行成功
        </div>
      </div>

      <div class="min-h-[200px]">
        <component
          v-if="
                        detail.output_component &&
                        componentMap[detail.output_component]
                    "
          :is="componentMap[detail.output_component]"
          :data="detail.output_data"
        />
        <div v-else class="rounded-2xl bg-slate-50 p-10 text-center">
          <p class="font-medium text-slate-400">
            暂不支持预览该类型的结果模块：{{
              detail.output_component
            }}
          </p>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import axios from 'axios';

// 引入相关的 Output 组件
import CopywritingOutput from './components/CopywritingOutput.vue';
import ImageOutput from './components/ImageOutput.vue';
import VideoOutput from './components/VideoOutput.vue';
import AiPlusOutput from './components/AiPlusOutput.vue';
import HiddenOutput from './components/HiddenOutput.vue';
import MomentsOutput from './components/MomentsOutput.vue';
import XiaohongshuOutput from './components/XiaohongshuOutput.vue';
import XianyuOutput from './components/XianyuOutput.vue';
import VideoChannelOutput from './components/VideoChannelOutput.vue';
import DouyinOutput from  './components/DouyinOutput.vue';
import CopywritingExtractOutput from './components/CopywritingExtractOutput.vue';
import GenRolePictureOutput from './components/GenRolePictureOutput.vue';


const route = useRoute();
const router = useRouter();

const loading = ref(true);
const detail = ref(null);
const error = ref(null);

// 在 <script setup> 中，动态组件需要一个映射表才能被识别
const componentMap = {
  CopywritingOutput,
  ImageOutput,
  VideoOutput,
  AiPlusOutput,
  Hidden: HiddenOutput,
  MomentsOutput,
  XiaohongshuOutput,
  XianyuOutput,
  VideoChannelOutput,
  DouyinOutput,
  CopywritingExtractOutput,
  GenRolePictureOutput,
};

// 获取详情数据
const fetchDetail = async () => {
  const id = route.query.id;
  if (!id) {
    error.value = '请求参数丢失，找不到任务 ID';
    loading.value = false;
    return;
  }

  try {
    // 请求咱们后端刚写好的 show 接口 (注意这里前缀加了 /user)
    const res = await axios.get(`/user/ai/workflow/record/${id}`);
    if (res.data.code === 200) {
      detail.value = res.data.data;
    } else {
      error.value = res.data.msg || '获取记录详情失败';
    }
  } catch (err) {
    // 捕获 404 或者 500 错误
    error.value =
      err.response?.data?.message || '网络连接异常，无法读取记录';
  } finally {
    loading.value = false;
  }
};

const goBack = () => {
  router.back();
};

onMounted(() => {
  fetchDetail();
});
</script>
