<script lang="ts">
import { defineComponent } from 'vue';
import { ArrowLeft, Save, User, Phone, MapPin, MessageSquare, Home } from 'lucide-vue-next';
import { RegionFullSelects } from 'v-region';
import type { RegionValues, RegionModel } from 'v-region';
import type { ApiResponse } from '@/plugins/Api';

interface AddressForm {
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
  remark: string;
  is_default: boolean;
}

interface FormErrors {
  receiver?: string;
  phone?: string;
  province_code?: string;
  city_code?: string;
  district_code?: string;
  town_code?: string;
  detail_address?: string;
  remark?: string;
}

export default defineComponent({
  name: 'AddressForm',
  components: {
    ArrowLeft,
    Save,
    User,
    Phone,
    MapPin,
    MessageSquare,
    Home,
    RegionFullSelects,
  },
  data() {
    return {
      form: {
        receiver: '',
        phone: '',
        province_code: '',
        province: '',
        city_code: '',
        city: '',
        area_code: '',
        area: '',
        town_code: '',
        town: '',
        detail_address: '',
        remark: '',
        is_default: false,
      } as AddressForm,
      region: {
        province: '',
        city: '',
        area: '',
        town: '',
      } as RegionValues,
      errors: {} as FormErrors,
      loading: false,
      isEdit: false,
      addressId: null as number | null,
    };
  },
  mounted() {
    // 检查是否是编辑模式
    if (this.$route.query?.id) {
      this.isEdit = true;
      this.addressId = parseInt(this.$route.query?.id as string);
      this.loadAddress(this.addressId);
    }
  },
  methods: {
    loadAddress(id: number) {
      this.loading = true;
      this.$api.Request(
        {
          url: this.$path.userCenter.address.detail.replace(':id', id.toString()),
          method: 'GET',
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            const data = response.data;
            this.form.receiver = data.receiver;
            this.form.phone = data.phone;
            this.form.province_code = data.province_code;
            this.form.province = data.province;
            this.form.city_code = data.city_code;
            this.form.city = data.city;
            this.form.area_code = data.area_code;
            this.form.area = data.area;
            this.form.town_code = data.town_code;
            this.form.town = data.town;
            this.form.detail_address = data.detail_address;
            this.form.remark = data.remark || '';
            this.form.is_default = data.is_default;

            // 设置区域选择器的值
            this.region = {
              province: data.province_code,
              city: data.city_code,
              area: data.area_code,
              town: data.town_code,
            };
          } else {
            alert(response.message || '加载地址详情失败');
            location.hash = '/address/list';
          }
        },
        (error: any) => {
          console.error('加载地址详情失败', error);
          alert('加载失败，请稍后重试');
        },
        () => {
          this.loading = false;
        }
      );
    },

    // 验证手机号格式（中国大陆）
    validatePhone(phone: string): boolean {
      const phoneRegex = /^1[3-9]\d{9}$/;
      return phoneRegex.test(phone);
    },

    // 表单验证
    validateForm(): boolean {
      this.errors = {};

      if (!this.form.receiver) {
        this.errors.receiver = '请输入收件人姓名';
        return false;
      }

      if (!this.form.phone) {
        this.errors.phone = '请输入手机号';
        return false;
      }
      if (!this.validatePhone(this.form.phone)) {
        this.errors.phone = '手机号格式不正确';
        return false;
      }

      if (!this.region.province) {
        this.errors.province_code = '请选择省份';
        return false;
      }
      if (!this.region.city) {
        this.errors.city_code = '请选择城市';
        return false;
      }
      if (!this.region.area) {
        this.errors.district_code = '请选择区县';
        return false;
      }
      if (!this.region.town) {
        this.errors.town_code = '请选择乡镇/街道';
        return false;
      }

      if (!this.form.detail_address) {
        this.errors.detail_address = '请输入详细地址';
        return false;
      }

      return true;
    },

    // 处理区域选择变化
    handleRegionChange(data: RegionModel) {
      this.form.province_code = data.province?.key ?? '';
      this.form.province = data.province?.value ?? '';
      this.form.city_code = data.city?.key ?? '';
      this.form.city = data.city?.value ?? '';
      this.form.area_code = data.area?.key ?? '';
      this.form.area = data.area?.value ?? '';
      this.form.town_code = data.town?.key ?? '';
      this.form.town = data.town?.value ?? '';

      // 清除对应的错误提示
      this.errors.province_code = undefined;
      this.errors.city_code = undefined;
      this.errors.district_code = undefined;
      this.errors.town_code = undefined;
    },

    // 提交表单
    handleSubmit() {
      if (!this.validateForm()) {
        return;
      }

      this.loading = true;
      const url = this.isEdit
        ? this.$path.userCenter.address.save + '?id=' + this.addressId!.toString()
        : this.$path.userCenter.address.save;

      this.$api.json(
        {
          url,
          method: this.isEdit ? 'PUT' : 'POST',
          data: this.form,
        },
        (response: ApiResponse) => {
          if (response.status === 'success') {
            alert(this.isEdit ? '修改成功' : '添加成功');
            location.hash = '/address/list';
          } else {
            alert(response.message || (this.isEdit ? '修改失败' : '添加失败'));
          }
        },
        (error: any) => {
          alert(error?.response?.data?.message || (this.isEdit ? '修改失败，请稍后重试' : '添加失败，请稍后重试'));
        },
        () => {
          this.loading = false;
        }
      );
    },

    // 返回上一页
    goBack() {
      location.hash = '/address/list';
    },
  },
});
</script>

<template>
  <div class="p-6 max-w-2xl mx-auto">
    <!-- 页面头部 -->
    <div class="flex items-center gap-4 mb-6">
      <button
        @click="goBack"
        class="p-2 hover:bg-slate-100 rounded-lg transition-colors duration-200"
      >
        <ArrowLeft class="h-5 w-5 text-slate-600" />
      </button>
      <h1 class="text-2xl font-bold text-slate-800">
        {{ isEdit ? '编辑收货地址' : '新增收货地址' }}
      </h1>
    </div>

    <!-- 表单 -->
    <div v-if="loading && isEdit" class="text-center py-12 bg-white rounded-xl shadow-sm">
      <div class="inline-block animate-spin rounded-full h-8 w-8 border-4 border-blue-600 border-t-transparent"></div>
      <p class="mt-4 text-slate-500">加载中...</p>
    </div>

    <form v-else @submit.prevent="handleSubmit" class="bg-white rounded-xl shadow-sm p-6 space-y-5">
      <!-- 收件人 -->
      <div>
        <label class="flex items-center gap-2 text-sm font-medium text-slate-700 mb-2">
          <User class="h-4 w-4 text-slate-400" />
          收件人
        </label>
        <input
          v-model="form.receiver"
          type="text"
          placeholder="请输入收件人姓名"
          class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-200 text-slate-800 placeholder-slate-400"
          :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': errors.receiver }"
        />
        <p v-if="errors.receiver" class="mt-1.5 text-sm text-red-500">
          {{ errors.receiver }}
        </p>
      </div>

      <!-- 手机号 -->
      <div>
        <label class="flex items-center gap-2 text-sm font-medium text-slate-700 mb-2">
          <Phone class="h-4 w-4 text-slate-400" />
          手机号
        </label>
        <input
          v-model="form.phone"
          type="tel"
          placeholder="请输入手机号"
          maxlength="11"
          class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-200 text-slate-800 placeholder-slate-400"
          :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': errors.phone }"
        />
        <p v-if="errors.phone" class="mt-1.5 text-sm text-red-500">
          {{ errors.phone }}
        </p>
      </div>

      <!-- 行政区域选择 -->
      <div>
        <label class="flex items-center gap-2 text-sm font-medium text-slate-700 mb-2">
          <MapPin class="h-4 w-4 text-slate-400" />
          所在地区
        </label>
        <RegionFullSelects
          v-model="region"
          :town="true"
          :blank="true"
          @change="handleRegionChange"
        />
        <p v-if="errors.province_code || errors.city_code || errors.district_code || errors.town_code"
           class="mt-1.5 text-sm text-red-500">
          {{ errors.province_code || errors.city_code || errors.district_code || errors.town_code }}
        </p>
      </div>

      <!-- 详细地址 -->
      <div>
        <label class="flex items-center gap-2 text-sm font-medium text-slate-700 mb-2">
          <Home class="h-4 w-4 text-slate-400" />
          详细地址
        </label>
        <textarea
          v-model="form.detail_address"
          placeholder="请输入详细地址，如街道、门牌号、小区、楼栋等"
          rows="3"
          class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-200 text-slate-800 placeholder-slate-400 resize-none"
          :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': errors.detail_address }"
        ></textarea>
        <p v-if="errors.detail_address" class="mt-1.5 text-sm text-red-500">
          {{ errors.detail_address }}
        </p>
      </div>

      <!-- 收货备注 -->
      <div>
        <label class="flex items-center gap-2 text-sm font-medium text-slate-700 mb-2">
          <MessageSquare class="h-4 w-4 text-slate-400" />
          收货备注
        </label>
        <textarea
          v-model="form.remark"
          placeholder="可选，如：请放快递柜、工作日白天送货等"
          rows="2"
          class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-200 text-slate-800 placeholder-slate-400 resize-none"
        ></textarea>
      </div>

      <!-- 设为默认地址 -->
      <div class="flex items-center gap-3">
        <input
          id="is_default"
          v-model="form.is_default"
          type="checkbox"
          class="h-4 w-4 text-blue-600 border-slate-300 rounded focus:ring-blue-500"
        />
        <label for="is_default" class="text-sm text-slate-700 cursor-pointer">
          设为默认收货地址
        </label>
      </div>

      <!-- 提交按钮 -->
      <div class="flex gap-3 pt-4">
        <button
          type="submit"
          :disabled="loading"
          class="flex-1 flex items-center justify-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 disabled:bg-blue-400 text-white font-medium rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
        >
          <Save class="h-5 w-5" />
          {{ loading ? '保存中...' : '保存' }}
        </button>
        <button
          type="button"
          @click="goBack"
          class="px-6 py-2.5 border border-slate-300 hover:bg-slate-50 text-slate-700 font-medium rounded-lg transition-all duration-200"
        >
          取消
        </button>
      </div>
    </form>
  </div>
</template>

<style scoped>
:deep(.v-region-selects) {
  width: 100%;
}
:deep(.v-region-selects .v-selector) {
  flex: 1;
  min-width: 0;
}
:deep(.v-region-selects .v-selector select) {
  width: 100%;
  padding: 0.625rem 1rem;
  border: 1px solid #cbd5e1;
  border-radius: 0.5rem;
  font-size: 0.875rem;
  color: #1e293b;
  background-color: #fff;
  outline: none;
  transition: all 0.2s;
}
:deep(.v-region-selects .v-selector select:focus) {
  border-color: #3b82f6;
  box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
}
</style>
