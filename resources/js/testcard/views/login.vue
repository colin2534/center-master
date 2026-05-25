<script lang="ts">
import { defineComponent } from 'vue';
import { User, Lock, Loader2 } from 'lucide-vue-next';
import { Label } from 'reka-ui';
import type { ApiResponse } from '@/plugins/Api';
import { libLoad } from "@/plugins/h5lib";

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
    Label,
    User,
    Lock,
    Loader2,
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
    // 载入阿里云验证码js
    libLoad('aliyun_captcha', () => {
      (globalThis as any).initAliyunCaptcha({
        SceneId: import.meta.env.VITE_ALIYUN_CAPTCHA_LOGIN_SCENEID, // 场景ID。根据步骤二新建验证场景后，您可以在验证码场景列表，获取该场景的场景ID
        mode: "popup", // 验证码模式，popup表示弹出式，embed表示嵌入式。无需修改
        element: "#captcha-element", // 页面上预留的渲染验证码的元素，与原代码中预留的页面元素保持一致。
        button: "#captcha-verify-btn", // 触发验证码弹窗或无痕验证的元素
        success: (captchaVerifyParam: any) => { // 验证码验证通过回调函数
          this.posting(captchaVerifyParam);
        },
        fail: (result: any) => { // 验证码验证不通过回调函数
          console.error(result);
        },
        getInstance: (instance: any) => { // 绑定验证码实例回调函数，该回调会在验证码初始化成功后调用
          this.captcha.instance = instance;
          this.captcha.init = true;
          console.debug(instance);
        },
        slideStyle: { // 滑块验证和一点即过的验证形态触发框体样式，支持自定义宽度和高度，单位为px。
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
    // 验证账号格式（纯数字）
    validateAccount(account: string): boolean {
      const accountRegex = /^\d+$/;
      return accountRegex.test(account);
    },

    // 验证密码格式（纯数字）
    validatePassword(password: string): boolean {
      const passwordRegex = /^\d+$/;
      return passwordRegex.test(password);
    },

    // 表单验证
    validateForm(): boolean {
      this.errors = {};

      if (!this.form.account) {
        this.errors.account = '请输入账号';
        return false;
      }
      if (!this.validateAccount(this.form.account)) {
        this.errors.account = '账号必须是数字';
        return false;
      }

      if (!this.form.password) {
        this.errors.password = '请输入密码';
        return false;
      }
      if (!this.validatePassword(this.form.password)) {
        this.errors.password = '密码必须是数字';
        return false;
      }

      return true;
    },

    // 登录处理
    handleLogin() {
      if (!this.validateForm()) {
        return;
      }
      // @ts-ignore
      this.$refs.captchaVerifyBtn.click();
    },
    posting(captchaVerifyParam: string) {
      this.loading = true;
      this.$api.json(
        {
          url: this.$path.testcard.login,
          data: {
            tcid: this.form.account,
            tcpw: this.form.password,
            captcha_verify: captchaVerifyParam,
          },
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            location.hash = '/';
          } else {
            this.errors.password = response.message || '登录失败';
          }
        },
        (error: any) => {
          this.errors.password = error?.response?.data?.message || '登录失败，请稍后重试';
        },
        () => {
          this.loading = false;
        }
      );
    }
  },
});
</script>

<template>
  <div class="min-h-screen flex items-center justify-center bg-gradient-to-br from-slate-50 to-slate-100">
    <div class="w-full max-w-md p-8 bg-white rounded-2xl shadow-xl">
      <!-- Logo / 标题 -->
      <div class="text-center mb-8">
        <h1 class="text-2xl font-bold text-slate-800">测试卡登录</h1>
      </div>

      <!-- 登录表单 -->
      <form @submit.prevent="handleLogin" class="space-y-6">
        <!-- 账号输入 -->
        <div>
          <Label for="account" class="block text-sm font-medium text-slate-700 mb-2">
            测评卡号
          </Label>
          <div class="relative">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
              <User class="h-5 w-5 text-slate-400" />
            </div>
            <input
              id="account"
              v-model="form.account"
              type="text"
              inputmode="numeric"
              placeholder="请输入数字卡号"
              class="w-full pl-10 pr-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-200 text-slate-800 placeholder-slate-400"
              :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': errors.account }"
            />
          </div>
          <p v-if="errors.account" class="mt-1.5 text-sm text-red-500">
            {{ errors.account }}
          </p>
        </div>

        <!-- 密码输入 -->
        <div>
          <Label for="password" class="block text-sm font-medium text-slate-700 mb-2">
            测评卡密码
          </Label>
          <div class="relative">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
              <Lock class="h-5 w-5 text-slate-400" />
            </div>
            <input
              id="password"
              v-model="form.password"
              type="password"
              inputmode="numeric"
              placeholder="请输入数字密码"
              class="w-full pl-10 pr-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-200 text-slate-800 placeholder-slate-400"
              :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': errors.password }"
            />
          </div>
          <p v-if="errors.password" class="mt-1.5 text-sm text-red-500">
            {{ errors.password }}
          </p>
        </div>

        <!-- 登录按钮 -->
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

    <button ref="captchaVerifyBtn" id="captcha-verify-btn" style="display: none;" ></button>
    <div id="captcha-element"></div>
  </div>
</template>

<style scoped>
/* 可以添加一些额外的样式 */
</style>
