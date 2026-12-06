/**
 * Назначение: Конфигурация Vite: включает React-плагин, задаёт порт dev-сервера и проксирует API/Sanctum/storage на локальный backend.
 * Файл выполняется в Node.js при запуске Vite; proxy направляет локальные API, Sanctum и storage-запросы к Nginx.
 */
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [react()],
  server: {
    port: 5173,
    host: '0.0.0.0',
    proxy: {
      '/api': { target: 'http://localhost:8080', changeOrigin: false },
      '/sanctum': { target: 'http://localhost:8080', changeOrigin: false },
      '/storage': { target: 'http://localhost:8080', changeOrigin: false },
    },
  },
});
