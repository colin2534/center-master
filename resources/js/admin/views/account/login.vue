<script lang="ts">
import { defineComponent } from 'vue';
import { Lock, Loader2, UserRound } from 'lucide-vue-next';
import { Label } from 'reka-ui';
import type { ApiResponse } from '@/plugins/Api';
import { libLoad } from '@/plugins/h5lib';

interface LoginForm {
  account: string;
  password: string;
}

interface FormErrors {
  account?: string;
  password?: string;
}

export default defineComponent({
  name: 'Login',
  components: {
    Lock,
    Loader2,
    UserRound,
  },
  data() {
    return {
      form: {
        account: '',
        password: '',
      } as LoginForm,
      errors: {} as FormErrors,
      loading: false,
      captcha: {
        init: false,
        instance: null as any | null,
      },
    };
  },
  async mounted() {
    libLoad('aliyun_captcha', () => {
      (globalThis as any).initAliyunCaptcha({
        SceneId: import.meta.env.VITE_ALIYUN_CAPTCHA_LOGIN_SCENEID,
        mode: 'popup',
        element: '#captcha-element',
        button: '#captcha-verify-btn',
        success: (captchaVerifyParam: any) => {
          this.posting(captchaVerifyParam);
        },
        fail: (result: any) => {
          console.error(result);
        },
        getInstance: (instance: any) => {
          this.captcha.instance = instance;
          this.captcha.init = true;
        },
        slideStyle: {
          width: 360,
          height: 40,
        },
      });
    });
  },
  beforeUnmount() {
    this.captcha.instance?.destroyCaptcha();
  },
  methods: {
    validateForm(): boolean {
      this.errors = {};

      const account = this.form.account.trim();
      if (!account) {
        this.errors.account = '请输入账号';
        return false;
      }
      if (!/^[A-Za-z0-9_.@-]{3,64}$/.test(account)) {
        this.errors.account = '账号格式不正确';
        return false;
      }

      if (!this.form.password) {
        this.errors.password = '请输入密码';
        return false;
      }
      if (this.form.password.length < 6) {
        this.errors.password = '密码长度不能少于 6 位';
        return false;
      }

      this.form.account = account;
      return true;
    },
    handleLogin() {
      if (!this.validateForm()) {
        return;
      }

      if (this.captcha.init) {
        (this.$refs.captchaVerifyBtn as HTMLButtonElement | undefined)?.click();
        return;
      }

      this.posting('');
    },
    posting(captchaVerifyParam: string) {
      this.loading = true;
      this.$api.json(
        {
          url: this.$path.admin.login,
          data: {
            account: this.form.account,
            phone: this.form.account,
            password: this.form.password,
            captcha_verify: captchaVerifyParam,
          },
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            const backUrl = new URLSearchParams(location.search).get('back');
            location.hash = backUrl || '/';
            return;
          }

          this.errors.password = response.message || '登录失败';
        },
        (error: any) => {
          this.errors.password = error?.response?.data?.message || '登录失败，请稍后重试';
        },
        () => {
          this.loading = false;
        }
      );
    },
  },
});
</script>

<template>
  <div class="min-h-screen flex items-center justify-center bg-gradient-to-br from-slate-50 to-slate-100">
    <div class="w-full max-w-md p-8 bg-white rounded-2xl shadow-xl">
      <div class="text-center mb-8">
        <h1 class="text-2xl font-bold text-slate-800">管理后台</h1>
        <p class="text-slate-500 mt-2">登录后管理用户、余额和系统配置</p>
      </div>

      <form @submit.prevent="handleLogin" class="space-y-6">
        <div>
          <Label for="account" class="block text-sm font-medium text-slate-700 mb-2">
            账号
          </Label>
          <div class="relative">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
              <UserRound class="h-5 w-5 text-slate-400" />
            </div>
            <input
              id="account"
              v-model="form.account"
              type="text"
              autocomplete="username"
              placeholder="请输入账号"
              class="w-full pl-10 pr-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-200 text-slate-800 placeholder-slate-400"
              :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': errors.account }"
            />
          </div>
          <p v-if="errors.account" class="mt-1.5 text-sm text-red-500">
            {{ errors.account }}
          </p>
        </div>

        <div>
          <Label for="password" class="block text-sm font-medium text-slate-700 mb-2">
            密码
          </Label>
          <div class="relative">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
              <Lock class="h-5 w-5 text-slate-400" />
            </div>
            <input
              id="password"
              v-model="form.password"
              type="password"
              autocomplete="current-password"
              placeholder="请输入密码"
              class="w-full pl-10 pr-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-200 text-slate-800 placeholder-slate-400"
              :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': errors.password }"
            />
          </div>
          <p v-if="errors.password" class="mt-1.5 text-sm text-red-500">
            {{ errors.password }}
          </p>
        </div>

        <button
          type="submit"
          :disabled="loading"
          class="w-full flex items-center justify-center py-2.5 px-4 bg-blue-600 hover:bg-blue-700 disabled:bg-blue-400 text-white font-medium rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
        >
          <Loader2 v-if="loading" class="h-5 w-5 animate-spin mr-2" />
          {{ loading ? '登录中...' : '登录' }}
        </button>
      </form>
    </div>

    <button ref="captchaVerifyBtn" id="captcha-verify-btn" style="display: none;"></button>
    <div id="captcha-element"></div>
  </div>
</template>
