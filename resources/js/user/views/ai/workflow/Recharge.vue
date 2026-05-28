<template>
  <div class="font-sans text-slate-900 md:p-10">
    <div class="mx-auto max-w-2xl">
      <button
        @click="goBack"
        class="mb-8 flex items-center gap-2 text-sm font-bold text-slate-400 transition-all hover:text-blue-600"
      >
        <span>&larr;</span> 返回工作台
      </button>

      <div class="rounded-[3rem] border border-gray-50 bg-white p-10 text-center shadow-[0_30px_80px_rgba(0,0,0,0.04)]">
        <div class="mx-auto mb-6 flex h-20 w-20 items-center justify-center rounded-3xl bg-blue-50 text-blue-600">
          <Wallet :size="40" />
        </div>

        <h2 class="text-2xl font-black text-slate-900">余额充值开通中</h2>
        <p class="mt-3 text-sm leading-7 text-slate-500">
          在线支付充值暂未开放。需要充值余额时，请联系微信
          <span class="font-black text-slate-900">colin2534</span>
          进行人工充值。
        </p>

        <div class="mt-8 rounded-2xl border border-blue-100 bg-blue-50 p-6 text-left">
          <div class="text-sm font-black text-slate-900">当前处理方式</div>
          <div class="mt-3 space-y-2 text-sm leading-7 text-slate-600">
            <p>1. 添加微信：colin2534</p>
            <p>2. 说明要充值的平台账号手机号</p>
            <p>3. 管理员在后台用户列表为你人工充值余额</p>
          </div>
        </div>

        <button
          class="mt-8 w-full rounded-2xl bg-slate-950 px-5 py-4 text-sm font-bold text-white transition hover:bg-slate-800"
          @click="goBack"
        >
          返回继续使用
        </button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { Wallet } from 'lucide-vue-next';
import { useRouter } from 'vue-router';

const router = useRouter();

const goBack = () => {
  if (history.length > 1) {
    router.back();
    return;
  }

  router.push('/');
};
</script>
