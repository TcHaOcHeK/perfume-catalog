<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { useUsersStore } from '@/stores/users'
import { errorMessage } from '@/services/api'
import { ROLES, roleLabel } from '@/constants/roles'
import Pagination from '@/components/Pagination.vue'
import ConfirmModal from '@/components/ConfirmModal.vue'
import RoleModal from '@/components/RoleModal.vue'
import UserCreateModal from '@/components/UserCreateModal.vue'

const auth = useAuthStore()
const store = useUsersStore()

// Параметры списка (поиск, фильтры, сортировка, страница) живут в сторе
const search = ref(store.query.search ?? '')
let timer = null

function onSearch() {
  clearTimeout(timer)
  timer = setTimeout(() => store.setQuery({ search: search.value.trim() }), 350)
}

function onSort(key) {
  const order = store.query.sort === key && store.query.order === 'asc' ? 'desc' : 'asc'
  store.setQuery({ sort: key, order })
}

function reset() {
  search.value = ''
  store.setQuery({ search: '', role: '', blocked: '', sort: '', order: '' })
}

const isSelf = (user) => user.id === auth.user?.id
const date = (value) => (value ? String(value).slice(0, 10) : '—')

const actionError = ref('')
const busyId = ref(null) // пользователь, для которого выполняется запрос

// ----- создание -----
const showCreate = ref(false)

function openCreate() {
  actionError.value = ''
  showCreate.value = true
}

// новый пользователь виден на первой странице
const onCreated = () => store.setQuery({})

// ----- смена роли -----
const showRole = ref(false)
const roleTarget = ref(null)
const roleSaving = ref(false)
const roleError = ref('')

function openRole(user) {
  roleTarget.value = user
  roleError.value = ''
  actionError.value = ''
  showRole.value = true
}

async function saveRole(role) {
  roleSaving.value = true
  roleError.value = ''
  try {
    await store.setRole(roleTarget.value.id, role)
    showRole.value = false
    await store.fetchAll()
  } catch (e) {
    roleError.value = errorMessage(e, 'Не удалось сменить роль')
  } finally {
    roleSaving.value = false
  }
}

// ----- блокировка / разблокировка -----
const showBlock = ref(false)
const blockTarget = ref(null)

function askBlock(user) {
  blockTarget.value = user
  actionError.value = ''
  showBlock.value = true
}

async function setBlocked(user, blocked) {
  actionError.value = ''
  busyId.value = user.id
  try {
    await store.setBlocked(user.id, blocked)
    await store.fetchAll()
  } catch (e) {
    actionError.value = errorMessage(e, blocked ? 'Не удалось заблокировать пользователя' : 'Не удалось разблокировать пользователя')
  } finally {
    busyId.value = null
  }
}

// ----- удаление -----
const showDelete = ref(false)
const toDelete = ref(null)

function askDelete(user) {
  toDelete.value = user
  actionError.value = ''
  showDelete.value = true
}

async function doDelete() {
  try {
    await store.remove(toDelete.value.id)
    // удалили последнего на странице — возвращаемся на предыдущую
    if (!store.items.length && store.query.page > 1) {
      await store.setQuery({ page: store.query.page - 1 })
    } else {
      await store.fetchAll()
    }
  } catch (e) {
    actionError.value = errorMessage(e, 'Не удалось удалить пользователя')
  }
}

onMounted(() => store.fetchAll())
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <section>
    <div class="toolbar">
      <input v-model="search" class="input toolbar__search" type="search" placeholder="Поиск по логину или email" @input="onSearch" />
      <select class="input" :value="store.query.role ?? ''" aria-label="Роль" @change="store.setQuery({ role: $event.target.value })">
        <option value="">Все роли</option>
        <option v-for="r in ROLES" :key="r.value" :value="r.value">{{ r.label }}</option>
      </select>
      <select class="input" :value="store.query.blocked ?? ''" aria-label="Статус" @change="store.setQuery({ blocked: $event.target.value })">
        <option value="">Любой статус</option>
        <option value="0">Активные</option>
        <option value="1">Заблокированные</option>
      </select>
      <button class="btn btn--ghost" @click="reset">Сбросить</button>
      <button v-if="auth.isAdmin" class="btn" @click="openCreate">+ Добавить пользователя</button>
    </div>

    <p v-if="actionError" class="alert">{{ actionError }}</p>

    <p v-if="store.error" class="state state--error">{{ store.error }}</p>
    <p v-else-if="store.loading && !store.items.length" class="state">Загрузка…</p>
    <p v-else-if="!store.items.length" class="state">Ничего не найдено</p>
    <template v-else>
      <p class="toolbar__total">Найдено пользователей: {{ store.total }}</p>
      <div class="table-wrap" :class="{ 'is-loading': store.loading }">
        <table class="table">
          <thead>
            <tr>
              <th v-for="col in [['login', 'Логин'], ['email', 'Email'], ['role', 'Роль']]" :key="col[0]">
                <button class="table__sort" :class="{ 'table__sort--active': store.query.sort === col[0] }" @click="onSort(col[0])">
                  {{ col[1] }} <span v-if="store.query.sort === col[0]">{{ store.query.order === 'desc' ? '↓' : '↑' }}</span>
                </button>
              </th>
              <th>Статус</th>
              <th>
                <button class="table__sort" :class="{ 'table__sort--active': store.query.sort === 'created_at' }" @click="onSort('created_at')">
                  Создан <span v-if="store.query.sort === 'created_at'">{{ store.query.order === 'desc' ? '↓' : '↑' }}</span>
                </button>
              </th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="user in store.items" :key="user.id" :class="{ 'table__row--blocked': user.is_blocked }">
              <td class="table__title">
                {{ user.login }}
                <small v-if="isSelf(user)" class="muted">(это вы)</small>
              </td>
              <td>{{ user.email }}</td>
              <td>
                <span class="badge" :class="`badge--role-${user.role}`">{{ roleLabel(user.role) }}</span>
              </td>
              <td>
                <span class="badge" :class="user.is_blocked ? 'badge--danger' : 'badge--ok'">
                  {{ user.is_blocked ? 'Заблокирован' : 'Активен' }}
                </span>
              </td>
              <td>{{ date(user.created_at) }}</td>
              <td>
                <!-- кнопки управления видит только admin; над собой действия не выполняются -->
                <div v-if="auth.isAdmin && !isSelf(user)" class="table__actions">
                  <button class="btn btn--ghost btn--sm" :disabled="busyId === user.id" @click="openRole(user)">Роль</button>
                  <button v-if="user.is_blocked" class="btn btn--ghost btn--sm" :disabled="busyId === user.id" @click="setBlocked(user, false)">
                    Разблокировать
                  </button>
                  <button v-else class="btn btn--ghost btn--sm" :disabled="busyId === user.id" @click="askBlock(user)">Заблокировать</button>
                  <button class="btn btn--danger btn--sm" :disabled="busyId === user.id" @click="askDelete(user)">Удалить</button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <Pagination :page="store.query.page" :pages="store.pages" @update:page="(p) => store.setQuery({ page: p })" />
    </template>

    <UserCreateModal v-model="showCreate" :create="(payload) => store.create(payload)" @created="onCreated" />

    <RoleModal v-model="showRole" :user="roleTarget" :saving="roleSaving" :error="roleError" @save="saveRole" />

    <ConfirmModal
      v-model="showBlock"
      title="Заблокировать пользователя?"
      :message="`«${blockTarget?.login ?? ''}» потеряет доступ: войти будет нельзя, действующие сессии прекратятся. Блокировку можно снять в любой момент.`"
      confirm-label="Заблокировать"
      @confirm="setBlocked(blockTarget, true)"
    />

    <ConfirmModal
      v-model="showDelete"
      title="Удалить пользователя?"
      :message="`Пользователь «${toDelete?.login ?? ''}» будет удалён без возможности восстановления.`"
      @confirm="doDelete"
    />
  </section>
</template>
