import { createCrudStore } from './createCrudStore'
import { familiesApi } from '@/services/api'
import { useReferencesStore } from './references'

// После изменений обновляем кеш справочников (выпадающий список в форме товара)
export const useFamiliesStore = createCrudStore('families', familiesApi, {
  afterChange: () => useReferencesStore().invalidate()
})
