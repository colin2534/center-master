<script lang="ts">
import { defineComponent } from 'vue';
import axios from 'axios';
import {
  ArrowRight,
  BarChart3,
  BookOpenText,
  Compass,
  MessageSquareText,
  Phone,
  ShieldCheck,
  Sparkles,
} from 'lucide-vue-next';
import {
  AESEncrypt,
  AESGenerateKey,
  RSAEncrypt,
  RSAImportKey,
} from '@/util/tools';

declare global {
  interface Window {
    __SERVER_TRANSPORT_CRYPTO_PUBLIC_KEY__?: string;
    __SMS_LOGIN_ENABLED__?: boolean;
    __INTERNAL_BRAND__?: boolean;
  }
}

export default defineComponent({
  name: 'UserAccountLogin',
  components: {
    ArrowRight,
    BarChart3,
    BookOpenText,
    Compass,
    MessageSquareText,
    Phone,
    ShieldCheck,
    Sparkles,
  },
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
      smsEnabled: window.__SMS_LOGIN_ENABLED__ !== false,
      internalBrand: window.__INTERNAL_BRAND__ === true,
      emailMode: window.__SMS_LOGIN_ENABLED__ === false,
      email: '',
      password: '',
    };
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
    async emailLogin() {
      this.loading = true;
      try {
        const response = await axios.post('/user/email-login', { email: this.email, password: this.password });
        if (response.data.status !== 'success') { alert(response.data.message || '登录失败'); return; }
        this.$event_push('Account.Login', '');
        location.hash = (this.$route.query?.back as string) || '/';
      } catch (error: any) {
        alert(error?.response?.data?.message || '登录失败，请稍后重试');
      } finally { this.loading = false; }
    },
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
  <main class="jingbei-login-page">
    <section class="brand-pane" aria-label="鲸贝产品介绍">
      <div class="brand-content">
        <div class="brand-lockup">
          <span v-if="!internalBrand" class="brand-mark">
            <img src="../../../../assets/blue-whale.svg" alt="" />
          </span>
          <span class="brand-name">{{ internalBrand ? '诺盾AI工作台' : '鲸贝AI+' }}</span>
        </div>

        <div class="brand-message">
          <p class="brand-kicker"><Sparkles :size="16" /> AI新媒体内容生产工作台</p>
          <h1>AI赋能，内容创作，流量增长</h1>
          <p class="brand-description">
            从素材发现、内容创作到绘本视频制作，让每一次内容生产都有清晰的下一步。
          </p>
        </div>

        <div class="capability-grid">
          <article class="capability-item">
            <Compass :size="22" />
            <div>
              <h2>素材发现</h2>
              <p>追踪对标账号和热点，沉淀可复用的内容素材。</p>
            </div>
          </article>
          <article class="capability-item">
            <MessageSquareText :size="22" />
            <div>
              <h2>内容创作</h2>
              <p>覆盖图文、口播、公众号和多平台内容生产。</p>
            </div>
          </article>
          <article class="capability-item">
            <BookOpenText :size="22" />
            <div>
              <h2>视频创作</h2>
              <p>覆盖绘本、口播等视频工作台，从创意到素材高效完成。</p>
            </div>
          </article>
          <article class="capability-item">
            <BarChart3 :size="22" />
            <div>
              <h2>运营沉淀</h2>
              <p>让内容、素材和有效方法在同一个系统里积累。</p>
            </div>
          </article>
        </div>

        <p class="brand-footnote">素材发现 · 内容创作 · 视频制作 · 运营复盘</p>
      </div>
    </section>

    <section class="login-pane">
      <div class="mobile-brand-lockup">
        <img v-if="!internalBrand" src="../../../../assets/blue-whale.svg" alt="" />
        <span>{{ internalBrand ? '诺盾AI工作台' : '鲸贝AI+' }}</span>
      </div>

      <div class="login-panel">
        <header class="login-header">
          <div class="login-icon"><ShieldCheck :size="24" /></div>
          <p>欢迎使用{{ internalBrand ? '诺盾AI工作台' : '鲸贝AI+' }}</p>
          <h2>{{ emailMode ? '邮箱密码登录' : '登录或注册你的账号' }}</h2>
          <span>{{ emailMode ? '请使用管理员创建的账号登录' : '未注册的手机号验证后将自动创建账号' }}</span>
        </header>

        <form v-if="emailMode" class="login-form" @submit.prevent="emailLogin">
          <label class="field-label" for="login-email">邮箱</label>
          <div class="field-control"><input id="login-email" v-model="email" type="email" autocomplete="username" placeholder="请输入邮箱" required /></div>
          <label class="field-label" for="login-password">密码</label>
          <div class="field-control"><input id="login-password" v-model="password" type="password" autocomplete="current-password" placeholder="请输入密码" required /></div>
          <button class="login-button" type="submit" :disabled="loading"><span>{{ loading ? '登录中...' : '登录' }}</span><ArrowRight :size="19" /></button>
        </form>
        <form v-else class="login-form" @submit.prevent="login">
          <label class="field-label" for="login-phone">手机号</label>
          <div class="field-control">
            <Phone :size="19" />
            <span class="phone-prefix">+86</span>
            <input
              id="login-phone"
              v-model="form.phone"
              maxlength="11"
              inputmode="numeric"
              autocomplete="tel"
              placeholder="请输入手机号"
            />
          </div>

          <template v-if="form.phone.length === 11">
            <label class="field-label" for="login-code">短信验证码</label>
            <div class="field-control code-control">
              <input
                id="login-code"
                v-model="form.code"
                maxlength="6"
                inputmode="numeric"
                autocomplete="one-time-code"
                placeholder="请输入验证码"
              />
              <span v-if="sender.wait" class="countdown">{{ sender.timeout }} 秒后重试</span>
              <button
                v-else
                class="code-button"
                type="button"
                :disabled="loading"
                @click="getCaptcha()"
              >
                {{ loading ? '发送中' : '获取验证码' }}
              </button>
            </div>
          </template>

          <button class="login-button" type="submit" :disabled="loading || !aesKey">
            <span>{{ loading ? '处理中...' : '登录 / 注册' }}</span>
            <ArrowRight :size="19" />
          </button>
        </form>

        <p v-if="smsEnabled" class="agreement"><button type="button" @click="emailMode = !emailMode">{{ emailMode ? '使用短信验证码登录' : '使用邮箱密码登录' }}</button></p>

        <p class="agreement">登录即表示你同意平台服务规则与隐私保护说明</p>
      </div>
    </section>
  </main>
</template>

<style lang="scss">
.jingbei-login-page {
  --login-canvas: #f2f7f8;
  --login-surface: #fbfdfd;
  --login-ink: #102a31;
  --login-muted: #60767b;
  --login-border: rgba(16, 71, 82, 0.13);
  --login-accent: #087f8c;
  --login-accent-hover: #066c77;
  min-height: 100vh;
  display: grid;
  grid-template-columns: minmax(0, 1.35fr) minmax(420px, 0.65fr);
  color: var(--login-ink);
  background: var(--login-canvas);
  font-family: Inter, "PingFang SC", "Microsoft YaHei", sans-serif;
  letter-spacing: 0;
}

.jingbei-login-page,
.jingbei-login-page * {
  box-sizing: border-box;
}

.brand-pane {
  min-width: 0;
  display: flex;
  align-items: center;
  padding: 56px clamp(48px, 7vw, 112px);
  border-right: 1px solid var(--login-border);
  background-color: #e8f1f2;
  background-image:
    linear-gradient(rgba(8, 127, 140, 0.055) 1px, transparent 1px),
    linear-gradient(90deg, rgba(8, 127, 140, 0.055) 1px, transparent 1px);
  background-size: 56px 56px;
}

.brand-content {
  width: min(720px, 100%);
  margin: 0 auto;
}

.brand-lockup,
.mobile-brand-lockup {
  display: flex;
  align-items: center;
  gap: 12px;
  font-weight: 800;
}

.brand-mark {
  width: 42px;
  height: 42px;
  display: grid;
  place-items: center;
  border: 1px solid var(--login-border);
  border-radius: 8px;
  background: rgba(251, 253, 253, 0.78);
}

.brand-mark img {
  width: 30px;
  height: 30px;
}

.brand-name {
  font-size: 24px;
}

.brand-message {
  margin-top: 72px;
  max-width: 680px;
}

.brand-kicker {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0 0 20px;
  color: var(--login-accent);
  font-size: 14px;
  font-weight: 700;
}

.brand-message h1 {
  max-width: 640px;
  margin: 0;
  font-size: 44px;
  line-height: 1.18;
  font-weight: 850;
  letter-spacing: 0;
}

.brand-description {
  max-width: 610px;
  margin: 22px 0 0;
  color: var(--login-muted);
  font-size: 17px;
  line-height: 1.8;
}

.capability-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
  margin-top: 42px;
}

.capability-item {
  min-height: 112px;
  display: grid;
  grid-template-columns: 28px minmax(0, 1fr);
  gap: 14px;
  padding: 20px;
  border: 1px solid var(--login-border);
  border-radius: 8px;
  background: rgba(251, 253, 253, 0.72);
  box-shadow: 0 12px 28px rgba(20, 74, 83, 0.05);
}

.capability-item > svg {
  margin-top: 2px;
  color: var(--login-accent);
}

.capability-item h2 {
  margin: 0;
  font-size: 15px;
  line-height: 1.4;
}

.capability-item p {
  margin: 7px 0 0;
  color: var(--login-muted);
  font-size: 13px;
  line-height: 1.65;
}

.brand-footnote {
  margin: 32px 0 0;
  color: #71868a;
  font-size: 12px;
}

.login-pane {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 48px;
  background: var(--login-surface);
}

.mobile-brand-lockup {
  display: none;
}

.login-panel {
  width: min(390px, 100%);
  padding: 34px;
  border: 1px solid var(--login-border);
  border-radius: 8px;
  background: #f9fcfc;
  box-shadow: 0 24px 60px rgba(16, 61, 70, 0.1);
  animation: login-panel-enter 360ms ease-out both;
}

.login-header {
  margin-bottom: 30px;
}

.login-icon {
  width: 44px;
  height: 44px;
  display: grid;
  place-items: center;
  margin-bottom: 20px;
  border-radius: 8px;
  color: var(--login-accent);
  background: #dceff1;
}

.login-header p {
  margin: 0 0 7px;
  color: var(--login-accent);
  font-size: 13px;
  font-weight: 700;
}

.login-header h2 {
  margin: 0;
  font-size: 24px;
  line-height: 1.35;
}

.login-header span {
  display: block;
  margin-top: 9px;
  color: var(--login-muted);
  font-size: 13px;
  line-height: 1.6;
}

.login-form {
  display: flex;
  flex-direction: column;
}

.field-label {
  margin: 0 0 8px;
  color: #304b51;
  font-size: 13px;
  font-weight: 650;
}

.field-label:not(:first-child) {
  margin-top: 18px;
}

.field-control {
  height: 50px;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 0 14px;
  border: 1px solid rgba(16, 71, 82, 0.18);
  border-radius: 6px;
  background: #fdfefe;
  transition: border-color 160ms ease, box-shadow 160ms ease;
}

.field-control:focus-within {
  border-color: var(--login-accent);
  box-shadow: 0 0 0 3px rgba(8, 127, 140, 0.11);
}

.field-control > svg {
  flex: 0 0 auto;
  color: #789095;
}

.phone-prefix {
  flex: 0 0 auto;
  padding-right: 10px;
  border-right: 1px solid var(--login-border);
  color: #455f65;
  font-size: 14px;
}

.field-control input {
  min-width: 0;
  flex: 1;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--login-ink);
  font-size: 15px;
  letter-spacing: 0;
}

.field-control input::placeholder {
  color: #98aaae;
}

.code-control {
  gap: 12px;
}

.code-button,
.countdown {
  min-width: 92px;
  flex: 0 0 auto;
  text-align: right;
  font-size: 13px;
}

.code-button {
  border: 0;
  background: transparent;
  color: var(--login-accent);
  font-weight: 700;
  cursor: pointer;
}

.code-button:disabled {
  color: #94a5a8;
  cursor: not-allowed;
}

.countdown {
  color: var(--login-muted);
}

.login-button {
  height: 50px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 9px;
  margin-top: 28px;
  border: 0;
  border-radius: 6px;
  background: var(--login-accent);
  color: #f6fbfb;
  font-size: 15px;
  font-weight: 750;
  cursor: pointer;
  box-shadow: 0 12px 24px rgba(8, 127, 140, 0.2);
  transition: background-color 160ms ease, transform 160ms ease, box-shadow 160ms ease;
}

.login-button:hover:not(:disabled) {
  background: var(--login-accent-hover);
  transform: translateY(-1px);
  box-shadow: 0 14px 28px rgba(8, 127, 140, 0.24);
}

.login-button:disabled {
  background: #90aeb2;
  cursor: not-allowed;
  box-shadow: none;
}

.agreement {
  margin: 20px 0 0;
  color: #809397;
  font-size: 11px;
  line-height: 1.6;
  text-align: center;
}

@keyframes login-panel-enter {
  from {
    opacity: 0;
    transform: translateY(8px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@media (max-width: 1100px) {
  .jingbei-login-page {
    grid-template-columns: minmax(0, 1fr) 440px;
  }

  .brand-pane {
    padding: 48px;
  }

  .brand-message {
    margin-top: 54px;
  }

  .brand-message h1 {
    font-size: 36px;
  }

  .capability-grid {
    grid-template-columns: 1fr;
  }

  .capability-item:nth-child(n + 3) {
    display: none;
  }
}

@media (max-width: 760px) {
  .jingbei-login-page {
    min-height: 100svh;
    display: block;
    padding: 24px 18px;
    background: var(--login-canvas);
  }

  .brand-pane {
    display: none;
  }

  .login-pane {
    min-height: calc(100svh - 48px);
    display: flex;
    flex-direction: column;
    align-items: stretch;
    justify-content: center;
    gap: 22px;
    padding: 0;
    background: transparent;
  }

  .mobile-brand-lockup {
    display: flex;
    justify-content: center;
    font-size: 20px;
  }

  .mobile-brand-lockup img {
    width: 32px;
    height: 32px;
  }

  .login-panel {
    width: 100%;
    padding: 26px 22px;
    box-shadow: 0 18px 44px rgba(16, 61, 70, 0.1);
  }

  .login-header {
    margin-bottom: 25px;
  }

  .login-icon {
    width: 40px;
    height: 40px;
    margin-bottom: 16px;
  }

  .login-header h2 {
    font-size: 21px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .login-panel {
    animation: none;
  }

  .field-control,
  .login-button {
    transition: none;
  }
}
</style>
