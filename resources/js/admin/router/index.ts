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
      ]
    }
  ]
});

export default router;
