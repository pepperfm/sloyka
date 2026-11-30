export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  ssr: false,
  devtools: { enabled: false },
  modules: ['@nuxt/ui', 'nuxt-csurf'],
  css: ['~/assets/css/main.css'],
  experimental: { typedPages: true },
  typescript: { strict: true },
  nitro: { preset: 'node-server' }
})
