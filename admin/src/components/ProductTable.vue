<script setup>
import { RouterLink } from 'vue-router'
import { imageSrc } from '@/services/api'

// Таблица товаров. Сортировка и удаление — на стороне родителя: компонент только сообщает о клике.
defineProps({
  items: { type: Array, default: () => [] },
  sort: { type: String, default: '' },
  order: { type: String, default: '' }
})
const emit = defineEmits(['sort', 'remove'])

const GENDERS = { male: 'Мужской', female: 'Женский', unisex: 'Унисекс' }
const price = (value) => Number(value).toLocaleString('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
</script>

<template>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Фото</th>
          <th :aria-sort="sort === 'title' ? (order === 'desc' ? 'descending' : 'ascending') : 'none'">
            <button class="table__sort" :class="{ 'table__sort--active': sort === 'title' }" @click="emit('sort', 'title')">
              Название <span v-if="sort === 'title'">{{ order === 'desc' ? '↓' : '↑' }}</span>
            </button>
          </th>
          <th>Бренд</th>
          <th>Категория</th>
          <th>Пол</th>
          <th :aria-sort="sort === 'price' ? (order === 'desc' ? 'descending' : 'ascending') : 'none'">
            <button class="table__sort" :class="{ 'table__sort--active': sort === 'price' }" @click="emit('sort', 'price')">
              Цена <span v-if="sort === 'price'">{{ order === 'desc' ? '↓' : '↑' }}</span>
            </button>
          </th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="p in items" :key="p.id">
          <td><img class="thumb" :src="imageSrc(p.image)" :alt="p.title" loading="lazy" /></td>
          <td>
            <div class="table__title">{{ p.title }}</div>
            <div class="muted">{{ p.sku }}</div>
          </td>
          <td>{{ p.brand_name ?? '—' }}</td>
          <td>{{ p.type_name ?? '—' }}</td>
          <td>{{ GENDERS[p.gender] ?? p.gender }}</td>
          <td>{{ price(p.price) }}</td>
          <td>
            <div class="table__actions">
              <RouterLink class="btn btn--ghost btn--sm" :to="{ name: 'product-edit', params: { id: p.id } }">Изменить</RouterLink>
              <button class="btn btn--danger btn--sm" @click="emit('remove', p)">Удалить</button>
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
