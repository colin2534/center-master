<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

const model = defineModel<string>({ required:true });
const items = ref<{model:string; label:string; is_default:boolean}[]>([]);
const current = computed(() => items.value.find(item => item.is_default));
const message = ref('读取图片模型…');
onMounted(async () => {
  try {
    const response = await fetch('/user/image-studio/models', {headers:{Accept:'application/json'},cache:'no-store'});
    if (!response.ok) throw new Error();
    items.value = (await response.json()).items;
    message.value = items.value.length ? '请选择图片模型' : '暂无可用图片模型';
  } catch {
    message.value = '使用后台默认模型';
  }
});
</script>
<template>
  <select v-model="model" aria-label="图片模型" style="max-width:100%;min-width:0">
    <option value="">{{ current ? current.label + ' · 默认' : message }}</option>
    <option v-for="item in items.filter(i=>!i.is_default)" :key="item.model" :value="item.model">{{ item.label }}</option>
  </select>
</template>
