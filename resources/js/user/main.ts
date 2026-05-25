import { createApp } from 'vue';
import '../../css/app.css';
import './assets/style.css';
// 路由
import api from '../plugins/Api';
import event from '../plugins/event';
import path from '../plugins/path';
import App from './App.vue';
import router from './router';

const app = createApp(App)
app.use(router);
app.use(event);
app.use(path);
app.use(api);
app.mount('#app');
