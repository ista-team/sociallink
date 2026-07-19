import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { fileURLToPath, URL } from 'node:url'

// https://vite.dev/config/
export default defineConfig({
  plugins: [vue()],

  resolve: {
    alias: {
      // Enables clean imports: '@/stores/auth' instead of '../../stores/auth'
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },

  server: {
    port: 5173,

    // ─── CORS Fix for Local Development ────────────────────────────────────────
    // Vite's dev server proxies requests prefixed with /api to the Laravel
    // server running on port 8000. This completely eliminates CORS issues
    // during development because the browser only sees one origin (5173).
    //
    // IMPORTANT: Only use this proxy for local dev. In production, configure
    // your web server (Nginx/Apache) to handle routing between domains.
    proxy: {
      '/api': {
        target: 'http://localhost:8000',
        changeOrigin: true,
        secure: false,
      },
    },
  },
})
