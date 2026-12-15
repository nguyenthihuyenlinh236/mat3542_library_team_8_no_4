import { createApp } from 'vue'
import App from './App.vue'
import router from './router/index.js'
import { api } from './services/api.js'
import './style.css'

api.setUnauthorizedHandler(() => {
  if (router.currentRoute.value.path !== '/login') return router.replace('/login')
})
createApp(App).use(router).mount('#app')
