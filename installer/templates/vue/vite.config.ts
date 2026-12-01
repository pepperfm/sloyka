import { defineConfig, type Plugin } from 'vite'
import { realpathSync } from 'node:fs'
import { resolve } from 'node:path'
import vue from '@vitejs/plugin-vue'
import ui from '@nuxt/ui/vite'

// Vite checks lexical allow/deny paths; reject direct symlink aliases as well.
function rejectSymlinkRequests(): Plugin {
  return {
    name: 'sloyka-dev-file-boundary',
    apply: 'serve',
    configureServer(server) {
      const root = realpathSync(server.config.root)
      server.middlewares.use((request, response, next) => {
        let path: string
        try {
          path = decodeURIComponent(new URL(request.url ?? '/', 'http://localhost').pathname)
        } catch {
          response.statusCode = 400
          response.end('Bad Request')
          return
        }
        if (path.startsWith(server.config.base)) path = '/' + path.slice(server.config.base.length)
        const candidate = path.startsWith('/@fs/')
          ? resolve(path.slice('/@fs'.length))
          : resolve(root, '.' + path)
        let canonical: string
        try {
          canonical = realpathSync(candidate)
        } catch {
          // Non-file/virtual requests remain Vite's responsibility.
          next()
          return
        }
        if (canonical !== candidate) {
          response.statusCode = 403
          response.end('Forbidden')
          return
        }
        next()
      })
    }
  }
}

const phpPort = Number(process.env.SLOYKA_PHP_PORT ?? '45174')
const vitePort = Number(process.env.SLOYKA_VITE_PORT ?? '45173')

export default defineConfig({
  base: '/build/',
  publicDir: false,
  plugins: [rejectSymlinkRequests(), vue(), ui({ router: 'inertia' })],
  server: {
    host: '127.0.0.1', port: vitePort, strictPort: true,
    origin: 'http://127.0.0.1:' + vitePort,
    cors: { origin: 'http://127.0.0.1:' + phpPort },
    fs: {
      strict: true,
      allow: ['resources', 'node_modules'],
      // Preserve Vite 8.4 defaults when overriding the deny array.
      deny: [
        '.env', '.env.*', '*.{crt,pem,key,p12,pfx,cer,der}', '.npmrc', '.yarnrc.yml', '**/.git/**',
        '*.php', '**/storage/**', '**/vendor/**', 'auth.json', 'composer.json', 'composer.lock'
      ]
    }
  },
  build: { manifest: true, outDir: 'public/build', rollupOptions: { input: 'resources/js/app.ts' } }
})
