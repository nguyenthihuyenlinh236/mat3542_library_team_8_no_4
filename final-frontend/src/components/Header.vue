<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'

const props = defineProps({ requiredRole: { type: String, required: true } })
const router = useRouter()
const account = ref(null)
const menu = ref(null)
const open = ref(false)
const busy = ref(false)
const message = ref('')
const imageFailed = ref(false)
const base = import.meta.env.VITE_API_BASE_URL || 'http://127.0.0.1:8000/app/controller/'
const avatar = computed(() => {
  if (!account.value?.avatar || imageFailed.value) return null
  return new URL('../../web/avatar/' + encodeURIComponent(account.value.avatar), base).href
})

async function loadSession() {
  try {
    const response = await fetch(new URL('auth.php?action=session', base), { credentials: 'include' })
    const result = await response.json()
    if (response.status === 401 || response.status === 403 ||
        (result.success && result.data.role !== props.requiredRole)) {
      await router.replace('/login')
      return
    }
    if (!response.ok || !result.success) {
      message.value = result.message
      return
    }
    account.value = result.data
  } catch {
    message.value = 'Không thể kiểm tra phiên. Vui lòng tải lại trang.'
  }
}

async function logout() {
  if (busy.value) return
  busy.value = true
  try {
    const response = await fetch(new URL('auth.php?action=logout', base), {
      method: 'POST',
      credentials: 'include',
      headers: { 'X-CSRF-Token': account.value.csrf_token },
    })
    const result = await response.json()
    if (response.status === 401 || (response.ok && result.success)) {
      account.value = null
      await router.replace('/login')
    } else {
      message.value = result.message
    }
  } catch {
    message.value = 'Không thể đăng xuất. Vui lòng thử lại.'
  } finally {
    busy.value = false
  }
}

function closeOutside(event) {
  if (!menu.value?.contains(event.target)) open.value = false
}

onMounted(() => {
  document.addEventListener('click', closeOutside)
  loadSession()
})
onUnmounted(() => document.removeEventListener('click', closeOutside))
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
          <small>Đăng nhập lúc: {{ account.login_at.slice(0, 16) }}</small>
          <RouterLink v-if="account.role === 'user'" to="/user/profile">My Profile</RouterLink>
          <button :disabled="busy" @click="logout">Logout</button>
        </section>
      </div>
    </header>
    <slot />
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
