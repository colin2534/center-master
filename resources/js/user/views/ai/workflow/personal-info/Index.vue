<template>
  <div class="max-w-7xl mx-auto py-10 px-6 space-y-10">
    <header class="text-center space-y-3 mb-12">
      <h1 class="text-4xl font-black text-slate-900 tracking-tight">产品资产库</h1>
      <p class="text-slate-500 font-medium">参考左侧维度指引，录入产品信息，由 AI 清洗为可复用的运营资产</p>
    </header>

    <section v-if="hasSavedData && !isEditing" class="space-y-8 animate-in fade-in duration-500">
      <div class="flex justify-end">
        <button @click="isEditing = true" class="flex items-center gap-2 px-5 py-2.5 bg-slate-900 text-white rounded-xl font-bold hover:bg-black transition-all shadow-lg active:scale-95">
          <RefreshCw :size="16" /> 重新清洗产品资产
        </button>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
        <div class="bg-white rounded-[2.5rem] p-8 md:p-10 border border-slate-100 shadow-[0_20px_60px_rgba(0,0,0,0.02)] relative flex flex-col">
          <div class="absolute -top-5 left-8 bg-blue-600 text-white px-4 py-2 rounded-xl font-black text-sm flex items-center gap-2 shadow-lg shadow-blue-200">
            <Globe :size="16"/> 产品全景信息
          </div>
          <div class="flex justify-end mb-4 pt-2">
            <button v-if="!isEditingSavedPanorama" @click="startEditSaved('panorama')" class="px-4 py-2 flex items-center gap-2 text-blue-600 font-bold bg-blue-50 border border-blue-100 rounded-xl hover:bg-blue-100 transition-colors">
              <Edit2 :size="16" /> 编辑产品全景
            </button>
          </div>
          <div v-if="!isEditingSavedPanorama" class="flex-1">
            <p class="text-slate-700 leading-9 text-lg font-medium whitespace-pre-wrap">“{{ savedPanorama?.content }}”</p>
          </div>
          <div v-else class="flex-1 space-y-4 flex flex-col animate-in fade-in">
            <textarea v-model="tempPanorama" rows="12" class="w-full flex-1 min-h-[300px] bg-slate-50 border-2 border-blue-100 rounded-2xl p-6 text-slate-700 text-lg leading-9 focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all resize-y"></textarea>
            <div class="flex justify-end gap-3">
              <button @click="isEditingSavedPanorama = false" class="px-5 py-2.5 text-slate-500 font-bold hover:bg-slate-100 rounded-xl transition-all">取消</button>
              <button @click="saveDirectEdit('全景信息', tempPanorama)" class="px-6 py-2.5 bg-blue-600 text-white font-bold rounded-xl shadow-md hover:bg-blue-700 transition-all flex items-center gap-2">
                <Save :size="18" /> 保存定稿
              </button>
            </div>
          </div>
        </div>

        <div class="bg-white rounded-[2.5rem] p-8 md:p-10 border border-slate-100 shadow-[0_20px_60px_rgba(0,0,0,0.02)] relative flex flex-col">
          <div class="absolute -top-5 left-8 bg-fuchsia-600 text-white px-4 py-2 rounded-xl font-black text-sm flex items-center gap-2 shadow-lg shadow-fuchsia-200">
            <Zap :size="16"/> 产品核心母题
          </div>
          <div class="flex justify-end mb-4 pt-2">
            <button v-if="!isEditingSavedMotif" @click="startEditSaved('motif')" class="px-4 py-2 flex items-center gap-2 text-fuchsia-600 font-bold bg-fuchsia-50 border border-fuchsia-100 rounded-xl hover:bg-fuchsia-100 transition-colors">
              <Edit2 :size="16" /> 编辑母题
            </button>
          </div>
          <div v-if="!isEditingSavedMotif" class="flex-1">
            <p class="text-fuchsia-900 leading-9 text-xl font-bold italic whitespace-pre-wrap">“{{ savedMotif?.content }}”</p>
          </div>
          <div v-else class="flex-1 space-y-4 flex flex-col animate-in fade-in">
            <textarea v-model="tempMotif" rows="8" class="w-full flex-1 min-h-[200px] bg-fuchsia-50/50 border-2 border-fuchsia-100 rounded-2xl p-6 text-fuchsia-900 text-lg font-bold leading-9 focus:ring-4 focus:ring-fuchsia-500/10 focus:border-fuchsia-500 outline-none transition-all resize-y"></textarea>
            <div class="flex justify-end gap-3">
              <button @click="isEditingSavedMotif = false" class="px-5 py-2.5 text-slate-500 font-bold hover:bg-slate-100 rounded-xl transition-all">取消</button>
              <button @click="saveDirectEdit('核心母题', tempMotif)" class="px-6 py-2.5 bg-fuchsia-600 text-white font-bold rounded-xl shadow-md hover:bg-fuchsia-700 transition-all flex items-center gap-2">
                <Save :size="18" /> 保存定稿
              </button>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section v-else class="bg-white rounded-[3rem] p-8 md:p-12 shadow-[0_20px_70px_rgba(0,0,0,0.03)] border border-slate-50 relative min-h-[800px]">
      <button v-if="hasSavedData" @click="isEditing = false" class="absolute top-8 right-8 text-slate-400 hover:text-slate-700 font-bold flex items-center gap-1">
        <span class="text-lg">←</span> 返回查看资产
      </button>

      <div class="flex items-center justify-center gap-4 mb-16">
        <div class="flex items-center gap-2" :class="currentStep === 'input' ? 'text-blue-600' : 'text-slate-400'">
          <div class="w-8 h-8 rounded-full flex items-center justify-center font-black text-sm" :class="currentStep === 'input' ? 'bg-blue-100' : 'bg-slate-100'">1</div>
          <span class="font-bold text-sm">填写产品信息</span>
        </div>
        <div class="w-10 h-1 bg-slate-100 rounded-full"><div class="h-full bg-blue-600 rounded-full transition-all duration-500" :style="{ width: currentStep !== 'input' ? '100%' : '0%' }"></div></div>
        <div class="flex items-center gap-2" :class="currentStep === 'processing' ? 'text-blue-600' : (currentStep === 'review' ? 'text-slate-800' : 'text-slate-400')">
          <div class="w-8 h-8 rounded-full flex items-center justify-center font-black text-sm" :class="currentStep === 'processing' ? 'bg-blue-100 animate-pulse' : 'bg-slate-100'">2</div>
          <span class="font-bold text-sm">AI 清洗提炼</span>
        </div>
        <div class="w-10 h-1 bg-slate-100 rounded-full"><div class="h-full bg-blue-600 rounded-full transition-all duration-500" :style="{ width: currentStep === 'review' ? '100%' : '0%' }"></div></div>
        <div class="flex items-center gap-2" :class="currentStep === 'review' ? 'text-fuchsia-600' : 'text-slate-400'">
          <div class="w-8 h-8 rounded-full flex items-center justify-center font-black text-sm" :class="currentStep === 'review' ? 'bg-fuchsia-100' : 'bg-slate-100'">3</div>
          <span class="font-bold text-sm">人工微调入库</span>
        </div>
      </div>

      <div v-if="currentStep === 'input'" class="flex flex-col lg:flex-row gap-10 animate-in fade-in">
        <div class="lg:w-[38.2%] space-y-6">
          <div class="bg-slate-50/80 rounded-[2rem] p-8 border border-slate-100 h-full overflow-y-auto max-h-[650px] custom-scrollbar">
            <h3 class="text-lg font-black text-slate-800 flex items-center gap-2 mb-6">
              <ClipboardList :size="20" class="text-blue-500"/> 输入指引参考
            </h3>

            <div class="space-y-8">
              <section>
                <h4 class="text-xs font-black text-blue-600 uppercase tracking-widest mb-3">个人基础信息</h4>
                <ul class="text-sm space-y-3 text-slate-600 font-medium">
                  <li><span class="text-slate-400">所属行业：</span>英语教育行业，在线外教一对一平台，主要面向小初学生做英语启蒙、口语训练和校内英语辅助提升</li>
                  <li><span class="text-slate-400">职业身份：</span>我是“鲸贝英语”品牌创始人，负责产品研发、流量运营，以及学员从咨询、排课、学习规划到交付反馈的全周期管理</li>
                  <li><span class="text-slate-400">核心产品/服务：</span>自开发在线平台外教一对一课程，配套专属督学管家服务，包含专属排课、个性化学习规划、课后巩固练习、学习效果反馈和家长沟通</li>
                  <li><span class="text-slate-400">业务特色：</span>固定外教、固定时间、免抢课；微信内直接上课；25 分钟短时高频；菲律宾外教高性价比，也可安排欧美外教；外教需持 TESOL/TEFL 等证书；助教跟进排课、提醒、反馈和异常处理</li>
                </ul>
              </section>

              <section>
                <h4 class="text-xs font-black text-fuchsia-600 uppercase tracking-widest mb-3">目标用户画像</h4>
                <ul class="text-sm space-y-3 text-slate-600 font-medium">
                  <li><span class="text-slate-400">年龄段：</span>主力决策人是 25-45 岁妈妈，孩子多为 4-15 岁，重点覆盖幼儿园到初中阶段</li>
                  <li><span class="text-slate-400">消费水平：</span>主力套餐可参考 3698 元/105 次课；菲律宾外教长期课包可做到 30+ 元/节；闲鱼侧可用 6.6 元体验课筛选真实意向</li>
                  <li><span class="text-slate-400">地域：</span>线上承接全国订单，重点关注北上广深、新一线和二线重点城市的教育消费家庭</li>
                  <li><span class="text-slate-400">用户特征：</span>高认知职场妈妈或全职妈妈，重视英语底层能力，关注新课标、听说能力、校内成绩和孩子未来真实交流能力</li>
                  <li><span class="text-slate-400">决策关系：</span>妈妈通常是主要发起人和日常管理者，爸爸可能参与最终付款和长期套餐决策</li>
                </ul>
              </section>

              <section>
                <h4 class="text-xs font-black text-amber-600 uppercase tracking-widest mb-3">用户痛点与需求</h4>
                <ul class="text-sm space-y-3 text-slate-600 font-medium">
                  <li><span class="text-slate-400">现状：</span>孩子学校英语学了几年，单词和笔试还可以，但听力口语弱，遇到真人外教容易卡；家长自己发音不准或没时间陪练</li>
                  <li><span class="text-slate-400">困扰：</span>担心孩子变成“哑巴英语”；试过大班课或 App，但互动不足、没人监督；其他平台好老师难抢、老师经常换、课后反馈少</li>
                  <li><span class="text-slate-400">需求：</span>想要固定外教、固定时间、微信内上课、课后有反馈；希望孩子不仅能应付考试，也能逐渐敢听、敢回应、敢表达</li>
                  <li><span class="text-slate-400">障碍：</span>担心菲教口音、老师资质、线上课走神、平台服务跟不上、长线套餐试错成本高、孩子坚持不下来</li>
                </ul>
              </section>

              <section>
                <h4 class="text-xs font-black text-emerald-600 uppercase tracking-widest mb-3">内容与转化资产</h4>
                <ul class="text-sm space-y-3 text-slate-600 font-medium">
                  <li><span class="text-slate-400">内容线：</span>线索广告负责咨询转化；萌宠英语故事、幽蓝奇幻绘本、轻知识陪伴负责停留、关注、收藏和账号记忆点</li>
                  <li><span class="text-slate-400">常用 CTA：</span>发孩子年龄、年级、英语基础，我帮你判断适不适合外教体验课；纠结菲教/欧美外教，也可以发预算和目标</li>
                  <li><span class="text-slate-400">风险边界：</span>不承诺包开口、包提分、包过考试；不编造学员结果；不说菲教完全没口音；AI 数据中心等未稳定能力暂不宣传</li>
                </ul>
              </section>
            </div>
          </div>
        </div>

        <div class="lg:w-[61.8%] flex flex-col">
          <div class="flex-1 relative group">
            <div class="absolute -top-3 left-8 px-3 bg-white text-blue-600 text-xs font-black z-10 flex items-center gap-1">
              <Sparkles :size="12" /> 深度录入产品信息详情
            </div>
            <textarea
              v-model="rawInput"
              class="w-full h-full min-h-[500px] bg-slate-50 border-2 border-slate-100 rounded-[2.5rem] p-10 pt-12 text-slate-700 text-lg leading-relaxed focus:bg-white focus:border-blue-500/30 focus:ring-4 focus:ring-blue-500/5 transition-all outline-none resize-none"
              placeholder="请参考左侧模板，在此处详细输入您的业务逻辑。例如：
所属行业：
职业身份：
核心产品/服务：
业务特色：

目标用户画像：
用户现状：
用户困扰：
用户需求：
购买障碍：

价格/体验/售后规则：
内容方向与转化动作：
禁止或谨慎表达："
            ></textarea>

            <div class="absolute bottom-6 right-10 text-[10px] text-slate-300 font-mono">
              {{ rawInput.length }} / 5000
            </div>
          </div>

          <button @click="submitForCleaning" :disabled="!rawInput.trim()" class="mt-8 w-full py-5 bg-blue-600 text-white rounded-[2rem] font-black text-lg shadow-xl shadow-blue-100 hover:bg-blue-700 active:scale-95 transition-all flex items-center justify-center gap-3 disabled:opacity-50">
            <Sparkles :size="22"/> 提交产品信息 · 由 AI 清洗并提炼母题
          </button>
        </div>
      </div>

      <div v-if="currentStep === 'processing'" class="py-32 flex flex-col items-center justify-center animate-in fade-in">
        <div class="relative w-24 h-24 mb-8">
          <div class="absolute inset-0 border-4 border-slate-100 rounded-full"></div>
          <div class="absolute inset-0 border-4 border-blue-600 border-t-transparent rounded-full animate-spin"></div>
          <Database class="absolute inset-0 m-auto text-blue-600 animate-pulse" :size="32" />
        </div>
        <h3 class="text-2xl font-black text-slate-800 mb-2">AI 正在清洗与提炼产品资产</h3>
        <p class="text-slate-500 font-medium">正在梳理产品全景信息，并为您裂变 3 个核心母题选项...</p>
      </div>

      <div v-if="currentStep === 'review'" class="space-y-12 animate-in slide-in-from-bottom-8">
        <div>
          <h3 class="text-lg font-black text-slate-800 mb-4 flex items-center gap-2"><CheckCircle :size="20" class="text-green-500"/> 请核对并微调您的【产品全景信息】</h3>
          <textarea v-model="aiResult.panorama" rows="12" class="w-full min-h-[300px] bg-slate-50 rounded-3xl p-8 border-2 border-slate-200 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-slate-700 text-lg leading-9 font-medium outline-none transition-all resize-y"></textarea>
        </div>
        <div>
          <h3 class="text-lg font-black text-slate-800 mb-4 flex items-center gap-2"><Zap :size="20" class="text-fuchsia-500"/> 请选择 1 个核心母题</h3>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div v-for="(opt, idx) in aiResult.motifs" :key="idx" @click="selectMotif(idx)" class="p-8 rounded-[2rem] border-2 cursor-pointer transition-all hover:-translate-y-1 flex flex-col justify-between" :class="selectedMotifIndex === idx ? 'border-fuchsia-600 bg-fuchsia-50/50 shadow-lg shadow-fuchsia-100' : 'border-slate-100 bg-white hover:border-slate-300'">
              <div class="w-8 h-8 rounded-full flex items-center justify-center font-black mb-4" :class="selectedMotifIndex === idx ? 'bg-fuchsia-600 text-white' : 'bg-slate-100 text-slate-400'">{{ idx + 1 }}</div>
              <div class="text-xs font-black text-fuchsia-500 mb-3">{{ motifLabels[idx] }}</div>
              <p class="text-sm leading-relaxed text-slate-700 font-bold flex-1 whitespace-pre-wrap">{{ opt }}</p>
              <div v-if="selectedMotifIndex === idx" class="mt-4 text-xs font-black text-fuchsia-600 flex items-center gap-1"><CheckCircle :size="14"/> 已选中</div>
            </div>
          </div>
          <div v-if="selectedMotifIndex !== null" class="mt-8 bg-fuchsia-50/30 p-8 rounded-3xl border border-fuchsia-100 animate-in slide-in-from-top-4">
            <label class="block text-base font-black text-fuchsia-800 mb-4">您选中的母题如下，可自由修改定稿：</label>
            <textarea v-model="customMotif" rows="6" class="w-full min-h-[150px] bg-white border-2 border-fuchsia-200 rounded-2xl p-6 text-fuchsia-900 text-lg font-medium leading-9 focus:border-fuchsia-500 focus:ring-4 focus:ring-fuchsia-500/10 outline-none transition-all resize-y"></textarea>
          </div>
        </div>
        <button @click="confirmAndSave" :disabled="selectedMotifIndex === null || isSaving" class="w-full py-5 text-white rounded-[2rem] font-black text-lg shadow-xl transition-all flex items-center justify-center gap-3 disabled:opacity-50" :class="selectedMotifIndex !== null ? 'bg-slate-900 hover:bg-black' : 'bg-slate-300'">
          <span v-if="isSaving" class="w-5 h-5 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
          {{ isSaving ? '正在写入数据库...' : '确认定稿 · 将全景与所选母题存入资产库' }}
        </button>
      </div>
    </section>
  </div>
</template>

<script lang="ts">
import { CheckCircle, ClipboardList, Database, Edit2, Globe, RefreshCw, Save, Sparkles, Zap } from 'lucide-vue-next';
import { defineComponent } from 'vue';

export default defineComponent({
  components: { Globe, Edit2, Zap, Sparkles, Database, CheckCircle, RefreshCw, Save, ClipboardList },
  data() {
    return {
      currentStep: 'input',
      hasSavedData: false,
      isEditing: false,
      isSaving: false,
      recordId: null as any,
      pollingTimer: null as any,

      savedPanorama: null as any,
      savedMotif: null as any,

      isEditingSavedPanorama: false,
      isEditingSavedMotif: false,
      tempPanorama: '',
      tempMotif: '',
      customMotif: '',

      // 🚨 新增：用于承载右侧大框输入的原始文本
      rawInput: '',

      // 🚨 保留原有的 form 结构以兼容提交逻辑
      form: {
        basic: { industry: '', role: '', product: '', features: '' },
        persona: { age: '', spending: '', region: '', traits: '' },
        state: { current: '', pain: '', needs: '', obstacles: '' }
      },

      aiResult: {
        panorama: '',
        motifs: [] as string[]
      },
      motifLabels: ['痛点解决型', '身份认同型', '价值成长型'],
      selectedMotifIndex: null as number | null
    };
  },
  mounted() {
    this.fetchSavedData();
  },
  methods: {
    fetchSavedData() {
      this.$api.Request({ url: '/user/personal-info/list', method: 'GET' }, (res: any) => {
        if (res.status === 'success' && res.data.length > 0) {
          this.savedPanorama = res.data.find((i: any) => i.type === '全景信息');
          this.savedMotif = res.data.find((i: any) => i.type === '核心母题');
          if (this.savedPanorama && this.savedMotif) {
            this.hasSavedData = true;
          }
        }
      });
    },

    startEditSaved(target: 'panorama' | 'motif') {
      if (target === 'panorama') {
        this.tempPanorama = this.savedPanorama.content;
        this.isEditingSavedPanorama = true;
      } else {
        this.tempMotif = this.savedMotif.content;
        this.isEditingSavedMotif = true;
      }
    },

    async saveDirectEdit(type: string, content: string) {
      if (!content.trim()) return alert("内容不能为空");
      try {
        await this.saveSingleInfo({ type, content, title: type });
        if (type === '全景信息') {
          this.savedPanorama.content = content;
          this.isEditingSavedPanorama = false;
        } else {
          this.savedMotif.content = content;
          this.isEditingSavedMotif = false;
        }
      } catch {
        alert("保存修改失败，请重试");
      }
    },

    submitForCleaning() {
      // 🚨 核心逻辑修改：
      // 为了不破坏后端的 JSON.stringify(this.form) 接收逻辑，
      // 我们将 rawInput 的内容赋值给 form.basic.industry（或其他字段），
      // 或者干脆把 rawInput 包装成一个后端能识别的 String。
      // 根据您的要求“不要胡乱修改”，我们保持发送 this.form，但把内容塞进去。

      this.form.basic.industry = this.rawInput; // 将大框内容存入 industry 发送

      const promptString = JSON.stringify(this.form);
      this.currentStep = 'processing';

      this.$api.Request({
        url: '/user/ai/workflow/run',
        method: 'POST',
        data: { type: 'clean_personal_info', input_data: { prompt: promptString } }
      }, (res: any) => {
        if (res.code === 200) {
          this.recordId = res.data.record_id;
          this.startPolling();
        } else {
          alert('提交清洗失败: ' + res.msg);
          this.currentStep = 'input';
        }
      }, () => {
        alert('网络请求失败');
        this.currentStep = 'input';
      });
    },

    startPolling() {
      if (this.pollingTimer) clearInterval(this.pollingTimer);
      this.pollingTimer = setInterval(() => {
        this.$api.Request({
          url: '/user/ai/workflow/check',
          method: 'POST',
          data: { record_id: this.recordId }
        }, (res: any) => {
          if (res.code === 200) {
            const { status, output_data } = res.data;
            if (status === 2) {
              clearInterval(this.pollingTimer);
              this.parseAiOutput(output_data);
            } else if (status === -1) {
              clearInterval(this.pollingTimer);
              alert('AI 清洗失败，请重试');
              this.currentStep = 'input';
            }
          }
        });
      }, 3000);
    },

    parseAiOutput(outputData: any) {
      try {
        let parsed = outputData;
        while (typeof parsed === 'string') {
          try { parsed = JSON.parse(parsed); } catch { break; }
        }
        if (parsed && parsed.output) {
          parsed = typeof parsed.output === 'string' ? JSON.parse(parsed.output) : parsed.output;
        }
        if (parsed && parsed.Output) {
          parsed = typeof parsed.Output === 'string' ? JSON.parse(parsed.Output) : parsed.Output;
        }
        if (!parsed || !parsed.panorama || String(parsed.panorama).trim() === '') {
          throw new Error("AI 未能生成有效的全景信息");
        }
        this.aiResult.panorama = parsed.panorama;
        const m1 = parsed.motifs1;
        const m2 = parsed.motifs2;
        const m3 = parsed.motifs3;
        if (!m1 || !m2 || !m3 || String(m1).trim() === '') {
          throw new Error("AI 未能完整生成 3 个核心母题，请重试");
        }
        this.aiResult.motifs = [String(m1), String(m2), String(m3)];
        this.selectedMotifIndex = null;
        this.customMotif = '';
        this.currentStep = 'review';
      } catch (e: any) {
        console.error("解析返回数据失败", e);
        alert(e.message || "数据解析异常，请重新尝试提炼。");
        this.currentStep = 'input';
      }
    },

    selectMotif(idx: number) {
      this.selectedMotifIndex = idx;
      this.customMotif = this.aiResult.motifs[idx];
    },

    async confirmAndSave() {
      if (this.selectedMotifIndex === null) return;
      this.isSaving = true;
      const panoramaData = { type: '全景信息', content: this.aiResult.panorama, title: '企业/品牌全景' };
      const motifData = { type: '核心母题', content: this.customMotif, title: '选定核心母题' };
      try {
        await this.saveSingleInfo(panoramaData);
        await this.saveSingleInfo(motifData);
        this.isSaving = false;
        this.isEditing = false;
        this.currentStep = 'input';
        this.fetchSavedData();
      } catch {
        this.isSaving = false;
        alert('保存入库失败，请重试');
      }
    },

    saveSingleInfo(data: any) {
      return new Promise((resolve, reject) => {
        this.$api.Request({
          url: '/user/personal-info/save',
          method: 'POST',
          data: data
        }, (res: any) => {
          if (res.status === 'success') resolve(true);
          else reject(res);
        }, reject);
      });
    }
  },
  beforeUnmount() {
    if (this.pollingTimer) clearInterval(this.pollingTimer);
  }
});
</script>

<style scoped>
.custom-scrollbar::-webkit-scrollbar {
  width: 4px;
}
.custom-scrollbar::-webkit-scrollbar-track {
  background: transparent;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
  background: #e2e8f0;
  border-radius: 10px;
}
</style>
