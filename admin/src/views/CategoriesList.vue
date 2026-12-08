<script setup>
import { useCategoriesStore } from '@/stores/categories'
import EntityCrud from '@/components/EntityCrud.vue'

const store = useCategoriesStore()

// Категория = тип парфюмерии (таблица perfume_types)
const fields = [
  { key: 'name', label: 'Название', type: 'text', required: true, max: 255 }
]
const columns = [
  { key: 'name', label: 'Название', sortKey: 'name' }
]
</script>

<template>
  <EntityCrud
    :store="store"
    :fields="fields"
    :columns="columns"
    add-label="Добавить категорию"
    new-title="Новая категория"
    edit-title="Редактирование категории"
    delete-title="Удалить категорию?"
  />
</template>
