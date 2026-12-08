import axios from 'axios'

// Куда отправлять неавторизованного: в prod — публичная страница входа, в dev — пусто (используем Vue-логин)
export const LOGIN_URL = import.meta.env.VITE_LOGIN_URL || ''

const api = axios.create({
  // dev: /api (проксируется Vite), prod: /perfume-catalog/api
  baseURL: import.meta.env.VITE_API_URL || '/api',
  headers: { Accept: 'application/json' }
})

// api.js не импортирует store и router (иначе получится циклическая зависимость:
// store -> api -> store). Вместо этого main.js один раз передаёт сюда две функции.
let getToken = () => ''
let onUnauthorized = () => {}

export function setupAuthHandlers(handlers) {
  getToken = handlers.getToken
  onUnauthorized = handlers.onUnauthorized
}

// Подставляем JWT из Pinia-стора в каждый запрос
api.interceptors.request.use((config) => {
  const token = getToken()
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})

// 401 (токен истёк/неверный) -> сбрасываем сессию и уходим на логин без перезагрузки страницы.
// Запрос /login тоже может вернуть 401 (неверный пароль) — это ошибка формы, а не конец сессии.
api.interceptors.response.use(
  (response) => response,
  (error) => {
    const isLoginRequest = error.config?.url === '/login'
    if (error.response?.status === 401 && !isLoginRequest) {
      onUnauthorized()
    }
    return Promise.reject(error)
  }
)

// Фабрика CRUD-ресурса: GET/POST/PUT/DELETE /api/<path>
export function createResource(path) {
  return {
    list: (params) => api.get(`/${path}`, { params }).then((r) => r.data),
    get: (id) => api.get(`/${path}/${id}`).then((r) => r.data),
    create: (payload) => api.post(`/${path}`, payload).then((r) => r.data),
    update: (id, payload) => api.put(`/${path}/${id}`, payload).then((r) => r.data),
    remove: (id) => api.delete(`/${path}/${id}`).then((r) => r.data)
  }
}

export const productsApi = createResource('products')
export const brandsApi = createResource('brands')
export const categoriesApi = createResource('categories')
// Пользователи (ПР11): CRUD + смена роли и блокировка (только admin).
//   PUT /users/:id/role { role }, PUT /users/:id/block { blocked } -> { success, item }
export const usersApi = {
  ...createResource('users'),
  setRole: (id, role) => api.put(`/users/${id}/role`, { role }).then((r) => r.data),
  setBlocked: (id, blocked) => api.put(`/users/${id}/block`, { blocked }).then((r) => r.data)
}

// Журнал действий администратора (только чтение, только admin): GET /logs
export const logsApi = { list: (params) => api.get('/logs', { params }).then((r) => r.data) }
export const familiesApi = createResource('families')
export const collectionsApi = createResource('collections')

// Фото товара (у товара их может быть несколько, одно главное):
//   GET /products/:id/images, POST /products/:id/images (multipart, поле image, один файл за запрос),
//   PUT /products/:id/images/:imageId/main, DELETE /products/:id/images/:imageId.
// FormData передаём как есть — Axios сам выставит Content-Type с boundary.
export const productImagesApi = {
  list: (id) => api.get(`/products/${id}/images`).then((r) => r.data.images),
  upload(id, file, { main = false } = {}) {
    const form = new FormData()
    form.append('image', file)
    if (main) form.append('is_main', '1')
    return api.post(`/products/${id}/images`, form).then((r) => r.data.image)
  },
  setMain: (id, imageId) => api.put(`/products/${id}/images/${imageId}/main`).then((r) => r.data),
  remove: (id, imageId) => api.delete(`/products/${id}/images/${imageId}`).then((r) => r.data)
}

// Текст ошибки и ошибки по полям из ответа API: { error, errors: { поле: сообщение } }
export const errorMessage = (e, fallback = 'Что-то пошло не так') => e?.response?.data?.error || fallback
export const fieldErrors = (e) => e?.response?.data?.errors || {}

// image_path в БД хранится относительным путём вида ../perfume-catalog/assets/img/x.svg
// (так его ждёт публичный сайт). Из админки такой путь не разрешится, поэтому берём
// только имя файла и строим адрес от VITE_ASSETS_URL.
const ASSETS_URL = import.meta.env.VITE_ASSETS_URL || '/perfume-catalog/assets'
export const PLACEHOLDER = `${ASSETS_URL}/img/placeholder.svg`
export function imageSrc(path) {
  if (!path) return PLACEHOLDER
  return `${ASSETS_URL}/img/${path.split('/').pop()}`
}

export const authApi = {
  login: (login, password) => api.post('/login', { login, password }).then((r) => r.data),
  logout: () => api.post('/logout').then((r) => r.data),
  me: () => api.get('/me').then((r) => r.data)
}

export const ping = () => api.get('/ping').then((r) => r.data)

export default api
