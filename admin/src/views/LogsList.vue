<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useLogsStore } from '@/stores/logs'
import Pagination from '@/components/Pagination.vue'

// Журнал действий администратора (ПР11), только чтение
const store = useLogsStore()

const ENTITIES = { product: 'товар', brand: 'бренд', category: 'категория', family: 'семейство', collection: 'коллекция' }
const ACTIONS = {
  'user.create': 'Создан пользователь',
  'user.update': 'Изменён пользователь',
  'user.role_change': 'Смена роли',
  'user.block': 'Блокировка',
  'user.unblock': 'Разблокировка',
  'user.delete': 'Удалён пользователь'
}
for (const [key, name] of Object.entries(ENTITIES)) {
  ACTIONS[`${key}.create`] = `Создание: ${name}`
  ACTIONS[`${key}.update`] = `Изменение: ${name}`
  ACTIONS[`${key}.delete`] = `Удаление: ${name}`
}
const FIELDS = {
  login: 'логин', email: 'email', role: 'роль', password: 'пароль', title: 'название', name: 'название', price: 'цена',
  brand_id: 'бренд (id)', type_id: 'категория (id)', family_id: 'семейство (id)', collection_id: 'коллекция (id)',
  gender: 'пол', description: 'описание', release_date: 'дата выпуска', volumes: 'объёмы'
}

const search = ref(store.query.search ?? '')
let timer = null

function onSearch() {
  clearTimeout(timer)
  timer = setTimeout(() => store.setQuery({ search: search.value.trim() }), 350)
}

function reset() {
  search.value = ''
  store.setQuery({ search: '', action: '' })
}

// details приходит JSON-строкой: {"role":"user → editor"} -> «роль: user → editor»
function formatDetails(raw) {
  if (!raw) return '—'
  try {
    const data = typeof raw === 'string' ? JSON.parse(raw) : raw
    return Object.entries(data)
      .map(([key, value]) => `${FIELDS[key] ?? key}: ${value}`)
      .join('; ')
  } catch {
    return String(raw)
  }
}

onMounted(() => store.fetchAll())
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <section>
    <div class="toolbar">
      <input v-model="search" class="input toolbar__search" type="search" placeholder="Поиск по администратору или объекту" @input="onSearch" />
      <select class="input" :value="store.query.action ?? ''" aria-label="Действие" @change="store.setQuery({ action: $event.target.value })">
        <option value="">Все действия</option>
        <option v-for="(label, key) in ACTIONS" :key="key" :value="key">{{ label }}</option>
      </select>
      <button class="btn btn--ghost" @click="reset">Сбросить</button>
    </div>

    <p v-if="store.error" class="state state--error">{{ store.error }}</p>
    <p v-else-if="store.loading && !store.items.length" class="state">Загрузка…</p>
    <p v-else-if="!store.items.length" class="state">Записей пока нет</p>
    <template v-else>
      <p class="toolbar__total">Всего записей: {{ store.total }}</p>
      <div class="table-wrap" :class="{ 'is-loading': store.loading }">
        <table class="table">
          <thead>
            <tr>
              <th>Время</th>
              <th>Администратор</th>
              <th>Действие</th>
              <th>Объект</th>
              <th>Подробности</th>
              <th>IP</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="log in store.items" :key="log.id">
              <td class="nowrap">{{ log.created_at }}</td>
              <td>{{ log.admin_login }}</td>
              <td>{{ ACTIONS[log.action] ?? log.action }}</td>
              <td>{{ log.target_label ?? '—' }}</td>
              <td class="table__truncate" :title="formatDetails(log.details)">{{ formatDetails(log.details) }}</td>
              <td class="muted">{{ log.ip ?? '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <Pagination :page="store.query.page" :pages="store.pages" @update:page="(p) => store.setQuery({ page: p })" />
    </template>
  </section>
</template>
