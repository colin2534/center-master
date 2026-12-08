<template>
  <div class="font-sans text-slate-900 md:p-10" :class="{ 'moments-page': selectedType === 'private_domain_moments' }">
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

      <section v-else-if="currentStep === 'execution'" :class="['mx-auto animate-in fade-in duration-500', isStreamWorkflow ? 'max-w-6xl' : 'max-w-4xl']">
        <button @click="resetToMainList" class="workflow-back mb-8 flex items-center gap-2 text-sm font-bold text-slate-400 transition-all hover:text-blue-600">
          <span>←</span> 返回工作流中心
        </button>

        <LocalMaterialPanel
          v-if="localMaterialSource"
          :source="localMaterialSource"
          :workflow-type="selectedType"
          @use-material="applyLocalMaterial"
        />

        <div v-if="currentConfig" class="workflow-card rounded-[3rem] border border-gray-50 bg-white p-8 md:p-12 shadow-[0_30px_80px_rgba(0,0,0,0.04)] relative overflow-hidden">

          <transition name="fade">
            <div v-if="submitting && !isStreamWorkflow" class="absolute inset-0 bg-white/95 backdrop-blur-md z-50 flex flex-col items-center justify-center">
              <div class="relative w-20 h-20 mb-8">
                <div class="absolute inset-0 border-4 border-blue-600 border-t-transparent rounded-full animate-spin"></div>
                <Database class="absolute inset-0 m-auto text-blue-600 animate-pulse" :size="30" />
              </div>
              <h2 class="text-2xl font-black text-slate-900">{{ loadingText }}</h2>
            </div>
          </transition>

          <div class="workflow-header mb-10 flex items-center gap-6 border-b border-gray-100 pb-8">
            <img v-if="selectedType !== 'private_domain_moments'" :src="currentConfig.cover" class="h-20 w-20 rounded-3xl object-cover bg-slate-50" />
            <div>
              <h2 class="text-2xl font-black text-slate-900">{{ selectedType === 'private_domain_moments' ? '朋友圈' : currentConfig.name }}</h2>
              <p v-if="selectedType === 'private_domain_moments'" class="moments-description">输入主题或经历，生成朋友圈文案并继续调整。</p>
            </div>
          </div>

          <div v-if="isStreamWorkflow" class="workflow-grid grid gap-5 lg:grid-cols-[260px_1fr]">
            <aside class="workflow-sidebar rounded-[2rem] border border-slate-100 bg-slate-50 p-4">
              <button class="new-conversation mb-4 w-full rounded-2xl bg-slate-950 px-4 py-3 text-sm font-black text-white transition hover:bg-slate-800" @click="startNewConversation">
                新建对话
              </button>
              <div class="mb-3 text-xs font-black text-slate-400">历史对话</div>
              <div class="custom-scrollbar max-h-[620px] space-y-2 overflow-y-auto pr-1">
                <button
                  v-for="session in conversationSessions"
                  :key="session.id"
                  class="conversation-item w-full rounded-2xl p-3 text-left transition"
                  :class="session.id === activeConversationId ? 'bg-white text-cyan-700 shadow-sm' : 'text-slate-600 hover:bg-white/70'"
                  @click="selectConversation(session.id)"
                >
                  <div class="truncate text-sm font-black">{{ session.title }}</div>
                  <div class="mt-1 text-xs text-slate-400">{{ formatSessionTime(session.updatedAt) }}</div>
                </button>
                <div v-if="!conversationSessions.length" class="rounded-2xl bg-white/70 p-4 text-center text-xs text-slate-400">
                  暂无历史
                </div>
              </div>
            </aside>

            <div class="workflow-content min-w-0 space-y-8">
              <div v-if="chatMessages.length === 0">
                <div class="min-h-[200px]">
                  <component
                    v-if="currentConfig.input_component"
                    :is="currentConfig.input_component"
                    v-model="formData"
                    :config="currentConfig"
                  />
                </div>
                <button @click="runStreamingWorkflow()" :disabled="!canSubmit || streamLoading"
                        :class="['generate-button mt-10 w-full rounded-2xl py-5 text-lg font-bold text-white shadow-xl transition-all active:scale-95',
                  canSubmit && !streamLoading ? 'bg-[#2D5CFE] hover:bg-blue-600 shadow-blue-100' : 'bg-slate-200 cursor-not-allowed']">
                  {{ streamLoading ? (selectedType === 'private_domain_moments' ? '正在生成...' : '鲸贝 AI 正在生成...') : (canSubmit ? '开始流式生成' : '请完善表单信息') }}
                </button>
              </div>

              <div v-else class="chat-panel rounded-[2rem] border border-blue-100 bg-gradient-to-br from-blue-50 to-slate-50 p-4 md:p-6">
                <div ref="chatScroll" class="chat-scroll max-h-[640px] space-y-5 overflow-y-auto pr-1 custom-scrollbar">
                  <div
                    v-for="message in chatMessages"
                    :key="message.id"
                    class="flex"
                    :class="message.role === 'user' ? 'justify-end' : 'justify-start'"
                  >
                    <div
                      :class="[
                        'message-bubble max-w-[92%] rounded-2xl px-5 py-4 text-[0.98rem] leading-8 shadow-sm md:max-w-[78%]',
                        message.role === 'user'
                          ? 'bg-white/90 text-slate-900'
                          : 'bg-white text-slate-900 border border-slate-100'
                      ]"
                    >
                      <div class="whitespace-pre-wrap">{{ message.content }}<span v-if="message.streaming" class="ml-1 inline-block h-4 w-2 animate-pulse rounded bg-cyan-500 align-middle"></span></div>
                      <div v-if="message.imageLoading || message.imageUrl || message.imageError" class="image-panel mt-4 rounded-2xl border border-slate-100 bg-slate-50 p-3">
                        <div v-if="message.imageLoading" class="flex items-center gap-2 text-xs font-bold text-cyan-600">
                          <span class="inline-block h-3 w-3 animate-spin rounded-full border-2 border-cyan-200 border-t-cyan-600"></span>
                          配图生成中...
                        </div>
                        <div v-else-if="message.imageUrl" class="space-y-3">
                          <img :src="message.imageUrl" alt="朋友圈配图" class="aspect-square w-full max-w-[320px] rounded-2xl object-cover shadow-sm" />
                          <div class="flex flex-wrap gap-2">
                            <button class="image-download rounded-xl bg-cyan-600 px-3 py-2 text-xs font-bold text-white hover:bg-cyan-700" @click="downloadMessageImage(message.imageUrl)">下载配图</button>
                            <button class="rounded-xl bg-white px-3 py-2 text-xs font-bold text-slate-500 hover:bg-slate-100" @click="generateImageForMessage(message)">重新补图</button>
                          </div>
                        </div>
                        <div v-else class="text-xs font-bold text-red-500">{{ message.imageError }}</div>
                      </div>
                      <div class="mt-2 flex flex-wrap justify-end gap-3 text-xs text-slate-400">
                        <button
                          v-if="selectedType === 'private_domain_moments' && message.role === 'assistant' && message.content && !message.streaming && !message.failed && message.content !== 'Failed to fetch'"
                          class="hover:text-cyan-600 disabled:cursor-not-allowed disabled:text-slate-300"
                          :disabled="message.imageLoading"
                          @click="generateImageForMessage(message)"
                        >
                          {{ message.imageUrl ? '重新补图' : '确认文案并补图' }}
                        </button>
                        <button v-if="message.role === 'assistant' && message.content && !message.failed && message.content !== 'Failed to fetch'" class="hover:text-cyan-600" @click="copyMessage(message.content)">复制</button>
                        <button v-if="message.role === 'user'" class="hover:text-cyan-600" @click="editMessage(message.content)">编辑</button>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="revision-panel mt-5 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm">
                  <textarea
                    v-model="chatInput"
                    rows="3"
                    class="w-full resize-none rounded-xl border-0 bg-slate-50 p-4 text-sm leading-7 outline-none focus:bg-white"
                    placeholder="继续微调，比如：压缩到100字以内、产品痕迹再弱一点、第一句更抓人..."
                    @keydown.ctrl.enter.prevent="sendRevision"
                  ></textarea>
                  <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <button class="rounded-xl px-4 py-2 text-sm font-bold text-slate-500 transition hover:bg-slate-100" @click="startNewConversation">新建对话</button>
                    <button
                      class="revision-send rounded-xl bg-slate-950 px-6 py-3 text-sm font-bold text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:bg-slate-300"
                      :disabled="streamLoading || !chatInput.trim()"
                      @click="sendRevision"
                    >
                      {{ streamLoading ? '生成中...' : '发送微调' }}
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <template v-else>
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
          </template>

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

  <div v-if="showInterceptModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-md flex items-center justify-center z-[999] p-4" :class="{ 'moments-intercept': selectedType === 'private_domain_moments' }">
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
import XianyuInput from './components/XianyuInput.vue';
import XianyuOutput from './components/XianyuOutput.vue';
import VideoTextToVideoInput from './components/VideoTextToVideoInput.vue';
import VideoChannelInput from './components/VideoChannelInput.vue';
import VideoChannelOutput from './components/VideoChannelOutput.vue';
import DouyinInput from './components/DouyinInput.vue';
import DouyinOutput from './components/DouyinOutput.vue';
import CopywritingExtractInput from './components/CopywritingExtractInput.vue';
import CopywritingExtractOutput from './components/CopywritingExtractOutput.vue';
import GenRolePictureInput from './components/GenRolePictureInput.vue';
import GenRolePictureOutput from './components/GenRolePictureOutput.vue';
import LocalMaterialPanel from './components/LocalMaterialPanel.vue';

export default {
  name: 'AiWorkflowIndex',
  components: {
    Database, ArrowLeft, Sparkles,
    MomentsInput, MomentsOutput, AiPlusInput, AiPlusOutput,
    CopywritingInput, CopywritingOutput, ImageInput, ImageOutput, XiaohongshuInput, XiaohongshuOutput, XianyuInput, XianyuOutput, VideoTextToVideoInput,
    VideoChannelInput, VideoChannelOutput,DouyinInput,DouyinOutput,CopywritingExtractInput, CopywritingExtractOutput,GenRolePictureInput,GenRolePictureOutput,LocalMaterialPanel,
  },
  data() {
    return {
      currentStep: 'list',
      selectedType: '',
      formData: {}, // 移除默认的 prompt，让各个输入组件自己初始化
      submitting: false,
      loadingText: '正在提交生成任务，请不要关闭页面...',
      recordId: null,
      pollingTimer: null,
      pollingStartedAt: 0,
      pollingAttempts: 0,
      outputData: null,
      error: null,
      configLoading: true,
      workflowConfig: [],
      showInterceptModal: false,
      streamTypes: ['private_domain_moments', 'public_domain_xianyu_rewrite'],
      streamLoading: false,
      streamAbortController: null,
      chatMessages: [],
      chatInput: '',
      conversationSessions: [],
      activeConversationId: '',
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
    isStreamWorkflow() {
      return this.streamTypes.includes(this.selectedType);
    },
    localMaterialSource() {
      if (this.selectedType === 'xiaohongshu_bomb') return 'xhs';
      if (this.selectedType === 'public_domain_xianyu_rewrite') return 'xianyu';
      return '';
    },
    canSubmit() {
      // 兼容所有表单：只要 formData 里面有值（比如 prompt 或者 content 填了）就可以提交
      if (this.submitting) return false;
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
            this.loadConversations();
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
            this.applyRoutePrefill();
            this.loadConversations();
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
      this.applyRoutePrefill();
      this.loadConversations();
    } else if (category) {
      // 如果是带 category 的 URL，进入列表选择界面（视频生成等）
      // 假设你的视频生成默认展示列表
      this.currentStep = 'list';
    }
  },
  methods: {
    applyLocalMaterial(payload) {
      const prompt = payload?.prompt || '';
      if (!prompt) return;

      this.outputData = null;
      this.error = null;
      this.chatMessages = [];
      this.chatInput = '';
      this.activeConversationId = '';

      if (this.selectedType === 'xiaohongshu_bomb') {
        this.formData = {
          ...(this.formData || {}),
          prompt,
          target: '种草安利',
          conversion_goal: '种草转化',
          need_image: this.formData?.need_image ?? false,
        };
        return;
      }

      if (this.selectedType === 'public_domain_xianyu_rewrite') {
        this.formData = {
          ...(this.formData || {}),
          prompt,
          conversion_goal: '提升咨询转化',
        };
        return;
      }

      this.formData = {
        ...(this.formData || {}),
        prompt,
      };
    },
    applyRoutePrefill() {
      const query = this.$route.query || {};
      const nextData = {};

      if (typeof query.prompt === 'string' && query.prompt.trim()) {
        nextData.prompt = query.prompt;
      }
      if (typeof query.target === 'string' && query.target.trim()) {
        nextData.target = query.target;
      }
      if (typeof query.conversion_goal === 'string' && query.conversion_goal.trim()) {
        nextData.conversion_goal = query.conversion_goal;
      }
      if (typeof query.project === 'string' && query.project.trim()) {
        nextData.project = query.project;
      }
      if (query.need_image === '1' || query.need_image === 'true') {
        nextData.need_image = true;
        nextData.is_need_image = true;
      }

      if (Object.keys(nextData).length > 0) {
        this.formData = { ...this.formData, ...nextData };
      }
    },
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
    conversationStorageKey() {
      return `jingbei_stream_conversations_${this.selectedType || 'default'}`;
    },
    loadConversations() {
      if (!this.streamTypes.includes(this.selectedType)) {
        this.conversationSessions = [];
        this.activeConversationId = '';
        return;
      }

      try {
        const raw = localStorage.getItem(this.conversationStorageKey());
        const sessions = raw ? JSON.parse(raw) : [];
        this.conversationSessions = Array.isArray(sessions) ? sessions : [];
      } catch (e) {
        this.conversationSessions = [];
      }
    },
    persistConversations() {
      if (!this.streamTypes.includes(this.selectedType)) return;
      const sessions = this.conversationSessions.slice(0, 50);
      this.conversationSessions = sessions;
      localStorage.setItem(this.conversationStorageKey(), JSON.stringify(sessions));
    },
    ensureActiveConversation(titleSeed = '') {
      if (this.activeConversationId) return;

      const id = `c_${Date.now()}_${Math.random().toString(16).slice(2)}`;
      const session = {
        id,
        title: this.titleFromText(titleSeed || this.initialPromptText()),
        formData: { ...(this.formData || {}) },
        messages: [],
        updatedAt: new Date().toISOString(),
      };
      this.activeConversationId = id;
      this.conversationSessions.unshift(session);
      this.persistConversations();
    },
    saveActiveConversation() {
      if (!this.activeConversationId) return;
      const index = this.conversationSessions.findIndex(item => item.id === this.activeConversationId);
      if (index < 0) return;

      const session = {
        ...this.conversationSessions[index],
        formData: { ...(this.formData || {}) },
        messages: this.chatMessages.map(item => ({ ...item, streaming: false })),
        updatedAt: new Date().toISOString(),
      };
      if (!session.title || session.title === '新对话') {
        session.title = this.titleFromText(this.initialPromptText() || this.chatMessages[0]?.content || '');
      }
      this.conversationSessions.splice(index, 1);
      this.conversationSessions.unshift(session);
      this.persistConversations();
    },
    startNewConversation() {
      if (this.streamAbortController) {
        this.streamAbortController.abort();
      }
      this.activeConversationId = '';
      this.chatMessages = [];
      this.chatInput = '';
      this.formData = {};
      this.outputData = null;
      this.error = null;
      this.streamLoading = false;
    },
    selectConversation(id) {
      const session = this.conversationSessions.find(item => item.id === id);
      if (!session) return;
      if (this.streamAbortController) {
        this.streamAbortController.abort();
      }
      this.activeConversationId = session.id;
      this.formData = { ...(session.formData || {}) };
      this.chatMessages = (session.messages || []).map(item => ({ ...item, streaming: false }));
      this.chatInput = '';
      this.error = null;
      this.streamLoading = false;
      this.scrollChatToBottom();
    },
    titleFromText(text) {
      const value = String(text || '新对话').replace(/\s+/g, ' ').trim();
      return value.length > 18 ? `${value.slice(0, 18)}...` : value || '新对话';
    },
    formatSessionTime(time) {
      if (!time) return '';
      const date = new Date(time);
      if (Number.isNaN(date.getTime())) return '';
      return `${date.getMonth() + 1}/${date.getDate()} ${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
    },
    async runStreamingWorkflow(revisionInstruction = '') {
      if (this.streamLoading) return;
      if (!revisionInstruction && !this.canSubmit) return;

      this.error = null;
      this.streamLoading = true;
      this.submitting = false;

      const userText = revisionInstruction || this.initialPromptText();
      this.ensureActiveConversation(userText);
      if (userText) {
        this.chatMessages.push({
          id: `u_${Date.now()}_${Math.random()}`,
          role: 'user',
          content: userText,
        });
      }

      const assistantMessage = {
        id: `a_${Date.now()}_${Math.random()}`,
        role: 'assistant',
        content: '',
        streaming: true,
      };
      this.chatMessages.push(assistantMessage);
      this.scrollChatToBottom();

      const formData = this.assembleFormData();
      formData.append('client_request_id', revisionInstruction ? `${this.buildClientRequestId()}_${Date.now()}` : this.buildClientRequestId());
      if (revisionInstruction) {
        formData.append('revision_instruction', revisionInstruction);
      }
      formData.append('conversation', JSON.stringify(this.chatMessages.filter(item => item.id !== assistantMessage.id)));
      this.saveActiveConversation();

      this.streamAbortController = new AbortController();
      try {
        const response = await fetch('/user/ai/workflow/stream', {
          method: 'POST',
          body: formData,
          headers: { Accept: 'text/event-stream' },
          signal: this.streamAbortController.signal,
        });

        if (!response.ok || !response.body) {
          let message = 'AI 服务暂时繁忙，请稍后重试';
          try {
            const data = await response.json();
            message = data.msg || data.message || message;
          } catch (e) {}
          throw new Error(message);
        }

        if (!response.headers.get('content-type')?.includes('text/event-stream')) {
          const data = await response.json().catch(() => ({}));
          throw new Error(data.msg || data.message || '生成服务返回异常，请稍后重试');
        }
        await this.readSseStream(response, assistantMessage);
      } catch (e) {
        if (e.name !== 'AbortError') {
          assistantMessage.failed = true;
          const message = e instanceof TypeError ? '与服务器的连接中断，请检查网络后重试。' : (e.message || 'AI 服务暂时繁忙，请稍后重试');
          assistantMessage.content = assistantMessage.content || message;
          this.error = message;
        }
      } finally {
        assistantMessage.streaming = false;
        this.streamLoading = false;
        this.streamAbortController = null;
        this.saveActiveConversation();
        this.scrollChatToBottom();
      }
    },
    async readSseStream(response, assistantMessage) {
      const reader = response.body.getReader();
      const decoder = new TextDecoder('utf-8');
      let buffer = '';

      while (true) {
        const { done, value } = await reader.read();
        if (done) break;

        buffer += decoder.decode(value, { stream: true });
        const events = buffer.split('\n\n');
        buffer = events.pop() || '';

        for (const rawEvent of events) {
          this.handleSseEvent(rawEvent, assistantMessage);
        }
      }

      if (buffer.trim()) {
        this.handleSseEvent(buffer, assistantMessage);
      }
    },
    handleSseEvent(rawEvent, assistantMessage) {
      const lines = rawEvent.split(/\r?\n/);
      const eventName = (lines.find(line => line.startsWith('event:')) || '').replace('event:', '').trim();
      const dataLine = lines.find(line => line.startsWith('data:'));
      if (!dataLine) return;

      let payload = {};
      try {
        payload = JSON.parse(dataLine.replace(/^data:\s*/, ''));
      } catch (e) {
        return;
      }

      if (eventName === 'delta') {
        assistantMessage.content += payload.content || '';
        this.saveActiveConversation();
        this.scrollChatToBottom();
      } else if (eventName === 'error') {
        throw new Error(payload.message || 'AI 服务暂时繁忙，请稍后重试');
      } else if (eventName === 'done') {
        this.recordId = payload.record_id || this.recordId;
        if (!assistantMessage.content) {
          assistantMessage.content = this.extractStreamDoneContent(payload);
          this.saveActiveConversation();
          this.scrollChatToBottom();
        }
      }
    },
    extractStreamDoneContent(payload) {
      const output = payload?.output_data || payload?.data?.output_data || payload || {};
      if (typeof output === 'string') return output;

      const candidates = [
        output.Script,
        output.script,
        output.output,
        output.Output,
        output.content,
        output.text,
      ];
      const value = candidates.find(item => typeof item === 'string' && item.trim());
      if (value) return value;

      try {
        return JSON.stringify(output, null, 2);
      } catch (e) {
        return '';
      }
    },
    sendRevision() {
      const text = this.chatInput.trim();
      if (!text || this.streamLoading) return;
      this.chatInput = '';
      this.runStreamingWorkflow(text);
    },
    initialPromptText() {
      const data = this.formData || {};
      return String(data.prompt || data.content || data.text || '开始生成').trim();
    },
    scrollChatToBottom() {
      this.$nextTick(() => {
        const el = this.$refs.chatScroll;
        if (el) el.scrollTop = el.scrollHeight;
      });
    },
    async copyMessage(text) {
      if (!text) return;
      try {
        await navigator.clipboard.writeText(text);
      } catch (e) {
        const textArea = document.createElement('textarea');
        textArea.value = text;
        document.body.appendChild(textArea);
        textArea.select();
        document.execCommand('copy');
        document.body.removeChild(textArea);
      }
    },
    extractMomentScript(text) {
      const value = String(text || '').trim();
      const match = value.match(/【朋友圈文案】\s*([\s\S]*?)(?:\n\s*【策略分析】|$)/);
      return (match ? match[1] : value).trim();
    },
    async generateImageForMessage(message) {
      if (!message || !message.content || message.imageLoading) return;

      message.imageLoading = true;
      message.imageError = '';
      this.saveActiveConversation();

      const controller = new AbortController();
      const timeoutId = window.setTimeout(() => controller.abort(), 360000);

      try {
        const response = await fetch('/user/ai/workflow/moments-image', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
          },
          signal: controller.signal,
          body: JSON.stringify({
            script: this.extractMomentScript(message.content),
            input_data: this.formData || {},
            client_request_id: `${this.buildClientRequestId()}_img_${Date.now()}`,
          }),
        });

        const data = await response.json().catch(() => ({}));
        if (!response.ok || data.code !== 200) {
          throw new Error(data.msg || '图片生成失败，请稍后重试');
        }

        message.imageUrl = data.data?.image_url || data.data?.output_data?.ImageUrl || '';
        message.imagePrompt = data.data?.image_prompt || data.data?.output_data?.ImagePrompt || '';
        if (!message.imageUrl) {
          throw new Error('图片生成结果为空，请重试');
        }
      } catch (e) {
        message.imageError = e.name === 'AbortError'
          ? '图片生成超过 6 分钟仍未返回，请稍后重试。'
          : (e.message || '图片生成失败，请稍后重试');
      } finally {
        window.clearTimeout(timeoutId);
        message.imageLoading = false;
        this.saveActiveConversation();
      }
    },
    async downloadMessageImage(imageUrl) {
      if (!imageUrl) return;
      try {
        const response = await fetch(imageUrl);
        const blob = await response.blob();
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `moment_image_${Date.now()}.png`;
        document.body.appendChild(a);
        a.click();
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
      } catch (e) {
        const a = document.createElement('a');
        a.href = imageUrl;
        a.download = `moment_image_${Date.now()}.png`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
      }
    },
    editMessage(text) {
      this.chatInput = text || '';
    },
    runWorkflow() {
      if (!this.canSubmit) return;
      this.submitting = true;
      this.error = null;
      this.loadingText = '正在提交生成任务，请不要关闭页面...';

      // 1. 拿到打包好的纸箱
      const formData = this.assembleFormData();
      formData.append('client_request_id', this.buildClientRequestId());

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
          if (Number(res.data.status) === 2 && res.data.output_data) {
            this.stopPolling();
            this.outputData = res.data.output_data;
            this.submitting = false;
            return;
          }

          this.startPolling();

          // 4. 显示进度提示
          this.loadingText = this.executeId
            ? `任务已提交，正在等待生成结果。任务号：${this.executeId}`
            : '任务已提交，正在等待生成结果。耗时较长时可稍后到运行记录查看。';

        } else {
          // 处理失败情况
          this.submitting = false;
          this.error = res.msg || '提交失败，请检查输入后重试。';
        }
      }, (err) => {
        const msg = err?.response?.data?.msg || err?.message || '网络请求异常，任务未成功提交，请稍后重试。';
        this.stopExecution(msg);
      });
    },

    buildClientRequestId() {
      const source = `${this.selectedType}:${JSON.stringify(this.formData || {})}`;
      let hash = 0;
      for (let i = 0; i < source.length; i++) {
        hash = ((hash << 5) - hash) + source.charCodeAt(i);
        hash |= 0;
      }
      return `wf_${Math.abs(hash)}_${source.length}`;
    },

    startPolling() {
      this.stopPolling();
      this.pollingStartedAt = Date.now();
      this.pollingAttempts = 0;
      this.pollingTimer = setInterval(() => this.checkStatus(), 3000);
      this.checkStatus();
    },
    checkStatus() {
      this.pollingAttempts += 1;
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
            const elapsedSeconds = Math.floor((Date.now() - this.pollingStartedAt) / 1000);
            if (elapsedSeconds >= 180) {
              this.loadingText = '生成仍在排队或处理中，已超过 3 分钟。你可以继续等待，也可以稍后到运行记录查看。';
            } else if (elapsedSeconds >= 60) {
              this.loadingText = '生成时间略长，系统仍在等待结果。请不要重复提交同一任务。';
            } else {
              this.loadingText = '任务处理中，正在等待生成结果...';
            }
          } else if (status === -1) {
            this.stopExecution('生成异常，请重试');
          } else if (status === -2) {
            this.stopExecution('余额不足，结果已留存但暂不展示。请先充值后再查看或继续生成。');
          }
        }
      }, () => {
        if (this.pollingAttempts >= 20) {
          this.stopExecution('状态查询多次失败。任务可能仍在处理中，请稍后到运行记录查看结果，避免重复提交。');
        } else {
          this.loadingText = '状态查询暂时不稳定，系统正在继续尝试获取结果...';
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
      if (this.streamAbortController) {
        this.streamAbortController.abort();
      }
      this.outputData = null;
      this.formData = {};
      this.error = null;
      this.streamLoading = false;
      this.chatMessages = [];
      this.chatInput = '';
      this.activeConversationId = '';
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
    if (this.streamAbortController) {
      this.streamAbortController.abort();
    }
    this.stopPolling();
  }
};
</script>

<style scoped>
.moments-page{padding:24px 28px;color:#29273e}.moments-page .workflow-back{margin-bottom:16px;font-size:13px;font-weight:500;color:#777387}.moments-page .workflow-back:hover{color:#374151}.moments-page .workflow-card{padding:24px;border:1px solid #e5e4ea;border-radius:8px;box-shadow:none;overflow:visible}.moments-page .workflow-header{margin-bottom:22px;padding-bottom:18px;border-color:#ecebf0}.moments-page .workflow-header h2{font-size:23px;font-weight:700;color:#29273e}.moments-description{margin-top:6px;color:#777387;font-size:13px}.moments-page .workflow-grid{grid-template-columns:minmax(180px,220px) minmax(0,1fr);gap:24px}.moments-page .workflow-sidebar{border:1px solid #eeedf2;border-radius:8px;background:#faf9fb;padding:14px}.moments-page .new-conversation{border-radius:6px;background:#fff;border:1px solid #d8d5e4;color:#374151;font-weight:600;padding:10px}.moments-page .new-conversation:hover{background:#e2faf8}.moments-page .conversation-item{border-radius:6px;padding:10px}.moments-page .conversation-item.bg-white{color:#374151;box-shadow:none;border-left:3px solid #a6afbd}.moments-page .workflow-content{min-width:0}.moments-page .workflow-content>div>div.min-h-\[200px\]{min-height:0}.moments-page .generate-button{display:block;width:auto;min-width:148px;margin:24px 0 0 auto;padding:11px 20px;border-radius:6px;background:#d43278;font-size:14px;box-shadow:none}.moments-page .generate-button:hover{background:#b72c67}.moments-page .generate-button:disabled{background:#dedce2;cursor:not-allowed}.moments-page .chat-panel{border:0;border-radius:0;background:#fff;background-image:none;padding:0}.moments-page .message-bubble{border-radius:8px;border:1px solid #e9e7ed;background:#faf9fb;padding:14px 16px;font-size:14px;line-height:1.8;box-shadow:none;overflow-wrap:anywhere}.moments-page .revision-panel{border:1px solid #e2e0e8;border-radius:8px;box-shadow:none}.moments-page .revision-panel textarea{border-radius:6px;background:#f8f7fa}.moments-page .revision-panel textarea:focus{outline:2px solid #c9266d;outline-offset:1px}.moments-page .revision-panel button{border-radius:6px}.moments-page .revision-send{background:#d43278;padding:10px 18px}.moments-page .revision-send:hover{background:#b72c67}.moments-page .revision-send:disabled{background:#dedce2}.moments-page .custom-scrollbar::-webkit-scrollbar-thumb{background:#b9eae7}.moments-intercept>div{border-radius:8px;padding:24px}.moments-intercept>div>div:first-child{border-radius:8px}.moments-intercept button:first-child{border-radius:6px;background:#d43278;padding:12px;box-shadow:none}.moments-intercept button:last-child{padding:10px}.moments-intercept h2{font-size:20px}
.moments-page .image-panel{border-radius:8px;background:#f8f7fa}.moments-page .image-panel img{border-radius:6px}.moments-page .image-download{border-radius:6px;background:#007078}.moments-page .image-download:hover{background:#007078}.moments-page .message-bubble button:hover{color:#374151}.moments-page .message-bubble .image-download:hover{color:white}
.moments-page{padding:16px 22px}.moments-page .workflow-back{margin-bottom:8px}.moments-page .workflow-card{padding:18px}.moments-page .workflow-header{margin-bottom:14px;padding-bottom:12px}.moments-description{margin-top:3px}.moments-page .workflow-grid{grid-template-columns:minmax(170px,200px) minmax(0,1fr);gap:16px}.moments-page .workflow-sidebar{padding:10px}.moments-page .new-conversation{margin-bottom:10px;padding:8px}.moments-page .workflow-content>div>div[class~="min-h-[200px]"]{min-height:0}.moments-page .generate-button{margin-top:14px}.moments-page .chat-scroll>div+div{margin-top:10px}.moments-page .revision-panel{margin-top:12px;padding:8px}.moments-page .revision-panel textarea{padding:10px;line-height:1.5}.moments-page .revision-panel>div{margin-top:8px}.moments-page .image-download{background:#25F4EE;color:#103c3a}.moments-page .image-download:hover{background:#25F4EE;color:#103c3a}.moments-page .message-bubble .image-download:hover{color:#103c3a}
.moments-page>div,.moments-page>div>section{max-width:none}
@media(max-width:900px){.moments-page{padding:18px}.moments-page .workflow-grid{grid-template-columns:1fr;gap:18px}.moments-page .workflow-sidebar .custom-scrollbar{max-height:150px}.moments-page .workflow-card{padding:20px}}
@media(max-width:480px){.moments-page{padding:12px}.moments-page .workflow-card{padding:16px}.moments-page .workflow-header h2{font-size:21px}.moments-page .generate-button{width:100%}.moments-page .workflow-sidebar .custom-scrollbar{max-height:110px}.moments-page .message-bubble{max-width:96%}}
@media(prefers-reduced-motion:reduce){.moments-page *{animation-duration:0.01ms!important;transition-duration:0.01ms!important}}
.fade-enter-active, .fade-leave-active { transition: opacity 0.5s ease; }
.fade-enter-from, .fade-leave-to { opacity: 0; }
.custom-scrollbar::-webkit-scrollbar { width: 6px; }
.custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(14, 165, 233, 0.22); border-radius: 999px; }
.custom-scrollbar:hover::-webkit-scrollbar-thumb { background: rgba(14, 165, 233, 0.42); }
</style>
