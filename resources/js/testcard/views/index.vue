<script lang="ts">
import { defineComponent } from 'vue';
import type { ApiResponse } from '@/plugins/Api';
import UserInfoForm from '../components/UserInfoForm.vue';
import TestStatus from '../components/TestStatus.vue';
import type { FormOption } from '../components/UserInfoForm.vue';
import { Loader2 } from 'lucide-vue-next';
// import result from "@/order/views/result.vue";

export default defineComponent({
  name: "testCardPageIndex",
  components: {
    UserInfoForm,
    TestStatus,
    Loader2,
  },
  data() {
    return {
      loading: false,
      goods: {
        name: '', // 测评产品名称
        info_limit: {} as Record<any, any>, // 受测者填写资料限制
      },
      card: {
        id: 0,
        view_report: false, // 是否可看报告
        api_test_id: 0, // 测评记录编号
        api_report_id: 0, // 生成的报告编号
        test_finish: false, // 是否完成测评
        report_finish: false, // 报告是否生成
        user_info: {} as Record<any, any>, // 受测者信息
        exchange_log: {} as Record<any, any>, // 附带产品兑换记录
        expired_at: '', // 过期日期
      },
      page: {
        testcard_logo: '', // 机构logo图片
        testcard_info_form: null as FormOption[] | null, // 机构定义的受测者信息表单
      },
    };
  },
  mounted(): any {
    this.saveAndLoad();
  },
  methods: {
   saveAndLoad(
     action = '',
     data: Record<any, any>|null = null
   ) {
      this.loading = true;
      this.$api.Request(
        {
          url: this.$path.testcard.index + (action ? `?action=${action}` : ''),
          method: action ? 'POST' : 'GET',
          data
        },
        (response: ApiResponse) => {
          this.loading = false;
          if (response.status === 'success') {
            this.goods = response.data.goods;
            this.card = response.data.card;
            this.page = response.data.page;
          } else {
            alert(response.message)
          }
        },
        fail => {
          this.loading = false;
          console.debug(fail);
          alert('加载错误，稍后重试');
        }
      );
    },
    handleUserInfoSubmit(data: Record<any, any>) {
      this.saveAndLoad('saveInfo', data);
    },
    handleStartTest() {
      this.loading = true;
      this.$api.Request({
        url: this.$path.testcard.start,
        method: 'GET'
      }, result => {
        if (result.status == 'success') {
          location.href = result.data.url;
        } else {
          alert(result.message)
        }
      }, fail => {
        console.debug(fail)
        alert('加载失败，请稍后重试');
      }, () => {
        this.loading = false;
      });
    },
    handleViewReport() {
      this.loading = true;
      this.$api.Request({
        url: this.$path.testcard.report,
        method: 'GET'
      }, result => {
        if (result.status == 'success') {
          window.open(result.data.url);
        } else {
          alert(result.message)
        }
      }, fail => {
        console.debug(fail)
        alert('加载失败，请稍后重试');
      }, () => {
        this.loading = false;
      });
    },
    handleLogout() {
      this.loading = true;
      this.$api.Request({
        url: this.$path.testcard.logout,
        method: 'GET'
      }, result => {
        if (result.status == 'success') {
          location.hash = '/login';
        } else {
          alert(result.message)
        }
      }, fail => {
        console.debug(fail)
        alert('加载失败，请稍后重试');
      }, () => {
        this.loading = false;
      });
    },
  }
});
</script>

<template>
  <div class="min-h-screen flex items-center justify-center bg-linear-to-br from-slate-50 to-slate-100 p-8">
    <!-- 加载遮罩层 -->
    <div
      v-if="loading"
      class="fixed inset-0 bg-black/50 flex items-center justify-center z-[1000]"
    >
      <div class="bg-white rounded-xl p-6 flex flex-col items-center space-y-4">
        <Loader2 class="h-10 w-10 text-blue-600 animate-spin" />
        <p class="text-slate-600 font-medium">加载中...</p>
      </div>
    </div>

    <div class="w-full max-w-md">
      <!-- 上部分：居中图片（框外） -->
      <div class="flex justify-center mb-4">
        <img v-if="page.testcard_logo" :src="page.testcard_logo" alt="Logo" class="max-h-32 object-contain" />
        <img v-else src="../../../assets/sz-logo.png" alt="Logo" class="max-h-32 object-contain" />
      </div>

      <!-- 下部分：内容区域（白色卡片框） -->
      <div class="p-8 bg-white rounded-2xl shadow-xl">
        <div class="space-y-6">
          <!-- 加载中 -->
          <template v-if="!card.id">
            <div class="flex justify-center items-center py-8">
              <p class="text-slate-500">加载中...</p>
            </div>
          </template>
          <template v-else>
            <!-- 用户信息表单：当 card.user_info 没有内容时显示 -->
            <UserInfoForm
              v-if="!card.user_info || Object.keys(card.user_info).length === 0"
              :testcard-info-form="page.testcard_info_form"
              :info-limit="goods.info_limit"
              @submit="handleUserInfoSubmit"
            />
            <!-- 测评状态：当 card.user_info 有内容时显示 -->
            <TestStatus
              v-else
              :goods-name="goods.name"
              :card-id="card.id"
              :api-test-id="card.api_test_id"
              :api-report-id="card.api_report_id"
              :test-finish="card.test_finish"
              :report-finish="card.report_finish"
              :view-report="card.view_report"
              @start="handleStartTest"
              @continue="handleStartTest"
              @view-report="handleViewReport"
              @refresh="saveAndLoad"
            />
          </template>
        </div>
      </div>

      <!-- 退出登录按钮 -->
      <div class="mt-6">
        <button
          @click="handleLogout"
          class="w-full py-2.5 px-4 bg-amber-200 active:bg-slate-300 text-blue-950 font-medium rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-slate-500 focus:ring-offset-2"
        >退出登录</button>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* 可以添加一些额外的样式 */
</style>
