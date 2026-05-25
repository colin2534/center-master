import { Api } from '@/plugins/Api';
import { RouteLocation, Router } from 'vue-router';
import { ApiPath } from "@/plugins/path";

declare module '*.vue' {
    import type { DefineComponent } from 'vue'
    const component: DefineComponent<{}, {}, any>
    export default component;
}

declare module '@vue/runtime-core' {
    export interface ComponentCustomProperties {
        $route: RouteLocation;
        $router: Router;
        $api: typeof Api;
        $event_on: (name: string, callable: (id: number, data: any) => void) => number;
        $event_push: (name: string, data: any) => void;
        $event_del: (name: string, id: number) => void;
        $path: typeof ApiPath;
    }
}

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}
