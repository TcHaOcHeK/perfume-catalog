import { createCrudStore } from './createCrudStore'
import { categoriesApi } from '@/services/api'
import { useReferencesStore } from './references'

export const useCategoriesStore = createCrudStore('categories', categoriesApi, {
  afterChange: () => useReferencesStore().invalidate()
})
