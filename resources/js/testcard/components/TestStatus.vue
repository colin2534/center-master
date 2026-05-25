<script lang="ts">
import { defineComponent } from 'vue';

export default defineComponent({
  name: 'TestStatus',
  props: {
    goodsName: {
      type: String,
      default: '',
    },
    cardId: {
      type: Number,
      default: 0,
    },
    apiTestId: {
      type: Number,
      default: 0,
    },
    testFinish: {
      type: Boolean,
      default: false,
    },
    apiReportId: {
      type: Number,
      default: 0,
    },
    reportFinish: {
      type: Boolean,
      default: false,
    },
    viewReport: {
      type: Boolean,
      default: false,
    },
  },
  emits: ['start', 'continue', 'viewReport', 'refresh'],
  data() {
    return {
      refreshTimer: null as number | null,
    };
  },
  computed: {
    statusInfo(): { text: string; color: string } {
      // 1. 当 api_test_id 为 0 或 null 时，测评未开始
      if (!this.apiTestId) {
        return { text: '未开始', color: 'text-slate-600 bg-slate-50' };
      }
      // 2. 当 test_finish 等于 false 时，测评未完成
      if (!this.testFinish) {
        return { text: '进行中', color: 'text-orange-600 bg-orange-50' };
      }
      // 3. 当 api_report_id 为 0 或 null 时，视为测评未完成
      if (!this.apiReportId) {
        return { text: '待生成报告', color: 'text-orange-600 bg-orange-50' };
      }
      // 4. 当 report_finish 等于 false 时，报告生成中
      if (!this.reportFinish) {
        return { text: '报告生成中', color: 'text-blue-600 bg-blue-50' };
      }
      // 已完成
      return { text: '已完成', color: 'text-green-600 bg-green-50' };
    },
    statusText(): string {
      return this.statusInfo.text;
    },
    statusColor(): string {
      return this.statusInfo.color;
    },
    showStartButton(): boolean {
      return !this.apiTestId && this.cardId > 0;
    },
    showContinueButton(): 0 | boolean {
      return this.apiTestId && !this.testFinish;
    },
    showViewReportButton(): boolean {
      return this.reportFinish && this.viewReport;
    },
    showContactTip(): boolean {
      return this.reportFinish && !this.viewReport;
    },
    needsRefresh(): 0 | false | boolean {
      return this.apiReportId && !this.reportFinish;
    },
  },
  watch: {
    needsRefresh: {
      immediate: true,
      handler(needsRefresh: boolean) {
        if (needsRefresh) {
          this.startRefresh();
        } else {
          this.stopRefresh();
        }
      },
    },
  },
  beforeUnmount() {
    this.stopRefresh();
  },
  methods: {
    startRefresh() {
      if (this.refreshTimer) return;
      this.refreshTimer = window.setInterval(() => {
        this.$emit('refresh');
      }, 10000);
    },
    stopRefresh() {
      if (this.refreshTimer) {
        clearInterval(this.refreshTimer);
        this.refreshTimer = null;
      }
    },
    handleStart() {
      this.$emit('start');
    },
    handleContinue() {
      this.$emit('continue');
    },
    handleViewReport() {
      this.$emit('viewReport');
    },
  },
});
</script>

<template>
  <div class="space-y-6">
    <!-- 测评状态信息 -->
    <div class="space-y-3">
      <div class="flex items-center justify-between py-2">
        <span class="text-sm text-slate-500">测评名称</span>
        <span class="text-sm font-medium text-slate-800">{{ goodsName }}</span>
      </div>
      <div class="flex items-center justify-between py-2 border-t border-slate-100">
        <span class="text-sm text-slate-500">测评卡号</span>
        <span class="text-sm font-medium text-slate-800">{{ cardId }}</span>
      </div>
      <div class="flex items-center justify-between py-2 border-t border-slate-100">
        <span class="text-sm text-slate-500">测评状态</span>
        <span class="text-sm font-medium px-3 py-1 rounded-full" :class="statusColor">
          {{ statusText }}
        </span>
      </div>
    </div>

    <!-- 提示信息 -->
    <div v-if="showContactTip" class="p-4 bg-amber-50 border border-amber-200 rounded-lg">
      <p class="text-sm text-amber-800 text-center">
        如需查看测评报告，请联系你的发卡机构
      </p>
    </div>

    <!-- 操作按钮 -->
    <div class="flex flex-col space-y-3 pt-4">
      <button
        v-if="showStartButton"
        @click="handleStart"
        class="w-full py-2.5 px-4 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
      >
        开始测评
      </button>
      <button
        v-if="showContinueButton"
        @click="handleContinue"
        class="w-full py-2.5 px-4 bg-orange-600 hover:bg-orange-700 text-white font-medium rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-orange-500 focus:ring-offset-2"
      >
        继续测评
      </button>
      <button
        v-if="showViewReportButton"
        @click="handleViewReport"
        class="w-full py-2.5 px-4 bg-green-600 hover:bg-green-700 text-white font-medium rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2"
      >
        查看报告
      </button>
    </div>
  </div>
</template>

<style scoped>
/* 可以添加一些额外的样式 */
</style>
