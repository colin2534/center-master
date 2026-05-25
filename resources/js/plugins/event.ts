import type { App } from "vue";
import {  reactive } from "vue";

/// 简单粗暴的事件插件

let index= 0;
const listen: Record<string, Record<number, (id: number, data: any)=>void>> = reactive({});

// 监听一个事件，返回本次监听编号
export function event_on (name: string, callable: (listen_id: number, data: any)=>void): number {
    index++;
    if (!Object.hasOwnProperty.call(listen, name)) listen[name] = {};
    listen[name][index] = callable;
    return index;
}

// 推送一个事件
export async function event_push (name: string, data: any) {
    if (Object.hasOwnProperty.call(listen, name)) {
        for (const k in listen[name]) {
            listen[name][k](Number(k), data);
        }
    }
}

// 删除事件监听
export function event_del(name: string, listen_id: number) {
    if (listen?.[name]?.[listen_id]) {
        delete listen[name][listen_id];
    }
}

export default {
    install(app: App): void {
        app.config.globalProperties.$event_on = event_on;
        app.config.globalProperties.$event_push = event_push;
        app.config.globalProperties.$event_del = event_del;
    }
};
