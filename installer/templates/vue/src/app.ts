import { createApp, h, type DefineComponent } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
import ui from '@nuxt/ui/vue-plugin'
import 'vite/modulepreload-polyfill'
import './css/main.css'

const pages = import.meta.glob<DefineComponent>('./Pages/Tasks/*.vue', { eager: true, import: 'default' })

createInertiaApp({
  resolve: name => {
    const page = pages['./Pages/' + name + '.vue']
    if (!page) throw new Error('Unknown page: ' + name)
    return page
  },
  setup: ({ el, App, props, plugin }) => createApp({ render: () => h(App, props) }).use(plugin).use(ui).mount(el)
})
