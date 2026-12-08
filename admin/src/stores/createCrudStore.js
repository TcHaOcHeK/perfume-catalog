import { defineStore } from 'pinia'
import { ref } from 'vue'
import { errorMessage } from '@/services/api'

const CACHE_TTL = 60_000 // 1 минута: после неё список запрашивается заново

// Убираем пустые параметры, чтобы не слать ?search=&type=
const clean = (query) => Object.fromEntries(Object.entries(query).filter(([, v]) => v !== '' && v != null))

// Общий шаблон стора для списка сущностей (товары, бренды, категории, пользователи).
//  - хранит список, пагинацию (total/pages) и параметры запроса (page, search, sort, фильтры);
//  - кеширует ответы по параметрам: возврат со страницы редактирования не дёргает API;
//  - любое изменение (create/update/remove) сбрасывает кеш.
// Ответ списка: { items, total, page, perPage, pages } (запасной вариант — просто массив).
//  extend({ items, invalidate }) — необязательные дополнительные действия стора (например, смена роли).
export function createCrudStore(id, resource, { perPage = 20, afterChange = () => {}, extend = () => ({}) } = {}) {
  return defineStore(id, () => {
    const items = ref([])
    const total = ref(0)
    const pages = ref(1)
    const query = ref({ page: 1, perPage })
    const loading = ref(false)
    const error = ref('')

    const cache = new Map()
    let lastRequest = 0

    function apply(data) {
      if (Array.isArray(data)) {
        items.value = data
        total.value = data.length
        pages.value = 1
        return
      }
      items.value = data.items ?? data[id] ?? []
      total.value = data.total ?? items.value.length
      pages.value = data.pages ?? 1
    }

    // Загружает список по текущему query. force = true — игнорировать кеш.
    async function fetchAll({ force = false } = {}) {
      const params = clean(query.value)
      const key = JSON.stringify(params)
      const hit = cache.get(key)
      if (!force && hit && Date.now() - hit.time < CACHE_TTL) {
        error.value = ''
        apply(hit.data)
        return
      }

      const requestId = ++lastRequest
      loading.value = true
      error.value = ''
      try {
        const data = await resource.list(params)
        if (requestId !== lastRequest) return // пришёл устаревший ответ (быстро меняли поиск/страницу)
        cache.set(key, { time: Date.now(), data })
        apply(data)
      } catch (e) {
        if (requestId !== lastRequest) return
        error.value = errorMessage(e, 'Не удалось загрузить данные')
      } finally {
        if (requestId === lastRequest) loading.value = false
      }
    }

    // Меняет параметры запроса и перезагружает список; любой параметр, кроме page, сбрасывает страницу на 1
    function setQuery(patch) {
      query.value = { ...query.value, page: 1, ...patch }
      return fetchAll()
    }

    async function getOne(itemId) {
      const data = await resource.get(itemId)
      return data.item ?? data
    }

    function invalidate() {
      cache.clear()
      afterChange()
    }

    async function create(payload) {
      const data = await resource.create(payload)
      invalidate()
      return data.item ?? data
    }

    async function update(itemId, payload) {
      const data = await resource.update(itemId, payload)
      invalidate()
      return data.item ?? data
    }

    async function remove(itemId) {
      await resource.remove(itemId)
      items.value = items.value.filter((item) => item.id !== itemId)
      total.value = Math.max(0, total.value - 1)
      invalidate()
    }

    return {
      items, total, pages, query, loading, error, fetchAll, setQuery, getOne, create, update, remove, invalidate,
      ...extend({ items, invalidate })
    }
  })
}
