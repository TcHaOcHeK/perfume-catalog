import { defineStore } from 'pinia'
import { ref } from 'vue'
import { brandsApi, categoriesApi, collectionsApi, familiesApi } from '@/services/api'

// Справочники для выпадающих списков (фильтры товаров, форма товара).
// Загружаются один раз и кешируются; после изменения брендов/категорий — invalidate().
export const useReferencesStore = defineStore('references', () => {
  const brands = ref([])
  const categories = ref([])
  const families = ref([])
  const collections = ref([])
  const loaded = ref(false)
  let pending = null

  // API отдаёт не больше 100 записей за запрос — для справочников этого достаточно
  const all = (resource) => resource.list({ perPage: 100, sort: 'name', order: 'asc' }).then((d) => d.items ?? [])

  function load() {
    if (loaded.value) return Promise.resolve()
    if (!pending) {
      // Бренды и категории обязательны для формы товара; семейства и коллекции необязательны:
      // если их запрос упал (например, 500), форма всё равно открывается, а список остаётся пустым
      pending = Promise.all([
        all(brandsApi),
        all(categoriesApi),
        all(familiesApi).catch((e) => (console.error('families', e), [])),
        all(collectionsApi).catch((e) => (console.error('collections', e), []))
      ])
        .then(([b, c, f, col]) => {
          brands.value = b
          categories.value = c
          families.value = f
          collections.value = col
          loaded.value = true
        })
        .finally(() => {
          pending = null
        })
    }
    return pending
  }

  function invalidate() {
    loaded.value = false
  }

  return { brands, categories, families, collections, loaded, load, invalidate }
})
