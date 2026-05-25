<template>
  <div class="cleaning-output-container animate-in fade-in slide-in-from-bottom-10 duration-700">

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-start">

      <div class="lg:col-span-7 xl:col-span-8">
        <div class="section-badge bg-blue-600">
          <Globe :size="16" /> 提炼完成 · 您的全景画像 (Panorama)
        </div>
        <div class="panorama-card mt-6">
          <div class="card-glow"></div>
          <div class="panorama-content">
            <p class="text-slate-700 leading-[2.2] text-lg font-medium whitespace-pre-wrap">
              {{ parsedResult.panorama }}
            </p>
          </div>
        </div>
      </div>

      <div class="lg:col-span-5 xl:col-span-4">
        <div class="section-badge bg-fuchsia-600">
          <Zap :size="16" /> 裂变成功 · 三大核心母题 (Motifs)
        </div>

        <div class="flex flex-col gap-6 mt-6">

          <div class="motif-card">
            <div class="motif-header">
              <span class="index">01</span>
              <span class="tag">痛点靶向视角</span>
            </div>
            <div class="motif-body">
              {{ parsedResult.motifs1 }}
            </div>
          </div>

          <div class="motif-card">
            <div class="motif-header">
              <span class="index">02</span>
              <span class="tag">成长与价值视角</span>
            </div>
            <div class="motif-body">
              {{ parsedResult.motifs2 }}
            </div>
          </div>

          <div class="motif-card">
            <div class="motif-header">
              <span class="index">03</span>
              <span class="tag">情感共鸣视角</span>
            </div>
            <div class="motif-body">
              {{ parsedResult.motifs3 }}
            </div>
          </div>

        </div>
      </div>

    </div>

    <div class="flex justify-center mt-16 opacity-30">
      <div class="flex items-center gap-2 text-[10px] font-bold text-slate-400 uppercase tracking-[0.2em]">
        <Sparkles :size="12" /> AI Structured Knowledge Asset
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { Globe, Zap, Sparkles } from 'lucide-vue-next';

const props = defineProps({
  data: { type: Object, default: () => ({}) }
});

// 解析逻辑保持不变，确保数据精准脱壳
const parsedResult = computed(() => {
  try {
    const rawOutput = props.data?.output || '';
    let step1 = typeof rawOutput === 'string' ? JSON.parse(rawOutput) : rawOutput;

    let step2 = step1.Output;
    if (typeof step2 === 'string') {
      step2 = JSON.parse(step2);
    }

    return {
      panorama: step2.panorama || '未生成全景信息',
      motifs1: step2.motifs1 || '未生成母题1',
      motifs2: step2.motifs2 || '未生成母题2',
      motifs3: step2.motifs3 || '未生成母题3'
    };
  } catch (e) {
    return { panorama: '数据解析异常', motifs1: '', motifs2: '', motifs3: '' };
  }
});
</script>

<style scoped>
.cleaning-output-container {
  max-width: 1400px; /* 稍微放宽了最大宽度，让左右布局更舒展 */
  margin: 0 auto;
  padding: 40px 0;
}

.section-badge {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 6px 16px;
  border-radius: 12px;
  color: white;
  font-size: 11px;
  font-weight: 900;
  letter-spacing: 0.05em;
  /* 移除了原本的 margin-bottom，交由外层容器的 mt 控制 */
}

/* 全景卡片：去掉了 Footer，增加了呼吸感 */
.panorama-card {
  background: white;
  border: 1px solid #f1f5f9;
  border-radius: 3rem;
  padding: 50px;
  position: relative;
  overflow: hidden;
  box-shadow: 0 25px 60px -15px rgba(0,0,0,0.04);
  height: 100%; /* 允许它在网格中自然伸展 */
}

.card-glow {
  position: absolute;
  top: -100px;
  right: -100px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle, rgba(37, 99, 235, 0.04) 0%, transparent 70%);
}

/* 母题卡片：去掉了 Footer 和 Hover 时的复制暗示 */
.motif-card {
  background: white;
  border: 1px solid #f8fafc;
  border-radius: 2.5rem;
  padding: 35px;
  display: flex;
  flex-direction: column;
  transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
  box-shadow: 0 10px 30px -5px rgba(0,0,0,0.02);
}

.motif-card:hover {
  transform: translateY(-5px);
  box-shadow: 0 30px 50px -10px rgba(192, 38, 211, 0.06);
  border-color: #f1f5f9;
}

.motif-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 24px;
}

.index { font-family: ui-monospace, monospace; font-size: 28px; font-weight: 900; color: #f1f5f9; }
.tag { font-size: 10px; font-weight: 900; color: #c026d3; background: #fdf4ff; padding: 4px 10px; border-radius: 8px; }

.motif-body {
  font-size: 15px;
  line-height: 2;
  color: #475569;
  font-weight: 500;
}

/* 入场动画 */
.animate-in { animation: slideUp 0.8s cubic-bezier(0.16, 1, 0.3, 1); }
@keyframes slideUp {
  from { transform: translateY(30px); opacity: 0; }
  to { transform: translateY(0); opacity: 1; }
}
</style>
