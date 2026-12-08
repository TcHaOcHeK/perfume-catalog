import { createCrudStore } from './createCrudStore'
import { usersApi } from '@/services/api'

// Список пользователей + смена роли и блокировка (ПР11).
// После изменения кеш списка сбрасывается, поэтому следующий fetchAll() берёт свежие данные с сервера.
export const useUsersStore = createCrudStore('users', usersApi, {
  extend: ({ invalidate }) => {
    async function setRole(id, role) {
      const data = await usersApi.setRole(id, role)
      invalidate()
      return data.item
    }

    async function setBlocked(id, blocked) {
      const data = await usersApi.setBlocked(id, blocked)
      invalidate()
      return data.item
    }

    return { setRole, setBlocked }
  }
})
