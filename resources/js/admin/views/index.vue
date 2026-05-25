<script lang="ts">
import { defineComponent } from 'vue';

export default defineComponent({
  name: 'AdminIndex',
});
</script>

<template>
  <div class="space-y-6">
    <h1 class="text-2xl font-bold text-gray-800">欢迎使用管理后台</h1>
    <div class="bg-white rounded-xl p-6 shadow-sm">
      <p class="text-gray-600">
        这是一个占位页面。请从左侧导航栏选择功能模块。
      </p>
      <div class="mt-4">
        <p class="text-sm text-gray-500">
          示例路由链接：
        </p>
        <div class="flex flex-wrap gap-2 mt-2">
          <router-link to="/admin/user/list" class="text-blue-600 hover:underline text-sm">
            用户列表
          </router-link>
          <router-link to="/admin/setting/basic" class="text-blue-600 hover:underline text-sm">
            基础设置
          </router-link>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
</style>
