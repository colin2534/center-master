<template>
  <div class="font-sans text-slate-900 md:p-10">
    <div class="mx-auto max-w-2xl">
      <button
        @click="goBack"
        class="mb-8 flex items-center gap-2 text-sm font-bold text-slate-400 transition-all hover:text-blue-600"
      >
        <span>←</span> 返回工作流中心
      </button>

      <div
        class="rounded-[3rem] border border-gray-50 bg-white p-10 shadow-[0_30px_80px_rgba(0,0,0,0.04)]"
      >
        <!-- 头部 -->
        <div class="mb-10 text-center">
          <div
            class="mx-auto mb-6 flex h-20 w-20 items-center justify-center rounded-3xl bg-gradient-to-br from-blue-500 to-indigo-600 text-4xl text-white shadow-xl"
          >
            ⚡
          </div>
          <h2 class="text-2xl font-black text-slate-900">算力积分充值</h2>
          <p class="mt-2 text-sm font-medium text-slate-500">
            充值后可用于 AI 工作流任务消耗
          </p>
        </div>

        <!-- 充值比例说明 -->
        <div
          class="mb-8 rounded-2xl bg-gradient-to-r from-blue-50 to-indigo-50 p-6 text-center"
        >
          <p class="text-sm font-bold text-slate-600">当前充值比例</p>
          <div class="mt-3 flex items-center justify-center gap-2">
            <span class="text-3xl font-black text-blue-600">1</span>
            <span class="text-lg font-bold text-slate-500">元</span>
            <span class="mx-2 text-slate-400">=</span>
            <span class="text-3xl font-black text-indigo-600">{{
              exchangeRate
            }}</span>
            <span class="text-lg font-bold text-slate-500">算力积分</span>
          </div>
        </div>

        <!-- 充值表单 -->
        <div class="space-y-6">
          <div>
            <label class="mb-3 block text-sm font-bold text-slate-700">
              充值金额（元）
              <span class="text-red-500">*</span>
            </label>
            <div class="relative">
              <span
                class="absolute top-1/2 left-5 -translate-y-1/2 text-lg font-bold text-slate-500"
                >¥</span
              >
              <input
                type="number"
                v-model="inputAmount"
                @input="calculatePoints"
                class="w-full rounded-2xl border border-gray-200 bg-white py-5 pr-4 pl-10 text-lg font-bold text-slate-900 transition-all outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10"
                placeholder="请输入充值金额"
                min="1"
                step="1"
              />
            </div>
            <p class="mt-2 text-xs text-slate-500">最小充值金额 1 元</p>
          </div>

          <!-- 预计获得积分 -->
          <div
            class="rounded-2xl border-2 border-dashed border-blue-200 bg-blue-50/50 p-6 text-center"
          >
            <p class="text-sm font-bold text-slate-600">预计获得算力积分</p>
            <div class="mt-2 flex items-center justify-center gap-2">
              <span class="text-4xl font-black text-blue-600">{{
                calculatedPoints
              }}</span>
              <span class="text-lg font-bold text-slate-500">积分</span>
            </div>
          </div>

          <!-- 快捷金额按钮 -->
          <div>
            <p class="mb-3 text-sm font-bold text-slate-700">快捷充值</p>
            <div class="grid grid-cols-3 gap-3">
              <button
                v-for="amount in quickAmounts"
                :key="amount"
                @click="selectQuickAmount(amount)"
                class="rounded-xl border border-gray-200 bg-white py-4 text-sm font-bold text-slate-700 transition-all hover:border-blue-500 hover:bg-blue-50 hover:text-blue-600 active:scale-95"
              >
                ¥{{ amount }}
                <span class="ml-1 text-xs text-slate-400"
                  >={{ amount * exchangeRate }}积分</span
                >
              </button>
            </div>
          </div>

          <!-- 提交按钮 -->
          <button
            @click="handleRecharge"
            :disabled="!canSubmit || submitting"
            :class="[
              'mt-4 w-full rounded-2xl py-5 text-lg font-bold text-white shadow-xl transition-all active:scale-95',
              canSubmit && !submitting
                ? 'bg-[#2D5CFE] shadow-blue-100 hover:bg-blue-600'
                : 'cursor-not-allowed bg-slate-300',
            ]"
          >
            <span v-if="submitting">处理中...</span>
            <span v-else>立即充值</span>
          </button>
        </div>

        <!-- 错误提示 -->
        <div
          v-if="error"
          class="mt-6 flex items-center gap-3 rounded-2xl border border-red-100 bg-red-50 p-5 text-sm font-bold text-red-600"
        >
          <span>⚠️</span> {{ error }}
        </div>
      </div>
    </div>
  </div>
</template>

<script lang="ts">
export default {
  name: 'AiWorkflowRecharge',
  data() {
    return {
      exchangeRate: 1000, // 充值比例，从配置读取
      inputAmount: '',
      calculatedPoints: 0,
      quickAmounts: [10, 50, 100],
      submitting: false,
      error: null as string | null,
    };
  },
  computed: {
    canSubmit() {
      const amount = parseFloat(this.inputAmount);
      return !isNaN(amount) && amount >= 0.01 && !this.submitting;
    },
  },
  mounted() {
    this.loadExchangeRate();
  },
  methods: {
    // 加载充值比例
    loadExchangeRate() {
      // 从工作流配置中获取充值比例
      this.$api.Request(
        { url: '/user/ai/workflow/config', method: 'GET' },
        (res) => {
          if (res.code === 200 && res.data?.workflow?.exchange_rate) {
            this.exchangeRate = res.data.workflow.exchange_rate;
            // 重新计算积分
            if (this.inputAmount) {
              this.calculatePoints();
            }
          }
        },
        () => {},
      );
    },
    // 计算积分
    calculatePoints() {
      const amount = parseFloat(this.inputAmount);
      if (!isNaN(amount) && amount >= 0) {
        this.calculatedPoints = Math.floor(amount * this.exchangeRate);
      } else {
        this.calculatedPoints = 0;
      }
    },
    // 选择快捷金额
    selectQuickAmount(amount) {
      this.inputAmount = amount.toString();
      this.calculatePoints();
    },
    // 返回上一页
    goBack() {
      // 如果当前路由有 query 参数，回到不带参数的路由
      if (this.$route.query.type) {
        this.$router.push({ path: '/ai/workflow' });
      } else {
        // 否则返回列表页
        this.$router.push({ path: '/ai/workflow' });
      }
    },
    // 处理充值
    handleRecharge() {
      if (!this.canSubmit) return;

      const amount = parseFloat(this.inputAmount);
      if (isNaN(amount)) {
        this.error = '请输入有效的充值金额';
        return;
      }
      if (amount < 1) {
        this.error = '最小充值金额1元';
        return;
      }

      this.submitting = true;
      this.error = null;

      this.$api.Request(
        {
          url: '/user/ai/workflow/recharge',
          method: 'POST',
          data: { amount: amount },
        },
        (res) => {
          this.submitting = false;
          if (res.code === 200) {
            location.href = `/order#/pay?order_id=${res.data.order_id}&to_path=${encodeURIComponent(location.href)}`;
          } else {
            this.error = res.msg || '订单创建失败，请稍后重试';
          }
        },
        () => {
          this.submitting = false;
          this.error = '网络连接失败，请稍后重试';
        },
      );
    },
  },
};
</script>
