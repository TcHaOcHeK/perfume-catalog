import './assets/main.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import router, { toLogin } from './router'
import { setupAuthHandlers } from './services/api'
import { useAuthStore } from './stores/auth'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)
app.use(router)

// Связываем Axios с Pinia и Router: токен берём из стора, при 401 разлогиниваем и ведём на вход
const auth = useAuthStore(pinia)
setupAuthHandlers({
  getToken: () => auth.token,
  onUnauthorized: () => {
    auth.clearSession()
    const target = toLogin(router.currentRoute.value.fullPath)
    // target: false -> внешний логин (prod) уже открыт через window.location, иначе — маршрут /login
    if (target) router.replace(target)
  }
})

app.mount('#app')
