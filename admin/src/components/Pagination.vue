<script setup>
import { computed } from 'vue'

// Постраничная навигация: <Pagination :page="1" :pages="5" @update:page="..." />
const props = defineProps({
  page: { type: Number, default: 1 },
  pages: { type: Number, default: 1 }
})
const emit = defineEmits(['update:page'])

// Текущая страница ±2, плюс первая и последняя
const visible = computed(() => {
  const set = new Set([1, props.pages])
  for (let p = props.page - 2; p <= props.page + 2; p++) {
    if (p >= 1 && p <= props.pages) set.add(p)
  }
  return [...set].sort((a, b) => a - b)
})

function go(p) {
  if (p >= 1 && p <= props.pages && p !== props.page) emit('update:page', p)
}
</script>

<template>
  <nav v-if="pages > 1" class="pagination" aria-label="Страницы">
    <button class="btn btn--ghost" :disabled="page <= 1" @click="go(page - 1)">←</button>
    <template v-for="(p, i) in visible" :key="p">
      <span v-if="i > 0 && p - visible[i - 1] > 1" class="muted">…</span>
      <button class="btn" :class="{ 'btn--ghost': p !== page }" :aria-current="p === page ? 'page' : undefined" @click="go(p)">
        {{ p }}
      </button>
    </template>
    <button class="btn btn--ghost" :disabled="page >= pages" @click="go(page + 1)">→</button>
  </nav>
</template>
