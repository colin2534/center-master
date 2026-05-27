<script setup lang="ts">
import { CreditCard, Settings, User, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { Account } from '@/user/account';

const router = useRouter();
const balance = computed(() => Number(Account.info.wallet?.workflow_points || 0));
</script>

<template>
  <div class="mx-auto max-w-5xl space-y-6 px-4 py-4 sm:px-6 lg:px-8 lg:py-8">
    <header>
      <p class="text-sm font-bold text-cyan-600">系统设置</p>
      <h1 class="mt-2 text-2xl font-black text-slate-900 sm:text-3xl">账号与算力设置</h1>
    </header>

    <section class="grid gap-4 sm:grid-cols-2">
      <div class="rounded-3xl border border-slate-100 bg-white p-6 shadow-sm">
        <div class="flex items-center gap-3">
          <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-cyan-50 text-cyan-600">
            <User :size="24" />
          </div>
          <div>
            <div class="font-black text-slate-900">{{ Account.info.nick_name || '未命名用户' }}</div>
            <div class="text-sm text-slate-500">{{ Account.info.phone || '未绑定手机号' }}</div>
          </div>
        </div>
      </div>

      <div class="rounded-3xl border border-slate-100 bg-white p-6 shadow-sm">
        <div class="flex items-center justify-between gap-4">
          <div>
            <div class="flex items-center gap-2 text-sm font-bold text-slate-500">
              <Wallet :size="16" /> 当前算力余额
            </div>
            <div class="mt-2 text-3xl font-black text-slate-900">{{ balance.toLocaleString() }}</div>
          </div>
          <button
            class="inline-flex items-center gap-2 rounded-2xl bg-cyan-600 px-4 py-3 text-sm font-bold text-white transition hover:bg-cyan-700"
            @click="router.push('/ai/workflow/recharge')"
          >
            <CreditCard :size="18" /> 充值
          </button>
        </div>
      </div>
    </section>

    <section class="rounded-3xl border border-slate-100 bg-white p-6 shadow-sm">
      <div class="flex items-center gap-3">
        <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-700">
          <Settings :size="24" />
        </div>
        <div>
          <h2 class="font-black text-slate-900">鲸贝 AI 服务配置</h2>
          <p class="mt-1 text-sm text-slate-500">这里先保留设置入口，后续开放密钥、模型和默认参数配置。</p>
        </div>
      </div>
    </section>
  </div>
</template>
