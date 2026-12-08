<script setup>
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()

// adminOnly (ПР11): ссылки на управление пользователями видит только admin
const all = [
  { to: '/', label: 'Dashboard' },
  { to: '/products', label: 'Products' },
  { to: '/categories', label: 'Categories' },
  { to: '/users', label: 'Users', adminOnly: true },
  { to: '/logs', label: 'Activity log', adminOnly: true },
  { to: '/brands', label: 'Brands' },
  { to: '/families', label: 'Families' },
  { to: '/collections', label: 'Collections' }
]
const items = computed(() => all.filter((item) => !item.adminOnly || auth.isAdmin))
</script>

<template>
  <nav class="sidebar">
    <RouterLink
      v-for="item in items"
      :key="item.to"
      :to="item.to"
      class="sidebar__link"
      active-class="sidebar__link--active"
      :exact-active-class="item.to === '/' ? 'sidebar__link--active' : ''"
    >
      {{ item.label }}
    </RouterLink>
  </nav>
</template>

<style scoped>
/* mobile first: нижняя панель, как в прототипе */
.sidebar {
  position: fixed;
  inset: auto 0 0 0;
  display: flex;
  justify-content: flex-start;
  gap: 4px;
  overflow-x: auto;
  padding: 8px;
  background: var(--surface);
  border-top: 1px solid var(--surface-2);
  z-index: 10;
}
.sidebar__link { flex-shrink: 0; padding: 8px 10px; border-radius: 999px; font-size: 13px; white-space: nowrap; }
.sidebar__link--active { background: var(--accent); color: #fff; }

@media (min-width: 768px) {
  .sidebar {
    inset: 0 auto 0 0;
    width: 220px;
    flex-direction: column;
    justify-content: flex-start;
    gap: 4px;
    padding: 24px 16px;
    border-top: 0;
    border-right: 1px solid var(--surface-2);
  }
  .sidebar__link { font-size: 15px; padding: 10px 16px; }
}
</style>
