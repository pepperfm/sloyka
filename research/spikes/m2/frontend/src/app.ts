import { createApp, h, type DefineComponent } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
import ui from '@nuxt/ui/vue-plugin'
import 'vite/modulepreload-polyfill'
import './main.css'

const pages = import.meta.glob<DefineComponent>(['./Index.vue', './Show.vue'], { eager: true, import: 'default' })
createInertiaApp({
  resolve: name => {
    const page = pages[`./${name}.vue`]
    if (!page) throw new Error('Unknown page: ' + name)
    return page
  },
  setup: ({ el, App, props, plugin }) => createApp({ render: () => h(App, props) }).use(plugin).use(ui).mount(el)
})
