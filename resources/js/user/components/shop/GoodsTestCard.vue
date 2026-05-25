<script lang="ts">
import { defineComponent } from 'vue'
export default defineComponent({
  name: 'ShopGoodTestCard',
  data() {
    return {
      group_id: '',
      view_report: false,
    };
  },
  emits: [
    'change'
  ],
  mounted(): any {
    this.view_report = true;
    this.change();
  },
  methods: {
    change() {
      this.$emit('change', {
        group_id: this.group_id,
        view_report: this.view_report,
      });
    }
  }
});
</script>

<template>
  <div class="detail-card shop-goods-test-card">
    <div class="title">测评卡选项</div>
    <form class="form mt-2">
      <div class="form-item">
        <label class="w-40">新卡添加到分组：</label>
        <input @change="change" class="px-3 w-80 py-1 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none" v-model.number="group_id" type="number" placeholder="请填写分组编号" />
      </div>
      <div class="form-item">
        <label class="w-40">受测者可看报告：</label>
        <input @change="change" v-model="view_report" type="checkbox" class="checkbox" />
      </div>
    </form>
  </div>
</template>

<style scoped>
.shop-goods-test-card {
  .title {
    font-size: 18px;
    font-weight: 500;
  }
  .form {
    display: flex;
    flex-direction: column;
    gap: 12px;
  }
  .form-item {
    display: flex;
    align-items: center;
    gap: 8px;
  }
  .checkbox {
    width: 16px;
    height: 16px;
  }
}


</style>
