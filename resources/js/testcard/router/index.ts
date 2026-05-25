import { createRouter, createWebHashHistory } from 'vue-router'

const router = createRouter({
  history: createWebHashHistory('/testcard'),
  routes: [
    { path: '/login', component: () => import('../views/login.vue'), meta: { title: '测评卡登录' } },
    { path: '/', component: () => import('../views/index.vue'), meta: { title: '测评卡' } },
  ]
});

export default router;
