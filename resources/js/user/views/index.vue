<script lang="ts">
import { defineComponent } from 'vue';
import { Account } from '@/user/account';

export default defineComponent({
  name: 'PageUserCenterIndex',
  setup() {
    return {
      Account,
    };
  },
  data() {
    return {
      pageData: {
        testcard: [] as {
          goods_id: number;
          goods_name: string;
          count: number;
          use: number;
        }[],
      },
      sharelink: '',
    };
  },
  mounted(): any {
    this.sharelink = window.location.origin;
    this.$api.Request(
      {
        url: this.$path.userCenter.index.index,
      },
      (result) => {
        if (result.status == 'success') {
          this.pageData = result.data;
        }
      },
    );
  },
});
</script>

<template>
  <div class="max-w-350">
    <div>
      <img
        class="rounded-2xl"
        src="https://1251015137.file.sizhixn.com/center/user/index/topcover.jpg"
      />
    </div>
    <div class="mt-6 text-[20px] font-semibold">测评卡统计</div>
    <div class="mt-2 grid grid-cols-4 gap-4 rounded-2xl bg-amber-50 p-6">
      <div
        class="rounded-[10px] bg-white p-4"
        v-for="(item, index) in pageData.testcard"
        :key="index"
      >
        <div class="text-[18px] text-gray-800">{{ item.goods_name }}</div>
        <div class="mt-2 text-[14px] text-gray-500">总计：{{ item.count }}</div>
        <div class="text-[14px] text-amber-500">已用：{{ item.use }}</div>
        <div class="text-[14px] text-emerald-500">
          剩余：{{ item.count - item.use }}
        </div>
      </div>
    </div>

    <div class="mt-6 text-[20px] font-semibold">添加客服微信进专属答疑群</div>
    <div class="mt-2 inline-block rounded-3xl bg-white p-4">
      <img src="../../../assets/0c56ef87d7ae1e5b06a6429725780f0f.png" width="300" />
    </div>

    <div class="mt-6 text-[20px] font-semibold">您的专属推广链接</div>
    <div class="mt-2 rounded-2xl bg-white p-6">
      <div class="text-cyan-600">
        {{ sharelink + `/user#/account/login?share=${Account.info.user_id}` }}
      </div>
      <div class="mt-2">邀请新用户注册，您可获得5000算力。</div>
    </div>
  </div>
</template>
