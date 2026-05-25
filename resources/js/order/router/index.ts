import { createRouter, createWebHashHistory } from 'vue-router';

const router = createRouter({
  history: createWebHashHistory('/order'),
  routes: [
    { path: '/pay', name: 'OrderPay', component: () => import('../views/pay.vue'), props: true },
    { path: '/payed', name: 'OrderPayed', component: () => import('../views/payed.vue'), props: true },
  ]
});

export default router;
