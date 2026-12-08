<script setup>
import { reactive, ref, watch } from 'vue'
import { ROLES } from '@/constants/roles'
import { errorMessage, fieldErrors } from '@/services/api'

// Форма создания пользователя (ПР11): <UserCreateModal v-model="show" :create="(payload) => store.create(payload)" @created="..." />
// Запрос выполняет переданная функция create; ошибки валидации сервера (422, 409) показываются у полей.
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  create: { type: Function, required: true }
})
const emit = defineEmits(['update:modelValue', 'created'])

const values = reactive({ login: '', email: '', password: '', role: 'user' })
const errors = reactive({})
const formError = ref('')
const saving = ref(false)

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    Object.assign(values, { login: '', email: '', password: '', role: 'user' })
    Object.keys(errors).forEach((k) => delete errors[k])
    formError.value = ''
  }
)

function validate() {
  const e = {}
  if (!values.login.trim()) e.login = 'Обязательное поле'
  else if (values.login.trim().length > 50) e.login = 'Не более 50 символов'
  if (!values.email.trim()) e.email = 'Обязательное поле'
  else if (!/^\S+@\S+\.\S+$/.test(values.email.trim())) e.email = 'Некорректный email'
  if (values.password.length < 8) e.password = 'Минимум 8 символов'
  else if (new TextEncoder().encode(values.password).length > 72) e.password = 'Слишком длинный пароль (максимум 72 байта)'
  return e
}

async function submit() {
  formError.value = ''
  Object.keys(errors).forEach((k) => delete errors[k])
  Object.assign(errors, validate())
  if (Object.keys(errors).length) return

  saving.value = true
  try {
    await props.create({ login: values.login.trim(), email: values.email.trim(), password: values.password, role: values.role })
    emit('update:modelValue', false)
    emit('created')
  } catch (e) {
    Object.assign(errors, fieldErrors(e))
    formError.value = errorMessage(e, 'Не удалось создать пользователя')
  } finally {
    saving.value = false
  }
}

const close = () => emit('update:modelValue', false)
</script>

<template>
  <div v-if="modelValue" class="overlay" @click.self="close">
    <form class="modal card form" role="dialog" aria-modal="true" aria-labelledby="user-create-title" novalidate @submit.prevent="submit">
      <h2 id="user-create-title">Новый пользователь</h2>
      <p v-if="formError" class="alert">{{ formError }}</p>

      <label class="field">
        <span>Логин *</span>
        <input v-model="values.login" class="input" :class="{ 'input--invalid': errors.login }" type="text" autocomplete="off" />
        <small v-if="errors.login" class="field__error">{{ errors.login }}</small>
      </label>
      <label class="field">
        <span>Email *</span>
        <input v-model="values.email" class="input" :class="{ 'input--invalid': errors.email }" type="email" autocomplete="off" />
        <small v-if="errors.email" class="field__error">{{ errors.email }}</small>
      </label>
      <label class="field">
        <span>Пароль * (8–72 символа)</span>
        <input v-model="values.password" class="input" :class="{ 'input--invalid': errors.password }" type="password" autocomplete="new-password" />
        <small v-if="errors.password" class="field__error">{{ errors.password }}</small>
      </label>
      <label class="field">
        <span>Роль</span>
        <select v-model="values.role" class="input">
          <option v-for="r in ROLES" :key="r.value" :value="r.value">{{ r.label }}</option>
        </select>
        <small v-if="errors.role" class="field__error">{{ errors.role }}</small>
      </label>

      <div class="form__actions">
        <button class="btn" type="submit" :disabled="saving">{{ saving ? 'Создание…' : 'Создать' }}</button>
        <button class="btn btn--ghost" type="button" @click="close">Отмена</button>
      </div>
    </form>
  </div>
</template>

<style scoped>
.overlay { position: fixed; inset: 0; display: grid; place-items: center; background: rgba(0, 0, 0, .4); z-index: 100; }
.modal { width: min(420px, 92vw); max-height: 92vh; overflow-y: auto; }
</style>
