import { createCrudStore } from './createCrudStore'
import { logsApi } from '@/services/api'

// Журнал действий администратора (ПР11): только чтение, постранично
export const useLogsStore = createCrudStore('logs', logsApi)
