<script setup lang="ts">
import axios from 'axios';
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { Account } from '@/user/account';
import PasswordForm from '@/components/PasswordForm.vue';

const router = useRouter();
const internalBrand = window.__INTERNAL_BRAND__ === true;
const balance = computed(() => Number(Account.info.wallet?.balance || 0));
const loggingOut = ref(false);
const logoutError = ref('');
async function logout() {
  loggingOut.value = true; logoutError.value = '';
  try { await axios.get('/user/logout'); location.href = '/user#/account/login'; }
  catch { logoutError.value = '退出失败，请重试'; loggingOut.value = false; }
}
</script>

<template>
  <main class="account-settings">
    <header><h1>设置</h1></header>
    <section aria-labelledby="account-heading">
      <h2 id="account-heading">个人账号</h2>
      <dl><div><dt>账号</dt><dd>{{ Account.info.email || Account.info.phone || '未绑定' }}</dd></div><div><dt>昵称</dt><dd>{{ Account.info.nick_name || '未命名用户' }}</dd></div><div><dt>当前余额</dt><dd>¥ {{ balance.toLocaleString() }} <button v-if="!internalBrand" class="text-button" @click="router.push('/ai/workflow/recharge')">充值</button></dd></div></dl>
    </section>
    <section aria-labelledby="password-heading">
      <h2 id="password-heading">{{ Account.info.has_password ? '修改密码' : '设置密码' }}</h2>
      <PasswordForm endpoint="/user/password" :has-password="Boolean(Account.info.has_password)" @updated="Account.info.has_password = true" />
    </section>
    <section aria-labelledby="session-heading">
      <h2 id="session-heading">登录管理</h2>
      <button class="logout" :disabled="loggingOut" @click="logout">{{ loggingOut ? '正在退出…' : '退出登录' }}</button>
      <p v-if="logoutError" role="alert" class="error">{{ logoutError }}</p>
    </section>
  </main>
</template>

<style scoped>
.account-settings{padding:26px 28px 48px;color:#29273e;max-width:1100px}.account-settings h1{font-size:23px;line-height:1.3;font-weight:700;margin:0 0 20px}.account-settings section{background:#fff;border:1px solid #e6e3ea;border-radius:8px;padding:20px 24px;margin-bottom:12px}.account-settings h2{font-size:16px;font-weight:700;margin:0 0 18px}.account-settings dl{display:grid;gap:14px;margin:0}.account-settings dl div{display:grid;grid-template-columns:110px minmax(0,1fr);gap:12px;font-size:14px}.account-settings dt{color:#777387}.account-settings dd{margin:0;overflow-wrap:anywhere}.text-button{color:#b72c67;margin-left:16px}.logout{border:1px solid #d9d6df;border-radius:6px;background:white;color:#29273e;min-height:40px;padding:8px 16px;font-weight:600}.error{color:#b93838;font-size:13px;margin-top:8px}button:focus-visible{outline:2px solid #c9266d;outline-offset:2px}@media(max-width:700px){.account-settings{padding:18px 16px 36px}.account-settings section{padding:18px 16px}.account-settings dl div{grid-template-columns:80px minmax(0,1fr)}.logout,.text-button{min-height:44px}}
</style>
