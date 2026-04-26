import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [react()],
  server: {
    host: true,   // expose on LAN
    port: 5173,
    proxy: {
      '/api': 'http://localhost:3001',
      '/hls': 'http://localhost:3001',
      '/thumbnails': 'http://localhost:3001',
    },
  },
});
