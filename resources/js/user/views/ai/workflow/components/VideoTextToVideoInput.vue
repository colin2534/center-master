<template>
  <div
    class="space-y-6 rounded-3xl border border-gray-100 bg-slate-50/50 p-6"
  >
    <div>
      <label class="mb-2 block text-xs font-bold text-slate-500"
      >标题
        <span class="text-red-500">*</span>
        <span class="ml-2 font-mono text-[10px] tracking-wider text-slate-400">
                    {{ modelValue.title?.length || 0 }} / 20
                </span>
      </label>
      <input
        type="text"
        v-model="title"
        maxlength="20"
        class="w-full rounded-xl border border-gray-200 bg-white p-3 text-sm transition-all outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10"
        placeholder="请输入视频标题（最多20字）"
      />
    </div>

    <div>
      <label class="mb-2 block text-xs font-bold text-slate-500"
      >声明
        <span class="text-red-500">*</span>
        <span class="ml-2 font-mono text-[10px] tracking-wider text-slate-400">
                    {{ modelValue.shengming?.length || 0 }} / 10
                </span>
      </label>
      <input
        type="text"
        v-model="shengming"
        maxlength="10"
        class="w-full rounded-xl border border-gray-200 bg-white p-3 text-sm transition-all outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10"
        placeholder="请输入声明内容（最多10字）"
      />
    </div>

    <div>
      <label class="mb-2 block text-xs font-bold text-slate-500"
      >文案内容
        <span class="text-red-500">*</span>
      </label>
      <textarea
        v-model="content"
        class="w-full rounded-xl border border-gray-200 bg-white p-4 text-sm transition-all outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10"
        placeholder="请输入视频文案内容..."
        rows="5"
      ></textarea>
      <p class="mt-2 flex items-start gap-2 text-xs text-slate-400">
        <Info class="h-4 w-4 flex-shrink-0 text-blue-500" />
        <span class="leading-relaxed">
                    💡 提醒：文案越长，消耗的余额越多，生成时间越久
                </span>
      </p>
    </div>

    <div>
      <label class="mb-2 block text-xs font-bold text-slate-500"
      >Logo 图片
        <span class="text-red-500">*</span>
      </label>
      <div
        class="relative flex min-h-[160px] cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-gray-200 bg-white transition-colors hover:border-blue-400 hover:bg-blue-50"
      >
        <input
          type="file"
          accept="image/jpeg,image/png,image/gif,image/webp"
          class="absolute inset-0 z-10 h-full w-full cursor-pointer opacity-0"
          @change="handleLogoUpload"
        />

        <div
          v-if="modelValue.logo_file_url"
          class="absolute inset-0 p-2"
        >
          <img
            :src="modelValue.logo_file_url"
            class="h-full w-full rounded-xl object-contain"
            alt="Logo 预览"
          />
          <div
            class="absolute right-4 bottom-4 rounded-lg bg-black/60 px-3 py-1 text-xs text-white backdrop-blur-sm"
          >
            点击更换图片
          </div>
        </div>

        <div v-else class="text-center">
          <Image class="mb-2 block h-10 w-10 text-slate-300" />
          <p class="text-sm font-bold text-slate-600">
            点击选择 Logo 图片
          </p>
          <p class="mt-1 text-xs text-slate-400">
            支持 JPG、PNG 格式 (最大5MB)
          </p>
        </div>
      </div>
    </div>

    <div>
      <label class="mb-2 block text-xs font-bold text-slate-500"
      >BGM 音频
        <span class="ml-1 font-normal text-slate-400">(选填)</span>
      </label>
      <div
        class="relative flex min-h-[120px] cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-gray-200 bg-white transition-colors hover:border-blue-400 hover:bg-blue-50"
      >
        <input
          type="file"
          accept="audio/mpeg,audio/wav,audio/mp4,audio/aac,audio/ogg,audio/flac"
          class="absolute inset-0 z-10 h-full w-full cursor-pointer opacity-0"
          @change="handleBgmUpload"
        />

        <div
          v-if="modelValue.bgm_file_url"
          class="absolute inset-0 flex flex-col items-center justify-center p-4 z-20 pointer-events-none"
        >
          <audio
            :src="modelValue.bgm_file_url"
            controls
            class="w-full rounded-lg pointer-events-auto"
          ></audio>
          <div
            class="mt-2 rounded-lg bg-black/60 px-3 py-1 text-xs text-white backdrop-blur-sm"
          >
            点击空白处更换音频
          </div>
        </div>

        <div v-else class="text-center">
          <Music class="mb-2 block h-10 w-10 text-slate-300 mx-auto" />
          <p class="text-sm font-bold text-slate-600">
            点击选择 BGM 音频
          </p>
          <p class="mt-1 text-xs text-slate-400">
            支持 MP3、WAV 格式 (最大50MB)
          </p>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
// 🚨 规范：引入 reka-ui 与 lucide-vue-next
import { Label } from 'reka-ui';
import {
  Sparkles,
  Image,
  Music,
  Info
} from 'lucide-vue-next';

export default {
  name: 'VideoTextToVideoInput',

  components: {
    Label,
    Sparkles,
    Image,
    Music,
    Info,
  },

  props: {
    modelValue: {
      type: Object,
      required: true,
      // 给一个基础的安全默认值
      default: () => ({})
    },
  },

  data() {
    return {};
  },

  computed: {
    title: {
      get() { return this.modelValue.title || ''; },
      set(value) { this.updateData('title', value); },
    },
    shengming: {
      get() { return this.modelValue.shengming || ''; },
      set(value) { this.updateData('shengming', value); },
    },
    content: {
      get() { return this.modelValue.content || ''; },
      set(value) { this.updateData('content', value); },
    },
  },

  mounted() {
    // 🚀 核心防灾重构：无论外层传进来什么妖魔鬼怪，都在这里洗干净
    let sanitizedData = { ...this.modelValue };
    let needsUpdate = false;

    // 1. 初始化基础文本字段
    const stringFields = ['title', 'shengming', 'content', 'logo_file_url', 'bgm_file_url'];
    stringFields.forEach(field => {
      if (sanitizedData[field] === undefined || sanitizedData[field] === null) {
        sanitizedData[field] = '';
        needsUpdate = true;
      }
    });

    // 2. 🚨 强力清洗文件字段：绝不能是 null 或 []，必须是 "" 或真实的 File 对象
    if (!sanitizedData.logo_file || Array.isArray(sanitizedData.logo_file)) {
      sanitizedData.logo_file = "";
      needsUpdate = true;
    }

    if (!sanitizedData.bgm_file || Array.isArray(sanitizedData.bgm_file)) {
      sanitizedData.bgm_file = "";
      needsUpdate = true;
    }

    // 如果数据被清洗过，立即同步回父组件
    if (needsUpdate) {
      this.$emit('update:modelValue', sanitizedData);
    }
  },

  methods: {
    updateData(key, value) {
      this.$emit('update:modelValue', {
        ...this.modelValue,
        [key]: value,
      });
    },

    handleLogoUpload(event) {
      const file = event.target.files[0];
      if (!file) return;

      const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
      if (!allowedTypes.includes(file.type)) {
        alert('仅支持 JPG、PNG、GIF、WEBP 格式的图片');
        // 清空 input 值，允许重复选同一张错误图片触发提醒
        event.target.value = '';
        return;
      }

      if (file.size > 5 * 1024 * 1024) {
        alert('Logo 图片大小不能超过 5MB');
        event.target.value = '';
        return;
      }

      const previewUrl = URL.createObjectURL(file);

      this.$emit('update:modelValue', {
        ...this.modelValue,
        logo_file: file,           // 传给后端的原生文件
        logo_file_url: previewUrl  // 给 img 标签预览用的本地地址
      });
    },

    handleBgmUpload(event) {
      const file = event.target.files[0];
      if (!file) return;

      const allowedTypes = ['audio/mpeg', 'audio/wav', 'audio/mp4', 'audio/aac', 'audio/ogg', 'audio/flac'];
      if (!allowedTypes.includes(file.type)) {
        alert('仅支持 MP3、WAV、MP4、AAC、OGG、FLAC 格式的音频');
        event.target.value = '';
        return;
      }

      if (file.size > 50 * 1024 * 1024) {
        alert('BGM 音频大小不能超过 50MB');
        event.target.value = '';
        return;
      }

      const previewUrl = URL.createObjectURL(file);

      this.$emit('update:modelValue', {
        ...this.modelValue,
        bgm_file: file,           // 传给后端的原生文件
        bgm_file_url: previewUrl  // 给 audio 标签预览用的本地地址
      });
    },

    // 💡 额外赠送：清空方法（如果你在模板里加了“删除图片/音频”的小按钮，可以直接调这两个方法）
    clearLogo() {
      this.$emit('update:modelValue', {
        ...this.modelValue,
        logo_file: "",
        logo_file_url: ""
      });
    },
    clearBgm() {
      this.$emit('update:modelValue', {
        ...this.modelValue,
        bgm_file: "",
        bgm_file_url: ""
      });
    }
  },
};
</script>
