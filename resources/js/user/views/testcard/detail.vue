<script lang="ts">
import { defineComponent } from 'vue';
import { ArrowLeft, Loader2, Edit3, KeyRound, Eye, EyeOff } from 'lucide-vue-next';

interface UserInfoItem {
  label: string;
  value: any;
}

interface ExchangeLogItem {
  [key: string]: any;
}

interface TestCardDetail {
  id: number;
  password: string;
  user_id: number;
  view_report: boolean;
  goods_id: number;
  goods_name: string | null;
  goods_version: string | null;
  api_test_id: number | null;
  api_report_id: number | null;
  test_finish: boolean | null;
  report_finish: boolean | null;
  user_info: Record<string, UserInfoItem> | null;
  exchange_log: ExchangeLogItem[] | null;
  note: string | null;
  expired_at: string | null;
  created_at: string;
  updated_at: string;
}

export default defineComponent({
  name: 'TestCardDetail',
  components: {
    ArrowLeft,
    Loader2,
    Edit3,
    KeyRound,
    Eye,
    EyeOff,
  },
  data() {
    return {
      // 测评卡 ID（从路由参数获取）
      cardId: 0,

      // 测评卡详细信息
      cardData: null as TestCardDetail | null,

      // 加载状态
      loading: false,

      // 消息
      message: '',
      messageType: '' as 'success' | 'error' | '',

      // 修改备注弹窗
      showNoteModal: false,
      editingNote: '',
      noteSaving: false,

      // 重置密码确认
      showResetPasswordConfirm: false,
      resettingPassword: false,

      // 切换查看报告
      togglingViewReport: false,
    };
  },
  mounted() {
    // 从路由参数获取 ID
    const routeId = this.$route.params.id;
    this.cardId = parseInt(routeId as string) || 0;
    if (this.cardId > 0) {
      this.loadDetail();
    }
  },
  methods: {
    // 加载详情
    loadDetail() {
      this.loading = true;

      this.$api.Request(
        {
          url: this.$path.userCenter.testcard.queryDetail.replace(':id', this.cardId.toString()),
          method: 'GET',
        },
        (response: any) => {
          if (response.status === 'success') {
            this.cardData = response.data;
          }
        },
        (error: any) => {
          this.showMessage(error?.response?.data?.message || '加载失败，请稍后重试', 'error');
        },
        () => {
          this.loading = false;
        }
      );
    },

    // 显示消息
    showMessage(message: string, type: 'success' | 'error') {
      this.message = message;
      this.messageType = type;
      setTimeout(() => {
        this.message = '';
        this.messageType = '';
      }, 3000);
    },

    // 格式化日期
    formatDate(dateStr: string | null) {
      if (!dateStr) return '-';
      return this.$api.dayjs(dateStr).format('YYYY-MM-DD HH:mm:ss');
    },

    // 格式化布尔值
    formatBoolean(value: boolean | null) {
      if (value === null) return '-';
      return value ? '是' : '否';
    },

    // 获取 user_info 的数组形式
    getUserInfoList(): Array<{ key: string; label: string; value: any }> {
      if (!this.cardData?.user_info) return [];
      return Object.entries(this.cardData.user_info).map(([key, item]) => ({
        key,
        label: item?.label || key,
        value: item?.value ?? '-',
      }));
    },

    // 复制文本到剪贴板
    copyToClipboard(text: string) {
      navigator.clipboard.writeText(text).then(() => {
        this.showMessage('已复制到剪贴板', 'success');
      }).catch(() => {
        this.showMessage('复制失败', 'error');
      });
    },

    // ==================== 修改备注 ====================
    openNoteModal() {
      this.editingNote = this.cardData?.note || '';
      this.showNoteModal = true;
    },

    closeNoteModal() {
      this.showNoteModal = false;
      this.editingNote = '';
    },

    saveNote() {
      this.noteSaving = true;
      this.$api.json(
        {
          url: this.$path.userCenter.testcard.queryUpdateNote.replace(':id', this.cardId.toString()),
          data: {
            note: this.editingNote,
          },
        },
        (response: any) => {
          if (response.status === 'success') {
            this.showMessage('备注修改成功', 'success');
            this.closeNoteModal();
            this.loadDetail();
          }
        },
        (error: any) => {
          this.showMessage(error?.response?.data?.message || '修改失败，请稍后重试', 'error');
        },
        () => {
          this.noteSaving = false;
        }
      );
    },

    // ==================== 重置密码 ====================
    openResetPasswordConfirm() {
      this.showResetPasswordConfirm = true;
    },

    closeResetPasswordConfirm() {
      this.showResetPasswordConfirm = false;
    },

    confirmResetPassword() {
      this.resettingPassword = true;
      this.$api.json(
        {
          url: this.$path.userCenter.testcard.queryResetPassword.replace(':id', this.cardId.toString()),
          data: {},
        },
        (response: any) => {
          if (response.status === 'success') {
            this.showMessage('密码已重置为：' + response.data.password, 'success');
            this.closeResetPasswordConfirm();
            this.loadDetail();
          }
        },
        (error: any) => {
          this.showMessage(error?.response?.data?.message || '重置失败，请稍后重试', 'error');
        },
        () => {
          this.resettingPassword = false;
        }
      );
    },

    // ==================== 切换查看报告权限 ====================
    toggleViewReport() {
      this.togglingViewReport = true;
      const newViewReport = !this.cardData?.view_report;
      this.$api.json(
        {
          url: this.$path.userCenter.testcard.queryToggleViewReport.replace(':id', this.cardId.toString()),
          data: {
            view_report: newViewReport,
          },
        },
        (response: any) => {
          if (response.status === 'success') {
            this.showMessage('修改成功', 'success');
            this.loadDetail();
          }
        },
        (error: any) => {
          this.showMessage(error?.response?.data?.message || '修改失败，请稍后重试', 'error');
        },
        () => {
          this.togglingViewReport = false;
        }
      );
    },
    handleViewReport() {
      this.loading = true;
      this.$api.Request({
        url: this.$path.userCenter.testcard.queryGetReportUrl.replace(':id', this.cardId.toString()),
        method: 'GET'
      }, result => {
        if (result.status == 'success') {
          window.open(result.data.url);
        } else {
          alert(result.message)
        }
      }, fail => {
        console.debug(fail)
        alert('加载失败，请稍后重试');
      }, () => {
        this.loading = false;
      });
    },
  },
});
</script>

<template>
  <div class="">
    <div
      v-if="loading"
      class="fixed inset-0 bg-black/50 flex items-center justify-center z-[1000]"
    >
      <div class="bg-white rounded-xl p-6 flex flex-col items-center space-y-4">
        <Loader2 class="h-10 w-10 text-blue-600 animate-spin" />
        <p class="text-slate-600 font-medium">加载中...</p>
      </div>
    </div>

    <div class="max-w-7xl mx-auto space-y-6">
      <!-- 返回按钮 -->
      <div class="flex items-center gap-4">
        <button
          @click="$router.back()"
          class="inline-flex items-center gap-2 px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium rounded-lg transition-colors"
        >
          <ArrowLeft class="h-4 w-4" />
          返回
        </button>
        <h1 class="text-2xl font-bold text-slate-800">测评卡详情</h1>
      </div>

      <!-- 错误状态 -->
      <div v-if="!cardData" class="bg-white rounded-xl shadow-sm border border-slate-200 p-12 text-center">
        <p class="text-slate-400">暂无数据</p>
      </div>

      <!-- 内容区域 -->
      <div v-else class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- 左侧：测评卡信息 -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
          <div class="px-6 py-4 border-b border-slate-200 bg-slate-50">
            <h2 class="text-lg font-semibold text-slate-800">测评卡信息</h2>
          </div>
          <div class="p-6 space-y-4">
            <div class="grid grid-cols-3 gap-4">
              <div class="text-sm text-slate-500">卡号</div>
              <div class="col-span-2 flex items-center gap-2">
                <span class="text-sm font-medium text-slate-900">{{ cardData?.id }}</span>
                <button
                  @click="copyToClipboard(String(cardData?.id))"
                  class="text-xs text-blue-600 hover:text-blue-800"
                >
                  复制
                </button>
              </div>
            </div>
            <div class="grid grid-cols-3 gap-4">
              <div class="text-sm text-slate-500">密码</div>
              <div class="col-span-2 flex items-center gap-2">
                <span class="text-sm font-medium text-slate-900">{{ cardData?.password }}</span>
                <button
                  @click="copyToClipboard(cardData?.password ?? '')"
                  class="text-xs text-blue-600 hover:text-blue-800"
                >
                  复制
                </button>
              </div>
            </div>
            <div class="grid grid-cols-3 gap-4">
              <div class="text-sm text-slate-500">测评产品</div>
              <div class="col-span-2 text-sm text-slate-900">
                {{ cardData?.goods_name || '-' }}
              </div>
            </div>
            <div class="grid grid-cols-3 gap-4">
              <div class="text-sm text-slate-500">产品版本</div>
              <div class="col-span-2 text-sm text-slate-900">{{ cardData?.goods_version || '-' }}</div>
            </div>
            <div class="grid grid-cols-3 gap-4">
              <div class="text-sm text-slate-500">可查看报告</div>
              <div class="col-span-2 text-sm text-slate-900">{{ formatBoolean(cardData?.view_report ?? false) }}</div>
            </div>
            <div class="grid grid-cols-3 gap-4">
              <div class="text-sm text-slate-500">已使用</div>
              <div class="col-span-2 text-sm text-slate-900">{{ Object.keys(cardData?.user_info ?? {}).length > 0 ? '是' : '否' }}</div>
            </div>
            <div class="grid grid-cols-3 gap-4">
              <div class="text-sm text-slate-500">测试完成</div>
              <div class="col-span-2 text-sm text-slate-900">{{ formatBoolean(cardData?.test_finish ?? false) }}</div>
            </div>
            <div class="grid grid-cols-3 gap-4">
              <div class="text-sm text-slate-500">报告完成</div>
              <div class="col-span-2 text-sm text-slate-900">{{ formatBoolean(cardData?.report_finish ?? false) }}</div>
            </div>
            <div class="grid grid-cols-3 gap-4">
              <div class="text-sm text-slate-500">备注</div>
              <div class="col-span-2 text-sm text-slate-900">{{ cardData?.note || '-' }}</div>
            </div>
            <div class="grid grid-cols-3 gap-4">
              <div class="text-sm text-slate-500">过期时间</div>
              <div class="col-span-2 text-sm text-slate-900">{{ formatDate(cardData?.expired_at ?? null) }}</div>
            </div>
            <div class="grid grid-cols-3 gap-4">
              <div class="text-sm text-slate-500">创建时间</div>
              <div class="col-span-2 text-sm text-slate-900">{{ formatDate(cardData?.created_at ?? null) }}</div>
            </div>
            <div class="grid grid-cols-3 gap-4">
              <div class="text-sm text-slate-500">更新时间</div>
              <div class="col-span-2 text-sm text-slate-900">{{ formatDate(cardData?.updated_at ?? null) }}</div>
            </div>

            <!-- 功能按钮 -->
            <div class="pt-4 border-t border-slate-200 flex flex-wrap gap-3">
              <!-- 修改备注 -->
              <button
                @click="openNoteModal"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm bg-blue-50 hover:bg-blue-100 text-blue-700 rounded-lg transition-colors"
              >
                <Edit3 class="h-4 w-4" />
                修改备注
              </button>

              <!-- 重置密码 -->
              <button
                @click="openResetPasswordConfirm"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm bg-orange-50 hover:bg-orange-100 text-orange-700 rounded-lg transition-colors"
              >
                <KeyRound class="h-4 w-4" />
                重置密码
              </button>

              <!-- 切换查看报告权限 -->
              <button
                @click="toggleViewReport"
                :disabled="togglingViewReport"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm bg-purple-50 hover:bg-purple-100 text-purple-700 rounded-lg transition-colors disabled:opacity-50"
              >
                <Loader2 v-if="togglingViewReport" class="h-4 w-4 animate-spin" />
                <EyeOff v-else-if="cardData?.view_report" class="h-4 w-4" />
                <Eye v-else class="h-4 w-4" />
                {{ cardData?.view_report ? '关闭查看报告' : '开启查看报告' }}
              </button>

              <!-- 查看报告 -->
              <button
                v-if="cardData?.report_finish ?? false"
                @click="handleViewReport"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm bg-orange-50 hover:bg-orange-100 text-green-600 rounded-lg transition-colors"
              >
                <KeyRound class="h-4 w-4" />
                查看报告
              </button>
            </div>
          </div>
        </div>

        <!-- 右侧：受测者资料 -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
          <div class="px-6 py-4 border-b border-slate-200 bg-slate-50">
            <h2 class="text-lg font-semibold text-slate-800">受测者资料</h2>
          </div>
          <div class="p-6">
            <div v-if="getUserInfoList().length > 0" class="space-y-4">
              <div
                v-for="item in getUserInfoList()"
                :key="item.key"
                class="grid grid-cols-3 gap-4"
              >
                <div class="text-sm text-slate-500">{{ item.label }}</div>
                <div class="col-span-2 text-sm text-slate-900">{{ item.value }}</div>
              </div>
            </div>
            <div v-else class="text-center py-12 text-slate-400">
              <p>暂无受测者资料</p>
            </div>
          </div>
        </div>

        <!-- 兑换记录（如果有） -->
        <div v-if="cardData?.exchange_log && cardData?.exchange_log.length > 0" class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
          <div class="px-6 py-4 border-b border-slate-200 bg-slate-50">
            <h2 class="text-lg font-semibold text-slate-800">兑换记录</h2>
          </div>
          <div class="p-6">
            <div class="space-y-4">
              <div
                v-for="(log, index) in cardData?.exchange_log"
                :key="index"
                class="p-4 bg-slate-50 rounded-lg border border-slate-200"
              >
                <div v-for="(value, key) in log" :key="key" class="grid grid-cols-4 gap-2 py-1">
                  <div class="text-sm text-slate-500">{{ key }}</div>
                  <div class="col-span-3 text-sm text-slate-900">{{ value }}</div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- 消息提示 -->
      <div v-if="message" class="fixed bottom-4 right-4 px-4 py-2 rounded-lg shadow-lg text-sm font-medium transition-colors" :class="{
        'bg-green-100 text-green-800': messageType === 'success',
        'bg-red-100 text-red-800': messageType === 'error',
      }">
        {{ message }}
      </div>
    </div>

    <!-- 修改备注弹窗 -->
    <div v-show="showNoteModal" class="fixed inset-0 bg-black/50 bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white rounded-xl shadow-xl max-w-md w-full mx-4 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200">
          <h3 class="text-lg font-semibold text-slate-800">修改备注</h3>
        </div>
        <div class="p-6">
            <textarea
              v-model="editingNote"
              placeholder="请输入备注信息"
              rows="4"
              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none resize-none"
              maxlength="522"
            ></textarea>
          <div class="text-xs text-slate-400 text-right mt-1">{{ editingNote.length }}/522</div>
        </div>
        <div class="px-6 py-4 bg-slate-50 flex justify-end gap-3">
          <button
            @click="closeNoteModal"
            class="px-4 py-2 text-slate-600 hover:text-slate-800 transition-colors"
          >
            取消
          </button>
          <button
            @click="saveNote"
            :disabled="noteSaving"
            class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 disabled:bg-blue-400 text-white rounded-lg transition-colors"
          >
            <Loader2 v-if="noteSaving" class="h-4 w-4 animate-spin" />
            保存
          </button>
        </div>
      </div>
    </div>

    <!-- 重置密码确认弹窗 -->
    <div v-show="showResetPasswordConfirm" class="fixed inset-0 bg-black/50 bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white rounded-xl shadow-xl max-w-sm w-full mx-4 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200">
          <h3 class="text-lg font-semibold text-slate-800">确认重置密码</h3>
        </div>
        <div class="p-6">
          <p class="text-slate-600">是否重置密码？</p>
          <p class="text-sm text-slate-400 mt-2">重置后将生成新的 6 位数字密码</p>
        </div>
        <div class="px-6 py-4 bg-slate-50 flex justify-end gap-3">
          <button
            @click="closeResetPasswordConfirm"
            class="px-4 py-2 text-slate-600 hover:text-slate-800 transition-colors"
          >
            否
          </button>
          <button
            @click="confirmResetPassword"
            :disabled="resettingPassword"
            class="inline-flex items-center gap-2 px-4 py-2 bg-orange-600 hover:bg-orange-700 disabled:bg-orange-400 text-white rounded-lg transition-colors"
          >
            <Loader2 v-if="resettingPassword" class="h-4 w-4 animate-spin" />
            是
          </button>
        </div>
      </div>
    </div>

  </div>
</template>
