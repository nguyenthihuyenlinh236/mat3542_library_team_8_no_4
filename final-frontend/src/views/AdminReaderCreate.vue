<script setup>
import { onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import ReaderForm from '../components/ReaderForm.vue'
import { api } from '../services/api.js'

const router = useRouter()
const confirmed = ref(null)
const completed = ref(false)
const busy = ref(false)
const message = ref('')
const errors = ref({})
// Only the in-memory request snapshot contains the password. Never include it in the DTO.
let pending

function back() {
  pending = undefined
  confirmed.value = null
}

async function submit(action, body) {
  if (busy.value || !body) return
  busy.value = true
  message.value = ''
  errors.value = {}
  try {
    const result = await api.request('users.php?action=' + action, { method: 'POST', body })
    if (action === 'validate') {
      pending = body
      confirmed.value = result.data
    } else {
      back()
      completed.value = true
    }
  } catch (error) {
    back()
    if (error.kind === 'forbidden') return router.replace('/login')
    errors.value = error.errors || {}
    message.value = error.message
  } finally {
    busy.value = false
  }
}

function save() {
  return submit('create', pending)
}

onUnmounted(back)
</script>

<template>
  <article :aria-busy="busy">
    <h1>NGƯỜI DÙNG &gt; ĐĂNG KÝ</h1>
    <template v-if="completed">
      <h2>3) HOÀN TẤT</h2>
      <p>Bạn đã đăng ký thành công người dùng.</p>
    </template>
    <template v-else>
      <p v-if="message" role="alert">{{ message }}</p>
      <ReaderForm mode="create" :busy="busy" :errors="errors" :confirmed="confirmed"
        @validate="submit('validate', $event)" @back="back" @save="save" />
    </template>
    <RouterLink to="/admin">Trở về trang chủ</RouterLink>
  </article>
</template>

<style scoped>
article { max-width: 46rem; margin: 1rem auto; border: 1px solid #bfd7ed; padding: 1.5rem; }
h1, h2 { font-size: 1.2rem; color: #1a5f9e; }
[role=alert] { color: #a21a20; }
a { display: inline-block; margin-top: 1rem; }
</style>
