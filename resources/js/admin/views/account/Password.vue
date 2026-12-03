<script setup lang="ts">
import PasswordForm from '@/components/PasswordForm.vue';
</script>

<template>
  <main class="admin-password">
    <h1>修改密码</h1>
    <section><h2>管理员账号</h2><PasswordForm endpoint="/api/admin/password" :has-password="true" /></section>
  </main>
</template>

<style scoped>
.admin-password{max-width:1100px;color:#29273e}.admin-password h1{font-size:23px;font-weight:700;margin:0 0 20px}.admin-password section{background:white;border:1px solid #e6e3ea;border-radius:8px;padding:20px 24px}.admin-password h2{font-size:16px;font-weight:700;margin:0 0 18px}@media(max-width:700px){.admin-password section{padding:18px 16px}}
</style>
