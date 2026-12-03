import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

// In development, /api/* is forwarded to the PHP server, so the browser sees one origin.
export default defineConfig({
  plugins: [vue()],
  server: {
    port: 5173,
    proxy: {
      '/api': 'http://localhost:8000',
    },
  },
})
