<script lang="ts">
import { defineComponent } from 'vue';
import { ArrowLeft, Loader2, Save, Eye } from 'lucide-vue-next';
import type { ApiResponse } from '@/plugins/Api';
import MarkdownViewer from '@/components/MarkdownViewer.vue';

export default defineComponent({
  name: 'ArchiveDataForm',
  components: {
    ArrowLeft,
    Loader2,
    Save,
    Eye,
    MarkdownViewer,
  },
  data() {
    return {
      // 档案ID
      archiveId: 0,
      // 资料ID（编辑模式）
      dataId: 0,
      // 是否为编辑模式
      isEdit: false,

      // 档案信息
      archiveName: '',

      // 表单数据
      form: {
        name: '',
        text: '',
        custom_prompt: '',
      },

      // 加载状态
      loading: false,
      saving: false,
    };
  },
  computed: {
    // 页面标题
    pageTitle(): string {
      return this.isEdit ? '编辑资料' : '添加资料';
    },
  },
  mounted() {
    // 获取URL参数
    const query = this.$route.query;
    this.archiveId = parseInt(query.archive_id as string) || 0;
    this.dataId = parseInt(query.data_id as string) || 0;

    if (!this.archiveId) {
      this.$router.push('/archive/list');
      return;
    }

    this.isEdit = this.dataId > 0;

    // 加载档案信息
    this.loadArchiveInfo();

    // 如果是编辑模式，加载资料详情
    if (this.isEdit) {
      this.loadDataDetail();
    }
  },
  methods: {
    // 获取档案信息
    loadArchiveInfo() {
      this.$api.Request(
        {
          url: this.$path.userCenter.archive.detail.replace(':id', this.archiveId.toString()),
          method: 'GET',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.archiveName = response.data.name;
          }
        },
        (error: any) => {
          console.error('加载档案信息失败:', error);
        }
      );
    },

    // 获取资料详情（编辑模式）
    loadDataDetail() {
      this.loading = true;
      this.$api.Request(
        {
          url: this.$path.userCenter.archive.dataDetail.replace(':id', this.dataId.toString()),
          method: 'GET',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.form.name = response.data.name;
            this.form.text = response.data.text;
            this.form.custom_prompt = response.data.custom_prompt || '';
          }
        },
        (error: any) => {
          alert(error?.response?.data?.message || '加载资料失败');
        },
        () => {
          this.loading = false;
        }
      );
    },

    // 返回
    handleBack() {
      // 返回到咨询页面
      this.$router.push({
        path: '/archive/consult',
        query: {
          type: 'data',
          archive_id: this.archiveId.toString(),
        },
      });
    },

    // 提交表单
    handleSubmit() {
      // 表单验证
      if (!this.form.name.trim()) {
        alert('资料名称不能为空');
        return;
      }
      if (!this.form.text.trim()) {
        alert('资料内容不能为空');
        return;
      }

      this.saving = true;

      if (this.isEdit) {
        // 更新资料
        this.$api.json(
          {
            url: this.$path.userCenter.archive.updateData.replace(':id', this.dataId.toString()),
            data: {
              name: this.form.name.trim(),
              text: this.form.text.trim(),
              custom_prompt: this.form.custom_prompt.trim(),
            },
          },
          (response: ApiResponse) => {
            if (response.status === 'success') {
              alert('保存成功');
              this.handleBack();
            }
          },
          (error: any) => {
            alert(error?.response?.data?.message || '保存失败');
          },
          () => {
            this.saving = false;
          }
        );
      } else {
        // 创建资料
        this.$api.json(
          {
            url: this.$path.userCenter.archive.createData.replace(':id', this.archiveId.toString()),
            data: {
              type: 1, // 自定义资料
              name: this.form.name.trim(),
              text: this.form.text.trim(),
              custom_prompt: this.form.custom_prompt.trim(),
            },
          },
          (response: ApiResponse) => {
            if (response.status === 'success') {
              alert('添加成功');
              this.handleBack();
            }
          },
          (error: any) => {
            alert(error?.response?.data?.message || '添加失败');
          },
          () => {
            this.saving = false;
          }
        );
      }
    },
  },
});
</script>

<template>
  <div class="h-full">
    <!-- 加载中 -->
    <div v-if="loading" class="flex h-full items-center justify-center">
      <Loader2 class="h-8 w-8 animate-spin text-slate-400" />
    </div>

    <div v-else class="mx-auto h-full max-w-7xl p-4">
      <!-- 页面头部 -->
      <div class="mb-4 flex items-center gap-4">
        <button
          @click="handleBack"
          class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-3 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-200"
        >
          <ArrowLeft class="h-4 w-4" />
          返回
        </button>
        <div>
          <h1 class="text-2xl font-bold text-slate-800">{{ pageTitle }}</h1>
          <p v-if="archiveName" class="text-sm text-slate-500">档案：{{ archiveName }}</p>
        </div>
      </div>

      <!-- 两栏布局 -->
      <div class="flex h-[calc(100%-80px)] gap-4">
        <!-- 左侧：表单 -->
        <div class="flex w-1/2 flex-col rounded-xl border border-slate-200 bg-white shadow-sm">
          <div class="border-b border-slate-200 px-4 py-3">
            <h2 class="text-lg font-semibold text-slate-800">资料信息</h2>
          </div>
          <div class="flex-1 overflow-y-auto p-4">
            <div class="space-y-4">
              <!-- 资料名称 -->
              <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">
                  资料名称 <span class="text-red-500">*</span>
                </label>
                <input
                  v-model="form.name"
                  type="text"
                  placeholder="请输入资料名称"
                  maxlength="255"
                  class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500"
                />
              </div>

              <!-- 资料内容 -->
              <div class="flex-1">
                <label class="mb-1 block text-sm font-medium text-slate-700">
                  资料内容 <span class="text-red-500">*</span>
                  <span class="ml-1 text-xs text-slate-400">（支持 Markdown 格式）</span>
                </label>
                <textarea
                  v-model="form.text"
                  placeholder="请输入资料内容，支持 Markdown 格式"
                  rows="12"
                  class="w-full resize-none rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500"
                />
              </div>

              <!-- AI提示词 -->
              <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">
                  AI提示词
                  <span class="text-xs text-slate-400">（告诉AI应该如何分析这份资料）</span>
                </label>
                <textarea
                  v-model="form.custom_prompt"
                  placeholder="例如：这是一份心理测评报告，请分析来访者的主要问题和建议"
                  rows="3"
                  class="w-full resize-none rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500"
                />
              </div>
            </div>
          </div>
          <div class="border-t border-slate-200 px-4 py-3">
            <button
              @click="handleSubmit"
              :disabled="saving"
              class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2 font-medium text-white transition-colors hover:bg-blue-700 disabled:bg-blue-400"
            >
              <Loader2 v-if="saving" class="h-4 w-4 animate-spin" />
              <Save v-else class="h-4 w-4" />
              {{ saving ? '保存中...' : '保存' }}
            </button>
          </div>
        </div>

        <!-- 右侧：Markdown 预览 -->
        <div class="flex w-1/2 flex-col rounded-xl border border-slate-200 bg-white shadow-sm">
          <div class="border-b border-slate-200 px-4 py-3">
            <h2 class="text-lg font-semibold text-slate-800">
              <Eye class="mr-1 inline-block h-4 w-4" />
              实时预览
            </h2>
          </div>
          <div class="flex-1 overflow-y-auto p-4">
            <MarkdownViewer :content="form.text" />
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
