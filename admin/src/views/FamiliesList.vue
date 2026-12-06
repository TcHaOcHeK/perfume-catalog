<script setup>
import { useFamiliesStore } from '@/stores/families'
import EntityCrud from '@/components/EntityCrud.vue'

const store = useFamiliesStore()

// Семейство аромата (таблица fragrance_families)
const fields = [{ key: 'name', label: 'Название', type: 'text', required: true, max: 255 }]
const columns = [{ key: 'name', label: 'Название', sortKey: 'name' }]
</script>

<template>
  <EntityCrud
    :store="store"
    :fields="fields"
    :columns="columns"
    add-label="Добавить семейство"
    new-title="Новое семейство"
    edit-title="Редактирование семейства"
    delete-title="Удалить семейство?"
  />
</template>
