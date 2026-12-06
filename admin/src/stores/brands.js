import { createCrudStore } from './createCrudStore'
import { brandsApi } from '@/services/api'
import { useReferencesStore } from './references'

// После изменения брендов обновляем кеш справочников (фильтры и форма товара)
export const useBrandsStore = createCrudStore('brands', brandsApi, {
  afterChange: () => useReferencesStore().invalidate()
})
