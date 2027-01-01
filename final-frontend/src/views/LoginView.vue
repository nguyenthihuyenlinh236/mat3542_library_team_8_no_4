<script setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, ApiError, resolveApiBase } from '../services/api.js'

const router = useRouter()
const login = ref('')
const password = ref('')
const errors = ref({})
const message = ref('')
const loading = ref(false)
const checkingSession = ref(true)
const readerSignedIn = ref(false)
let base
try {
  base = resolveApiBase(import.meta.env.VITE_API_BASE_URL, window.location)
} catch (error) {
  message.value = error.message
}

// Login is also the destination for role mismatches. Opening it does not log anyone out.
onMounted(async () => {
  try {
    if (!base) return
    const { data } = await api.request('auth.php?action=session')
    readerSignedIn.value = data.role === 'user'
  } catch (error) {
    if (error.status !== 401) message.value = 'Không thể kiểm tra phiên đăng nhập.'
  } finally {
    checkingSession.value = false
  }
})

async function submit() {
  if (!base || loading.value) return
  loading.value = true
  message.value = ''
  errors.value = {}
  try {
    const { data } = await api.request('auth.php?action=login', {
      method: 'POST',
      body: { login: login.value, password: password.value },
    })
    password.value = ''
    if (data?.role === 'admin') await router.replace('/admin')
    else if (data?.role === 'user') await router.replace('/user')
    else message.value = 'Không xác định được quyền đăng nhập.'
  } catch (error) {
    if (error instanceof ApiError) {
      errors.value = error.errors
      message.value = error.message
    } else {
      message.value = 'Không thể hoàn tất đăng nhập. Vui lòng thử lại.'
    }
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <p v-if="checkingSession" role="status">Đang kiểm tra phiên…</p>
  <form v-else @submit.prevent="submit">
    <h1>ĐĂNG NHẬP</h1>
    <aside v-if="readerSignedIn" role="status">
      Bạn đang đăng nhập bằng tài khoản bạn đọc. Để đăng ký tài khoản khác,
      hãy đăng xuất từ <RouterLink to="/user">trang chủ bạn đọc</RouterLink>.
    </aside>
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
      <RouterLink to="/register">Đăng ký</RouterLink>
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
