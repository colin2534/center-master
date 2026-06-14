<script lang="ts">
import { defineComponent } from 'vue';
import {
  AESEncrypt,
  AESGenerateKey,
  RSAEncrypt,
  RSAImportKey,
} from '@/util/tools';

declare global {
  interface Window {
    __SERVER_TRANSPORT_CRYPTO_PUBLIC_KEY__?: string;
  }
}

export default defineComponent({
  name: 'UserAccountLogin',
  data() {
    return {
      form: {
        phone: '',
        code: '',
        key: '',
      },
      aesKey: null as null | CryptoKey,
      sender: {
        wait: false,
        timeout: 60,
        timer: 0 as number | ReturnType<typeof setInterval>,
      },
      loading: false,
      share: 0,
    };
  },
  created() {
    if (this.$route.query?.share && Number(this.$route.query.share)) {
      this.share = Number(this.$route.query.share);
      localStorage.setItem('user_share', String(this.share));
      return;
    }

    const savedShare = localStorage.getItem('user_share');
    if (savedShare) {
      this.share = Number(savedShare);
    }
  },
  async mounted() {
    const res = await AESGenerateKey();
    this.form.key = res.str;
    this.aesKey = res.cyptoKey;
  },
  beforeUnmount() {
    if (this.sender.timer) {
      clearInterval(this.sender.timer);
    }
  },
  methods: {
    validatePhone() {
      if (!/^1[3-9]\d{9}$/.test(this.form.phone)) {
        alert('请输入正确的手机号');
        return false;
      }

      return true;
    },
    startCountdown() {
      this.sender.wait = true;
      this.sender.timeout = 60;
      if (this.sender.timer) {
        clearInterval(this.sender.timer);
      }

      this.sender.timer = setInterval(() => {
        this.sender.timeout -= 1;
        if (this.sender.timeout <= 0) {
          this.sender.wait = false;
          clearInterval(this.sender.timer);
        }
      }, 1000);
    },
    async getCaptcha(captchaVerifyParam = 'captcha-disabled') {
      if (this.sender.wait || this.loading) return;
      if (!this.validatePhone()) return;
      if (!this.form.key || !this.aesKey) {
        alert('登录初始化未完成，请稍后再试');
        return;
      }

      this.loading = true;
      try {
        const publicKeySource =
          window.__SERVER_TRANSPORT_CRYPTO_PUBLIC_KEY__ ||
          import.meta.env.VITE_SERVER_TRANSPORT_CRYPTO_PUBLIC_KEY;

        if (!publicKeySource) {
          throw new Error('Missing transport public key');
        }

        const publicKey = publicKeySource
          .replace('\r', '')
          .replace('\n', '')
          .replace('-----BEGIN PUBLIC KEY-----', '')
          .replace('-----END PUBLIC KEY-----', '');
        const rsaKey = await RSAImportKey(publicKey);
        const enAESKey = await RSAEncrypt(rsaKey, this.form.key);

        this.$api.Request(
          {
            url: this.$path.userCenter.account.getCode,
            method: 'POST',
            data: {
              phone: this.form.phone,
              captcha_verify: captchaVerifyParam,
              key: enAESKey,
            },
          },
          (response) => {
            this.loading = false;
            if (response.status === 'success') {
              this.startCountdown();
              return;
            }

            alert(response.message || '验证码发送失败');
          },
          (fail) => {
            this.loading = false;
            alert(fail?.response?.data?.message || '验证码发送失败，请稍后重试');
          },
        );
      } catch (e) {
        this.loading = false;
        alert('验证码发送失败，请刷新页面后重试');
      }
    },
    async login() {
      if (!this.validatePhone()) return;
      if (!this.form.code) {
        alert('请输入验证码');
        return;
      }
      if (!this.aesKey) {
        alert('登录初始化失败，请刷新页面后重试');
        return;
      }

      this.loading = true;
      this.$api.Request(
        {
          url: this.$path.userCenter.account.login,
          method: 'POST',
          data: {
            phone: this.form.phone,
            code: await AESEncrypt(this.aesKey as CryptoKey, this.form.code),
            share: this.share,
          },
        },
        (response) => {
          this.loading = false;
          if (response.status === 'success') {
            this.$event_push('Account.Login', '');
            const backUrl = (this.$route.query?.back as string) ?? '';
            location.hash = backUrl || '/';
            return;
          }

          alert(response.message || '登录失败');
        },
        (fail) => {
          this.loading = false;
          alert(fail?.response?.data?.message || '登录失败，请稍后重试');
        },
      );
    },
  },
});
</script>

<template>
  <div class="page-account-login">
    <div class="flex flex-row justify-center">
      <img class="login-logo" src="../../../../assets/blue-whale.svg" alt="鲸贝" />
    </div>
    <div class="title1">鲸贝</div>
    <div class="title2">登录或注册你的账号</div>

    <div class="login-box">
      <div class="sz-input-group">
        <div class="text-label">+86</div>
        <input v-model="form.phone" maxlength="11" placeholder="请输入手机号" />
      </div>

      <div
        class="sz-input-group"
        :style="{ display: form.phone.length === 11 ? '' : 'none' }"
      >
        <input v-model="form.code" placeholder="请输入验证码" />
        <div v-if="sender.wait" class="text-label">等待 {{ sender.timeout }} s</div>
        <button
          v-else
          class="text-label cursor-pointer"
          type="button"
          :disabled="loading"
          @click="getCaptcha()"
        >
          {{ loading ? '发送中' : '获取验证码' }}
        </button>
      </div>

      <div class="mt-[30px] text-center">
        <div class="button-sty1">
          <button :disabled="loading || !aesKey" @click="login">
            {{ loading ? '处理中...' : '登录 & 注册' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<style lang="scss">
.page-account-login {
  padding: 30px;
  width: 400px;
  margin: 100px auto;
  background: #fff;
  box-shadow: #d9d9d9 0 0 10px 5px;
  border-radius: 16px;

  .login-logo {
    width: 104px;
    height: 104px;
    display: block;
  }

  .title1,
  .title2 {
    text-align: center;
  }

  .title1 {
    font-size: 24px;
    margin-top: 20px;
  }

  .title2 {
    font-size: 18px;
    margin-top: 10px;
    font-weight: 400;
    color: #717171;
  }

  .sz-input-group {
    background-color: #fff;

    button {
      margin-right: 10px;
    }
  }

  .login-box {
    margin: 20px auto 0 auto;
    background-color: #f5f5f5;
    padding: 20px;
    border-radius: 14px;
  }
}
</style>
