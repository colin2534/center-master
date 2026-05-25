<script lang="ts">
import { defineComponent } from 'vue';
import { Package } from 'lucide-vue-next';
import { ApiResponse, PaginatorQueryResponse_Meta_Pagination, PaginatorQueryResponse } from '@/plugins/Api';
import Paginator from '@/components/Paginator.vue';

type PackageItem = {
  id: number;
  title: string;
  detail: string;
  goods: Array<{
    num: number;
    goods_id: number;
    goods_name: string;
    type: string;
    type_name: string;
  }>;
  price: number;
};

export default defineComponent({
  name: 'ShopIndex',
  components: {
    Package,
    Paginator,
  },
  data() {
    return {
      packages: [] as PackageItem[],
      loading: false,
      pagination: {
        count: 0,
        current_page: 1,
        per_page: 20,
        total: 0,
        total_pages: 0,
      } as PaginatorQueryResponse_Meta_Pagination,
    };
  },
  mounted() {
    this.loadPackages();
  },
  methods: {
    // 加载商品包列表
    loadPackages(page = 1) {
      this.loading = true;
      this.$api.Request(
        {
          url: this.$path.userCenter.shop.packageList,
          method: 'GET',
          params: {
            page
          },
        },
        (result: ApiResponse) => {
          this.loading = false;
          if (result.status === 'success') {
            const d = result.data as PaginatorQueryResponse;
            this.packages = d.list;
            this.pagination = d.meta.pagination;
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

    // 分页变化
    handlePageChange(page: number) {
      this.loadPackages(page);
    },

    // 查看商品包详情
    viewDetail(packageId: number) {
      this.$router.push({ name: 'ShopPackageDetail', params: { id: packageId } });
    },

    // 格式化价格
    formatPrice(price: number) {
      return price.toFixed(2);
    },

    // 获取显示的商品列表（最多显示 3 个）
    getDisplayGoods(goods: PackageItem['goods']) {
      if (goods.length <= 3) {
        return goods;
      }
      return goods.slice(0, 3);
    },

    // 是否有多余商品
    hasMoreGoods(goods: PackageItem['goods']) {
      return goods.length > 3;
    },
  },
});
</script>

<template>
  <div class="page-shop-index">
    <!-- 标题 -->
    <h1 class="page-title">商店</h1>

    <!-- 加载状态 -->
    <div v-if="loading" class="loading-box">
      <div class="spinner"></div>
      <p>加载商品列表...</p>
    </div>

    <!-- 商品列表 -->
    <template v-else>
      <div v-if="packages.length === 0" class="empty-box">
        <Package class="empty-icon" />
        <p>暂无商品</p>
      </div>

      <div v-else class="package-list">
        <div
          v-for="pkg in packages"
          :key="pkg.id"
          class="package-card"
          @click="viewDetail(pkg.id)"
        >
          <div class="package-title">{{ pkg.title }}</div>
          <div class="package-detail">{{ pkg.detail }}</div>
          <div class="package-goods">
            <div
              v-for="(goods, index) in getDisplayGoods(pkg.goods)"
              :key="goods.goods_id"
              class="goods-item"
            >
              <span class="goods-name">{{ goods.goods_name }}</span>
              <span class="goods-num">x{{ goods.num }}</span>
            </div>
            <div v-if="hasMoreGoods(pkg.goods)" class="goods-item goods-more">
              <span class="goods-more-text">点击查看更多</span>
            </div>
          </div>
          <div class="package-footer">
            <div class="price-box">
              <span class="price-label">价格：</span>
              <span class="price-value">¥{{ formatPrice(pkg.price) }}</span>
            </div>
            <button class="btn-detail">查看详细</button>
          </div>
        </div>
      </div>

      <!-- 分页 -->
      <template v-if="packages.length">
        <paginator
          :count="pagination.count"
          :current_page="pagination.current_page"
          :per_page="pagination.per_page"
          :total="pagination.total"
          :total_pages="pagination.total_pages"
          @page-change="handlePageChange"
        />
      </template>
    </template>
  </div>
</template>

<style lang="scss">
.page-shop-index {

  .page-title {
    font-size: 24px;
    font-weight: 600;
    color: #333;
    margin: 0 0 20px 0;
  }

  /* 加载状态 */
  .loading-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 60px 20px;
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

  /* 空状态 */
  .empty-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 60px 20px;
  }

  .empty-icon {
    width: 64px;
    height: 64px;
    color: #ccc;
    margin-bottom: 16px;
  }

  .empty-box p {
    color: #999;
    font-size: 16px;
    margin: 0;
  }

  /* 商品列表 - 网格布局 */
  .package-list {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    justify-content: flex-start;
  }

  /* 商品包卡片 */
  .package-card {
    background: #fff;
    border: 1px solid #e5e5e5;
    border-radius: 12px;
    padding: 20px;
    cursor: pointer;
    transition: all 0.3s;
    width: 400px;
    height: 320px;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
  }

  .package-card:hover {
    border-color: #1d93e7;
    box-shadow: 0 8px 24px rgba(29, 147, 235, 0.2);
    transform: translateY(-4px);
  }

  .package-title {
    font-size: 18px;
    font-weight: 600;
    color: #333;
    margin: 0 0 10px 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .package-detail {
    font-size: 14px;
    color: #666;
    line-height: 1.6;
    margin: 0 0 16px 0;
    overflow: hidden;
    text-overflow: ellipsis;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    flex-grow: 1;
  }

  .package-goods {
    background: #f8f9fa;
    border-radius: 6px;
    padding: 10px;
    margin-bottom: 12px;
    overflow: hidden;
  }

  .goods-item {
    display: flex;
    justify-content: space-between;
    padding: 4px 0;
    font-size: 13px;
    border-bottom: 1px solid #eee;
  }

  .goods-item:last-child {
    border-bottom: none;
  }

  .goods-name {
    color: #333;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    flex: 1;
    margin-right: 8px;
  }

  .goods-num {
    color: #1d93e7;
    font-weight: 500;
    white-space: nowrap;
  }

  .goods-more {
    justify-content: center;
    padding: 6px 0;
  }

  .goods-more-text {
    color: #1d93e7;
    font-size: 12px;
    font-weight: 500;
  }

  .package-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-top: 1px solid #f0f0f0;
    padding-top: 16px;
  }

  .price-box {
    display: flex;
    align-items: baseline;
  }

  .price-label {
    font-size: 14px;
    color: #666;
    margin-right: 6px;
  }

  .price-value {
    font-size: 24px;
    font-weight: 700;
    color: #f68282;
  }

  .btn-detail {
    padding: 8px 24px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: #fff;
    border: none;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s;
    box-shadow: 0 2px 8px rgba(102, 126, 234, 0.3);
  }

  .btn-detail:hover {
    box-shadow: 0 4px 16px rgba(102, 126, 234, 0.5);
    transform: translateY(-1px);
  }

  .btn-detail:active {
    transform: translateY(0);
  }
}

</style>
