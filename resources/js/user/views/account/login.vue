<script lang="ts">
import { defineComponent } from 'vue';
import { libLoad } from '@/plugins/h5lib';
import {
  AESEncrypt,
  AESGenerateKey,
  RSAEncrypt,
  RSAImportKey,
} from '@/util/tools';

export default defineComponent({
  name: 'UserAccountLogin2',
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
      },
      captcha: {
        init: false,
        instance: null as any | null,
      },
      loading: false,
      share: 0,
    };
  },
  created(): any {
    if (this.$route.query?.share && Number(this.$route.query.share)) {
      this.share = Number(this.$route.query.share);
      localStorage.setItem('user_share', String(this.share));
    } else {
      const lss = localStorage.getItem('user_share');
      if (lss) {
        this.share = Number(lss);
      }
    }
  },
  async mounted() {
    AESGenerateKey().then(async (res) => {
      this.form.key = res.str;
      this.aesKey = res.cyptoKey;
    });

    // 载入阿里云验证码js
    libLoad('aliyun_captcha', () => {
      (globalThis as any).initAliyunCaptcha({
        SceneId: import.meta.env.VITE_ALIYUN_CAPTCHA_LOGIN_SCENEID, // 场景ID。根据步骤二新建验证场景后，您可以在验证码场景列表，获取该场景的场景ID
        mode: 'popup', // 验证码模式，popup表示弹出式，embed表示嵌入式。无需修改
        element: '#captcha-element', // 页面上预留的渲染验证码的元素，与原代码中预留的页面元素保持一致。
        button: '#captcha-verify-btn', // 触发验证码弹窗或无痕验证的元素
        success: (captchaVerifyParam: any) => {
          // 验证码验证通过回调函数
          this.getCaptcha(captchaVerifyParam);
        },
        fail: (result: any) => {
          // 验证码验证不通过回调函数
          console.error(result);
        },
        getInstance: (instance: any) => {
          // 绑定验证码实例回调函数，该回调会在验证码初始化成功后调用
          this.captcha.instance = instance;
          this.captcha.init = true;
        },
        slideStyle: {
          // 滑块验证和一点即过的验证形态触发框体样式，支持自定义宽度和高度，单位为px。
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
    async getCaptcha(captchaVerifyParam: string) {
      if (captchaVerifyParam && this.form.phone) {
        const rsaKey = await RSAImportKey(
          import.meta.env.VITE_SERVER_TRANSPORT_CRYPTO_PUBLIC_KEY.replace(
            '\r',
            '',
          )
            .replace('\n', '')
            .replace('-----BEGIN PUBLIC KEY-----', '')
            .replace('-----END PUBLIC KEY-----', ''),
        );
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
            if (response.status == 'success') {
              this.sender.wait = true;
              this.sender.timeout = 60;
              const timer = setInterval(() => {
                this.sender.timeout--;
                if (this.sender.timeout <= 0) {
                  this.sender.wait = false;
                  clearInterval(timer);
                }
              }, 1000);
            } else {
              this.captcha.instance?.refresh();
              alert(response.message);
            }
          },
          (fail) => {
            this.loading = false;
            console.log(fail);
          },
        );
      }
    },
    async login() {
      if (!this.form.phone) {
        alert('请输入手机号');
        return;
      }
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
          if (response.status == 'success') {
            this.$event_push('Account.Login', '');
            const backUrl = (this.$route.query?.back as string) ?? '';
            if (backUrl) {
              location.hash = backUrl;
            } else {
              location.hash = '/';
            }
          } else {
            alert(response.message);
          }
        },
        (fail) => {
          this.loading = false;
          console.debug(fail);
        },
      );
    },
  },
});
</script>

<template>
  <div class="page-account-login2">
    <div class="flex flex-row justify-center">
      <img class="login-logo" src="../../../../assets/blue-whale.svg" alt="鲸贝" />
    </div>
    <div class="title1">鲸贝</div>
    <div class="title2">登录或注册你的账号</div>

    <div id="captcha-element"></div>

    <div class="login-box">
      <div class="sz-input-group">
        <div class="text-label">+86</div>
        <input v-model="form.phone" maxlength="11" placeholder="请输入手机号" />
      </div>

      <div
        class="sz-input-group"
        :style="{ display: form.phone.length == 11 ? '' : 'none' }"
      >
        <input v-model="form.code" placeholder="请输入验证码" />
        <div v-if="sender.wait" class="text-label">
          等待 {{ sender.timeout }} s
        </div>
        <button
          class="text-label cursor-pointer"
          :style="{ display: sender.wait ? 'none' : '' }"
          id="captcha-verify-btn"
        >
          获取验证码
        </button>
      </div>

      <div style="text-align: center; margin-top: 30px">
        <div class="button-sty1">
          <button :disabled="!captcha.init" @click="login">登录 & 注册</button>
        </div>
      </div>
    </div>
  </div>
</template>

<style lang="scss">
.page-account-login2 {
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
