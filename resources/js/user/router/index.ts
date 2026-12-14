import { createRouter, createWebHashHistory } from 'vue-router';
import axios from 'axios';
import { Account } from '@/user/account';
import { isRecoverableRouteLoadError } from '../lib/route-load-recovery.mjs';

const comingSoon = () => import('../views/ComingSoon.vue');

const router = createRouter({
  history: createWebHashHistory('/user'),
  routes: [
    { path: '/account/login', name: 'Login', component: () => import('../views/account/login.vue') },
    {
      path: '/',
      name: 'UserCenterPanel',
      component: () => import('../views/panel.vue'),
      meta: { title: '运营工作台' },
      children: [
        { path: '', name: 'Index', component: () => import('../views/index.vue'), meta: { title: '工作台' } },
        { path: 'ui/preview', name: 'UiDesignPreview', component: () => import('../views/design/UiPreview.vue'), meta: { title: 'UI效果稿' } },

        { path: 'assets/product', name: 'ProductAssets', component: () => import('../views/ai/workflow/personal-info/Index.vue'), meta: { title: '产品资产' } },
        { path: 'assets/products', name: 'ProductManagement', component: () => import('../views/assets/ProductManagement.vue'), meta: { title: '商品管理' } },
        { path: 'assets/materials', redirect: '/materials/library' },
        { path: 'materials/video-copy-extractor', name: 'VideoCopyExtractor', component: () => import('../views/assets/VideoCopyExtractor.vue'), meta: { title: '视频文案提取' } },
        { path: 'materials/library', name: 'ContentMaterialCenter', component: () => import('../views/assets/MaterialCenter.vue'), meta: { title: '素材库' } },
        { path: 'materials/benchmarks', redirect: '/materials/douyin-benchmarks' },
        {
          path: 'materials/douyin-benchmarks',
          name: 'DouyinBenchmarkAccounts',
          component: () => import('../views/assets/BenchmarkAccounts.vue'),
          meta: { title: '对标抖音', platform: 'douyin' },
        },
        {
          path: 'materials/xiaohongshu-benchmarks',
          name: 'XiaohongshuBenchmarkAccounts',
          component: () => import('../views/assets/XhsAssistantPromo.vue'),
          meta: { title: '小红书采集助手' },
        },
        {
          path: 'materials/wechat-benchmarks',
          name: 'WechatBenchmarkAccounts',
          component: () => import('../views/assets/BenchmarkAccounts.vue'),
          meta: { title: '对标公众号', platform: 'wechat' },
        },
        { path: 'materials/topic-radar', name: 'TopicRadar', component: () => import('../views/assets/TopicRadar.vue'), meta: { title: '选题雷达' } },
        { path: 'materials/trends', name: 'TrendDiscovery', component: () => import('../views/assets/TrendDiscovery.vue'), meta: { title: '热点发现' } },
        { path: 'copywriting/library', name: 'CopywritingLibrary', component: () => import('../views/copywriting/CopywritingLibrary.vue'), meta: { title: '文案库' } },
        { path: 'copywriting/create', name: 'CopywritingCreate', component: () => import('../views/copywriting/CopywritingCreate.vue'), meta: { title: '创建文案' } },
        {
          path: 'assets/real-ip',
          name: 'RealIpAssets',
          component: () => import('../views/assets/RealIpAssets.vue'),
          meta: {
            title: '真人IP资产',
            description: '真人IP资产将用于存放人物定位、人设、经历、表达风格和案例素材，当前先预留入口。',
          },
        },
        { path: 'ai/personal-info', redirect: '/assets/product' },

        { path: 'address/list', name: 'AddressList', component: () => import('../views/address/list.vue'), meta: { title: '收货地址管理' } },
        { path: 'address/form', name: 'AddressForm', component: () => import('../views/address/form.vue'), meta: { title: '收货地址编辑' } },
        { path: 'shop', name: 'Shop', component: () => import('../views/shop/index.vue'), meta: { title: '商店' } },
        { path: 'shop/package/:id', name: 'ShopPackageDetail', component: () => import('../views/shop/packageDetail.vue'), meta: { title: '商品详情' } },
        { path: 'order/list', name: 'OrderList', component: () => import('../views/order/list.vue'), meta: { title: '订单列表' } },

        {
          path: 'content/community',
          name: 'CommunityContent',
          component: comingSoon,
          meta: {
            title: '社群内容',
            description: '社群内容将用于生成预热、互动、成交转化和活动复盘内容，当前先预留入口。',
          },
        },
        {
          path: 'content/private-chat',
          name: 'PrivateChatScript',
          component: comingSoon,
          meta: {
            title: '私聊话术',
            description: '私聊话术将用于生成线索承接、跟进、异议处理和成交推进话术，当前先预留入口。',
          },
        },

        { path: 'ai/records', name: 'AiRecords', component: () => import('../views/ai/workflow/Records.vue'), meta: { title: '运行记录' } },
        { path: 'ai/production/voices', name: 'ProductionVoices', component: () => import('../views/production/ProductionCenter.vue'), meta: { title: '音色管理' } },
        { path: 'ai/production/speech', name: 'ProductionSpeech', component: () => import('../views/production/ProductionCenter.vue'), meta: { title: '声音合成' } },
        { path: 'ai/production/avatar2', name: 'ProductionAvatar2', component: () => import('../views/production/ProductionAvatar.vue'), props: { longcat: true }, meta: { title: '数字人2' } },
        { path: 'ai/production/avatar', name: 'ProductionAvatar', component: () => import('../views/production/ProductionAvatar.vue'), meta: { title: '数字人' } },
        { path: 'ai/record/detail', name: 'AiRecordDetail', component: () => import('../views/ai/workflow/RecordDetail.vue'), meta: { title: '明细详情' } },
        { path: 'ai/workflow/recharge', name: 'AiWorkflowRecharge', component: () => import('../views/ai/workflow/Recharge.vue'), meta: { title: '余额充值' } },
        { path: 'ai/workflow', name: 'AiWorkflowGeneric', component: () => import('../views/ai/workflow/Index.vue'), meta: { title: 'AI 工作流' } },
        { path: 'ai/image', name: 'ImageStudio', component: () => import('../views/tools/ImageStudio.vue'), meta: { title: '图片视频生成' } },
        { path: 'ai/image/templates', name: 'ImagePromptGallery', component: () => import('../views/tools/ImagePromptGallery.vue'), meta: { title: '提示词模板' } },
        { path: 'ai/canvas', name: 'CreativeCanvas', component: () => import('../views/tools/CreativeCanvas.vue'), meta: { title: '创作画布' } },
        { path: 'ai/agents', name: 'AgentsIndex', component: () => import('../views/tools/AgentsIndex.vue'), meta: { title: '智能体' } },
        { path: 'ai/agents/narrated-storybook', name: 'StorybookAgent', component: () => import('../views/tools/StorybookAgent.vue'), meta: { title: '旁白绘本智能体' } },
        { path: 'ai/video', name: 'VideoHub', component: () => import('../views/tools/VideoHub.vue'), meta: { title: '视频工作台' } },
        { path: 'ai/:category', name: 'AiWorkflow', component: () => import('../views/ai/workflow/Index.vue'), meta: { title: 'AI 内容生产' } },

        {
          path: 'tools/digital-human',
          redirect: '/tools/digital-human/talking-head',
        },
        {
          path: 'tools/digital-human/talking-head',
          name: 'TalkingHeadWorkbench',
          component: () => import('../views/tools/TalkingHeadWorkbench.vue'),
          meta: { title: '口播工作台' },
        },
        {
          path: 'tools/digital-human/avatar',
          name: 'DigitalHumanAvatar',
          component: () => import('../views/tools/DigitalHumanAvatar.vue'),
          meta: { title: '数字人形象' },
        },
        {
          path: 'tools/digital-human/synthesis',
          name: 'DigitalHumanTool',
          component: () => import('../views/tools/DigitalHumanVideo.vue'),
          meta: { title: '数字人合成' },
        },
        {
          path: 'tools/wechat-service',
          name: 'WechatServiceTool',
          component: comingSoon,
          meta: {
            title: 'AI客服',
            description: 'AI客服将用于私域接待、常见问题回复和线索分层，当前先预留入口。',
          },
        },
        { path: 'tools/voice-clone', name: 'VoiceCloneTool', component: () => import('../views/tools/VoiceClone.vue'), meta: { title: '音色克隆' } },
        { path: 'tools/speech-synthesis', name: 'SpeechSynthesisTool', component: () => import('../views/tools/SpeechSynthesis.vue'), meta: { title: '语音合成' } },
        { path: 'tools/voice-gallery', name: 'VoiceGalleryTool', component: () => import('../views/tools/VoiceGallery.vue'), meta: { title: '声音广场' } },
        { path: 'tools/storybook-video', name: 'StorybookVideoTool', component: () => import('../views/tools/StorybookVideo.vue'), meta: { title: '绘本生成' } },
        { path: 'tools/animated-storybook-video', name: 'AnimatedStorybookVideoTool', component: () => import('../views/tools/AnimatedStorybookVideo.vue'), meta: { title: '动画绘本' } },
        { path: 'tools/local-storybook-video', name: 'LocalStorybookVideoTool', component: () => import('../views/tools/AnimatedStorybookVideo.vue'), props: { localMode: true }, meta: { title: '本地绘本工作台' } },
        { path: 'tools/promotion-video', name: 'PromotionVideoTool', component: () => import('../views/tools/PromotionVideo.vue'), meta: { title: '宣传片生成' } },
        { path: 'tools/short-drama-video', name: 'ShortDramaVideoTool', component: () => import('../views/tools/ShortDramaVideo.vue'), meta: { title: '短剧生成' } },
        { path: 'tools/lead-video', name: 'LeadVideoTool', component: () => import('../views/tools/LeadVideo.vue'), meta: { title: '线索类短视频' } },
        { path: 'ai/digital-human', redirect: '/tools/digital-human/synthesis' },
        { path: 'ai/wechat', redirect: '/tools/wechat-service' },

        { path: 'settings', name: 'Settings', component: () => import('../views/settings/Index.vue'), meta: { title: '设置' } },
        { path: 'settings/api-gateway', name: 'ApiGatewaySettings', component: () => import('../views/settings/ApiGatewayWide.vue'), meta: { title: '模型中转' } },
        { path: 'settings/xhs-assistant', name: 'XhsAssistantSettings', component: () => import('../views/settings/XhsAssistant.vue'), meta: { title: '小红书助手' } },
        { path: 'marketing/goofish-assistant', name: 'GoofishAssistant', component: () => import('../views/assets/GoofishAssistantPromo.vue'), meta: { title: '闲鱼助手' } },

        { path: 'archive/list', name: 'ArchiveList', component: () => import('../views/archive/List.vue'), meta: { title: '档案管理' } },
        { path: 'archive/consult', name: 'ArchiveConsult', component: () => import('../views/archive/Consult.vue'), meta: { title: 'AI咨询' } },
        { path: 'archive/data/form', name: 'ArchiveDataForm', component: () => import('../views/archive/DataForm.vue'), meta: { title: '资料编辑' } },
        { path: 'archive/analyzes/:id', name: 'ArchiveAnalyzes', component: () => import('../views/archive/Analyzes.vue'), meta: { title: '咨询记录' } },
        { path: 'archive/history/:id', name: 'ArchiveHistory', component: () => import('../views/archive/History.vue'), meta: { title: '历史咨询详情' } },
        { path: 'archive/openService', name: 'ArchiveOpenService', component: () => import('../views/archive/openService.vue'), meta: { title: '开通AI心镜服务' } },
      ],
    },
  ],
});

async function ensureUserSession(): Promise<boolean> {
  if (Account.checked && Account.login) {
    return true;
  }

  try {
    const response = await axios.get('/user/info', {
      headers: { Accept: 'application/json' },
    });

    if (response.data?.status === 'success') {
      Account.login = true;
      Account.checked = true;
      Account.info = response.data.data;
      return true;
    }
  } catch (error) {
    // Failed auth checks are treated as logged out.
  }

  Account.login = false;
  Account.checked = true;
  return false;
}

router.beforeEach(async (to) => {
  if (to.path === '/account/login') {
    const loggedIn = await ensureUserSession();
    if (loggedIn) {
      return { path: '/', replace: true };
    }

    return true;
  }

  const loggedIn = await ensureUserSession();
  if (!loggedIn) {
    return {
      path: '/account/login',
      query: { back: to.fullPath },
      replace: true,
    };
  }

  return true;
});

const routeRecoveryKey = 'user-route-load-recovery';

router.onError((error, to) => {
  if (!isRecoverableRouteLoadError(error)) {
    console.error('Route navigation failed', error);
    return;
  }

  const targetHash = `#${to.fullPath}`;
  const previousTarget = window.sessionStorage.getItem(routeRecoveryKey);
  if (previousTarget === targetHash) {
    window.sessionStorage.removeItem(routeRecoveryKey);
    console.error('Route navigation failed after refreshing frontend files', error);
    return;
  }

  window.sessionStorage.setItem(routeRecoveryKey, targetHash);
  window.history.replaceState(null, '', `${window.location.pathname}${window.location.search}${targetHash}`);
  window.location.reload();
});

router.afterEach(() => {
  window.sessionStorage.removeItem(routeRecoveryKey);
});

export default router;
