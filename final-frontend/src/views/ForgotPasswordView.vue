<script setup>
import { ref } from 'vue'
import { api, ApiError } from '../services/api.js'

const email = ref('')
const error = ref('')
const success = ref('')
const loading = ref(false)

async function submit() {
  if (loading.value || success.value) return
  loading.value = true
  error.value = ''
  try {
    const result = await api.request('user/forgot.php', {
      method: 'POST',
      body: { email: email.value },
    })
    success.value = result.message
  } catch (cause) {
    error.value = cause instanceof ApiError
      ? cause.errors.email || cause.message
      : 'Không thể gửi yêu cầu. Vui lòng thử lại.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <main>
    <h1>QUÊN MẬT KHẨU{{ success ? ' — ĐÃ GHI NHẬN' : '' }}</h1>
    <p v-if="success" role="status">{{ success }}</p>
    <form v-else novalidate @submit.prevent="submit">
      <label for="email">Email</label>
      <p v-if="error" id="error" role="alert">{{ error }}</p>
      <input id="email" v-model="email" name="email" type="email" autocomplete="email"
             :readonly="loading" :aria-describedby="error ? 'error' : undefined">
      <button :disabled="loading">{{ loading ? 'Đang gửi…' : 'Gửi yêu cầu' }}</button>
    </form>
    <RouterLink to="/login">Đăng nhập</RouterLink>
  </main>
</template>

<style scoped>
main { max-width: 24rem; margin: 10vh auto; padding: 1.5rem; border: 1px solid #bfe0f7; border-radius: 10px; }
h1 { font-size: 1.25rem; color: #1a5f9e; }
input { box-sizing: border-box; width: 100%; margin-top: .35rem; padding: .65rem; }
[role="alert"] { color: #ad2323; }
button { display: block; margin: 1rem 0; background: #1a5f9e; color: white; padding: .65rem 1rem; border: none; border-radius: 5px; }
</style>
