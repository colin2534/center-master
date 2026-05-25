import { createApp } from 'vue';
import '../../css/app.css';
// 路由
import router from './router';
import event from '@/plugins/event';
import path from '@/plugins/path';
import api from '@/plugins/Api';
import { Api } from "@/plugins/Api";
Api.options.loginPath = '/login';
import App from './App.vue';

const app = createApp(App)
app.use(router);
app.use(event);
app.use(path);
app.use(api);
app.mount('#app');
