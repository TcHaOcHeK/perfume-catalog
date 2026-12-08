import { createCrudStore } from './createCrudStore'
import { collectionsApi } from '@/services/api'
import { useReferencesStore } from './references'

export const useCollectionsStore = createCrudStore('collections', collectionsApi, {
  afterChange: () => useReferencesStore().invalidate()
})
