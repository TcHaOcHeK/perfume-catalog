<script setup>
import { ref, watch } from 'vue'
import { ROLES } from '@/constants/roles'

// Форма смены роли пользователя (ПР11):
// <RoleModal v-model="show" :user="user" :saving="saving" :error="error" @save="(role) => ..." />
// Запрос к API делает родитель: после успеха он закрывает окно, при ошибке передаёт текст в error.
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  user: { type: Object, default: null },
  saving: { type: Boolean, default: false },
  error: { type: String, default: '' }
})
const emit = defineEmits(['update:modelValue', 'save'])

const role = ref('user')

// при каждом открытии выбираем текущую роль пользователя
watch(
  () => props.modelValue,
  (open) => {
    if (open) role.value = props.user?.role ?? 'user'
  }
)

const close = () => emit('update:modelValue', false)
</script>

<template>
  <div v-if="modelValue" class="overlay" @click.self="close">
    <form class="modal card" role="dialog" aria-modal="true" aria-labelledby="role-modal-title" @submit.prevent="emit('save', role)">
      <h2 id="role-modal-title">Роль пользователя</h2>
      <p class="muted">{{ user?.login }}</p>

      <p v-if="error" class="alert modal__alert">{{ error }}</p>

      <fieldset class="role-list">
        <legend class="sr-only">Выберите роль</legend>
        <label v-for="r in ROLES" :key="r.value" class="role-option" :class="{ 'role-option--active': role === r.value }">
          <input v-model="role" type="radio" name="role" :value="r.value" />
          <span>
            {{ r.label }}
            <small>{{ r.description }}</small>
          </span>
        </label>
      </fieldset>

      <div class="modal__actions">
        <button class="btn btn--ghost" type="button" @click="close">Отмена</button>
        <button class="btn" type="submit" :disabled="saving || role === user?.role">{{ saving ? 'Сохранение…' : 'Сохранить' }}</button>
      </div>
    </form>
  </div>
</template>

<style scoped>
.overlay { position: fixed; inset: 0; display: grid; place-items: center; background: rgba(0, 0, 0, .4); z-index: 100; }
.modal { width: min(420px, 92vw); }
.modal__alert { margin: 12px 0 0; }
.modal__actions { display: flex; justify-content: flex-end; gap: 8px; }
</style>
