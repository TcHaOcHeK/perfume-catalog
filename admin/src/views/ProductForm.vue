<script setup>
import ProductForm from '@/components/ProductForm.vue'

// id приходит из маршрута /products/:id/edit (props: true); на /products/create его нет
defineProps({ id: { type: String, default: null } })
</script>

<template>
  <ProductForm :id="id" :key="id ?? 'new'" />
</template>
