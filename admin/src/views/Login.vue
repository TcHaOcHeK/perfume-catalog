<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const login = ref('')
const password = ref('')
const error = ref('')
const loading = ref(false)

// redirect берём только если это внутренний путь админки ("/products"), а не чужой адрес
function redirectTarget() {
  const target = route.query.redirect
  return typeof target === 'string' && target.startsWith('/') && !target.startsWith('//')
    ? target
    : { name: 'dashboard' }
}

async function submit() {
  error.value = ''
  loading.value = true
  try {
    await auth.login(login.value, password.value)
    router.push(redirectTarget())
  } catch (e) {
    error.value = e.response?.data?.error || (e.isAxiosError ? 'Не удалось войти' : e.message)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <main class="login-page">
    <div class="login-container">
      <div class="login-logo">
        <a
          class="logo-link"
          href="http://localhost:8080/perfume-catalog/"
          aria-label="Перейти в каталог"
          title="Перейти в каталог"
        >
          <img
            src="http://localhost:8080/perfume-catalog/assets/img/logo.svg"
            alt="Логотип парфюмерного каталога"
            class="logo-image"
          />
        </a>
      </div>

      <form class="login-card login-form" @submit.prevent="submit">
        <div class="form-group">
          <label for="admin-login" class="form-label">Login</label>
          <input
            id="admin-login"
            v-model.trim="login"
            class="form-input"
            type="text"
            placeholder=" "
            autocomplete="username"
            required
          />
        </div>

        <div class="form-group">
          <label for="admin-password" class="form-label">Password</label>
          <input
            id="admin-password"
            v-model="password"
            class="form-input"
            type="password"
            placeholder=" "
            autocomplete="current-password"
            required
          />
        </div>

        <p v-if="error" class="form-error" role="alert">{{ error }}</p>

        <div class="form-actions">
          <button class="login-button" type="submit" :disabled="loading">
            {{ loading ? 'Входим…' : 'Войти' }}
          </button>
        </div>
      </form>
    </div>
  </main>
</template>

<style scoped>
@import url('https://fonts.googleapis.com/css2?family=Montserrat:wght@500;600&display=swap');

.login-page {
  min-height: 100vh;
  display: flex;
  justify-content: center;
  align-items: center;
  padding: 1.5rem;
  background-color: #ecf0f3;
  color: #1e1e1e;
  font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen,
    Ubuntu, Cantarell, sans-serif;
  line-height: 1.6;
}

.login-container {
  width: 100%;
  max-width: 400px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 2rem;
}

.login-logo {
  width: 100%;
  display: flex;
  justify-content: center;
  margin-bottom: 1rem;
}

.logo-link {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 10px;
  border: 2px solid transparent;
  border-radius: 12px;
  text-decoration: none;
  cursor: pointer;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.logo-link:hover,
.logo-link:focus-visible {
  border-color: #1e1e1e;
  box-shadow: 0 0 0 3px rgba(30, 30, 30, 0.08);
  outline: none;
}

.logo-image {
  display: block;
  width: 220px;
  max-width: 100%;
  height: auto;
}

.login-card {
  width: 100%;
  padding: 3rem;
  background-color: #e0e0e0;
  border-radius: 16px;
  box-shadow: 0 4px 12px rgba(30, 30, 30, 0.15);
}

.login-form {
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.form-label {
  color: #1e1e1e;
  font-family: 'Montserrat', sans-serif;
  font-size: 1.25rem;
  font-weight: 500;
  letter-spacing: 0.02em;
}

.form-input {
  width: 100%;
  padding: 1rem;
  border: 2px solid transparent;
  border-radius: 12px;
  background-color: #ecf0f3;
  color: #1e1e1e;
  font-family: 'Montserrat', sans-serif;
  font-size: 1.125rem;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.form-input:focus {
  outline: none;
  border-color: #1e1e1e;
  box-shadow: 0 0 0 3px rgba(30, 30, 30, 0.1);
}

.form-actions {
  margin-top: 1rem;
}

.login-button {
  display: inline-flex;
  width: 100%;
  justify-content: center;
  align-items: center;
  padding: 14px 24px;
  border: 0;
  border-radius: 12px;
  background-color: #1e1e1e;
  color: #ecf0f3;
  font: 600 1.25rem inherit;
  cursor: pointer;
  transition: background-color 0.2s ease, transform 0.2s ease, opacity 0.2s ease;
}

.login-button:hover:not(:disabled) {
  background-color: #333;
  transform: translateY(-2px);
}

.login-button:active:not(:disabled) {
  transform: translateY(0);
}

.login-button:disabled {
  cursor: default;
  opacity: 0.6;
}

.form-error {
  margin: 0;
  color: #c0392b;
  font-size: 14px;
  text-align: center;
}

.form-input:focus-visible,
.login-button:focus-visible {
  outline: 3px solid #1e1e1e;
  outline-offset: 2px;
}

@media (max-width: 480px) {
  .login-card {
    padding: 2rem;
  }

  .logo-image {
    width: 160px;
  }
}

@media (max-width: 320px) {
  .login-card {
    padding: 1.5rem;
  }
}
</style>
