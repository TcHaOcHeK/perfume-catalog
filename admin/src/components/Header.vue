<script setup>
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

async function logout() {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <header class="header">
    <h1 class="header__title">{{ route.meta.title }}</h1>
    <div class="header__user">
      <span v-if="auth.user" class="header__name">
        {{ auth.user.username }} <small>({{ auth.user.role }})</small>
      </span>
      <button class="btn btn--ghost" @click="logout">Выйти</button>
    </div>
  </header>
</template>

<style scoped>
.header { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
.header__title { font-size: 20px; }
.header__user { display: flex; align-items: center; gap: 12px; }
.header__name { font-size: 14px; }
.header__name small { color: var(--muted); }
</style>
