<script setup lang="ts">
import { Bot, BookOpen, ArrowRight, CheckCircle2 } from 'lucide-vue-next';

const agents = [
  {
    id: 'narrated-storybook',
    name: '旁白绘本智能体',
    description: '从完整脚本逐步生成统一风格资产、旁白分镜、音频时长和 H3 多参考生视频提示词。',
    tags: ['旁白绘本', 'H3 多参考', '创作画布'],
    route: '/ai/agents/narrated-storybook',
    status: '已上架',
  },
];
</script>

<template>
  <main class="agents-page">
    <header>
      <div>
        <h1><Bot :size="28" /> 智能体</h1>
        <p>选择一个智能体进入专属工作流程。后续新增智能体会继续在这里上架。</p>
      </div>
    </header>

    <section class="agent-grid" aria-label="智能体列表">
      <article v-for="agent in agents" :key="agent.id" class="agent-card">
        <div class="agent-icon"><BookOpen :size="28" /></div>
        <div class="agent-content">
          <div class="agent-title">
            <h2>{{ agent.name }}</h2>
            <span><CheckCircle2 :size="14" />{{ agent.status }}</span>
          </div>
          <p>{{ agent.description }}</p>
          <div class="tags"><em v-for="tag in agent.tags" :key="tag">{{ tag }}</em></div>
        </div>
        <router-link :to="agent.route">进入智能体 <ArrowRight :size="16" /></router-link>
      </article>
    </section>
  </main>
</template>

<style scoped>
.agents-page{max-width:1180px;margin:auto;padding:28px;color:#102a31}.agents-page header{margin-bottom:24px}h1{display:flex;align-items:center;gap:10px;margin:0;font-size:28px}header p,.agent-content p{color:#60767b;line-height:1.7}.agent-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(330px,1fr));gap:18px}.agent-card{display:grid;grid-template-columns:56px 1fr;gap:16px;border:1px solid #d2e1e3;border-radius:12px;background:#fbfdfd;padding:22px;box-shadow:0 8px 28px rgba(29,69,76,.06)}.agent-icon{display:flex;align-items:center;justify-content:center;width:52px;height:52px;border-radius:12px;background:#e2f2f3;color:#087f8c}.agent-title{display:flex;align-items:center;justify-content:space-between;gap:12px}.agent-title h2{margin:0;font-size:18px}.agent-title span{display:inline-flex;align-items:center;gap:4px;color:#15805d;font-size:12px;white-space:nowrap}.tags{display:flex;flex-wrap:wrap;gap:7px;margin-top:14px}.tags em{border-radius:999px;background:#eef5f6;padding:5px 9px;color:#567076;font-size:12px;font-style:normal}.agent-card>a{grid-column:2;display:inline-flex;align-items:center;justify-content:center;gap:7px;width:max-content;border-radius:7px;background:#087f8c;padding:10px 15px;color:white;text-decoration:none;font-weight:600}@media(max-width:760px){.agents-page{padding:84px 12px 100px}.agent-grid{grid-template-columns:1fr}.agent-card{grid-template-columns:48px 1fr;padding:16px}.agent-icon{width:44px;height:44px}}
</style>
