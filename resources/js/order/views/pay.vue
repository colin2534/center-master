<script lang="ts">
import { defineComponent } from 'vue';
import { CreditCard, QrCode, Wallet, CheckCircle, Clock } from 'lucide-vue-next';
import QrcodeVue from 'qrcode.vue';
import type { ApiResponse } from '@/plugins/Api';
import IconWeiXin from '@/icon/fa/Weixin';
import IconAlipay from '@/icon/antd/AlipayOutlined';

// 类型定义
type OrderData = {
  order: {
    id: number;
    out_trade_no: string;
    order_price: number;
    discount_price: number;
    freight_price: number;
    detail: string;
    status: number;
    created_at: string;
    expired_at: string;
  };
  buyer_need_pay_price: number;
  user_wallet: number;
  coupon: {
    id: number;
    code: string;
    note: string;
    voucher_price: number;
    used: boolean;
  };
  next_action: string;
  pay_action: {
    pay_type: number;
    data: any;
  };
};

export default defineComponent({
  name: 'OrderPay',
  components: {
    CreditCard,
    QrCode,
    Wallet,
    CheckCircle,
    Clock,
    QrcodeVue,
    IconWeiXin,
    IconAlipay,
  },
  data() {
    return {
      order_id: null as number|null,
      to_path: '',
      back: false,
      paySuccessStatus: [1, 2, 3],
      useCouponCode: '',
      order: null as OrderData | null,
      statusCheckTimer: null as any,
      select_pay_type: 0,
      loading: false,
      showQrCode: false,
      qrCodeUrl: '',
      qrCodeType: '',
    };
  },
  mounted() {
    this.order_id = this.$route.query?.order_id ? Number(this.$route.query?.order_id) : null;
    this.to_path = String(this.$route.query?.to_path ?? '');
    this.back = this.$route.query?.back == 'back';
    if (Number(this.order_id) > 0) {
      this.load();
    }
  },
  unmounted() {
    this.stopStatusCheck();
  },
  methods: {
    // 加载订单数据
    load(action = '', pay_type = 0) {
      this.loading = true;
      this.$api.Request(
        {
          url: this.$path.order.pay,
          method: 'POST',
          data: {
            order_id: this.order_id,
            action,
            pay_type,
            coupon: this.useCouponCode,
          },
        },
        (result: ApiResponse) => {
          this.loading = false;
          if (result.status === 'success') {
            this.order = result.data as unknown as OrderData;
            if (this.paySuccessStatus.indexOf(this.order?.order.status) === -1) {
              if (this.order?.next_action === 'pay_start') {
                switch (this.order.pay_action.pay_type) {
                  case 1: // 微信支付
                    this.paytypeWeixin();
                    break;
                  case 2: // 支付宝
                    this.paytypeAlipay();
                    break;
                }
              }
            } else {
              this.paySuccess();
            }
          } else {
            alert(result.message || '加载失败');
          }
        },
        (error: any) => {
          this.loading = false;
          console.error(error);
          alert('加载失败');
        }
      );
    },

    // 使用优惠券
    useCoupon() {
      if (!this.useCouponCode) {
        alert('请输入优惠券');
        return;
      }
      this.load('', 0);
    },

    // 取消使用优惠券
    cancelCoupon() {
      this.useCouponCode = '';
      this.load('', 0);
    },

    // 选择支付方式
    selectPayType(type: number) {
      this.select_pay_type = type;
    },

    // 发起支付
    payStart() {
      if (!this.select_pay_type) {
        alert('请选择付款方式');
        return;
      }
      this.load('pay_start', this.select_pay_type);
    },

    // 支付成功
    paySuccess() {
      alert('支付完成');
      if (this.to_path) {
        location.href = this.to_path;
      } else if (this.back) {
        history.back();
      }
    },

    // 开始轮询支付状态
    startStatusCheck() {
      this.stopStatusCheck();
      this.statusCheckTimer = setInterval(() => {
        this.$api.Request(
          {
            url: this.$path.order.pay_check + '/' + this.order_id,
            method: 'GET',
          },
          (result: ApiResponse) => {
            if (this.order) {
              this.order.order.status = result.data.status;
              if (this.paySuccessStatus.indexOf(this.order.order.status) !== -1) {
                this.stopStatusCheck();
                this.paySuccess();
              }
            }
          }
        );
      }, 1000);
    },

    // 停止轮询
    stopStatusCheck() {
      if (this.statusCheckTimer) {
        clearInterval(this.statusCheckTimer);
        this.statusCheckTimer = null;
      }
    },

    // 微信支付
    paytypeWeixin() {
      if (this.order?.pay_action?.data?.qrCode) {
        this.qrCodeUrl = this.order.pay_action.data.qrCode;
        this.qrCodeType = '微信支付';
        this.showQrCode = true;
        this.startStatusCheck();
      }
    },

    // 支付宝支付
    paytypeAlipay() {
      if (this.order?.pay_action?.data?.qrCode) {
        this.qrCodeUrl = this.order.pay_action.data.qrCode;
        this.qrCodeType = '支付宝';
        this.showQrCode = true;
        this.startStatusCheck();
      }
    },

    // 关闭二维码弹窗
    closeQrCode() {
      this.showQrCode = false;
      this.qrCodeUrl = '';
    },

    // 格式化日期
    formatDate(dateStr: string) {
      return this.$api.dayjs(dateStr).format('YYYY-MM-DD HH:mm:ss');
    },
  },
});
</script>

<template>
  <div class="page-order-pay">
    <div class="container">
      <!-- 加载状态 -->
      <div v-if="loading" class="loading-box">
        <div class="spinner"></div>
        <p>加载订单信息...</p>
      </div>

      <template v-else-if="order !== null">
        <!-- 订单信息卡片 -->
        <div class="card mb-6">
          <div class="card-header">
            <CreditCard class="icon" />
            <span>订单信息</span>
          </div>
          <div class="card-body">
            <p class="detail-text">{{ order.order.detail }}</p>
          </div>
        </div>

        <!-- 付款信息卡片 -->
        <div class="card mb-6">
          <div class="card-header">
            <Wallet class="icon" />
            <span>付款信息</span>
          </div>
          <div class="card-body pay-info">
            <div class="info-row">
              <span class="label">订单号：</span>
              <span class="value">{{ order.order.out_trade_no }}</span>
            </div>
            <div class="info-row">
              <span class="label">订单金额：</span>
              <span class="value">{{ order.order.order_price }} 元</span>
            </div>
            <div v-if="order.order.discount_price > 0" class="info-row">
              <span class="label">优惠金额：</span>
              <span class="value text-success">-{{ order.order.discount_price }} 元</span>
            </div>
            <div v-if="order.order.freight_price > 0" class="info-row">
              <span class="label">快递费：</span>
              <span class="value">{{ order.order.freight_price }} 元</span>
            </div>
            <div class="info-row total">
              <span class="label">应付金额：</span>
              <span class="value text-danger">{{ order.buyer_need_pay_price }} 元</span>
            </div>
            <div class="info-row">
              <span class="label">创建时间：</span>
              <span class="value text-muted">{{ formatDate(order.order.created_at) }}</span>
            </div>
            <div v-if="order.order.expired_at" class="info-row">
              <span class="label">
                <Clock class="inline-icon" />
                订单超时：
              </span>
              <span class="value text-muted">{{ formatDate(order.order.expired_at) }}</span>
            </div>
          </div>
        </div>

        <!-- 优惠券 -->
        <template v-if="order.order.status === 0">
          <div class="card mb-6">
            <div class="card-header">
              <span>优惠券</span>
            </div>
            <div class="card-body">
              <template v-if="order.coupon.id">
                <div class="coupon-info">
                  <div class="info-row">
                    <span class="label">优惠券：</span>
                    <span class="value">{{ order.coupon.code }}</span>
                  </div>
                  <div class="info-row">
                    <span class="label">抵扣金额：</span>
                    <span class="value text-success">{{ order.coupon.voucher_price }} 元</span>
                  </div>
                  <div class="info-row">
                    <span class="label">使用说明：</span>
                    <span class="value text-muted">{{ order.coupon.note }}</span>
                  </div>
                </div>
                <button v-if="!order.coupon.used" class="btn btn-outline btn-sm mt-3" @click="cancelCoupon">取消使用</button>
              </template>
              <template v-else>
                <input type="text" class="mr-6 px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-colors" v-model="useCouponCode" placeholder="请输入优惠券">
                <button class="btn btn-outline" @click="useCoupon">使用优惠券</button>
              </template>
            </div>
          </div>
        </template>

        <!-- 支付方式选择 -->
        <template v-if="paySuccessStatus.indexOf(order.order.status) === -1">
          <div class="card mb-6">
            <div class="card-header">
              <span>选择支付方式</span>
            </div>
            <div class="card-body">
              <div
                class="pay-type-item"
                :class="{ active: select_pay_type === 1 }"
                @click="selectPayType(1)"
              >
                <div class="pay-type-icon">
                  <div class="icon-bg wx"><icon-wei-xin /></div>
                </div>
                <span class="pay-type-text">微信支付（扫码）</span>
                <div v-if="select_pay_type === 1" class="pay-type-selected">
                  <CheckCircle class="icon-check" />
                </div>
              </div>
<!--              <div-->
<!--                class="pay-type-item"-->
<!--                :class="{ active: select_pay_type === 2 }"-->
<!--                @click="selectPayType(2)"-->
<!--              >-->
<!--                <div class="pay-type-icon">-->
<!--                  <div class="icon-bg alipay"><icon-alipay /></div>-->
<!--                </div>-->
<!--                <span class="pay-type-text">支付宝（扫码）</span>-->
<!--                <div v-if="select_pay_type === 2" class="pay-type-selected">-->
<!--                  <CheckCircle class="icon-check" />-->
<!--                </div>-->
<!--              </div>-->
              <div
                class="pay-type-item"
                :class="{ active: select_pay_type === 3 }"
                @click="selectPayType(3)"
              >
                <div class="pay-type-icon">
                  <div class="icon-bg wallet"><Wallet /></div>
                </div>
                <div class="pay-type-info">
                  <span class="pay-type-text">钱包余额</span>
                  <span v-if="order" class="pay-type-balance">可用余额：{{ order.user_wallet }} 元</span>
                </div>
                <div v-if="select_pay_type === 3" class="pay-type-selected">
                  <CheckCircle class="icon-check" />
                </div>
              </div>
            </div>
          </div>

          <!-- 支付按钮 -->
          <div class="text-center">
            <button class="btn btn-pay" @click="payStart">
              <span>立即支付 {{ order.buyer_need_pay_price }} 元</span>
            </button>
          </div>
        </template>

        <!-- 支付成功状态 -->
        <template v-else>
          <div class="text-center">
            <div class="success-status">
              <CheckCircle class="success-icon" />
              <h2>支付成功</h2>
            </div>
          </div>
        </template>
      </template>
    </div>

    <!-- 二维码弹窗 -->
    <div v-if="showQrCode" class="modal-overlay" @click.self="closeQrCode">
      <div class="modal-content">
        <div class="modal-header">
          <h3>{{ qrCodeType }}扫码支付</h3>
          <button class="close-btn" @click="closeQrCode">&times;</button>
        </div>
        <div class="modal-body text-center">
          <p class="mb-4">请使用{{ qrCodeType }}扫描二维码完成支付</p>
          <div class="qr-code-box">
            <QrcodeVue :value="qrCodeUrl" :size="200" level="H" />
          </div>
          <p class="text-muted mt-4">支付完成后页面将自动跳转</p>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.page-order-pay {
  min-height: 100vh;
  background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
  padding: 20px;
}

.container {
  max-width: 500px;
  margin: 0 auto;
  padding-top: 20px;
}

/* 加载状态 */
.loading-box {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 60px 20px;
  background: #fff;
  border-radius: 12px;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

.spinner {
  width: 40px;
  height: 40px;
  border: 4px solid #e5e5e5;
  border-top-color: #1d93e7;
  border-radius: 50%;
  animation: spin 1s linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

.loading-box p {
  margin-top: 16px;
  color: #666;
}

/* 卡片样式 */
.card {
  background: #fff;
  border-radius: 12px;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
  overflow: hidden;
}

.card-header {
  display: flex;
  align-items: center;
  padding: 16px 20px;
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: #fff;
  font-weight: 500;
  font-size: 16px;
}

.card-header .icon {
  width: 20px;
  height: 20px;
  margin-right: 8px;
}

.card-body {
  padding: 20px;
}

.detail-text {
  font-size: 16px;
  color: #333;
  line-height: 1.6;
}

/* 付款信息 */
.pay-info .info-row {
  display: flex;
  justify-content: space-between;
  padding: 10px 0;
  border-bottom: 1px solid #f0f0f0;
}

.pay-info .info-row:last-child {
  border-bottom: none;
}

.pay-info .label {
  color: #666;
  font-size: 14px;
  display: flex;
  align-items: center;
}

.pay-info .value {
  color: #333;
  font-size: 14px;
  font-weight: 500;
}

.pay-info .info-row.total .label {
  font-size: 16px;
  font-weight: 500;
}

.pay-info .info-row.total .value {
  font-size: 18px;
  font-weight: 600;
}

.text-danger {
  color: #f68282 !important;
}

.text-success {
  color: #28a745 !important;
}

.text-muted {
  color: #999 !important;
}

.inline-icon {
  width: 14px;
  height: 14px;
  margin-right: 4px;
}

/* 优惠券 */
.coupon-info .info-row {
  padding: 8px 0;
}

/* 支付方式 */
.pay-type-item {
  display: flex;
  align-items: center;
  padding: 16px;
  border: 2px solid #e5e5e5;
  border-radius: 8px;
  margin-bottom: 12px;
  cursor: pointer;
  transition: all 0.3s;
}

.pay-type-item:hover {
  border-color: #1d93e7;
  background: #f8f9ff;
}

.pay-type-item.active {
  border-color: #1d93e7;
  background: linear-gradient(135deg, #e8f4fd 0%, #f0e8ff 100%);
}

.pay-type-icon {
  margin-right: 12px;
}

.icon-bg {
  width: 40px;
  height: 40px;
  padding: 4px;
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
}

.icon-bg.wx {
  background: #07c160;
}

.icon-bg.alipay {
  background: #1677ff;
}

.icon-bg.wallet {
  background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
}

.pay-type-text {
  flex: 1;
  font-size: 15px;
  color: #333;
}

.pay-type-info {
  flex: 1;
  display: flex;
  flex-direction: column;
}

.pay-type-balance {
  font-size: 13px;
  color: #28a745;
  margin-top: 4px;
}

.pay-type-selected {
  color: #1d93e7;
}

.icon-check {
  width: 24px;
  height: 24px;
}

/* 按钮样式 */
.btn {
  padding: 8px 20px;
  border-radius: 8px;
  border: none;
  cursor: pointer;
  font-size: 15px;
  transition: all 0.3s;
}

.btn-outline {
  background: transparent;
  border: 1px solid #1d93e7;
  color: #1d93e7;
}

.btn-outline:hover {
  background: #1d93e7;
  color: #fff;
}

.btn-sm {
  padding: 8px 16px;
  font-size: 14px;
}

.btn-pay {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: #fff;
  font-size: 18px;
  font-weight: 500;
  padding: 16px 60px;
  box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
}

.btn-pay:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 16px rgba(102, 126, 234, 0.5);
}

.btn-pay:active {
  transform: translateY(0);
}

/* 成功状态 */
.success-status {
  padding: 40px 20px;
  background: #fff;
  border-radius: 12px;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
  display: flex;
  flex-direction: row;
  align-items: center;
  justify-content: center;
  gap: 25px;
}

.success-icon {
  width: 50px;
  height: 50px;
  color: #28a745;
}

.success-status h2 {
  font-size: 24px;
  color: #333;
  margin: 0;
}

/* 弹窗 */
.modal-overlay {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  background: rgba(0, 0, 0, 0.5);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1000;
}

.modal-content {
  background: #fff;
  border-radius: 12px;
  max-width: 400px;
  width: 90%;
  max-height: 90vh;
  overflow-y: auto;
}

.modal-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 16px 20px;
  border-bottom: 1px solid #e5e5e5;
}

.modal-header h3 {
  margin: 0;
  font-size: 18px;
  color: #333;
}

.close-btn {
  background: none;
  border: none;
  font-size: 24px;
  color: #999;
  cursor: pointer;
  padding: 0;
  width: 32px;
  height: 32px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.close-btn:hover {
  color: #333;
}

.modal-body {
  padding: 20px;
}

.qr-code-box {
  padding: 20px;
  background: #f8f9fa;
  border-radius: 8px;
  display: inline-block;
}

.mb-4 {
  margin-bottom: 16px;
}

.mt-3 {
  margin-top: 12px;
}

.mt-4 {
  margin-top: 16px;
}

.mb-6 {
  margin-bottom: 24px;
}

.text-center {
  text-align: center;
}
</style>
