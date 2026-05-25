<script lang="ts">
import {defineComponent} from 'vue'

export default defineComponent({
  name: "payed"
})
</script>

<template>
<div class="page-order-payed flex flex-col items-center">
  <div class="payed text-white text-center pt-6 pb-6 pl-10 pr-10 rounded-[15px] text-[22px]">订单支付完成，可以关闭本页面</div>
</div>
</template>

<style>
.page-order-payed {
  min-height: 100vh;
  background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
  padding: 20px;
  .payed {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  }
}
</style>
