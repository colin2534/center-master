<script lang="ts">
import { defineComponent } from 'vue';
import { Upload, Image, Trash2, Plus, X, Loader2, CheckCircle2, AlertCircle } from 'lucide-vue-next';
import { Label } from 'reka-ui';

interface FormItem {
  type: 'text' | 'radio' | 'checkbox';
  name: string;
  required: boolean;
  options?: string[];
}

interface FormData {
  form: FormItem[];
}

export default defineComponent({
  name: 'TestCardSetting',
  components: {
    Upload,
    Image,
    Trash2,
    Plus,
    X,
    Loader2,
    CheckCircle2,
    AlertCircle,
    Label,
  },
  data() {
    return {
      // Logo 相关
      logoFileId: null as number | null,
      logoUrl: null as string | null,
      logoUploading: false,
      logoMessage: '',
      logoMessageType: '' as 'success' | 'error' | '',

      // 问卷表单相关
      formList: [] as FormItem[],
      formSaving: false,
      formMessage: '',
      formMessageType: '' as 'success' | 'error' | '',

      // 新增表单项
      showAddForm: false,
      newFormItem: {
        type: 'text' as 'text' | 'radio' | 'checkbox',
        name: '',
        required: false,
        options: ['选项 1', '选项 2'],
      },

      // 编辑表单项
      editingFormItemIndex: -1,
      editingFormItem: null as FormItem | null,
      editingOptionIndex: -1,
      editingOptionValue: '',
    };
  },
  mounted() {
    this.loadSettings();
  },
  methods: {
    // 加载设置
    loadSettings() {
      this.$api.Request(
        {
          url: this.$path.userCenter.testcard.setting.get,
        },
        (response: any) => {
          if (response.status === 'success') {
            this.logoFileId = response.data.testcard_logo_file_id;
            this.logoUrl = response.data.logo_url;
            this.formList = response.data.testcard_info_form || [];
          }
        }
      );
    },

    // ==================== Logo 上传功能 ====================

    // 处理文件选择
    handleLogoChange(event: Event) {
      const target = event.target as HTMLInputElement;
      const file = target.files?.[0];
      if (!file) return;

      // 验证文件类型
      if (!file.type.startsWith('image/')) {
        this.showLogoMessage('只能上传图片文件', 'error');
        return;
      }

      // 直接上传，后端会自动缩放到 800×300px
      this.uploadLogo(file);
    },

    // 上传 Logo
    uploadLogo(file: File) {
      this.logoUploading = true;
      this.logoMessage = '';

      const formData = new FormData();
      formData.append('file', file);

      this.$api.Request(
        {
          url: this.$path.userCenter.testcard.setting.uploadLogo,
          data: formData,
          method: 'POST',
          headers: {
            'Content-Type': 'multipart/form-data',
          },
        },
        (response: any) => {
          if (response.status === 'success') {
            this.logoFileId = response.data.file_id;
            this.logoUrl = response.data.url;
            this.showLogoMessage('上传成功', 'success');
          }
        },
        (error: any) => {
          this.showLogoMessage(error?.response?.data?.message || '上传失败，请稍后重试', 'error');
        },
        () => {
          this.logoUploading = false;
          // 清空 input
          const input = document.getElementById('logoInput') as HTMLInputElement;
          if (input) input.value = '';
        }
      );
    },

    // 删除 Logo
    deleteLogo() {
      if (!this.logoFileId) return;

      if (!confirm('确定要删除当前 logo 吗？')) return;

      this.$api.json(
        {
          url: this.$path.userCenter.testcard.setting.deleteLogo,
          method: 'POST',
        },
        (response: any) => {
          if (response.status === 'success') {
            this.logoFileId = null;
            this.logoUrl = null;
            this.showLogoMessage('删除成功', 'success');
          }
        }
      );
    },

    // 显示 Logo 消息
    showLogoMessage(message: string, type: 'success' | 'error') {
      this.logoMessage = message;
      this.logoMessageType = type;
      setTimeout(() => {
        this.logoMessage = '';
        this.logoMessageType = '';
      }, 3000);
    },

    // ==================== 问卷表单功能 ====================

    // 添加新表单项
    addFormItem() {
      if (!this.newFormItem.name.trim()) {
        this.showFormMessage('请填写表单项名称', 'error');
        return;
      }

      this.formList.push({
        type: this.newFormItem.type,
        name: this.newFormItem.name,
        required: this.newFormItem.required,
        options: this.newFormItem.type !== 'text' ? [...this.newFormItem.options] : undefined,
      });

      // 重置表单
      this.newFormItem = {
        type: 'text',
        name: '',
        required: false,
        options: ['选项 1', '选项 2'],
      };
      this.showAddForm = false;
      this.showFormMessage('添加成功', 'success');
    },

    // 关闭添加表单
    closeAddForm() {
      this.showAddForm = false;
    },

    // 删除表单项
    deleteFormItem(index: number) {
      this.formList.splice(index, 1);
    },

    // 编辑表单项
    editFormItem(index: number) {
      const item = this.formList[index];
      this.editingFormItemIndex = index;
      this.editingFormItem = {
        type: item.type,
        name: item.name,
        required: item.required,
        options: item.options ? [...item.options] : undefined,
      };
    },

    // 保存编辑的表单项
    saveEditFormItem() {
      if (!this.editingFormItem || !this.editingFormItem.name.trim()) {
        this.showFormMessage('请填写表单项名称', 'error');
        return;
      }

      // 验证
      if ((this.editingFormItem.type === 'radio' || this.editingFormItem.type === 'checkbox') &&
        (!this.editingFormItem.options || this.editingFormItem.options.length === 0)) {
        this.showFormMessage('至少需要一个选项', 'error');
        return;
      }

      // 更新到列表
      this.formList[this.editingFormItemIndex] = this.editingFormItem;

      // 重置编辑状态
      this.cancelEditFormItem();
      this.showFormMessage('保存成功', 'success');
    },

    // 取消编辑表单项
    cancelEditFormItem() {
      this.editingFormItemIndex = -1;
      this.editingFormItem = null;
      this.editingOptionIndex = -1;
      this.editingOptionValue = '';
    },

    // 移动表单项
    moveFormItem(index: number, direction: 'up' | 'down') {
      const newIndex = direction === 'up' ? index - 1 : index + 1;
      if (newIndex < 0 || newIndex >= this.formList.length) return;

      const temp = this.formList[index];
      this.formList[index] = this.formList[newIndex];
      this.formList[newIndex] = temp;
    },

    // 添加选项
    addOption(item: FormItem) {
      if (!item.options) item.options = [];
      item.options.push(`选项${item.options.length + 1}`);
    },

    // 删除选项
    deleteOption(item: FormItem, index: number) {
      if (!item.options || item.options.length <= 1) return;
      item.options.splice(index, 1);
    },

    // 开始编辑选项
    startEditOption(option: string, index: number) {
      this.editingOptionIndex = index;
      this.editingOptionValue = option;
    },

    // 保存编辑的选项
    saveEditOption(item: FormItem, index: number) {
      if (!item.options || !this.editingOptionValue.trim()) return;
      item.options[index] = this.editingOptionValue.trim();
      this.editingOptionIndex = -1;
      this.editingOptionValue = '';
    },

    // 取消编辑选项
    cancelEditOption() {
      this.editingOptionIndex = -1;
      this.editingOptionValue = '';
    },

    // 保存表单
    saveForm() {
      if (this.formList.length === 0) {
        this.showFormMessage('请至少添加一个表单项', 'error');
        return;
      }

      // 验证表单项
      for (let i = 0; i < this.formList.length; i++) {
        const item = this.formList[i];
        if (!item.name.trim()) {
          this.showFormMessage(`第${i + 1}个表单项的名称不能为空`, 'error');
          return;
        }
        if ((item.type === 'radio' || item.type === 'checkbox') && (!item.options || item.options.length === 0)) {
          this.showFormMessage(`第${i + 1}个表单项至少需要一个选项`, 'error');
          return;
        }
      }

      this.formSaving = true;

      this.$api.json(
        {
          url: this.$path.userCenter.testcard.setting.saveInfoForm,
          data: {
            form: this.formList,
          },
        },
        (response: any) => {
          if (response.status === 'success') {
            this.showFormMessage('保存成功', 'success');
          }
        },
        (error: any) => {
          this.showFormMessage(error?.response?.data?.message || '保存失败，请稍后重试', 'error');
        },
        () => {
          this.formSaving = false;
        }
      );
    },

    // 显示表单消息
    showFormMessage(message: string, type: 'success' | 'error') {
      this.formMessage = message;
      this.formMessageType = type;
      setTimeout(() => {
        this.formMessage = '';
        this.formMessageType = '';
      }, 3000);
    },
  },
});
</script>

<template>
  <div class="">
    <div class="max-w-4xl mx-auto space-y-8">
      <!-- 页面标题 -->
      <div>
        <h1 class="text-2xl font-bold text-slate-800">界面定制</h1>
      </div>

      <!-- 功能 1: Logo 定制 -->
      <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
        <div class="mb-4">
          <h2 class="text-lg font-semibold text-slate-800">logo图片</h2>
          <p class="text-sm text-slate-500 mt-1">测评卡登录后的页面顶部显示</p>
        </div>

        <!-- 图片预览区域 -->
        <div class="mb-4">
          <div
            v-if="logoUrl"
            class="relative w-full h-64 bg-slate-100 rounded-lg overflow-hidden border border-slate-200"
          >
            <img :src="logoUrl" alt="Logo" class="m-auto max-w-full max-h-full object-cover" />
            <button
              @click="deleteLogo"
              class="absolute top-2 right-2 p-2 bg-red-500 hover:bg-red-600 text-white rounded-full transition-colors"
              title="删除 logo"
            >
              <Trash2 class="h-4 w-4" />
            </button>
          </div>
          <div
            v-else
            class="w-full h-32 bg-slate-100 rounded-lg border-2 border-dashed border-slate-300 flex items-center justify-center"
          >
            <div class="text-center text-slate-400">
              <Image class="h-8 w-8 mx-auto mb-2" />
              <p class="text-sm">暂无 logo，请上传</p>
              <p class="text-xs mt-1">图片将自动缩放至 800px × 300px</p>
            </div>
          </div>
        </div>

        <!-- 上传按钮 -->
        <div class="flex items-center gap-3">
          <label
            for="logoInput"
            class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg cursor-pointer transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            :class="{ 'opacity-50 cursor-not-allowed': logoUploading }"
          >
            <Upload class="h-4 w-4" />
            {{ logoUploading ? '上传中...' : '选择图片' }}
          </label>
          <input
            id="logoInput"
            type="file"
            accept="image/*"
            @change="handleLogoChange"
            class="hidden"
            :disabled="logoUploading"
          />

          <!-- 状态消息 -->
          <div v-if="logoMessage" class="flex items-center gap-2 text-sm" :class="{
            'text-green-600': logoMessageType === 'success',
            'text-red-600': logoMessageType === 'error',
          }">
            <CheckCircle2 v-if="logoMessageType === 'success'" class="h-4 w-4" />
            <AlertCircle v-if="logoMessageType === 'error'" class="h-4 w-4" />
            {{ logoMessage }}
          </div>
        </div>
      </div>

      <!-- 功能 2: 自定义问卷表单 -->
      <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
        <div class="mb-4">
          <h2 class="text-lg font-semibold text-slate-800">自定义用户信息问卷</h2>
          <p class="text-sm text-slate-500 mt-1">开始测评前，需要用户填写的信息</p>
        </div>

        <!-- 表单列表 -->
        <div class="space-y-3 mb-4">
          <!-- 编辑模式 -->
          <div
            v-if="editingFormItemIndex >= 0 && editingFormItem"
            class="p-4 bg-blue-50 rounded-lg border border-blue-200 space-y-4"
          >
            <div class="flex items-end gap-4">
              <!-- 填写项名称 -->
              <div class="flex-1">
                <Label class="block text-sm font-medium text-slate-700 mb-1">填写项名称</Label>
                <input
                  v-model="editingFormItem.name"
                  type="text"
                  placeholder="例如：姓名"
                  class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                />
              </div>

              <!-- 表单项类型 -->
              <div class="w-32">
                <Label class="block text-sm font-medium text-slate-700 mb-1">类型</Label>
                <select
                  v-model="editingFormItem.type"
                  class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                >
                  <option value="text">文字输入</option>
                  <option value="radio">单选</option>
                  <option value="checkbox">多选</option>
                </select>
              </div>

              <!-- 是否必填 -->
              <div class="flex items-center pb-2.5">
                <input
                  id="edit-required"
                  v-model="editingFormItem.required"
                  type="checkbox"
                  class="h-4 w-4 text-blue-600 border-slate-300 rounded focus:ring-blue-500"
                />
                <Label for="edit-required" class="ml-2 text-sm text-slate-700">必填</Label>
              </div>
            </div>

            <!-- 选项设置（单选/多选时显示） -->
            <div v-if="editingFormItem.type !== 'text'" class="space-y-2">
              <div class="flex items-center justify-between">
                <Label class="text-sm font-medium text-slate-700">选项</Label>
                <button
                  @click="addOption(editingFormItem)"
                  class="text-xs text-blue-600 hover:text-blue-700 flex items-center gap-1"
                >
                  <Plus class="h-3 w-3" />
                  添加选项
                </button>
              </div>
              <div class="space-y-2">
                <div
                  v-for="(option, optIndex) in editingFormItem.options"
                  :key="optIndex"
                  class="flex items-center gap-2"
                >
                  <span class="text-sm text-slate-500 w-6">{{ optIndex + 1 }}</span>
                  <input
                    v-if="editingOptionIndex === optIndex"
                    v-model="editingOptionValue"
                    @blur="saveEditOption(editingFormItem, optIndex)"
                    @keyup.enter="saveEditOption(editingFormItem, optIndex)"
                    @keyup.escape="cancelEditOption()"
                    type="text"
                    class="flex-1 px-3 py-1.5 border border-blue-500 rounded focus:ring-2 focus:ring-blue-500 outline-none"
                    autofocus
                  />
                  <div
                    v-else
                    @click="startEditOption(option, optIndex)"
                    class="flex-1 px-3 py-1.5 bg-white border border-slate-300 rounded cursor-pointer hover:border-blue-500 transition-colors"
                  >
                    {{ option }}
                  </div>
                  <button
                    @click="deleteOption(editingFormItem, optIndex)"
                    :disabled="editingFormItem.options && editingFormItem.options.length <= 1"
                    class="p-1 text-red-500 hover:text-red-700 disabled:opacity-30 disabled:cursor-not-allowed"
                  >
                    <X class="h-4 w-4" />
                  </button>
                </div>
              </div>
            </div>

            <!-- 操作按钮 -->
            <div class="flex justify-end gap-2 pt-2 border-t border-blue-200">
              <button
                @click="cancelEditFormItem"
                class="px-4 py-2 text-slate-600 hover:text-slate-800 transition-colors"
              >
                取消
              </button>
              <button
                @click="saveEditFormItem"
                class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition-colors"
              >
                保存
              </button>
            </div>
          </div>

          <!-- 列表模式 -->
          <div
            v-for="(item, index) in formList"
            v-show="editingFormItemIndex !== index"
            :key="index"
            class="flex items-center gap-3 p-4 bg-slate-50 rounded-lg border border-slate-200"
          >
            <!-- 序号 -->
            <span class="text-sm text-slate-500 w-6">{{ index + 1 }}</span>

            <!-- 表单项信息 -->
            <div class="flex-1">
              <div class="flex items-center gap-2">
                <span class="font-medium text-slate-800">{{ item.name }}</span>
                <span class="text-xs px-2 py-0.5 bg-slate-200 text-slate-600 rounded">{{ item.type }}</span>
                <span v-if="item.required" class="text-xs px-2 py-0.5 bg-red-100 text-red-600 rounded">必填</span>
              </div>
              <div v-if="item.options" class="mt-1 text-xs text-slate-500">
                选项：{{ item.options.join('、') }}
              </div>
            </div>

            <!-- 操作按钮 -->
            <div class="flex items-center gap-1">
              <button
                @click="moveFormItem(index, 'up')"
                :disabled="index === 0"
                class="p-1.5 text-slate-500 hover:text-slate-700 disabled:opacity-30 disabled:cursor-not-allowed"
                title="上移"
              >
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" />
                </svg>
              </button>
              <button
                @click="moveFormItem(index, 'down')"
                :disabled="index === formList.length - 1"
                class="p-1.5 text-slate-500 hover:text-slate-700 disabled:opacity-30 disabled:cursor-not-allowed"
                title="下移"
              >
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
              </button>
              <button
                @click="editFormItem(index)"
                class="p-1.5 text-blue-500 hover:text-blue-700"
                title="编辑"
              >
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                </svg>
              </button>
              <button
                @click="deleteFormItem(index)"
                class="p-1.5 text-red-500 hover:text-red-700"
                title="删除"
              >
                <X class="h-4 w-4" />
              </button>
            </div>
          </div>

          <!-- 空状态 -->
          <div v-if="formList.length === 0" class="text-center py-8 text-slate-400">
            <p>暂无表单项，请添加</p>
          </div>
        </div>

        <!-- 添加按钮 -->
        <button
          v-show="!showAddForm"
          @click="showAddForm = true"
          class="w-full py-2.5 border-2 border-dashed border-slate-300 text-slate-500 hover:border-blue-500 hover:text-blue-600 rounded-lg transition-colors flex items-center justify-center gap-2"
        >
          <Plus class="h-5 w-5" />
          添加表单项
        </button>

        <!-- 添加表单弹窗 -->
        <div v-show="showAddForm" class="p-4 bg-slate-50 rounded-lg border border-slate-200 space-y-4">
          <div class="flex items-end gap-4">
            <!-- 填写项名称 -->
            <div class="flex-1">
              <Label class="block text-sm font-medium text-slate-700 mb-1">填写项名称</Label>
              <input
                v-model="newFormItem.name"
                type="text"
                placeholder="例如：姓名"
                class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
              />
            </div>

            <!-- 表单项类型 -->
            <div class="w-32">
              <Label class="block text-sm font-medium text-slate-700 mb-1">类型</Label>
              <select
                v-model="newFormItem.type"
                class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
              >
                <option value="text">文字输入</option>
                <option value="radio">单选</option>
                <option value="checkbox">多选</option>
              </select>
            </div>

            <!-- 是否必填 -->
            <div class="flex items-center pb-2.5">
              <input
                id="required"
                v-model="newFormItem.required"
                type="checkbox"
                class="h-4 w-4 text-blue-600 border-slate-300 rounded focus:ring-blue-500"
              />
              <Label for="required" class="ml-2 text-sm text-slate-700">必填</Label>
            </div>
          </div>

          <!-- 选项设置（单选/多选时显示） -->
          <div v-if="newFormItem.type !== 'text'" class="space-y-2">
            <div class="flex items-center justify-between">
              <Label class="text-sm font-medium text-slate-700">选项</Label>
              <button
                @click="addOption(newFormItem)"
                class="text-xs text-blue-600 hover:text-blue-700 flex items-center gap-1"
              >
                <Plus class="h-3 w-3" />
                添加选项
              </button>
            </div>
            <div class="space-y-2">
              <div
                v-for="(option, optIndex) in newFormItem.options"
                :key="optIndex"
                class="flex items-center gap-2"
              >
                <span class="text-sm text-slate-500 w-6">{{ optIndex + 1 }}</span>
                <input
                  v-if="editingOptionIndex === optIndex"
                  v-model="editingOptionValue"
                  @blur="saveEditOption(newFormItem, optIndex)"
                  @keyup.enter="saveEditOption(newFormItem, optIndex)"
                  @keyup.escape="cancelEditOption()"
                  type="text"
                  class="flex-1 px-3 py-1.5 border border-blue-500 rounded focus:ring-2 focus:ring-blue-500 outline-none"
                  autofocus
                />
                <div
                  v-else
                  @click="startEditOption(option, optIndex)"
                  class="flex-1 px-3 py-1.5 bg-white border border-slate-300 rounded cursor-pointer hover:border-blue-500 transition-colors"
                >
                  {{ option }}
                </div>
                <button
                  @click="deleteOption(newFormItem, optIndex)"
                  :disabled="newFormItem.options && newFormItem.options.length <= 1"
                  class="p-1 text-red-500 hover:text-red-700 disabled:opacity-30 disabled:cursor-not-allowed"
                >
                  <X class="h-4 w-4" />
                </button>
              </div>
            </div>
          </div>

          <!-- 操作按钮 -->
          <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
            <button
              @click="closeAddForm"
              class="px-4 py-2 text-slate-600 hover:text-slate-800 transition-colors"
            >
              取消
            </button>
            <button
              @click="addFormItem"
              class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition-colors"
            >
              确定
            </button>
          </div>
        </div>

        <!-- 保存按钮和状态消息 -->
        <div class="mt-4 flex items-center gap-3">
          <button
            @click="saveForm"
            :disabled="formSaving || formList.length === 0"
            class="px-6 py-2.5 bg-blue-600 hover:bg-blue-700 disabled:bg-blue-400 text-white font-medium rounded-lg transition-colors flex items-center gap-2"
          >
            <Loader2 v-if="formSaving" class="h-4 w-4 animate-spin" />
            {{ formSaving ? '保存中...' : '保存设置' }}
          </button>

          <div v-if="formMessage" class="flex items-center gap-2 text-sm" :class="{
            'text-green-600': formMessageType === 'success',
            'text-red-600': formMessageType === 'error',
          }">
            <CheckCircle2 v-if="formMessageType === 'success'" class="h-4 w-4" />
            <AlertCircle v-if="formMessageType === 'error'" class="h-4 w-4" />
            {{ formMessage }}
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* 可以添加一些额外的样式 */
</style>
