<script setup>
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { errorMessage, fieldErrors } from '@/services/api'
import Pagination from './Pagination.vue'
import ConfirmModal from './ConfirmModal.vue'

// Универсальный CRUD для простых справочников (категории, бренды): список с поиском,
// сортировкой и пагинацией + форма добавления/редактирования + удаление с подтверждением.
//   store   — стор из createCrudStore
//   fields  — поля формы: { key, label, type: 'text' | 'textarea' | 'url', required?, max }
//   columns — колонки таблицы: { key, label, sortKey?, truncate? }
const props = defineProps({
  store: { type: Object, required: true },
  fields: { type: Array, required: true },
  columns: { type: Array, required: true },
  addLabel: { type: String, default: 'Добавить' },
  newTitle: { type: String, default: 'Новая запись' },
  editTitle: { type: String, default: 'Редактирование' },
  deleteTitle: { type: String, default: 'Удалить запись?' },
  deleteNote: { type: String, default: '' } // дополнение к тексту подтверждения удаления
})

// ----- список -----
const search = ref(props.store.query.search ?? '')
let timer = null

function onSearch() {
  clearTimeout(timer)
  timer = setTimeout(() => props.store.setQuery({ search: search.value.trim() }), 350)
}

function onSort(key) {
  const order = props.store.query.sort === key && props.store.query.order === 'asc' ? 'desc' : 'asc'
  props.store.setQuery({ sort: key, order })
}

// ----- форма -----
const formOpen = ref(false)
const editing = ref(null) // редактируемая запись или null (создание)
const values = reactive({})
const errors = reactive({})
const formError = ref('')
const saving = ref(false)

function setErrors(next) {
  Object.keys(errors).forEach((k) => delete errors[k])
  Object.assign(errors, next)
}

function openForm(item = null) {
  editing.value = item
  props.fields.forEach((f) => {
    values[f.key] = item?.[f.key] ?? ''
  })
  setErrors({})
  formError.value = ''
  formOpen.value = true
}

function closeForm() {
  formOpen.value = false
  editing.value = null
}

function validate() {
  const e = {}
  for (const f of props.fields) {
    const v = String(values[f.key] ?? '').trim()
    if (f.required && !v) e[f.key] = 'Обязательное поле'
    else if (f.max && v.length > f.max) e[f.key] = `Не более ${f.max} символов`
    else if (f.type === 'url' && v && !/^https?:\/\/\S+$/i.test(v)) e[f.key] = 'Адрес должен начинаться с http:// или https://'
  }
  return e
}

async function submit() {
  formError.value = ''
  setErrors(validate())
  if (Object.keys(errors).length) return

  // пустые необязательные поля отправляем как null — сервер их очистит
  const payload = {}
  props.fields.forEach((f) => {
    payload[f.key] = String(values[f.key] ?? '').trim() || null
  })

  saving.value = true
  try {
    if (editing.value) {
      await props.store.update(editing.value.id, payload)
      await props.store.fetchAll()
    } else {
      await props.store.create(payload)
      await props.store.setQuery({}) // новая запись видна на первой странице
    }
    closeForm()
  } catch (e) {
    setErrors(fieldErrors(e))
    formError.value = errorMessage(e, 'Не удалось сохранить')
  } finally {
    saving.value = false
  }
}

// ----- удаление -----
const showConfirm = ref(false)
const toDelete = ref(null)
const actionError = ref('')

function askDelete(item) {
  toDelete.value = item
  actionError.value = ''
  showConfirm.value = true
}

async function doDelete() {
  try {
    await props.store.remove(toDelete.value.id)
    if (!props.store.items.length && props.store.query.page > 1) {
      await props.store.setQuery({ page: props.store.query.page - 1 })
    } else {
      await props.store.fetchAll()
    }
  } catch (e) {
    // например, 409: нельзя удалить, пока есть связанные товары
    actionError.value = errorMessage(e, 'Не удалось удалить')
  }
}

onMounted(() => props.store.fetchAll())
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <section>
    <div class="toolbar">
      <input v-model="search" class="input toolbar__search" type="search" placeholder="Поиск" @input="onSearch" />
      <button class="btn" @click="openForm()">+ {{ addLabel }}</button>
    </div>

    <form v-if="formOpen" class="card form" novalidate style="margin-bottom: 16px" @submit.prevent="submit">
      <h2>{{ editing ? editTitle : newTitle }}</h2>
      <p v-if="formError" class="alert">{{ formError }}</p>
      <div class="form-grid">
        <label v-for="f in fields" :key="f.key" class="field" :class="{ 'field--wide': f.type === 'textarea' }">
          <span>{{ f.label }}{{ f.required ? ' *' : '' }}</span>
          <textarea v-if="f.type === 'textarea'" v-model="values[f.key]" class="input" :class="{ 'input--invalid': errors[f.key] }"></textarea>
          <input v-else v-model="values[f.key]" class="input" :class="{ 'input--invalid': errors[f.key] }" :type="f.type === 'url' ? 'url' : 'text'" />
          <small v-if="errors[f.key]" class="field__error">{{ errors[f.key] }}</small>
        </label>
      </div>
      <div class="form__actions">
        <button class="btn" type="submit" :disabled="saving">{{ saving ? 'Сохранение…' : 'Сохранить' }}</button>
        <button class="btn btn--ghost" type="button" @click="closeForm">Отмена</button>
      </div>
    </form>

    <p v-if="actionError" class="alert">{{ actionError }}</p>

    <p v-if="store.error" class="state state--error">{{ store.error }}</p>
    <p v-else-if="store.loading && !store.items.length" class="state">Загрузка…</p>
    <p v-else-if="!store.items.length" class="state">Ничего не найдено</p>
    <template v-else>
      <div class="table-wrap" :class="{ 'is-loading': store.loading }">
        <table class="table">
          <thead>
            <tr>
              <th v-for="col in columns" :key="col.key">
                <button
                  v-if="col.sortKey"
                  class="table__sort"
                  :class="{ 'table__sort--active': store.query.sort === col.sortKey }"
                  @click="onSort(col.sortKey)"
                >
                  {{ col.label }} <span v-if="store.query.sort === col.sortKey">{{ store.query.order === 'desc' ? '↓' : '↑' }}</span>
                </button>
                <template v-else>{{ col.label }}</template>
              </th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in store.items" :key="item.id">
              <td v-for="col in columns" :key="col.key" :class="{ table__truncate: col.truncate }">{{ item[col.key] ?? '—' }}</td>
              <td>
                <div class="table__actions">
                  <button class="btn btn--ghost btn--sm" @click="openForm(item)">Изменить</button>
                  <button class="btn btn--danger btn--sm" @click="askDelete(item)">Удалить</button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <Pagination :page="store.query.page" :pages="store.pages" @update:page="(p) => store.setQuery({ page: p })" />
    </template>

    <ConfirmModal
      v-model="showConfirm"
      :title="deleteTitle"
      :message="`«${toDelete?.name ?? ''}» будет удалено без возможности восстановления. ${deleteNote}`.trim()"
      @confirm="doDelete"
    />
  </section>
</template>
