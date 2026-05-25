<template>
  <div class="max-w-7xl mx-auto py-10 px-6 space-y-10">
    <header class="text-center space-y-3 mb-12">
      <h1 class="text-4xl font-black text-slate-900 tracking-tight">AI+ 数字化资产配置</h1>
      <p class="text-slate-500 font-medium">参考左侧 12 维度指引，在右侧一次性输入您的业务底层逻辑</p>
    </header>

    <section v-if="hasSavedData && !isEditing" class="space-y-8 animate-in fade-in duration-500">
      <div class="flex justify-end">
        <button @click="isEditing = true" class="flex items-center gap-2 px-5 py-2.5 bg-slate-900 text-white rounded-xl font-bold hover:bg-black transition-all shadow-lg active:scale-95">
          <RefreshCw :size="16" /> 重新走 AI 提炼流程
        </button>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
        <div class="bg-white rounded-[2.5rem] p-8 md:p-10 border border-slate-100 shadow-[0_20px_60px_rgba(0,0,0,0.02)] relative flex flex-col">
          <div class="absolute -top-5 left-8 bg-blue-600 text-white px-4 py-2 rounded-xl font-black text-sm flex items-center gap-2 shadow-lg shadow-blue-200">
            <Globe :size="16"/> 您的全景信息
          </div>
          <div class="flex justify-end mb-4 pt-2">
            <button v-if="!isEditingSavedPanorama" @click="startEditSaved('panorama')" class="px-4 py-2 flex items-center gap-2 text-blue-600 font-bold bg-blue-50 border border-blue-100 rounded-xl hover:bg-blue-100 transition-colors">
              <Edit2 :size="16" /> 编辑全景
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
            <Zap :size="16"/> 您的核心母题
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
          <span class="font-bold text-sm">填写颗粒信息</span>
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
                  <li><span class="text-slate-400">所属行业：</span>教育培训行业，用科学测评与全程陪跑帮助全学段学生突破学习瓶颈、实现提分冲刺与长效规划</li>
                  <li><span class="text-slate-400">职业身份：</span>我是“树懒魔方·中高考提分冲刺营”的创始人/主理人，负责提分营的招生、运营以及学生与家长双轨全周期交付</li>
                  <li><span class="text-slate-400">核心产品：</span>提供阶梯式提分方案：①基础版·提分靶点诊断包（2,980元）：1次ANPS测评+1v1解读+专属方案，适配需精准定位学习问题的全学段家庭；②进阶版·学生家长双维赋能包（3,980元）：基础版+家庭教养效能测评及1v1解读，适配提分遇阻且亲子沟通矛盾并存的全学段家庭；③卓越版·8周全周期提分训练营（7,980元）：学生端1次测评+4次解读+直播/录播课+社群/工具箱，家长端测评/解读+直播课+社群+AI智能体，适配中高考前8周左右短期密集冲刺提分的家庭；④尊享版·半年学业赋能陪跑计划（15,800元）：卓越版权益+半年1v1专属深度咨询（每月1-2次）+季度测评解读，适配需6个月系统干预的全学段家庭；⑤至尊版·全年学业赋能陪跑计划（29,800元）：卓越版权益+全年1v1专属深度咨询（每月1-2次）+季度测评解读，适配需12个月全周期陪伴的全学段家庭。通过“测-学-练-调-辅”五位一体闭环实现提分</li>
                  <li><span class="text-slate-400">业务特色：</span>品牌拥有泰斗级学术基因，传承自中国天才儿童培养之父肖计划教授，汇聚哈佛、中大等顶尖专家；获国家版权局独家认证及20+项知识产权；行业首创“学生提分+家长赋能”双轨并行模式；全学科覆盖，因材施教；十年深耕已帮助100万+学子突破瓶颈。核心理念：用科学重塑教育，用方法点亮潜能，让每个孩子花最少的精力，拿最高的分数。没有提不了的分数，只有没找对方法的冲刺。</li>
                </ul>
              </section>

              <section>
                <h4 class="text-xs font-black text-fuchsia-600 uppercase tracking-widest mb-3">目标用户画像</h4>
                <ul class="text-sm space-y-3 text-slate-600 font-medium">
                  <li><span class="text-slate-400">年龄段：</span>全学段（重点为初一至高三）学生的家长（对外沟通对象为家长，学生为服务成果体现者）</li>
                  <li><span class="text-slate-400">消费力：</span>客单价 2,980元 - 29,800元不等，覆盖短期诊断、8周冲刺到半年/全年长效陪跑需求。</li>
                  <li><span class="text-slate-400">用户特征：</span>面临升学压力或希望提前打牢基础的家庭；孩子成绩陷入瓶颈期，家长高度重视教育但缺乏科学辅导方法，家庭因陪考产生严重内耗和焦虑。</li>
                </ul>
              </section>

              <section>
                <h4 class="text-xs font-black text-amber-600 uppercase tracking-widest mb-3">用户痛点与需求</h4>
                <ul class="text-sm space-y-3 text-slate-600 font-medium">
                  <li><span class="text-slate-400">现状：</span>学生端：盲目刷题效率低下，熬夜苦学但分数卡壳；方法错误导致假性掌握，一听就懂一做就错；心态崩盘，考前焦虑考场失准。家长端：焦虑无助成为压力源，不知如何有效帮助孩子；沟通无效导致亲子对立，关心则乱；盲目报班花费巨大但成绩不见提升。</li>
                  <li><span class="text-slate-400">困扰：</span>眼看考试逼近，孩子成绩死活上不去，家长干着急使不上劲；传统补习班只灌输知识不解决底层学习能力，换了几个老师都没用；一管学习家里就鸡飞狗跳，孩子逆反，家长心力交瘁，陷入“越催越差，越差越催”的死循环。</li>
                  <li><span class="text-slate-400">需求：</span>需要一套能精准定位孩子底层学习问题、不走弯路的科学提分方案；希望有专家全程陪跑指导，既教孩子“怎么学”，又教家长“怎么陪”；渴望短期内看到分数实质性跃升或长效激发学习动力，同时缓解家庭焦虑，让家从内耗战场变成提分港湾。</li>
                  <li><span class="text-slate-400">障碍：</span>市面上提分营太多，担心是单纯灌输知识的传统补课班、难以落地的通用方法课，或只有情绪价值的励志课；觉得孩子平时上课已经很累，怕增加额外负担占用核心复习时间；怀疑“脑科学”和“潜能测评”是噱头，不相信能有跨越式突破；担心线上训练营缺乏监督，孩子不配合打卡学习最终钱打水漂。</li>
                </ul>
              </section>
            </div>
          </div>
        </div>

        <div class="lg:w-[61.8%] flex flex-col">
          <div class="flex-1 relative group">
            <div class="absolute -top-3 left-8 px-3 bg-white text-blue-600 text-xs font-black z-10 flex items-center gap-1">
              <Sparkles :size="12" /> 深度录入颗粒信息详情
            </div>
            <textarea
              v-model="rawInput"
              class="w-full h-full min-h-[500px] bg-slate-50 border-2 border-slate-100 rounded-[2.5rem] p-10 pt-12 text-slate-700 text-lg leading-relaxed focus:bg-white focus:border-blue-500/30 focus:ring-4 focus:ring-blue-500/5 transition-all outline-none resize-none"
              placeholder="请参考左侧模板，在此处详细输入您的业务逻辑。例如：
我的行业是...
我的产品特色有...
我的客户主要是...
他们面临的痛点是..."
            ></textarea>

            <div class="absolute bottom-6 right-10 text-[10px] text-slate-300 font-mono">
              {{ rawInput.length }} / 5000
            </div>
          </div>

          <button @click="submitForCleaning" :disabled="!rawInput.trim()" class="mt-8 w-full py-5 bg-blue-600 text-white rounded-[2rem] font-black text-lg shadow-xl shadow-blue-100 hover:bg-blue-700 active:scale-95 transition-all flex items-center justify-center gap-3 disabled:opacity-50">
            <Sparkles :size="22"/> 提交信息 · 由 AI 清洗并提炼母题
          </button>
        </div>
      </div>

      <div v-if="currentStep === 'processing'" class="py-32 flex flex-col items-center justify-center animate-in fade-in">
        <div class="relative w-24 h-24 mb-8">
          <div class="absolute inset-0 border-4 border-slate-100 rounded-full"></div>
          <div class="absolute inset-0 border-4 border-blue-600 border-t-transparent rounded-full animate-spin"></div>
          <Database class="absolute inset-0 m-auto text-blue-600 animate-pulse" :size="32" />
        </div>
        <h3 class="text-2xl font-black text-slate-800 mb-2">AI 正在清洗与提炼数据</h3>
        <p class="text-slate-500 font-medium">正在梳理全景信息，并为您裂变 3 个核心母题选项...</p>
      </div>

      <div v-if="currentStep === 'review'" class="space-y-12 animate-in slide-in-from-bottom-8">
        <div>
          <h3 class="text-lg font-black text-slate-800 mb-4 flex items-center gap-2"><CheckCircle :size="20" class="text-green-500"/> 请核对并微调您的【全景信息】</h3>
          <textarea v-model="aiResult.panorama" rows="12" class="w-full min-h-[300px] bg-slate-50 rounded-3xl p-8 border-2 border-slate-200 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 text-slate-700 text-lg leading-9 font-medium outline-none transition-all resize-y"></textarea>
        </div>
        <div>
          <h3 class="text-lg font-black text-slate-800 mb-4 flex items-center gap-2"><Zap :size="20" class="text-fuchsia-500"/> 请选择 1 个核心母题</h3>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div v-for="(opt, idx) in aiResult.motifs" :key="idx" @click="selectMotif(idx)" class="p-8 rounded-[2rem] border-2 cursor-pointer transition-all hover:-translate-y-1 flex flex-col justify-between" :class="selectedMotifIndex === idx ? 'border-fuchsia-600 bg-fuchsia-50/50 shadow-lg shadow-fuchsia-100' : 'border-slate-100 bg-white hover:border-slate-300'">
              <div class="w-8 h-8 rounded-full flex items-center justify-center font-black mb-4" :class="selectedMotifIndex === idx ? 'bg-fuchsia-600 text-white' : 'bg-slate-100 text-slate-400'">{{ idx + 1 }}</div>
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
import { defineComponent } from 'vue';
import { Globe, Edit2, Zap, Sparkles, Database, UserCheck, Target, HeartPulse, CheckCircle, RefreshCw, Save, ClipboardList } from 'lucide-vue-next';

export default defineComponent({
  components: { Globe, Edit2, Zap, Sparkles, Database, UserCheck, Target, HeartPulse, CheckCircle, RefreshCw, Save, ClipboardList },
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
      } catch (e) {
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
          try { parsed = JSON.parse(parsed); } catch (e) { break; }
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
      } catch (err) {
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
