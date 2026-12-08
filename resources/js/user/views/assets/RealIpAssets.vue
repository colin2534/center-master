<script setup lang="ts">
import { ArrowLeft, UserRound, Clock3 } from 'lucide-vue-next';
import { useRouter } from 'vue-router';
const router = useRouter();
</script>

<template>
  <main class="real-ip">
    <header class="page-heading"><div><p class="breadcrumb">资产知识库 / 真人 IP 资产</p><h1>真人 IP 资产</h1><p class="description">集中整理人物定位、经历、表达风格和案例素材。</p></div><span class="status"><Clock3 :size="14" /> 即将上线</span></header>
    <section class="placeholder"><div class="icon"><UserRound :size="24" /></div><div><h2>真人 IP 资产正在准备中</h2><p>当前保留入口，人物定位、人设、经历、表达风格和案例素材等功能将在后续接入。</p><button @click="router.back()"><ArrowLeft :size="16" />返回上一页</button></div></section>
  </main>
</template>

<style scoped>
.real-ip{padding:26px 28px;color:#191a24}.page-heading{display:flex;justify-content:space-between;align-items:center;gap:16px;border-bottom:1px solid #dcdce3;padding-bottom:20px}.breadcrumb{font-size:12px;color:#b91850;font-weight:600}.page-heading h1{font-size:25px;font-weight:750;margin:6px 0}.description{font-size:13px;color:#555765}.status{display:inline-flex;align-items:center;gap:5px;background:#fce7ef;color:#af164c;border:1px solid #f0bdcf;padding:5px 9px;border-radius:5px;font-size:12px;font-weight:600;white-space:nowrap}.placeholder{display:flex;gap:16px;margin-top:20px;padding:24px;background:#fff;border:1px solid #d9d9e0;border-radius:8px;box-shadow:0 1px 3px rgb(20 20 40 / 7%)}.icon{display:grid;place-items:center;width:44px;height:44px;flex-shrink:0;border-radius:8px;background:#fce7ef;color:#c41955}.placeholder h2{font-size:16px;font-weight:700}.placeholder p{margin-top:8px;color:#555765;line-height:1.7;font-size:13px}.placeholder button{display:inline-flex;align-items:center;gap:6px;margin-top:16px;color:#b91850;font-size:13px;font-weight:600}.placeholder button:focus-visible{outline:2px solid #25F4EE;outline-offset:3px}@media(max-width:700px){.real-ip{padding:18px 16px}.page-heading{align-items:flex-start;flex-direction:column}.placeholder{padding:18px}}
</style>
