<script setup>
import { useBrandsStore } from '@/stores/brands'
import EntityCrud from '@/components/EntityCrud.vue'

const store = useBrandsStore()

const fields = [
  { key: 'name', label: 'Название', type: 'text', required: true, max: 255 },
  { key: 'description', label: 'Описание', type: 'text', max: 100 }
]
const columns = [
  { key: 'name', label: 'Название', sortKey: 'name' },
  { key: 'description', label: 'Описание', truncate: true }
]
</script>

<template>
  <EntityCrud
    :store="store"
    :fields="fields"
    :columns="columns"
    add-label="Добавить бренд"
    new-title="Новый бренд"
    edit-title="Редактирование бренда"
    delete-title="Удалить бренд?"
  />
</template>
