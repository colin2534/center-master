<template>
  <div class="cleaning-output-container animate-in">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-start">
      <div class="lg:col-span-7 xl:col-span-8">
        <div class="section-badge bg-blue-600">
          <Globe :size="16" /> 提炼完成 · 产品全景信息
        </div>
        <div class="panorama-card mt-6">
          <div class="card-glow"></div>
          <div class="panorama-content">
            <p class="text-slate-700 leading-[2.1] text-base md:text-lg font-medium whitespace-pre-wrap">
              {{ parsedResult.panorama }}
            </p>
          </div>
        </div>
      </div>

      <div class="lg:col-span-5 xl:col-span-4">
        <div class="section-badge bg-fuchsia-600">
          <Zap :size="16" /> 裂变完成 · 三个内容母题
        </div>

        <div class="flex flex-col gap-6 mt-6">
          <div v-for="(motif, index) in parsedResult.motifs" :key="index" class="motif-card">
            <div class="motif-header">
              <span class="index">{{ String(index + 1).padStart(2, '0') }}</span>
              <span class="tag">{{ motifLabels[index] }}</span>
            </div>
            <div class="motif-body whitespace-pre-wrap">
              {{ motif }}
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
  data: { type: [Object, String, Array], default: null },
});

const motifLabels = ['痛点切入', '价值主张', '信任背书'];

const tryParseJson = (value) => {
  if (typeof value !== 'string') return value;
  const text = value.trim();
  if (!text) return value;
  if (!['{', '[', '"'].includes(text[0])) return value;

  try {
    return JSON.parse(text);
  } catch (e) {
    return value;
  }
};

const asText = (value, fallback = '') => {
  const parsed = tryParseJson(value);
  if (parsed === null || parsed === undefined || parsed === '') return fallback;
  if (typeof parsed === 'string') return parsed;
  if (Array.isArray(parsed)) return parsed.map(item => asText(item)).filter(Boolean).join('\n');
  if (typeof parsed === 'object') return JSON.stringify(parsed, null, 2);
  return String(parsed);
};

const findStructuredPayload = (source) => {
  let current = source;

  for (let i = 0; i < 8; i += 1) {
    current = tryParseJson(current);

    if (Array.isArray(current)) {
      current = current[0] ?? {};
      continue;
    }

    if (!current || typeof current !== 'object') {
      break;
    }

    if (
      current.panorama ||
      current.motifs ||
      current.motif ||
      current.motifs1 ||
      current.motifs2 ||
      current.motifs3
    ) {
      return current;
    }

    const nextKey = [
      'output',
      'Output',
      'output_data',
      'data',
      'result',
      'results',
      'content',
      'message',
    ].find(key => current[key] !== undefined && current[key] !== null);

    if (!nextKey) {
      return current;
    }

    current = current[nextKey];
  }

  return {};
};

const parsedResult = computed(() => {
  const payload = findStructuredPayload(props.data);
  const motifsSource = Array.isArray(payload.motifs)
    ? payload.motifs
    : [payload.motifs, payload.motifs1, payload.motifs2, payload.motifs3].filter(Boolean);

  if (!motifsSource.length && payload.motif) {
    motifsSource.push(payload.motif);
  }

  const motifs = [0, 1, 2].map((index) => (
    asText(motifsSource[index], `未生成母题 ${index + 1}`)
  ));

  return {
    panorama: asText(payload.panorama, '未生成全景信息'),
    motifs,
  };
});
</script>

<style scoped>
.cleaning-output-container {
  max-width: 1400px;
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
}

.panorama-card {
  background: white;
  border: 1px solid #f1f5f9;
  border-radius: 32px;
  padding: 42px;
  position: relative;
  overflow: hidden;
  box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.04);
}

.card-glow {
  position: absolute;
  top: -100px;
  right: -100px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle, rgba(37, 99, 235, 0.05) 0%, transparent 70%);
}

.panorama-content {
  position: relative;
}

.motif-card {
  background: white;
  border: 1px solid #f8fafc;
  border-radius: 28px;
  padding: 30px;
  display: flex;
  flex-direction: column;
  transition: all 0.3s ease;
  box-shadow: 0 10px 30px -5px rgba(0, 0, 0, 0.02);
}

.motif-card:hover {
  transform: translateY(-3px);
  box-shadow: 0 24px 42px -10px rgba(192, 38, 211, 0.06);
  border-color: #f1f5f9;
}

.motif-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
}

.index {
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 26px;
  font-weight: 900;
  color: #e2e8f0;
}

.tag {
  font-size: 10px;
  font-weight: 900;
  color: #c026d3;
  background: #fdf4ff;
  padding: 4px 10px;
  border-radius: 8px;
}

.motif-body {
  font-size: 15px;
  line-height: 1.9;
  color: #475569;
  font-weight: 500;
}

.animate-in {
  animation: slideUp 0.8s cubic-bezier(0.16, 1, 0.3, 1);
}

@keyframes slideUp {
  from { transform: translateY(30px); opacity: 0; }
  to { transform: translateY(0); opacity: 1; }
}
</style>
