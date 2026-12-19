import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// 构建产物直接提交到仓库，由 Laravel 的 resources/views/admin-next.blade.php 按 manifest 注入。
// 服务器部署不需要 Node。改完源码后运行 npm run build 并一起提交 public/assets/admin-next。
export default defineConfig({
  plugins: [react()],
  base: '/assets/admin-next/',
  build: {
    outDir: '../public/assets/admin-next',
    emptyOutDir: true,
    manifest: true,
    sourcemap: false,
    chunkSizeWarningLimit: 800,
  },
  server: {
    proxy: {
      '/api': process.env.XBOARD_BACKEND ?? 'http://127.0.0.1:8000',
    },
  },
});
