import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [react()],
  build: {
    target: 'es2015',
    cssTarget: 'chrome61',
    // We will handle the module-to-iife conversion manually
  },
  server: {
    host: true,
    port: 5173,
    proxy: {
      '/api': 'http://localhost:3001',
      '/hls': 'http://localhost:3001',
      '/thumbnails': 'http://localhost:3001',
    },
  },
});
