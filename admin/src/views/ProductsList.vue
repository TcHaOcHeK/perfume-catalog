<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { useProductsStore } from '@/stores/products'
import { useReferencesStore } from '@/stores/references'
import { errorMessage } from '@/services/api'
import ProductTable from '@/components/ProductTable.vue'
import Pagination from '@/components/Pagination.vue'
import ConfirmModal from '@/components/ConfirmModal.vue'

const store = useProductsStore()
const refs = useReferencesStore()

// Параметры (поиск, фильтры, сортировка, страница) живут в сторе: при возврате
// со страницы редактирования список открывается в том же состоянии.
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
  store.setQuery({ search: '', type: '', brand: '', sort: '', order: '' })
}

// ----- удаление с подтверждением -----
const showConfirm = ref(false)
const toDelete = ref(null)
const actionError = ref('')

function askDelete(product) {
  toDelete.value = product
  actionError.value = ''
  showConfirm.value = true
}

async function doDelete() {
  try {
    await store.remove(toDelete.value.id)
    // удалили последний элемент на странице — возвращаемся на предыдущую
    if (!store.items.length && store.query.page > 1) {
      await store.setQuery({ page: store.query.page - 1 })
    } else {
      await store.fetchAll()
    }
  } catch (e) {
    actionError.value = errorMessage(e, 'Не удалось удалить товар')
  }
}

onMounted(() => {
  refs.load().catch(() => {}) // справочники для фильтров; ошибка не блокирует список
  store.fetchAll()
})
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <section>
    <div class="toolbar">
      <input v-model="search" class="input toolbar__search" type="search" placeholder="Поиск по названию" @input="onSearch" />
      <select class="input" :value="store.query.type ?? ''" aria-label="Категория" @change="store.setQuery({ type: $event.target.value })">
        <option value="">Все категории</option>
        <option v-for="c in refs.categories" :key="c.id" :value="c.id">{{ c.name }}</option>
      </select>
      <select class="input" :value="store.query.brand ?? ''" aria-label="Бренд" @change="store.setQuery({ brand: $event.target.value })">
        <option value="">Все бренды</option>
        <option v-for="b in refs.brands" :key="b.id" :value="b.id">{{ b.name }}</option>
      </select>
      <button class="btn btn--ghost" @click="reset">Сбросить</button>
      <RouterLink class="btn" :to="{ name: 'product-create' }">+ Добавить товар</RouterLink>
    </div>

    <p v-if="actionError" class="alert">{{ actionError }}</p>

    <p v-if="store.error" class="state state--error">{{ store.error }}</p>
    <p v-else-if="store.loading && !store.items.length" class="state">Загрузка…</p>
    <p v-else-if="!store.items.length" class="state">Ничего не найдено</p>
    <template v-else>
      <p class="toolbar__total">Найдено товаров: {{ store.total }}</p>
      <div :class="{ 'is-loading': store.loading }">
        <ProductTable :items="store.items" :sort="store.query.sort" :order="store.query.order" @sort="onSort" @remove="askDelete" />
      </div>
      <Pagination :page="store.query.page" :pages="store.pages" @update:page="(p) => store.setQuery({ page: p })" />
    </template>

    <ConfirmModal
      v-model="showConfirm"
      title="Удалить товар?"
      :message="`Товар «${toDelete?.title ?? ''}» и его фото будут удалены без возможности восстановления.`"
      @confirm="doDelete"
    />
  </section>
</template>
