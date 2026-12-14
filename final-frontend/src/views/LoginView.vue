<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { authBaseUrl } from '../components/Header.vue'

const router = useRouter()
const login = ref('')
const password = ref('')
const errors = ref({})
const message = ref('')
const loading = ref(false)
let base
try {
  base = authBaseUrl()
} catch (error) {
  message.value = error.message
}

async function submit() {
  if (!base || loading.value) return
  loading.value = true
  message.value = ''
  errors.value = {}
  try {
    const response = await fetch(new URL('auth.php?action=login', base), {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ login: login.value, password: password.value }),
    })
    const result = await response.json()
    if (!response.ok || !result.success) {
      errors.value = result.errors || {}
      message.value = result.message
      return
    }
    password.value = ''
    if (result.data.role === 'admin') await router.replace('/admin')
    else if (result.data.role === 'user') await router.replace('/user')
    else message.value = 'Không xác định được quyền đăng nhập.'
  } catch {
    message.value = 'Không thể hoàn tất đăng nhập. Vui lòng thử lại.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <form @submit.prevent="submit">
    <h1>ĐĂNG NHẬP</h1>
    <p v-if="message" role="alert">{{ message }}</p>
    <label>Người dùng
      <span v-if="errors.login">{{ errors.login }}</span>
      <input v-model="login" name="login" autocomplete="username">
    </label>
    <label>Mật khẩu
      <span v-if="errors.password">{{ errors.password }}</span>
      <input v-model="password" name="password" type="password" autocomplete="current-password">
    </label>
    <footer>
      <RouterLink to="/forgot-password">Quên mật khẩu</RouterLink>
      <button :disabled="!base || loading">{{ loading ? 'Đang đăng nhập…' : 'Đăng nhập' }}</button>
    </footer>
  </form>
</template>

<style scoped>
form { max-width: 24rem; margin: 10vh auto; padding: 1.5rem; border: 1px solid #bfe0f7; border-radius: 10px; }
h1 { font-size: 1.25rem; color: #1a5f9e; }
label, span { display: block; margin-top: .75rem; }
input { box-sizing: border-box; width: 100%; margin-top: .35rem; padding: .65rem; }
p, span { color: #ad2323; }
footer { display: flex; align-items: center; justify-content: space-between; margin-top: 1rem; }
button { background: #1a5f9e; color: white; padding: .65rem 1rem; border: none; border-radius: 5px; }
</style>
