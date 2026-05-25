<script lang="ts">
import { defineComponent } from 'vue';
import { MapPin, Phone, User, MessageSquare, Edit2, Trash2, Star } from 'lucide-vue-next';
import type { ApiResponse } from '@/plugins/Api';

interface AddressItem {
  id: number;
  receiver: string;
  phone: string;
  province_code: string;
  province: string;
  city_code: string;
  city: string;
  area_code: string;
  area: string;
  town_code: string;
  town: string;
  detail_address: string;
  remark: string | null;
  is_default: boolean;
  full_address: string;
}

export default defineComponent({
  name: 'AddressList',
  components: {
    MapPin,
    Phone,
    User,
    MessageSquare,
    Edit2,
    Trash2,
    Star,
  },
  data() {
    return {
      addresses: [] as AddressItem[],
      loading: false,
    };
  },
  mounted() {
    this.loadAddresses();
  },
  methods: {
    loadAddresses() {
      this.loading = true;
      this.$api.Request(
        {
          url: this.$path.userCenter.address.list,
          method: 'GET',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.addresses = response.data || [];
          }
        },
        (error: any) => {
          console.error('加载地址列表失败', error);
        },
        () => {
          this.loading = false;
        }
      );
    },
    goToAdd() {
      location.hash = '/address/form';
    },
    goToEdit(id: number) {
      location.hash = `/address/form?id=${id}`;
    },
    deleteAddress(id: number) {
      if (!confirm('确定要删除这个收货地址吗？')) {
        return;
      }
      this.$api.json(
        {
          url: this.$path.userCenter.address.action.replace(':id', id.toString()) + '?action=delete',
          method: 'DELETE',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.loadAddresses();
          } else {
            alert(response.message || '删除失败');
          }
        },
        (error: any) => {
          alert(error?.response?.data?.message || '删除失败，请稍后重试');
        }
      );
    },
    setDefault(id: number) {
      this.$api.json(
        {
          url: this.$path.userCenter.address.action.replace(':id', id.toString()) + '?action=setDefault',
          method: 'POST',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            this.loadAddresses();
          } else {
            alert(response.message || '设置失败');
          }
        },
        (error: any) => {
          alert(error?.response?.data?.message || '设置失败，请稍后重试');
        }
      );
    },
  },
});
</script>

<template>
  <div class="p-6 max-w-5xl mx-auto">
    <!-- 页面头部 -->
    <div class="flex items-center justify-between mb-6">
      <h1 class="text-2xl font-bold text-slate-800">收货地址管理</h1>
      <button
        @click="goToAdd"
        class="flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg transition-all duration-200"
      >
        <span class="text-lg">+</span>
        新增地址
      </button>
    </div>

    <!-- 地址列表 -->
    <div v-if="loading" class="text-center py-12">
      <div class="inline-block animate-spin rounded-full h-8 w-8 border-4 border-blue-600 border-t-transparent"></div>
      <p class="mt-4 text-slate-500">加载中...</p>
    </div>

    <div v-else-if="addresses.length === 0" class="text-center py-12 bg-white rounded-xl shadow-sm">
      <MapPin class="h-16 w-16 text-slate-300 mx-auto mb-4" />
      <p class="text-slate-500 mb-4">暂无收货地址</p>
      <button
        @click="goToAdd"
        class="px-6 py-2 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg transition-all duration-200"
      >
        添加第一个地址
      </button>
    </div>

    <div v-else class="space-y-4">
      <div
        v-for="addr in addresses"
        :key="addr.id"
        class="bg-white rounded-xl shadow-sm p-5 border border-slate-100 hover:shadow-md transition-shadow duration-200"
        :class="{ 'ring-2 ring-blue-500': addr.is_default }"
      >
        <div class="flex items-start justify-between">
          <div class="flex-1">
            <!-- 收件人信息 -->
            <div class="flex items-center gap-3 mb-2">
              <div class="flex items-center gap-1.5 text-slate-700">
                <User class="h-4 w-4 text-slate-400" />
                <span class="font-medium">{{ addr.receiver }}</span>
              </div>
              <div class="flex items-center gap-1.5 text-slate-600">
                <Phone class="h-4 w-4 text-slate-400" />
                <span>{{ addr.phone }}</span>
              </div>
              <span
                v-if="addr.is_default"
                class="px-2 py-0.5 bg-blue-100 text-blue-700 text-xs font-medium rounded"
              >
                默认
              </span>
            </div>

            <!-- 地址信息 -->
            <div class="flex items-start gap-2 text-slate-600 mb-2">
              <MapPin class="h-4 w-4 text-slate-400 mt-0.5 flex-shrink-0" />
              <p class="text-sm">{{ addr.full_address }} {{ addr.detail_address }}</p>
            </div>

            <!-- 备注信息 -->
            <div v-if="addr.remark" class="flex items-start gap-2 text-slate-500">
              <MessageSquare class="h-4 w-4 text-slate-400 mt-0.5 flex-shrink-0" />
              <p class="text-sm">{{ addr.remark }}</p>
            </div>
          </div>

          <!-- 操作按钮 -->
          <div class="flex flex-col gap-2 ml-4">
            <button
              v-if="!addr.is_default"
              @click="setDefault(addr.id)"
              class="flex items-center gap-1 px-3 py-1.5 text-sm text-amber-600 hover:bg-amber-50 rounded transition-colors duration-200"
              title="设为默认"
            >
              <Star class="h-4 w-4" />
              设为默认
            </button>
            <button
              @click="goToEdit(addr.id)"
              class="flex items-center gap-1 px-3 py-1.5 text-sm text-blue-600 hover:bg-blue-50 rounded transition-colors duration-200"
            >
              <Edit2 class="h-4 w-4" />
              编辑
            </button>
            <button
              @click="deleteAddress(addr.id)"
              class="flex items-center gap-1 px-3 py-1.5 text-sm text-red-600 hover:bg-red-50 rounded transition-colors duration-200"
            >
              <Trash2 class="h-4 w-4" />
              删除
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
</style>
