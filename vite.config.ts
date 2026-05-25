import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';
import fs from 'node:fs';

export default defineConfig({
  plugins: [
    laravel({
      input: [
        'resources/css/app.css',
        'resources/js/user/main.ts',
        'resources/js/admin/main.ts',
        'resources/js/order/main.ts',
        'resources/js/testcard/main.ts',
      ],
      refresh: true,
    }),
    tailwindcss(),
    vue({
      template: {
        transformAssetUrls: {
          base: null,
          includeAbsolute: false,
        },
      },
    })
  ],
  build: {
    target: 'es2018',
  },
  server: {
    port: 7884,
    https: {
      cert: fs.readFileSync('dev-tools/server.crt'),
      key: fs.readFileSync('dev-tools/server.key'),
    },
  },
});
