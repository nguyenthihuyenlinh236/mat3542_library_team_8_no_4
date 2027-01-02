<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, ApiError, resolveApiBase } from '../services/api.js'

const emit = defineEmits(['authenticated'])
const props = defineProps({ requiredRole: { type: String, required: true } })
const router = useRouter()
const account = ref(null)
const menu = ref(null)
const open = ref(false)
const busy = ref(false)
const message = ref('')
const imageFailed = ref(false)
let base
try {
  base = resolveApiBase(import.meta.env.VITE_API_BASE_URL, window.location)
} catch (error) {
  message.value = error.message
}
const avatar = computed(() => {
  if (!account.value?.avatar || imageFailed.value) return null
  return new URL('../../web/avatar/' + encodeURIComponent(account.value.avatar), base).href
})

function updateReader({ name, avatar }) {
  if (account.value?.role !== 'user') return
  imageFailed.value = false
  Object.assign(account.value, { name, avatar })
}

function handleError(error) {
  if (error instanceof ApiError) {
    // main.js xử lý 401. Lỗi CSRF giữ nguyên trang và thông báo của server.
    if (error.status === 401) return
    if (error.kind === 'forbidden') {
      account.value = null
      return router.replace('/login')
    }
    message.value = error.message
  } else {
    message.value = 'Không thể xử lý phiên. Vui lòng tải lại trang.'
  }
}

const sessionRequest = new AbortController()

async function loadSession() {
  const { signal } = sessionRequest
  try {
    const { data } = await api.request('auth.php?action=session', { signal })
    if (signal.aborted) return
    if (data?.role === 'guest' || data?.role !== props.requiredRole) {
      return router.replace('/login')
    }
    account.value = data
    emit('authenticated')
  } catch (error) {
    if (!signal.aborted) handleError(error)
  }
}

async function logout() {
  if (busy.value) return
  busy.value = true
  message.value = ''
  try {
    await api.request('auth.php?action=logout', { method: 'POST' })
    account.value = null
    await router.replace('/login')
  } catch (error) {
    handleError(error)
  } finally {
    busy.value = false
  }
}

function closeOutside(event) {
  if (!menu.value?.contains(event.target)) open.value = false
}

onMounted(() => {
  document.addEventListener('click', closeOutside)
  if (base) loadSession()
})
onUnmounted(() => {
  sessionRequest.abort()
  document.removeEventListener('click', closeOutside)
})
</script>

<template>
  <p v-if="message" role="alert">{{ message }}</p>
  <template v-if="account">
    <header>
      <div ref="menu" @keydown.esc="open = false">
        <button :aria-expanded="open" @click="open = !open">
          <img v-if="avatar" :src="avatar" alt="" @error="imageFailed = true">
          <svg v-else viewBox="0 0 32 32" aria-hidden="true">
            <circle cx="16" cy="11" r="6"/><circle cx="16" cy="30" r="12"/>
          </svg>
          {{ account.name }} ▾
        </button>
        <section v-if="open">
          <small>Đăng nhập lúc: {{ account.login_at }}</small>
          <RouterLink v-if="account.role === 'user'" to="/user/profile" @click="open = false">My Profile</RouterLink>
          <button :disabled="busy" @click="logout">Logout</button>
        </section>
      </div>
    </header>
    <slot :updateReader="updateReader" :avatar="avatar" />
  </template>
</template>

<style scoped>
header { display: flex; justify-content: flex-end; padding: .75rem; background: #eaf4fc; }
div { position: relative; }
button { display: flex; align-items: center; gap: .5rem; color: #174a77; background: none; border: none; font: inherit; cursor: pointer; padding: 0; }
img, svg { width: 32px; height: 32px; border-radius: 50%; object-fit: cover; background: #e1e6eb; fill: #8895a3; }
section { position: absolute; right: 0; top: 100%; z-index: 1; display: grid; gap: .8rem; padding: 1rem; white-space: nowrap; background: white; box-shadow: 0 3px 12px #17324d33; }
p { color: #ad2323; }
</style>

<style>
.library-home { display: flex; flex-wrap: wrap; gap: 1rem; padding: 1rem; }
.library-home section { flex: 1 1 10rem; border: 1px solid #bfe0f7; border-radius: 6px; overflow: hidden; }
.library-home h2 { margin: 0; font-size: 1rem; background: #1a5f9e; color: white; padding: .8rem; }
.library-home a { display: block; padding: .7rem; color: #1a5f9e; }
</style>
