import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import ui from '@nuxt/ui/vite'

export default defineConfig({
  base: '/build/',
  plugins: [vue(), ui({ router: 'inertia' })],
  server: { host: '127.0.0.1', port: 45173, strictPort: true, origin: 'http://127.0.0.1:45173', cors: { origin: 'http://127.0.0.1:45174' } },
  build: { manifest: true, outDir: 'public/build', rollupOptions: { input: 'src/app.ts' } }
})
