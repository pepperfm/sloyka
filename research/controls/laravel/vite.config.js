import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import vue from '@vitejs/plugin-vue'
import ui from '@nuxt/ui/vite'
import { wayfinder } from '@laravel/vite-plugin-wayfinder'

export default defineConfig({
  plugins: [laravel({ input: 'resources/js/app.ts', refresh: true }), vue(), ui({ router: 'inertia' }), wayfinder()],
  server: { host: '127.0.0.1' }
})
