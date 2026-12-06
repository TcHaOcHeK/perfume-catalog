<script setup>
import { useCollectionsStore } from '@/stores/collections'
import EntityCrud from '@/components/EntityCrud.vue'

const store = useCollectionsStore()

const fields = [{ key: 'name', label: 'Название', type: 'text', required: true, max: 255 }]
const columns = [{ key: 'name', label: 'Название', sortKey: 'name' }]
</script>

<template>
  <EntityCrud
    :store="store"
    :fields="fields"
    :columns="columns"
    add-label="Добавить коллекцию"
    new-title="Новая коллекция"
    edit-title="Редактирование коллекции"
    delete-title="Удалить коллекцию?"
    delete-note="Товары этой коллекции останутся, но будут без коллекции."
  />
</template>
