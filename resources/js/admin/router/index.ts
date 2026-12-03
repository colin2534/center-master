import { createRouter, createWebHashHistory } from 'vue-router'

const router = createRouter({
  history: createWebHashHistory('/admin'),
  routes: [
    { path: '/account/login', name: 'Login', component: () => import('../views/account/login.vue') },
    {
      path: '/',
      name: 'AdminPanel',
      component: () => import('../views/panel.vue'),
      meta: { title: '管理后台' },
      children: [
        { path: '', name: 'Index', component: () => import('../views/index.vue') },
        { path: 'ai-gateway', name: 'AiGatewayAdmin', component: () => import('../views/AiGateway.vue') },
        { path: 'api-integrations', name: 'ApiIntegrationsAdmin', component: () => import('../views/ApiIntegrations.vue') },
        { path: 'voice-gallery', name: 'VoiceGalleryAdmin', component: () => import('../views/VoiceGallery.vue') },
        { path: 'orders', name: 'AdminOrders', component: () => import('../views/OrderManagement.vue') },
        { path: 'recharge-settings', name: 'AdminRechargeSettings', component: () => import('../views/RechargeSettings.vue') },
        { path: 'user/list', name: 'AdminUserList', component: () => import('../views/UserList.vue') },
        { path: 'user/stats', name: 'AdminUserStats', component: () => import('../views/ComingSoon.vue') },
        { path: 'setting/basic', name: 'AdminSettingBasic', component: () => import('../views/ComingSoon.vue') },
        { path: 'setting/password', name: 'AdminPassword', component: () => import('../views/account/Password.vue') },
        { path: 'setting/permission', name: 'AdminSettingPermission', component: () => import('../views/ComingSoon.vue') },
      ]
    }
  ]
});

export default router;
