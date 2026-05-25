<script lang="ts">
import { defineComponent } from 'vue';
import { ArrowLeft, ShoppingCart, CheckCircle } from 'lucide-vue-next';
import ShopGoodsTestCard from '../../components/shop/GoodsTestCard.vue';

type GoodsItem = {
  num: number;
  goods_id: number;
  goods_name: string;
  type: string;
  type_name: string;
};

type PackageDetail = {
  id: number;
  title: string;
  detail: string;
  goods: GoodsItem[];
  price: number;
};

export default defineComponent({
  name: 'ShopPackageDetail',
  components: {
    ArrowLeft,
    ShoppingCart,
    CheckCircle,
    ShopGoodsTestCard,
  },
  data() {
    return {
      packageId: 0,
      package: null as PackageDetail | null,
      loading: false,
      buying: false,
      goodsTypeList: [] as string[],
      goodsData: {
        buy_nb: 1
      } as Record<any, any>
    };
  },
  watch: {
    'goodsData': {
      deep: true,
      handler: function() {
        if (this.goodsData.buy_nb > 1000) this.goodsData.buy_nb = 1000;
        if (this.goodsData.buy_nb < 1) this.goodsData.buy_nb = 1;
      }
    }
  },
  mounted() {
    const routeId = this.$route.params?.id;
    if (routeId) {
      this.packageId = Number(routeId);
      this.loadDetail();
    }
  },
  methods: {
    // 加载商品包详情
    loadDetail() {
      this.loading = true;
      this.$api.Request(
        {
          url: this.$path.userCenter.shop.packageDetail.replace(':id', String(this.packageId)),
          method: 'GET',
        },
        (result: any) => {
          this.loading = false;
          if (result.status === 'success') {
            this.package = result.data;
            for (const item of this.package?.goods as GoodsItem[]) {
              this.goodsTypeList.push(item.type);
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

    // 返回上一页
    goBack() {
      this.$router.back();
    },

    // 购买
    buy() {
      if (this.buying) return;
      this.buying = true;

      this.$api.Request(
        {
          url: this.$path.userCenter.shop.packageBuy.replace(':id', String(this.packageId)),
          method: 'POST',
          data: this.goodsData
        },
        (result: any) => {
          this.buying = false;
          if (result.status === 'success') {
            // 跳转到 order 模块的支付页面
            location.href = `/order#/pay?order_id=${result.data.order_id}&to_path=${encodeURIComponent(`/user#/order/detail?id=${result.data.order_id}`)}`;

          } else {
            alert(result.message || '购买失败');
          }
        },
        (error: any) => {
          this.buying = false;
          console.error(error);
          alert('购买失败');
        }
      );
    },

    // 格式化价格
    formatPrice(price: number) {
      return price.toFixed(2);
    },

    goodTestCard(val: any) {
      this.goodsData.group_id = val.group_id;
      this.goodsData.view_report = val.view_report;
    },

  },
});
</script>

<template>
  <div class="page-shop-detail">
    <div class="header">
      <button class="btn-back" @click="goBack">
        <ArrowLeft class="icon" />
        返回
      </button>
      <h1 class="title">商品详情</h1>
    </div>

    <div class="container">
      <!-- 加载状态 -->
      <div v-if="loading" class="loading-box">
        <div class="spinner"></div>
        <p>加载商品详情...</p>
      </div>

      <!-- 商品详情 -->
      <template v-else-if="package !== null">
        <div class="detail-card">
          <h2 class="detail-title">{{ package.title }}</h2>
          <p class="detail-desc">{{ package.detail }}</p>

          <div class="price-section">
            <span class="price-label">价格：</span>
            <span class="price-value">¥{{ formatPrice(package.price) }}</span>
          </div>

          <div class="goods-section">
            <h3 class="section-title">包含商品</h3>
            <div class="goods-list">
              <div
                v-for="goods in package.goods"
                :key="goods.goods_id"
                class="goods-item"
              >
                <div class="goods-info">
                  <div class="goods-name">{{ goods.goods_name }}</div>
                  <div class="goods-type">{{ goods.type_name }}</div>
                </div>
                <div class="goods-num">x{{ goods.num }}</div>
              </div>
            </div>
          </div>
        </div>

        <div class="detail-card">
          <div class="flex flex-row items-center">
            <label>购买数量：</label>
            <input class="px-3 w-80 py-1 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" value="1" v-model="goodsData.buy_nb" type="number" max="1000" placeholder="最大1000份" />
          </div>
        </div>

        <template v-if="goodsTypeList.indexOf('TestCard') != -1">
          <ShopGoodsTestCard @change="goodTestCard" />
        </template>

        <div class="action-section mt-6">
          <button class="btn-buy" @click="buy" :disabled="buying">
            <ShoppingCart class="icon" />
            <span>{{ buying ? '处理中...' : '立即购买' }}</span>
          </button>
        </div>

      </template>
    </div>
  </div>
</template>

<style lang="scss">
.page-shop-detail {
  .header {
    max-width: 600px;
    margin: 0 auto 20px;
    display: flex;
    align-items: center;
  }

  .btn-back {
    display: flex;
    align-items: center;
    padding: 8px 16px;
    background: #fff;
    border: 1px solid #e5e5e5;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.3s;
    font-size: 14px;
    color: #333;
    margin-right: 16px;
  }

  .btn-back:hover {
    background: #f8f9fa;
    border-color: #1d93e7;
    color: #1d93e7;
  }

  .btn-back .icon {
    width: 16px;
    height: 16px;
    margin-right: 4px;
  }

  .title {
    font-size: 20px;
    font-weight: 600;
    color: #333;
    margin: 0;
  }

  .container {
    max-width: 600px;
    margin: 0 auto;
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

  /* 详情卡片 */
  .detail-card {
    background: #fff;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
  }
  .detail-card + .detail-card {
    margin-top: 16px;
  }

  .detail-title {
    font-size: 22px;
    font-weight: 600;
    color: #333;
    margin: 0 0 12px 0;
  }

  .detail-desc {
    font-size: 14px;
    color: #666;
    line-height: 1.8;
    margin: 0 0 10px 0;
  }

  .price-section {
    display: flex;
    align-items: baseline;
    padding: 6px 0;
    border-top: 1px solid #e5e5e5;
    border-bottom: 1px solid #e5e5e5;
    margin-bottom: 20px;
  }

  .price-label {
    font-size: 14px;
    color: #666;
    margin-right: 8px;
  }

  .price-value {
    font-size: 32px;
    font-weight: 700;
    color: #f68282;
  }

  .goods-section {
  }

  .section-title {
    font-size: 16px;
    font-weight: 600;
    color: #333;
    margin: 0 0 12px 0;
  }

  .goods-list {
    background: #f8f9fa;
    border-radius: 8px;
    padding: 12px;
  }

  .goods-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 6px;
    background: #fff;
    border-radius: 6px;
    margin-bottom: 8px;
  }

  .goods-item:last-child {
    margin-bottom: 0;
  }

  .goods-info {
    flex: 1;
  }

  .goods-name {
    font-size: 15px;
    color: #333;
    margin-bottom: 4px;
  }

  .goods-type {
    font-size: 12px;
    color: #999;
  }

  .goods-num {
    font-size: 16px;
    font-weight: 600;
    color: #1d93e7;
  }

  .action-section {
    text-align: center;
  }

  .btn-buy {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    padding: 8px 40px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: #fff;
    border: none;
    border-radius: 12px;
    cursor: pointer;
    transition: all 0.3s;
    font-size: 18px;
    font-weight: 500;
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
  }

  .btn-buy:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(102, 126, 234, 0.5);
  }

  .btn-buy:active:not(:disabled) {
    transform: translateY(0);
  }

  .btn-buy:disabled {
    opacity: 0.6;
    cursor: not-allowed;
  }

  .btn-buy .icon {
    width: 22px;
    height: 22px;
    margin-right: 8px;
  }
}

</style>
