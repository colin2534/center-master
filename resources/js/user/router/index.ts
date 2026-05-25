import { createRouter, createWebHashHistory } from 'vue-router'

const router = createRouter({
  history: createWebHashHistory('/user'),
  routes: [
    { path: '/account/login', name: 'Login', component: () => import('../views/account/login.vue') },
    {
      path: '/',
      name: 'UserCenterPanel',
      component: () => import('../views/panel.vue'),
      meta: { title: '用户中心' },
      children: [
        { path: '', name: 'Index', component: () => import('../views/index.vue') },
        // 收货地址管理路由
        { path: 'address/list', name: 'AddressList', component: () => import('../views/address/list.vue'), meta: { title: '收货地址管理' } },
        { path: 'address/form', name: 'AddressForm', component: () => import('../views/address/form.vue'), meta: { title: '收货地址编辑' } },
        // 商店模块路由
        { path: 'shop', name: 'Shop', component: () => import('../views/shop/index.vue'), meta: { title: '商店' } },
        { path: 'shop/package/:id', name: 'ShopPackageDetail', component: () => import('../views/shop/packageDetail.vue'), meta: { title: '商品详情' } },
        // 测评卡设置路由
        { path: 'testcard/setting', name: 'TestCardSetting', component: () => import('../views/testcard/setting.vue'), meta: { title: '测评卡设置' } },
        { path: 'testcard/query', name: 'TestCardQuery', component: () => import('../views/testcard/query.vue'), meta: { title: '测评卡浏览' } },
        { path: 'testcard/detail/:id', name: 'TestCardDetail', component: () => import('../views/testcard/detail.vue'), meta: { title: '测评卡详情' } },
        { path: 'testcard/group', name: 'TestCardGroup', component: () => import('../views/testcard/group.vue'), meta: { title: '测评卡分组' } },
        { path: 'order/list', name: 'OrderList', component: () => import('../views/order/list.vue'), meta: { title: '订单列表' } },

        // 🚀 找回你的心血：你的 AI 核心模块路由！
        { path: 'ai/records', name: 'AiRecords', component: () => import('../views/ai/workflow/Records.vue'), meta: { title: '算力消耗明细' } },
        { path: 'ai/record/detail', name: 'AiRecordDetail', component: () => import('../views/ai/workflow/RecordDetail.vue'), meta: { title: '明细详情' } },
        { path: 'ai/:category', name: 'AiWorkflow', component: () => import('../views/ai/workflow/Index.vue'), meta: { title: 'AI+获客浏览联盟' } },

        // 个人知识库 (Index 页面)
        { path: 'ai/personal-info', name: 'AiPersonalInfo', component: () => import('../views/ai/workflow/personal-info/Index.vue'), meta: { title: '个人知识库' } },
        // 半公域通用工作流页面
        { path: 'ai/workflow', name: 'AiWorkflowGeneric', component: () => import('../views/ai/workflow/Index.vue'), meta: { title: 'AI 工作流' } },
        // 算力充值页面
        { path: 'ai/workflow/recharge', name: 'AiWorkflowRecharge', component: () => import('../views/ai/workflow/Recharge.vue'), meta: { title: '算力充值' } },

        // AI心境 - 档案管理模块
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

export default router;
