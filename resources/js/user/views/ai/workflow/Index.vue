<template>
  <div class="font-sans text-slate-900 md:p-10">
    <div class="mx-auto max-w-7xl">

      <section v-if="currentStep === 'list'" class="animate-in fade-in duration-500">
        <header class="mb-12">
          <button @click="goBackToParent" class="mb-4 flex items-center gap-2 text-sm font-bold text-slate-400 transition-all hover:text-blue-600">
            <span>←</span> 返回上一级菜单
          </button>
          <h1 class="text-3xl font-black tracking-tight text-slate-900">AI 工作流引擎</h1>
          <p class="mt-2 font-medium text-slate-400">融学教育 · 动态配置驱动架构</p>
        </header>

        <div v-if="configLoading" class="grid grid-cols-1 gap-8 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
          <div v-for="i in 3" :key="i" class="animate-pulse rounded-[2.5rem] border border-gray-100 bg-white p-8">
            <div class="aspect-[4/3] bg-slate-100 rounded-2xl mb-4"></div>
            <div class="h-6 w-3/4 rounded bg-slate-100"></div>
          </div>
        </div>

        <div v-else class="space-y-12">
          <template v-for="(items, groupName) in groupedList" :key="groupName">
            <div v-if="groupName" class="group-section">
              <h3 class="text-xl font-bold text-slate-800 mb-6 flex items-center gap-3">
                <div class="w-1.5 h-6 bg-blue-600 rounded-full"></div> {{ groupName }}
              </h3>
              <div class="grid grid-cols-1 gap-8 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                <div v-for="tpl in items" :key="tpl.type" @click="handleSelect(tpl.type, tpl)"
                     :class="['group rounded-[2.5rem] border bg-white shadow-sm transition-all duration-500 hover:-translate-y-2',
                  tpl.is_test ? 'opacity-50 grayscale' : 'cursor-pointer hover:border-blue-500/20 hover:shadow-xl']">
                  <div class="relative aspect-[4/3] bg-slate-50 overflow-hidden">
                    <img v-if="tpl.cover" :src="tpl.cover" class="h-full w-full object-cover transition-transform duration-700 group-hover:scale-105" />
                    <div v-else class="flex h-full w-full items-center justify-center text-5xl">{{ tpl.icon || '✨' }}</div>
                  </div>
                  <div class="p-8">
                    <h3 class="mb-3 text-xl font-bold text-slate-800 group-hover:text-blue-600 transition-colors">{{ tpl.name }}</h3>
                    <p class="text-sm text-slate-500 line-clamp-2">{{ tpl.desc }}</p>
                  </div>
                </div>
              </div>
            </div>
          </template>
        </div>
      </section>

      <section v-else-if="currentStep === 'execution'" class="mx-auto max-w-4xl animate-in fade-in duration-500">
        <button @click="resetToMainList" class="mb-8 flex items-center gap-2 text-sm font-bold text-slate-400 transition-all hover:text-blue-600">
          <span>←</span> 返回工作流中心
        </button>

        <div v-if="currentConfig" class="rounded-[3rem] border border-gray-50 bg-white p-8 md:p-12 shadow-[0_30px_80px_rgba(0,0,0,0.04)] relative overflow-hidden">

          <transition name="fade">
            <div v-if="submitting" class="absolute inset-0 bg-white/95 backdrop-blur-md z-50 flex flex-col items-center justify-center">
              <div class="relative w-20 h-20 mb-8">
                <div class="absolute inset-0 border-4 border-blue-600 border-t-transparent rounded-full animate-spin"></div>
                <Database class="absolute inset-0 m-auto text-blue-600 animate-pulse" :size="30" />
              </div>
              <h2 class="text-2xl font-black text-slate-900">{{ loadingText }}</h2>
            </div>
          </transition>

          <div class="mb-10 flex items-center gap-6 border-b border-gray-100 pb-8">
            <img :src="currentConfig.cover" class="h-20 w-20 rounded-3xl object-cover bg-slate-50" />
            <div>
              <h2 class="text-2xl font-black text-slate-900">{{ currentConfig.name }}</h2>
              <p class="mt-1 text-xs font-bold text-blue-600 uppercase">
                {{ currentConfig.is_fixed_fee ? `固定消耗 ${currentConfig.fee} 算力` : '按实际消耗扣除算力' }}
              </p>
            </div>
          </div>

          <div v-if="!outputData && !submitting">
            <div class="min-h-[200px]">
              <component
                v-if="currentConfig.input_component"
                :is="currentConfig.input_component"
                v-model="formData"
                :config="currentConfig"
              />
            </div>
            <button @click="runWorkflow" :disabled="!canSubmit"
                    :class="['mt-10 w-full rounded-2xl py-5 text-lg font-bold text-white shadow-xl transition-all active:scale-95',
              canSubmit ? 'bg-[#2D5CFE] hover:bg-blue-600 shadow-blue-100' : 'bg-slate-200 cursor-not-allowed']">
              {{ canSubmit ? '确认生成' : '请完善表单信息' }}
            </button>
          </div>

          <div v-if="outputData && !submitting" class="animate-in zoom-in duration-500">
            <component
              :is="currentConfig.output_component"
              :data="outputData"
              :record="{ type: selectedType, input_data: formData }"
            />
            <button @click="resetTask" class="mt-12 w-full rounded-2xl bg-slate-900 py-5 font-bold text-white hover:bg-black transition-all">重新生成</button>
          </div>

          <div v-if="error" class="mt-8 flex items-center gap-3 rounded-2xl border border-red-100 bg-red-50 p-5 text-sm font-bold text-red-600">
            <span>⚠️</span> {{ error }}
          </div>
        </div>

        <div v-else class="py-40 text-center">
          <div class="inline-block h-10 w-10 animate-spin rounded-full border-4 border-slate-100 border-t-blue-600"></div>
          <p class="mt-4 text-slate-400 font-bold">AI 环境初始化中...</p>
        </div>
      </section>

    </div>
  </div>

  <div v-if="showInterceptModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-md flex items-center justify-center z-[999] p-4">
    <div class="bg-white rounded-[2.5rem] w-full max-w-md p-10 shadow-2xl text-center animate-in zoom-in">
      <div class="w-20 h-20 bg-amber-50 text-amber-500 rounded-3xl flex items-center justify-center mx-auto mb-6">
        <Database :size="40" />
      </div>
      <h2 class="text-2xl font-black text-slate-900 mb-4">完善您的 AI 知识库</h2>
      <p class="text-slate-500 mb-8">为了让 AI 生成更精准的内容，请先录入您的业务背景资料。</p>
      <div class="space-y-3">
        <button @click="$router.push('/ai/personal-info')" class="w-full py-5 bg-[#2D5CFE] text-white rounded-2xl font-bold shadow-lg shadow-blue-100">立即前往完善</button>
        <button @click="showInterceptModal = false" class="w-full py-3 text-slate-400 text-sm font-bold">稍后再说</button>
      </div>
    </div>
  </div>
</template>

<script>
import { Database, ArrowLeft, Sparkles } from 'lucide-vue-next';
import MomentsInput from './components/MomentsInput.vue';
import MomentsOutput from './components/MomentsOutput.vue';
import AiPlusInput from './components/AiPlusInput.vue';
import AiPlusOutput from './components/AiPlusOutput.vue';
import CopywritingInput from './components/CopywritingInput.vue';
import CopywritingOutput from './components/CopywritingOutput.vue';
import ImageInput from './components/ImageInput.vue';
import ImageOutput from './components/ImageOutput.vue';
import XiaohongshuInput from  './components/XiaohongshuInput.vue';
import XiaohongshuOutput from './components/XiaohongshuOutput.vue';
import VideoTextToVideoInput from './components/VideoTextToVideoInput.vue';
import VideoChannelInput from './components/VideoChannelInput.vue';
import VideoChannelOutput from './components/VideoChannelOutput.vue';
import DouyinInput from './components/DouyinInput.vue';
import DouyinOutput from './components/DouyinOutput.vue';
import CopywritingExtractInput from './components/CopywritingExtractInput.vue';
import CopywritingExtractOutput from './components/CopywritingExtractOutput.vue';
import GenRolePictureInput from './components/GenRolePictureInput.vue';
import GenRolePictureOutput from './components/GenRolePictureOutput.vue';

export default {
  name: 'AiWorkflowIndex',
  components: {
    Database, ArrowLeft, Sparkles,
    MomentsInput, MomentsOutput, AiPlusInput, AiPlusOutput,
    CopywritingInput, CopywritingOutput, ImageInput, ImageOutput, XiaohongshuInput, XiaohongshuOutput, VideoTextToVideoInput,
    VideoChannelInput, VideoChannelOutput,DouyinInput,DouyinOutput,CopywritingExtractInput, CopywritingExtractOutput,GenRolePictureInput,GenRolePictureOutput,
  },
  data() {
    return {
      currentStep: 'list',
      selectedType: '',
      formData: {}, // 移除默认的 prompt，让各个输入组件自己初始化
      submitting: false,
      loadingText: 'AI 引擎深度运算中...',
      recordId: null,
      pollingTimer: null,
      outputData: null,
      error: null,
      configLoading: true,
      workflowConfig: [],
      showInterceptModal: false,
    };
  },
  computed: {
    groupedList() {
      const currentCategory = this.$route.params.category;
      const list = this.workflowConfig.filter(t => !currentCategory || t.category?.toLowerCase() === currentCategory.toLowerCase());
      const groups = {};
      list.forEach(tpl => {
        const g = tpl.group_name || '默认分组';
        if (!groups[g]) groups[g] = [];
        groups[g].push(tpl);
      });
      return groups;
    },
    currentConfig() {
      // 🛡️ 核心：如果配置库没加载，计算属性直接返回 null，不让模板报错
      if (!this.workflowConfig || this.workflowConfig.length === 0) return null;
      return this.workflowConfig.find(t => t.type === this.selectedType) || null;
    },
    canSubmit() {
      // 兼容所有表单：只要 formData 里面有值（比如 prompt 或者 content 填了）就可以提交
      if (!this.formData) return false;
      const hasPrompt = this.formData.prompt && this.formData.prompt.trim().length > 0;
      const hasContent = this.formData.content && this.formData.content.trim().length > 0;
      return hasPrompt || hasContent || Object.keys(this.formData).length > 0;
    }
  },
    watch: {
      // 监听 URL 中的 type 参数
      '$route.query.type': {
        immediate: true,
        handler(newType, oldType) {
          // 只有当 type 确实发生变化时才处理
          if (newType && newType !== oldType) {
            this.selectedType = newType;
            // 重置所有相关状态
            this.resetTask();
            this.stopPolling();
            this.submitting = false;
            this.recordId = null;

            // 🚨 只有当数据已经加载完（configLoading 为 false）且能匹配到配置时，才切换 Step
            // 如果数据还没回来，fetchTemplates 成功后会自动通过 computed 渲染
            if (!this.configLoading && this.currentConfig) {
              this.currentStep = 'execution';
            } else {
              // 如果是初次进入带参数，也先标记为 execution，但 template 里的 v-if 会拦截渲染
              this.currentStep = 'execution';
            }
          }
        }
      },
      // 监听路由完整路径变化，确保组件完全重新渲染
      '$route.fullPath': {
        immediate: true,
        handler() {
          // 当路由路径变化时，确保组件状态正确更新
          if (this.$route.query.type) {
            this.selectedType = this.$route.query.type;
            this.resetTask();
          }
        }
      }
    },
  mounted() {
    // 1. 原有的模板获取逻辑保留
    this.fetchTemplates();

    // 2. 从 URL 中获取参数，决定展示哪个界面
    const type = this.$route.query.type;         // 小绿书/朋友圈模式 (?type=xxx)
    const category = this.$route.params.category; // 视频/图片生成模式 (/ai/:category)

    if (type) {
      // 如果是带 type 的 URL，直接进入执行界面（小绿书等）
      this.selectedType = type;
      this.currentStep = 'execution';
    } else if (category) {
      // 如果是带 category 的 URL，进入列表选择界面（视频生成等）
      // 假设你的视频生成默认展示列表
      this.currentStep = 'list';
    }
  },
  methods: {
    fetchTemplates() {
      this.configLoading = true;
      const self = this;
      this.$api.Request({ url: '/user/ai/workflow/config', method: 'GET' }, (res) => {
        if (res.code === 200) {
          const rawData = res.data;
          this.workflowConfig = Object.keys(rawData).map(key => ({ type: key, ...rawData[key] }));

          // 🚨 关键补丁：如果 URL 里带着 type 进来的，数据加载完后确保 step 是对的
          if (this.$route.query.type) {
            this.currentStep = 'execution';
          }
        }
        this.configLoading = false;
      }, () => { this.configLoading = false; });
    },
    handleSelect(type, tpl) {
      if (tpl.is_test) return;
      this.selectedType = type;
      this.currentStep = 'execution';
      this.resetTask();
    },
    assembleFormData() {
      const formData = new FormData();

      // 1. 装入外层必填参数
      formData.append('type', this.selectedType); // 把原先在 {type: ...} 里的 type 装进来

      // 2. 装入文本数据 (Laravel 接收 input_data 数组的正确写法)
      const inputData = this.formData || {};

      // 遍历文本字段装入 input_data
      for (const key in inputData) {
        // 🚀 核心：跳过文件和预览用的字段
        if (['logo_file', 'bgm_file', 'user_picture', 'logo_file_url', 'bgm_file_url'].includes(key)) {
          continue;
        }
        // 把文本包成 input_data[xxx] 的格式发给 Laravel
        formData.append(`input_data[${key}]`, inputData[key] || '');
      }

      // 3. 🚀 装入真实的物理文件！(如果有值且是 File 对象才 append)
      if (inputData.logo_file && inputData.logo_file instanceof File) {
        formData.append('logo_file', inputData.logo_file);
      }
      if (inputData.bgm_file && inputData.bgm_file instanceof File) {
        formData.append('bgm_file', inputData.bgm_file);
      }
      if (inputData.user_picture && inputData.user_picture instanceof File) {
        formData.append('user_picture', inputData.user_picture);
      }

      return formData;
    },
    runWorkflow() {
      if (!this.canSubmit) return;
      this.submitting = true;
      this.error = null;

      // 1. 拿到打包好的纸箱
      const formData = this.assembleFormData();

      // 2. 🚀 直接把纸箱丢给 Request！坚决不能再套大括号了！
      this.$api.Request({
        url: '/user/ai/workflow/run',
        method: 'POST',
        data: formData, // 🔥 修复：就是这里！不要再写 { type: ..., input_data: ... } 了！
        headers: {
          'Content-Type': 'multipart/form-data' // 强制指定格式
        }
      }, (res) => {
        // 🚀 修复：恢复实际的回调逻辑
        if (res.code === 200) {
          // 1. 保存 record_id 到组件状态（用于后续轮询）
          this.recordId = res.data.record_id;

          // 2. 保存 execute_id 和 attachment_ids（如果需要）
          if (res.data.execute_id) {
            this.executeId = res.data.execute_id;
          }
          if (res.data.attachment_ids) {
            this.attachmentIds = res.data.attachment_ids;
          }

          // 3. 启动轮询机制，查询生成进度
          this.startPolling();

          // 4. 显示进度提示
          this.loadingText = 'AI 引擎深度运算中...';

        } else {
          // 处理失败情况
          this.submitting = false;
          this.error = res.msg || '提交失败';
          alert('提交失败: ' + res.msg);
        }
      }, (err) => {
        this.stopExecution('网络请求异常');
      });
    },

    startPolling() {
      this.stopPolling();
      this.pollingTimer = setInterval(() => this.checkStatus(), 3000);
    },
    checkStatus() {
      this.$api.Request({
        url: '/user/ai/workflow/check',
        method: 'POST',
        data: { record_id: this.recordId }
      }, (res) => {
        if (res.code === 200) {
          const { status, output_data } = res.data;
          if (status === 2) {
            this.stopPolling();
            this.outputData = output_data;
            this.submitting = false;
          } else if (status === 1) {
            this.loadingText = 'AI 正在提炼核心母题...';
          } else if (status === -1) {
            this.stopExecution('生成异常，请重试');
          }
        }
      });
    },
    stopExecution(msg) {
      this.submitting = false;
      this.error = msg;
      this.stopPolling();
    },
    stopPolling() {
      if (this.pollingTimer) clearInterval(this.pollingTimer);
    },
    resetTask() {
      this.outputData = null;
      this.formData = {};
      this.error = null;
    },
    resetToMainList() {
      this.$router.push({ path: '/ai/workflow' });
      this.currentStep = 'list';
    },
    goBackToParent() {
      this.$router.push({ name: 'Index' });
    }
  },
  beforeUnmount() {
    this.stopPolling();
  }
};
</script>

<style scoped>
.fade-enter-active, .fade-leave-active { transition: opacity 0.5s ease; }
.fade-enter-from, .fade-leave-to { opacity: 0; }
</style>
