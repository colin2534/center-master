<template>
  <div class="asset-page min-h-full px-4 py-5 sm:px-6 lg:px-8">
    <div class="mx-auto w-full max-w-[1680px] space-y-5">
      <header class="flex flex-col gap-4 border-b border-slate-200 pb-5 lg:flex-row lg:items-end lg:justify-between">
        <div>
          <div class="mb-2 flex items-center gap-2 text-xs font-semibold text-indigo-700">
            <Database :size="15" />
            <span>资产知识库</span>
            <span class="text-slate-300">/</span>
            <span>产品资产</span>
          </div>
          <h1 class="text-2xl font-bold text-slate-950 sm:text-3xl">产品资产</h1>
          <p class="mt-1 text-sm text-slate-500">录入产品事实，AI 清洗后由人工审核，供后续文案与视频工作台调用。</p>
        </div>
        <button
          v-if="hasSavedData && !isEditing"
          class="inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-slate-800"
          @click="beginReclean"
        >
          <RefreshCw :size="16" /> 重新清洗
        </button>
      </header>

      <div v-if="statusMessage" class="flex items-start justify-between gap-3 rounded-lg border px-4 py-3 text-sm" :class="statusTone">
        <div class="flex items-start gap-2">
          <AlertCircle :size="17" class="mt-0.5 shrink-0" />
          <span>{{ statusMessage }}</span>
        </div>
        <button class="shrink-0 opacity-60 hover:opacity-100" title="关闭提示" @click="statusMessage = ''">
          <X :size="16" />
        </button>
      </div>

      <section v-if="hasSavedData && !isEditing" class="asset-overview grid gap-4">
        <article class="panorama-card rounded-lg border border-slate-200 bg-white">
          <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <div class="flex items-center gap-2">
              <Globe2 :size="18" class="text-indigo-700" />
              <h2 class="text-sm font-bold text-slate-900">产品全景信息</h2>
            </div>
            <button v-if="!isEditingSavedPanorama" class="inline-flex items-center gap-1.5 text-sm font-semibold text-indigo-700 hover:text-indigo-900" @click="startEditSaved('panorama')">
              <Edit3 :size="15" /> 编辑
            </button>
          </div>
          <div class="p-5">
            <p v-if="!isEditingSavedPanorama" class="whitespace-pre-wrap text-sm leading-7 text-slate-700">{{ savedPanorama?.content }}</p>
            <div v-else class="space-y-3">
              <textarea v-model="tempPanorama" rows="18" class="field-textarea min-h-[420px]"></textarea>
              <div class="flex justify-end gap-2">
                <button class="btn-secondary" @click="isEditingSavedPanorama = false">取消</button>
                <button class="btn-primary" @click="saveDirectEdit('全景信息', tempPanorama)"><Save :size="15" /> 保存</button>
              </div>
            </div>
          </div>
        </article>

        <article v-if="savedMotif" class="motif-card rounded-lg border border-slate-200 bg-white">
          <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <div class="flex items-center gap-2">
              <Target :size="18" class="text-indigo-700" />
              <h2 class="text-sm font-bold text-slate-900">核心母题</h2>
            </div>
            <button v-if="!isEditingSavedMotif" class="inline-flex items-center gap-1.5 text-sm font-semibold text-indigo-700 hover:text-indigo-900" @click="startEditSaved('motif')">
              <Edit3 :size="15" /> 编辑
            </button>
          </div>
          <div class="p-5">
            <p v-if="!isEditingSavedMotif" class="whitespace-pre-wrap text-base font-semibold leading-8 text-slate-800">{{ savedMotif?.content }}</p>
            <div v-else class="space-y-3">
              <textarea v-model="tempMotif" rows="10" class="field-textarea min-h-[240px]"></textarea>
              <div class="flex justify-end gap-2">
                <button class="btn-secondary" @click="isEditingSavedMotif = false">取消</button>
                <button class="btn-primary" @click="saveDirectEdit('核心母题', tempMotif)"><Save :size="15" /> 保存</button>
              </div>
            </div>
          </div>
        </article>
      </section>

      <section v-else class="space-y-4">
        <div class="flex flex-col gap-3 rounded-lg border border-slate-200 bg-white px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
          <div class="grid flex-1 grid-cols-3">
            <div v-for="(step, index) in steps" :key="step" class="relative flex items-center gap-2 pr-2">
              <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold" :class="index <= stepIndex ? 'bg-[#6556bb] text-white' : 'bg-slate-100 text-slate-400'">0{{ index + 1 }}</span>
              <span class="block text-[11px] font-semibold sm:text-xs" :class="index <= stepIndex ? 'text-slate-800' : 'text-slate-400'">{{ step }}</span>
              <span v-if="index < 2" class="ml-auto h-px min-w-3 flex-1 bg-slate-200"></span>
            </div>
          </div>
          <button v-if="hasSavedData" class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-600 hover:text-slate-950" @click="cancelReclean">
            <ArrowLeft :size="16" /> 返回现有资产
          </button>
        </div>

        <div v-if="currentStep === 'input'" class="space-y-4">
          <article class="rounded-lg border border-slate-200 bg-white">
            <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-bold text-slate-900">产品资产模板</h2></div>
            <div class="whitespace-pre-wrap px-5 py-4 text-sm leading-7 text-slate-700">{{ assetTemplate.template }}</div>
          </article>
          <p class="text-sm leading-7 text-slate-700">{{ assetTemplate.instruction }}</p>
          <div class="rounded-lg border border-slate-200 bg-white p-5">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2"><label for="new-case" class="text-sm font-bold text-slate-900">新案例内容</label><button v-if="internalBrand" class="btn-secondary" :disabled="isLoadingKnowledge" @click="loadProductKnowledge">{{ isLoadingKnowledge ? '正在载入' : '载入诺盾产品知识库' }}</button></div>
            <textarea id="new-case" v-model="rawInput" maxlength="30000" class="field-textarea min-h-[240px]" placeholder="输入产品、服务、目标用户和业务信息"></textarea>
            <div class="mt-4 flex items-center justify-between gap-3"><span class="text-xs tabular-nums text-slate-500">{{ rawInput.length }} / 30000</span><button class="btn-primary h-11 px-5" :disabled="!rawInput.trim() || isLoadingKnowledge" @click="submitForCleaning"><Sparkles :size="17" /> AI 清洗</button></div>
          </div>
        </div>

        <div v-else-if="currentStep === 'processing'" class="flex min-h-[360px] items-center justify-center rounded-lg border border-slate-200 bg-white px-6 py-12 text-center">
          <div>
            <div class="mx-auto mb-5 flex h-14 w-14 items-center justify-center rounded-full bg-indigo-50 text-indigo-700">
              <RefreshCw :size="25" class="animate-spin" />
            </div>
            <h2 class="text-lg font-bold text-slate-900">正在清洗产品资产</h2>
            <p class="mt-2 text-sm text-slate-500">正在按照模板整理新案例并生成核心母题。</p>
          </div>
        </div>

        <div v-else class="space-y-4">
          <article class="rounded-lg border border-slate-200 bg-white">
            <div class="flex items-center gap-2 border-b border-slate-100 px-5 py-4">
              <CheckCircle2 :size="18" class="text-emerald-600" />
              <h2 class="text-sm font-bold text-slate-900">审核产品全景</h2>
            </div>
            <div class="p-5"><textarea v-model="aiResult.panorama" rows="16" class="field-textarea min-h-[360px]"></textarea></div>
          </article>

          <div class="grid gap-4 lg:grid-cols-3">
            <button
              v-for="(option, index) in aiResult.motifs"
              :key="index"
              class="rounded-lg border bg-white p-5 text-left transition-colors"
              :class="selectedMotifIndex === index ? 'border-[#6556bb] ring-2 ring-indigo-100' : 'border-slate-200 hover:border-slate-400'"
              @click="selectMotif(index)"
            >
              <span class="text-xs font-semibold text-indigo-700">0{{ index + 1 }} · {{ motifLabels[index] }}</span>
              <p class="mt-3 whitespace-pre-wrap text-sm font-medium leading-6 text-slate-700">{{ option }}</p>
            </button>
          </div>

          <article v-if="selectedMotifIndex !== null" class="rounded-lg border border-slate-200 bg-white p-5">
            <label class="mb-2 block text-sm font-bold text-slate-900">定稿母题</label>
            <textarea v-model="customMotif" rows="6" class="field-textarea min-h-[150px]"></textarea>
          </article>

          <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <button class="btn-secondary" @click="currentStep = 'input'"><ArrowLeft :size="15" /> 返回修改原始资料</button>
            <button class="btn-primary h-11 px-5" :disabled="selectedMotifIndex === null || isSaving" @click="confirmAndSave">
              <Save :size="16" /> {{ isSaving ? '正在保存' : '确认并存入资产库' }}
            </button>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>

<script lang="ts">
import { AlertCircle, ArrowLeft, CheckCircle2, ClipboardList, Database, Edit3, Globe2, RefreshCw, Save, Sparkles, Target, X } from 'lucide-vue-next';
import { defineComponent } from 'vue';
import assetTemplate from '../../../../../../data/product-asset-template.json';

type Step = 'input' | 'processing' | 'review';

export default defineComponent({
  components: { AlertCircle, ArrowLeft, CheckCircle2, ClipboardList, Database, Edit3, Globe2, RefreshCw, Save, Sparkles, Target, X },
  data() {
    return {
      assetTemplate,
      internalBrand: Boolean((window as any).__INTERNAL_BRAND__),
      isLoadingKnowledge: false,
      steps: ['录入资料', 'AI 清洗', '审核入库'],
      guides: [
        { title: '产品事实', content: '行业、产品或服务、交付方式、价格套餐、使用场景。' },
        { title: '目标用户', content: '用户身份、年龄或地区、消费能力、决策关系和购买时机。' },
        { title: '问题与需求', content: '当前状态、显性痛点、隐性焦虑、尝试过的方案和购买顾虑。' },
        { title: '信任与边界', content: '资质、案例、售后规则、可验证卖点，以及禁止或谨慎表达的内容。' },
        { title: '内容方向', content: '适合长期生产的选题、转化场景、常用行动指令和目标渠道。' },
      ],
      currentStep: 'input' as Step,
      hasSavedData: false,
      isEditing: true,
      isSaving: false,
      recordId: null as number | null,
      pollingTimer: null as ReturnType<typeof setInterval> | null,
      pollingAttempts: 0,
      statusMessage: '',
      statusType: 'error' as 'error' | 'success',
      savedPanorama: null as any,
      savedMotif: null as any,
      isEditingSavedPanorama: false,
      isEditingSavedMotif: false,
      tempPanorama: '',
      tempMotif: '',
      customMotif: '',
      rawInput: '',
      aiResult: { panorama: '', motifs: [] as string[] },
      motifLabels: ['痛点解决型', '身份认同型', '价值成长型'],
      selectedMotifIndex: null as number | null,
    };
  },
  computed: {
    stepIndex(): number {
      return { input: 0, processing: 1, review: 2 }[this.currentStep as Step];
    },
    statusTone(): string {
      return this.statusType === 'success'
        ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
        : 'border-rose-200 bg-rose-50 text-rose-800';
    },
  },
  mounted() {
    this.fetchSavedData();
  },
  methods: {
    loadProductKnowledge() {
      if (this.rawInput.trim() && !window.confirm('载入知识库会替换输入框里的现有内容，继续吗？')) return;
      this.isLoadingKnowledge = true;
      this.$api.Request({ url: '/user/personal-info/product-knowledge', method: 'GET' }, (res: any) => {
        this.isLoadingKnowledge = false;
        if (res.status !== 'success' || typeof res.data?.content !== 'string') { this.showStatus('知识库载入失败，请稍后重试。'); return; }
        this.rawInput = res.data.content;
        this.showStatus('已载入诺盾产品知识库。', 'success');
      }, () => { this.isLoadingKnowledge = false; this.showStatus('知识库载入失败，请稍后重试。'); });
    },
    showStatus(message: string, type: 'error' | 'success' = 'error') {
      this.statusMessage = message;
      this.statusType = type;
    },
    beginReclean() {
      this.isEditing = true;
      this.currentStep = 'input';
      this.statusMessage = '';
    },
    cancelReclean() {
      this.stopPolling();
      this.isEditing = false;
      this.currentStep = 'input';
      this.statusMessage = '';
    },
    fetchSavedData() {
      this.$api.Request({ url: '/user/personal-info/list', method: 'GET' }, (res: any) => {
        if (res.status !== 'success') return;
        this.savedPanorama = res.data.find((item: any) => item.type === '全景信息') || null;
        this.savedMotif = res.data.find((item: any) => item.type === '核心母题') || null;
        this.hasSavedData = Boolean(this.savedPanorama);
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
      if (!content.trim()) return this.showStatus('内容不能为空。');
      try {
        await this.saveSingleInfo({ type, content, title: type });
        if (type === '全景信息') {
          this.savedPanorama.content = content;
          this.isEditingSavedPanorama = false;
        } else {
          this.savedMotif.content = content;
          this.isEditingSavedMotif = false;
        }
        this.showStatus('修改已保存。', 'success');
      } catch {
        this.showStatus('保存失败，请稍后重试。');
      }
    },
    submitForCleaning() {
      if (!this.rawInput.trim()) return;
      this.stopPolling();
      this.statusMessage = '';
      this.currentStep = 'processing';

      this.$api.Request({
        url: '/user/ai/workflow/run',
        method: 'POST',
        data: { type: 'clean_personal_info', input_data: { prompt: this.rawInput.trim() } },
      }, (res: any) => {
        if (res.code !== 200) {
          this.showStatus(res.msg || 'AI 清洗提交失败，请稍后重试；本次不会扣费。');
          this.currentStep = 'input';
          return;
        }

        if (Number(res.data?.status) === 2 && res.data?.output_data) {
          this.parseAiOutput(res.data.output_data);
          return;
        }

        this.recordId = Number(res.data?.record_id) || null;
        if (!this.recordId) {
          this.showStatus('未取得清洗任务编号，请重新提交；本次不会扣费。');
          this.currentStep = 'input';
          return;
        }
        this.startPolling();
      }, (error: any) => {
        this.showStatus(error?.response?.data?.msg || 'AI 清洗服务连接失败，请稍后重试；本次不会扣费。');
        this.currentStep = 'input';
      });
    },
    startPolling() {
      this.pollingAttempts = 0;
      this.pollingTimer = setInterval(() => {
        this.pollingAttempts += 1;
        if (this.pollingAttempts > 100) {
          this.stopPolling();
          this.showStatus('清洗任务等待时间过长，请稍后重新提交；本次未完成不会扣费。');
          this.currentStep = 'input';
          return;
        }
        this.$api.Request({
          url: '/user/ai/workflow/check',
          method: 'POST',
          data: { record_id: this.recordId },
        }, (res: any) => {
          if (res.code !== 200) return;
          if (Number(res.data?.status) === 2) {
            this.stopPolling();
            this.parseAiOutput(res.data.output_data);
          } else if (Number(res.data?.status) === -1) {
            this.stopPolling();
            this.showStatus('AI 清洗未完成，请重新提交；本次不会扣费。');
            this.currentStep = 'input';
          }
        });
      }, 3000);
    },
    stopPolling() {
      if (this.pollingTimer) clearInterval(this.pollingTimer);
      this.pollingTimer = null;
    },
    parseAiOutput(outputData: any) {
      try {
        let parsed = outputData;
        while (typeof parsed === 'string') {
          try { parsed = JSON.parse(parsed); } catch { break; }
        }
        if (parsed?.output) parsed = typeof parsed.output === 'string' ? JSON.parse(parsed.output) : parsed.output;
        if (parsed?.Output) parsed = typeof parsed.Output === 'string' ? JSON.parse(parsed.Output) : parsed.Output;
        const motifs = [parsed?.motifs1, parsed?.motifs2, parsed?.motifs3].map((item) => String(item || '').trim());
        if (!String(parsed?.panorama || '').trim() || motifs.some((item) => !item)) {
          throw new Error('AI 返回内容不完整，请重新清洗；本次不保存结果。');
        }
        this.aiResult.panorama = String(parsed.panorama);
        this.aiResult.motifs = motifs;
        this.selectedMotifIndex = null;
        this.customMotif = '';
        this.currentStep = 'review';
      } catch (error: any) {
        this.showStatus(error?.message || '清洗结果解析失败，请重新提交。');
        this.currentStep = 'input';
      }
    },
    selectMotif(index: number) {
      this.selectedMotifIndex = index;
      this.customMotif = this.aiResult.motifs[index];
    },
    async confirmAndSave() {
      if (this.selectedMotifIndex === null || !this.customMotif.trim()) return;
      this.isSaving = true;
      try {
        await this.saveSingleInfo({ type: '全景信息', content: this.aiResult.panorama, title: '企业/品牌全景' });
        await this.saveSingleInfo({ type: '核心母题', content: this.customMotif, title: '选定核心母题' });
        this.isEditing = false;
        this.currentStep = 'input';
        await this.fetchSavedData();
        this.showStatus('产品资产已审核入库。', 'success');
      } catch {
        this.showStatus('保存入库失败，请稍后重试。');
      } finally {
        this.isSaving = false;
      }
    },
    saveSingleInfo(data: any) {
      return new Promise((resolve, reject) => {
        this.$api.Request({ url: '/user/personal-info/save', method: 'POST', data }, (res: any) => {
          if (res.status === 'success') resolve(true);
          else reject(res);
        }, reject);
      });
    },
  },
  beforeUnmount() {
    this.stopPolling();
  },
});
</script>

<style scoped>
.asset-page { background: #f1f1f4; color:#191a24; }
.asset-page > div { max-width:none; }
.asset-page header h1 { font-size:25px; font-weight:750; }
.asset-page header button, .btn-primary { background:#d43278; color:#fff; }
.asset-page header button:hover, .btn-primary:hover { background:#b72c67; }
.asset-page .text-indigo-700 { color:#6556bb; }
.asset-page .asset-overview { grid-template-columns:minmax(0,1fr); align-items:start; }
.asset-page .motif-card { order:-1; border-color:#e9bed0; background:#fff8fb; }
.asset-page .motif-card h2 { font-size:15px; }
.asset-page .motif-card p { font-size:14px; font-weight:500; line-height:1.8; }
.asset-page .panorama-card h2 { font-size:15px; }
.asset-page .panorama-card p { line-height:1.85; }
@media(min-width:1280px){ .asset-page .asset-overview { grid-template-columns:minmax(280px,.7fr) minmax(0,1.7fr); } .asset-page .motif-card { position:sticky; top:20px; } }
.field-textarea {
  width: 100%;
  resize: vertical;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #f8fafc;
  padding: 14px 16px;
  color: #334155;
  font-size: 14px;
  line-height: 1.75;
  outline: none;
  transition: border-color 150ms ease, box-shadow 150ms ease, background 150ms ease;
}
.field-textarea:focus {
  border-color: #6556bb;
  background: #fff;
  box-shadow: 0 0 0 3px rgba(101, 86, 187, 0.14);
}
.btn-primary,
.btn-secondary {
  display: inline-flex;
  min-height: 38px;
  align-items: center;
  justify-content: center;
  gap: 6px;
  border-radius: 8px;
  padding: 0 14px;
  font-size: 14px;
  font-weight: 600;
}
.btn-primary { background: #d43278; color: #fff; }
.btn-primary:hover { background: #b72c67; }
.btn-primary:disabled { cursor: not-allowed; opacity: 0.45; }
.btn-secondary { border: 1px solid #cbd5e1; background: #fff; color: #475569; }
.btn-secondary:hover { background: #f8fafc; color: #0f172a; }
</style>
