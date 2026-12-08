import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { LOGIN_URL } from '@/services/api'

import AdminLayout from '@/components/AdminLayout.vue'
import Login from '@/views/Login.vue'
import Dashboard from '@/views/Dashboard.vue'
import ProductsList from '@/views/ProductsList.vue'
import ProductForm from '@/views/ProductForm.vue'
import BrandsList from '@/views/BrandsList.vue'
import CategoriesList from '@/views/CategoriesList.vue'
import FamiliesList from '@/views/FamiliesList.vue'
import CollectionsList from '@/views/CollectionsList.vue'
import UsersList from '@/views/UsersList.vue'
import LogsList from '@/views/LogsList.vue'

const page = (title) => ({ title })

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/login', name: 'login', component: Login, meta: page('Вход') },

    // Родительский маршрут = layout (шапка + боковое меню + область контента).
    // requiresAuth стоит один раз на родителе и действует на все дочерние страницы.
    {
      path: '/',
      component: AdminLayout,
      meta: { requiresAuth: true },
      children: [
        { path: '', name: 'dashboard', component: Dashboard, meta: page('Dashboard') },
        { path: 'products', name: 'products', component: ProductsList, meta: page('Products') },
        { path: 'products/create', name: 'product-create', component: ProductForm, meta: page('New product') },
        { path: 'products/:id/edit', name: 'product-edit', component: ProductForm, props: true, meta: page('Edit product') },
        { path: 'categories', name: 'categories', component: CategoriesList, meta: page('Categories') },
        { path: 'brands', name: 'brands', component: BrandsList, meta: page('Brands') },
        { path: 'families', name: 'families', component: FamiliesList, meta: page('Families') },
        { path: 'collections', name: 'collections', component: CollectionsList, meta: page('Collections') },
        // requiresAdmin (ПР11): раздел виден и доступен только роли admin
        { path: 'users', name: 'users', component: UsersList, meta: { ...page('Users'), requiresAdmin: true } },
        { path: 'logs', name: 'logs', component: LogsList, meta: { ...page('Activity log'), requiresAdmin: true } }
      ]
    },

    { path: '/:pathMatch(.*)*', redirect: { name: 'dashboard' } }
  ]
})

// Куда вести неавторизованного: во внешнюю страницу входа (prod) или на Vue-логин (dev).
// Возвращает false, если уход выполнен через window.location (внешний логин).
export function toLogin(redirect) {
  if (LOGIN_URL) {
    window.location.href = LOGIN_URL
    return false
  }
  return { name: 'login', query: redirect && redirect !== '/' ? { redirect } : {} }
}

// Защита маршрутов: наличие токена + роль admin/editor (+ admin для requiresAdmin)
router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (to.matched.some((record) => record.meta.requiresAuth)) {
    if (!auth.isAuthenticated) return toLogin(to.fullPath)

    // Страницу перезагрузили: токен есть, профиля нет -> подтягиваем (и проверяем токен)
    if (!auth.user) {
      try {
        await auth.fetchMe()
      } catch {
        auth.clearSession()
        return toLogin(to.fullPath)
      }
    }

    if (!auth.isStaff) {
      auth.clearSession()
      return toLogin(to.fullPath)
    }

    // editor заходит в админку, но разделы только для admin ему закрыты
    if (to.matched.some((record) => record.meta.requiresAdmin) && !auth.isAdmin) {
      return { name: 'dashboard' }
    }
  }

  if (to.name === 'login') {
    if (auth.isAuthenticated) return { name: 'dashboard' }
    if (LOGIN_URL) {
      window.location.href = LOGIN_URL
      return false
    }
  }
})

router.afterEach((to) => {
  document.title = to.meta.title ? `${to.meta.title} — Perfume Admin` : 'Perfume Admin'
})

export default router
