<script setup lang="ts">
import axios from 'axios';
import { reactive, ref } from 'vue';

const props = defineProps<{ endpoint: string; hasPassword: boolean }>();
const emit = defineEmits<{ updated: [] }>();
const form = reactive({ current_password: '', password: '', password_confirmation: '' });
const busy = ref(false);
const error = ref('');
const success = ref('');
async function submit() {
  error.value = ''; success.value = '';
  if (form.password !== form.password_confirmation) { error.value = '两次输入的新密码不一致'; return; }
  busy.value = true;
  try {
    const response = await axios.post(props.endpoint, form);
    if (response.data?.status !== 'success') { error.value = response.data?.message || '保存失败，请重试'; return; }
    form.current_password = ''; form.password = ''; form.password_confirmation = '';
    success.value = '密码已更新'; emit('updated');
  } catch (e: any) { error.value = e?.response?.data?.message || '保存失败，请重试'; }
  finally { busy.value = false; }
}
</script>

<template>
  <form class="password-form" @submit.prevent="submit">
    <label v-if="hasPassword">当前密码<input v-model="form.current_password" type="password" autocomplete="current-password" required /></label>
    <label>新密码<input v-model="form.password" type="password" maxlength="255" autocomplete="new-password" required /></label>
    <label>确认新密码<input v-model="form.password_confirmation" type="password" maxlength="255" autocomplete="new-password" required /></label>
    <p v-if="error" role="alert" class="password-form__error">{{ error }}</p>
    <p v-if="success" role="status" class="password-form__success">{{ success }}</p>
    <button :disabled="busy" type="submit">{{ busy ? '保存中…' : '保存密码' }}</button>
  </form>
</template>

<style scoped>
.password-form{display:grid;gap:16px;max-width:440px}.password-form label{display:grid;gap:6px;color:#514e65;font-size:14px;font-weight:600}.password-form input{box-sizing:border-box;width:100%;min-height:40px;border:1px solid #d9d6df;border-radius:6px;padding:8px 12px;color:#29273e;background:#fff}.password-form input:focus-visible,.password-form button:focus-visible{outline:2px solid #6556bb;outline-offset:2px}.password-form button{justify-self:start;min-height:40px;border:0;border-radius:6px;background:#d43278;color:#fff;padding:8px 20px;font-weight:600;cursor:pointer}.password-form button:disabled{opacity:.65;cursor:wait}.password-form p{font-size:13px;margin:0}.password-form__error{color:#b93838}.password-form__success{color:#16805f}@media(max-width:700px){.password-form button,.password-form input{min-height:44px}}
</style>
