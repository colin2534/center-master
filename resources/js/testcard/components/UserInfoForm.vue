<script lang="ts">
import { defineComponent } from 'vue';
import { Label } from 'reka-ui';
import { RegionSelects, RegionValues, RegionModel } from 'v-region';

export interface FormOption {
  type: 'text' | 'radio' | 'checkbox';
  name: string;
  required: boolean;
  options: string[];
}

interface FormData {
  age: string;
  gender: string;
  edu: string;
  custom: Record<string, string | string[]>;
}

interface FormErrors {
  age?: string;
  gender?: string;
  edu?: string;
  address?: string;
  [key: string]: string | undefined;
}

export default defineComponent({
  name: 'UserInfoForm',
  components: {
    Label,
    RegionSelects,
  },
  props: {
    testcardInfoForm: {
      type: Object as () => FormOption[] | null,
      default: null,
    },
    infoLimit: {
      type: Object as () => Record<string, any>,
      default: () => ({}),
    },
  },
  emits: ['submit'],
  data() {
    return {
      form: {
        age: '',
        gender: '',
        edu: '',
        custom: {},
      } as FormData,
      errors: {} as FormErrors,
      loading: false,
      region: {
        province: '',
        city: '',
        area: '',
      },
      region_code: {
        province: '',
        city: '',
        area: '',
      } as RegionValues
    };
  },
  computed: {
    genderOptions() {
      return [
        { value: '1', label: '男' },
        { value: '2', label: '女' },
      ];
    },
    eduOptions() {
      const allOptions = [
        { value: '1', label: '小学一年级' },
        { value: '2', label: '小学二年级' },
        { value: '3', label: '小学三年级' },
        { value: '4', label: '小学四年级' },
        { value: '5', label: '小学五年级' },
        { value: '6', label: '小学六年级' },
        { value: '7', label: '初中一年级' },
        { value: '8', label: '初中二年级' },
        { value: '9', label: '初中三年级' },
        { value: '10', label: '高中一年级' },
        { value: '11', label: '高中二年级' },
        { value: '12', label: '高中三年级' },
      ];

      // 如果有学历限制，只返回允许的选项
      const eduLimit = this.infoLimit?.edu;
      if (eduLimit && Array.isArray(eduLimit) && eduLimit.length > 0) {
        return allOptions.filter(opt => eduLimit.includes(parseInt(opt.value)));
      }
      return allOptions;
    },
    customForms() {
      return this.testcardInfoForm || [];
    },
  },
  methods: {
    validateForm(): boolean {
      this.errors = {};

      if (!this.region_code.province || !this.region_code.city || !this.region_code.area) {
        this.errors.address = '请选择地区';
        return false;
      }

      // 验证年龄
      if (!this.form.age) {
        this.errors.age = '请输入年龄';
        return false;
      }
      const age = parseInt(this.form.age);
      if (isNaN(age) || age < 1 || age > 99) {
        this.errors.age = '年龄必须是 1-99 之间的数字';
        return false;
      }

      // 验证性别
      if (!this.form.gender) {
        this.errors.gender = '请选择性别';
        return false;
      }

      // 验证学历
      if (!this.form.edu) {
        this.errors.edu = '请选择学历';
        return false;
      }

      // 验证自定义表单项
      for (const formItem of this.customForms) {
        const value = this.form.custom[formItem.name];
        if (formItem.required) {
          if (formItem.type === 'checkbox') {
            const checkboxValue = value as string[];
            if (!checkboxValue || checkboxValue.length === 0) {
              this.errors[formItem.name] = `请选择${formItem.name}`;
              return false;
            }
          } else {
            if (!value) {
              this.errors[formItem.name] = `请输入${formItem.name}`;
              return false;
            }
          }
        }
      }

      return true;
    },

    handleSubmit() {
      if (!this.validateForm()) {
        return;
      }

      this.loading = true;

      const submitData: Record<string, { label: string; value: any, key?: any }> = {
        province: {
          label: '省',
          value: this.region.province,
          key: this.region_code.province,
        },
        city: {
          label: '市',
          value: this.region.city,
          key: this.region_code.city,
        },
        area: {
          label: '区',
          value: this.region.area,
          key: this.region_code.area,
        },
        age: {
          label: '年龄',
          value: parseInt(this.form.age),
        },
        gender: {
          label: '性别',
          value: parseInt(this.form.gender),
        },
        edu: {
          label: '学历',
          value: parseInt(this.form.edu),
        },
      };

      // 添加自定义表单项，使用 other_ + index 作为 key
      this.customForms.forEach((formItem, index) => {
        const key = `other_${index}`;
        submitData[key] = {
          label: formItem.name,
          value: this.form.custom[formItem.name],
        };
      });

      this.$emit('submit', submitData);
    },

    handleCustomChange(name: string, value: string | string[]) {
      this.form.custom[name] = value;
      if (this.errors[name]) {
        delete this.errors[name];
      }
    },
    handleRegionChange(data: RegionModel) {
      this.region.province = data.province?.value ?? '';
      this.region.city = data.city?.value ?? '';
      this.region.area = data.area?.value ?? '';
    }
  },
});
</script>

<template>
  <div>
    <div class="p-4 bg-blue-50 border border-blue-200 rounded-lg">
      <p class="text-sm text-blue-800 leading-relaxed">在开始测评前，我们需要收集一些信息。部分信息将会用于测评报告处理。带 <span class="text-red-500">*</span> 号为必填项。</p>
      <p class="text-sm text-blue-800 leading-relaxed mt-2">请如实填写，错误的信息将会对您的测评结果产生影响。</p>
    </div>
    <form @submit.prevent="handleSubmit" class="space-y-6 mt-6">
      <!-- 地区 -->
      <div>
        <Label for="age" class="block text-sm font-medium text-slate-700 mb-2">地区 <span class="text-red-500">*</span></Label>
        <RegionSelects v-model="region_code" :blank="true" @change="handleRegionChange" />
        <p v-if="errors.address" class="mt-1.5 text-sm text-red-500">
          {{ errors.address }}
        </p>
      </div>

      <!-- 年龄 -->
      <div>
        <Label for="age" class="block text-sm font-medium text-slate-700 mb-2">
          年龄 <span class="text-red-500">*</span>
        </Label>
        <input
          id="age"
          v-model="form.age"
          type="text"
          inputmode="numeric"
          placeholder="请输入年龄"
          class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-200 text-slate-800 placeholder-slate-400"
          :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': errors.age }"
        />
        <p v-if="errors.age" class="mt-1.5 text-sm text-red-500">
          {{ errors.age }}
        </p>
      </div>

      <!-- 性别 -->
      <div>
        <Label class="block text-sm font-medium text-slate-700 mb-2">
          性别 <span class="text-red-500">*</span>
        </Label>
        <div class="flex space-x-6">
          <label
            v-for="option in genderOptions"
            :key="option.value"
            class="flex items-center space-x-2 cursor-pointer"
          >
            <input
              type="radio"
              :value="option.value"
              v-model="form.gender"
              name="gender"
              class="h-4 w-4 text-blue-600 border-slate-300 focus:ring-blue-500"
            />
            <span class="text-slate-700">{{ option.label }}</span>
          </label>
        </div>
        <p v-if="errors.gender" class="mt-1.5 text-sm text-red-500">
          {{ errors.gender }}
        </p>
      </div>

      <!-- 学历 -->
      <div>
        <Label for="edu" class="block text-sm font-medium text-slate-700 mb-2">
          学历 <span class="text-red-500">*</span>
        </Label>
        <select
          id="edu"
          v-model="form.edu"
          class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-200 text-slate-800 bg-white"
          :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': errors.edu }"
        >
          <option value="" disabled>请选择学历</option>
          <option
            v-for="option in eduOptions"
            :key="option.value"
            :value="option.value"
          >
            {{ option.label }}
          </option>
        </select>
        <p v-if="errors.edu" class="mt-1.5 text-sm text-red-500">
          {{ errors.edu }}
        </p>
      </div>

      <!-- 自定义表单项 -->
      <template v-for="formItem in customForms" :key="formItem.name">
        <!-- 文本输入 -->
        <div v-if="formItem.type === 'text'">
          <Label :for="formItem.name" class="block text-sm font-medium text-slate-700 mb-2">
            {{ formItem.name }}
            <span v-if="formItem.required" class="text-red-500">*</span>
          </Label>
          <input
            :id="formItem.name"
            type="text"
            :placeholder="'请输入' + formItem.name"
            :value="form.custom[formItem.name] || ''"
            @input="handleCustomChange(formItem.name, ($event.target as HTMLInputElement).value)"
            class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-200 text-slate-800 placeholder-slate-400"
            :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': errors[formItem.name] }"
          />
          <p v-if="errors[formItem.name]" class="mt-1.5 text-sm text-red-500">
            {{ errors[formItem.name] }}
          </p>
        </div>

        <!-- 单选 -->
        <div v-else-if="formItem.type === 'radio'">
          <Label :for="formItem.name" class="block text-sm font-medium text-slate-700 mb-2">
            {{ formItem.name }}
            <span v-if="formItem.required" class="text-red-500">*</span>
          </Label>
          <select
            :id="formItem.name"
            :value="form.custom[formItem.name] || ''"
            @change="handleCustomChange(formItem.name, ($event.target as HTMLSelectElement).value)"
            class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all duration-200 text-slate-800 bg-white"
            :class="{ 'border-red-500 focus:ring-red-500 focus:border-red-500': errors[formItem.name] }"
          >
            <option value="" disabled>请选择{{ formItem.name }}</option>
            <option
              v-for="(option, index) in formItem.options"
              :key="index"
              :value="option"
            >
              {{ option }}
            </option>
          </select>
          <p v-if="errors[formItem.name]" class="mt-1.5 text-sm text-red-500">
            {{ errors[formItem.name] }}
          </p>
        </div>

        <!-- 多选 -->
        <div v-else-if="formItem.type === 'checkbox'">
          <Label class="block text-sm font-medium text-slate-700 mb-2">
            {{ formItem.name }}
            <span v-if="formItem.required" class="text-red-500">*</span>
          </Label>
          <div class="space-y-2">
            <label
              v-for="(option, index) in formItem.options"
              :key="index"
              class="flex items-center space-x-2 cursor-pointer"
            >
              <input
                type="checkbox"
                :value="option"
                :name="formItem.name"
                :checked="(form.custom[formItem.name] as string[])?.includes(option)"
                @change="(e: Event) => {
                const target = e.target as HTMLInputElement;
                const current = (form.custom[formItem.name] as string[]) || [];
                if (target.checked) {
                  handleCustomChange(formItem.name, [...current, option]);
                } else {
                  handleCustomChange(formItem.name, current.filter((v: string) => v !== option));
                }
              }"
                class="h-4 w-4 text-blue-600 border-slate-300 rounded focus:ring-blue-500"
              />
              <span class="text-slate-700">{{ option }}</span>
            </label>
          </div>
          <p v-if="errors[formItem.name]" class="mt-1.5 text-sm text-red-500">
            {{ errors[formItem.name] }}
          </p>
        </div>
      </template>

      <!-- 提交按钮 -->
      <button
        type="submit"
        :disabled="loading"
        class="w-full flex items-center justify-center py-2.5 px-4 bg-blue-600 hover:bg-blue-700 disabled:bg-blue-400 text-white font-medium rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
      >
        {{ loading ? '提交中...' : '提交' }}
      </button>
    </form>
  </div>
</template>

<style scoped>
/* 可以添加一些额外的样式 */
</style>
