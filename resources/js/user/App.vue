<script lang="ts">
import { defineComponent } from 'vue';
import { Account } from '@/user/account';

export default defineComponent({
  name: 'App.vue',
  mounted(): any {
    this.load();
    this.$event_on('Account.Login', () => {
      this.load();
    });
  },
  methods: {
    load() {
      this.$api.Request(
        {
          url: this.$path.userCenter.account.info,
          method: 'GET',
        },
        (response) => {
          if (response.status === 'success') {
            Account.login = true;
            Account.info = response.data;
          }
        },
      );
    },
  },
});
</script>

<template>
  <router-view />
</template>

<style></style>
