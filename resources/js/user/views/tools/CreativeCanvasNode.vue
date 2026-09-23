<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { Handle, Position } from '@vue-flow/core';
import { Image, Video, Type, Music, Sparkles, ScrollText, Clapperboard } from 'lucide-vue-next';
import { nodeLabels } from '../../lib/creative-canvas.mjs';
const props = defineProps<{ data: any; selected?: boolean }>();
const icons: Record<string, any> = { directorConsole: Clapperboard, storyScript: ScrollText, text: Type, image: Image, video: Video, audio: Music, imageGen: Sparkles, videoGen: Video, upscaleGen: Sparkles };
const editingTitle = ref(false), draftTitle = ref(''), titleInput = ref<HTMLInputElement | null>(null);
async function beginTitleEdit() {
  draftTitle.value = props.data.title || nodeLabels[props.data.kind]; editingTitle.value = true;
  await nextTick(); titleInput.value?.focus(); titleInput.value?.select();
}
function commitTitleEdit() { if (editingTitle.value) props.data.title = draftTitle.value.trim() || nodeLabels[props.data.kind]; editingTitle.value = false; }
function cancelTitleEdit() { editingTitle.value = false; }
</script>

<template>
  <article class="creative-node" :class="{ chosen: selected }">
    <Handle type="target" :position="Position.Left" />
    <header><component :is="icons[data.kind]" :size="15" /><input v-if="editingTitle" ref="titleInput" v-model="draftTitle" class="node-title-input nodrag nopan nowheel" maxlength="120" @keydown.enter.prevent="commitTitleEdit" @keydown.esc.prevent="cancelTitleEdit" @blur="commitTitleEdit" /><strong v-else title="双击重命名" @dblclick.stop="beginTitleEdit">{{ data.title || nodeLabels[data.kind] }}</strong></header>
    <div class="node-body">
      <img v-if="data.kind === 'image' && data.url" :src="data.url" alt="参考图片" draggable="false" />
      <video v-else-if="data.kind === 'video' && data.url" :src="data.url" controls preload="metadata" class="nodrag nopan" />
      <audio v-else-if="data.kind === 'audio' && data.url" :src="data.url" controls preload="metadata" class="nodrag nopan" />
      <p v-else-if="data.kind === 'storyScript'">{{ data.storyPlan?.script || '输入故事，确认镜头、准备资产、合成 Seedance 提示词' }}</p>
      <div v-else-if="data.kind === 'directorConsole'" class="director-summary"><strong>{{ data.directorPlan?.projectName || '未命名视频项目' }}</strong><span>当前：{{ data.directorPlan?.stage || '脚本与规格' }}</span><span>{{ data.directorPlan?.assets?.length || 0 }} 项资产 · {{ data.directorPlan?.shots?.length || 0 }} 个镜头</span><span>目标：{{ data.directorPlan?.promptTarget === 'h3' ? 'MiniMax H3' : 'Seedance' }}</span></div>
      <p v-else-if="data.text">{{ data.text }}</p>
      <div v-else class="node-empty"><component :is="icons[data.kind]" :size="28" /><span>{{ data.kind === 'upscaleGen' ? '连接一个视频，选中后超分至2K' : ['imageGen', 'videoGen'].includes(data.kind) ? '连接素材，选中后配置生成' : '选中后编辑或上传素材' }}</span></div>
    </div>
    <footer><span>{{ data.role || nodeLabels[data.kind] }}</span><span>{{ data.status || '待使用' }}</span></footer>
    <Handle type="source" :position="Position.Right" />
  </article>
</template>

<style scoped>
.creative-node{position:relative;width:340px;border:1px solid #45413e;border-radius:20px;background:#292624;color:#ddd8d2;overflow:visible;box-shadow:0 4px 18px #0001}.chosen{border-color:#3184ff;box-shadow:0 0 0 1px #3184ff}header{position:absolute;top:-27px;left:12px;right:0;display:flex;gap:6px;align-items:center;color:#bdb8b1}header strong{font-size:12px;font-weight:400;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}header svg{display:none}.node-body{min-height:235px;display:flex;align-items:center;justify-content:center;padding:12px;overflow:hidden;border-radius:20px}.node-body img,.node-body video{width:100%;max-height:320px;object-fit:contain;border-radius:12px}.node-body audio{width:100%}p{font-size:13px;line-height:1.7;white-space:pre-wrap;overflow:hidden;display:-webkit-box;-webkit-line-clamp:8;-webkit-box-orient:vertical;overflow-wrap:anywhere;width:100%;padding:8px}.node-empty{display:flex;flex-direction:column;align-items:center;gap:16px;color:#827c74;font-size:12px}.node-empty svg{width:55px;height:55px;padding:15px;border-radius:18px;background:#39352f;color:#797368}footer{position:absolute;bottom:-24px;left:10px;right:10px;display:flex;justify-content:space-between;font-size:10px;color:#8f8980;gap:8px}footer span{max-width:60%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}:deep(.vue-flow__handle){width:11px;height:11px;background:#292624;border:2px solid #cdc6bd}
.node-title-input{width:260px;border:1px solid #5b91e8;border-radius:6px;background:#211f1d;color:#eee9e2;font-size:12px;padding:3px 6px;outline:none}header strong{cursor:text}
.director-summary{width:100%;display:flex;flex-direction:column;gap:12px;padding:20px;color:#aaa39b}.director-summary strong{font-size:18px;color:#eee9e2}.director-summary span{font-size:12px}
</style>
