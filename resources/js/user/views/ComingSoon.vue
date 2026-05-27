<script setup lang="ts">
import { ArrowLeft, Clock3, Sparkles } from 'lucide-vue-next';
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';

const route = useRoute();
const router = useRouter();

const title = computed(() => String(route.meta.title || '即将上线'));
const description = computed(() => String(route.meta.description || '这个功能已经预留入口，后续会接入完整能力。'));
</script>

<template>
  <div class="mx-auto flex min-h-[70vh] max-w-3xl items-center px-4 py-10 sm:px-6 lg:px-8">
    <section class="w-full rounded-3xl border border-slate-100 bg-white p-6 text-center shadow-sm sm:p-10">
      <div class="mx-auto flex h-20 w-20 items-center justify-center rounded-3xl bg-cyan-50 text-cyan-600">
        <Clock3 :size="38" />
      </div>
      <div class="mt-6 inline-flex items-center gap-2 rounded-full bg-slate-100 px-4 py-2 text-xs font-bold text-slate-500">
        <Sparkles :size="14" /> 即将上线
      </div>
      <h1 class="mt-5 text-2xl font-black text-slate-900 sm:text-3xl">{{ title }}</h1>
      <p class="mx-auto mt-3 max-w-xl text-sm leading-7 text-slate-500 sm:text-base">{{ description }}</p>
      <button
        class="mt-8 inline-flex items-center justify-center gap-2 rounded-2xl bg-slate-950 px-5 py-3 text-sm font-bold text-white transition hover:bg-slate-800"
        @click="router.back()"
      >
        <ArrowLeft :size="18" /> 返回上一页
      </button>
    </section>
  </div>
</template>
