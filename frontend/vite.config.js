import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import initialShellPlugin from './vite-plugin-initial-shell.js'

// https://vite.dev/config/
export default defineConfig({
  plugins: [react(), initialShellPlugin()],
  server: {
    proxy: {
      '/api': {
        target: 'http://localhost:8000',
        changeOrigin: true,
      },
      '/tmdb-image': {
        target: 'https://image.tmdb.org',
        changeOrigin: true,
        rewrite: (path) => path.replace(/^\/tmdb-image/, '/t/p'),
      },
    },
  },
})
