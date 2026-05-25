<template>
  <div class="role-picture-input-container">
    <div class="golden-input-layout">

      <div class="editor-main">
        <div class="relative group h-full flex flex-col">

          <div class="absolute -top-3 left-6 px-4 py-1 bg-white text-blue-600 rounded-md text-xs font-bold flex items-center gap-2 z-10 shadow-sm border border-blue-100">
            <Camera :size="12" class="text-blue-500" />
            <span>AI 形象照摄影棚</span>
          </div>

          <div
            class="w-full bg-slate-50 border-2 border-dashed rounded-[2rem] p-8 pt-12 flex-grow flex flex-col items-center justify-center transition-all relative overflow-hidden"
            :class="isDragging ? 'border-blue-500 bg-blue-50' : (previewUrl ? 'border-slate-200' : 'border-slate-300 hover:border-blue-400 hover:bg-slate-100')"
            @dragover.prevent="isDragging = true"
            @dragleave.prevent="isDragging = false"
            @drop.prevent="handleDrop"
            @click="triggerFileInput"
          >
            <input
              type="file"
              ref="fileInput"
              class="hidden"
              accept="image/png, image/jpeg, image/jpg, image/webp"
              @change="handleFileSelect"
            />

            <div v-if="previewUrl" class="absolute inset-0 w-full h-full p-2 group/preview">
              <img :src="previewUrl" class="w-full h-full object-cover rounded-[1.5rem] shadow-sm" alt="Preview" />
              <div class="absolute inset-0 bg-black/40 opacity-0 group-hover/preview:opacity-100 transition-opacity rounded-[1.5rem] m-2 flex items-center justify-center backdrop-blur-sm">
                <button @click.stop="clearImage" class="bg-white/20 hover:bg-white/40 text-white p-3 rounded-full backdrop-blur-md transition-all active:scale-95">
                  <Trash2 :size="24" />
                </button>
              </div>
            </div>

            <div v-else class="flex flex-col items-center text-center pointer-events-none">
              <div class="bg-blue-100 p-4 rounded-full mb-4 group-hover:scale-110 group-hover:bg-blue-200 transition-all shadow-inner">
                <UploadCloud :size="32" class="text-blue-600" />
              </div>
              <h3 class="text-slate-700 font-bold text-lg mb-2">点击或拖拽上传清晰人像照片</h3>
              <p class="text-slate-400 text-sm max-w-[250px]">支持 JPG, PNG, WEBP 格式<br>建议上传面部清晰、光线明亮的照片</p>
            </div>
          </div>

        </div>
      </div>

      <div class="editor-side">
        <div class="hint-card transition-all hover:shadow-md hover:shadow-blue-500/5">
          <div class="flex items-center gap-2 font-black text-blue-800 mb-4">
            <div class="dot-pinger"><span class="ping"></span><span class="dot"></span></div>
            <span>出片指南</span>
          </div>
          <div class="flex flex-col gap-3">
            <div class="bg-white p-3 rounded-xl shadow-sm border border-blue-50 flex items-start gap-3">
              <div class="bg-blue-50 p-2 rounded-lg"><UserCheck :size="16" class="text-blue-500"/></div>
              <div class="text-xs text-slate-600 leading-relaxed font-medium">
                <strong class="text-slate-800 block mb-1">面部清晰无遮挡</strong>
                请勿佩戴墨镜、口罩等遮挡面部特征的物品。
              </div>
            </div>
            <div class="bg-white p-3 rounded-xl shadow-sm border border-blue-50 flex items-start gap-3">
              <div class="bg-blue-50 p-2 rounded-lg"><Sun :size="16" class="text-blue-500"/></div>
              <div class="text-xs text-slate-600 leading-relaxed font-medium">
                <strong class="text-slate-800 block mb-1">光线均匀明亮</strong>
                避免死亡顶光或强烈的阴阳脸，自然光下拍摄最佳。
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { Camera, UploadCloud, Trash2, UserCheck, Sun } from 'lucide-vue-next';

export default {
  name: 'GenRolePictureInput',
  components: { Camera, UploadCloud, Trash2, UserCheck, Sun },
  props: {
    // 🚨 修复 1：默认值不要用 null，改用空字符串 ""
    modelValue: { type: Object, default: () => ({ user_picture: "" }) },
    config: { type: Object, default: () => ({}) }
  },
  data() {
    return {
      isDragging: false,
      previewUrl: null
    };
  },
  mounted() {
    // 🚀 修复 2：防灾大清洗！组件挂载时，检查历史遗留数据
    let sanitizedData = { ...this.modelValue };

    // 如果传进来的 user_picture 是 null、空数组或者 undefined，强制转为 ""
    if (!sanitizedData.user_picture || Array.isArray(sanitizedData.user_picture)) {
      sanitizedData.user_picture = "";
      this.$emit('update:modelValue', sanitizedData);
    }
  },
  methods: {
    triggerFileInput() {
      if (!this.previewUrl) {
        this.$refs.fileInput.click();
      }
    },
    handleFileSelect(event) {
      const file = event.target.files[0];
      this.processFile(file);
    },
    handleDrop(event) {
      this.isDragging = false;
      const file = event.dataTransfer.files[0];
      this.processFile(file);
    },
    processFile(file) {
      if (!file) return;

      // 🛡️ 增加：文件类型与大小的安全校验（防爆破）
      const allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/jpg'];
      if (!allowedTypes.includes(file.type)) {
        // 如果你的项目里有全局 message，可以用 this.$message.warning
        alert('仅支持 JPG、PNG、WEBP 格式的图片哦！');
        return;
      }

      if (file.size > 10 * 1024 * 1024) {
        alert('照片有点太大了，请上传 10MB 以内的图片！');
        return;
      }

      this.previewUrl = URL.createObjectURL(file);
      // 正常存入真实的 File 对象
      this.$emit('update:modelValue', { ...this.modelValue, user_picture: file });
    },
    clearImage() {
      this.previewUrl = null;
      if (this.$refs.fileInput) {
        this.$refs.fileInput.value = '';
      }
      // 🚨 修复 3：清空图片时，绝不能赋值 null，必须是 ""！
      this.$emit('update:modelValue', { ...this.modelValue, user_picture: "" });
    }
  }
};
</script>

<style scoped>
.role-picture-input-container { width: 100%; height: 380px; cursor: pointer; }
.golden-input-layout { display: flex; gap: 24px; width: 100%; height: 100%; }
.editor-main { flex: 0 0 61.8%; min-width: 0; }
.editor-side { flex: 1; min-width: 0; }

.hint-card {
  background: #eff6ff; /* blue-50 */
  border: 1px solid #dbeafe; /* blue-100 */
  border-radius: 2rem;
  padding: 24px;
  height: 100%;
}

.dot-pinger { position: relative; width: 10px; height: 10px; }
.dot-pinger .ping { position: absolute; width: 100%; height: 100%; background: #3b82f6; border-radius: 50%; opacity: 0.6; animation: ping-animate 1.5s cubic-bezier(0, 0, 0.2, 1) infinite; }
.dot-pinger .dot { position: relative; display: block; width: 10px; height: 10px; background: #3b82f6; border-radius: 50%; }
@keyframes ping-animate { 75%, 100% { transform: scale(2.5); opacity: 0; } }
</style>
