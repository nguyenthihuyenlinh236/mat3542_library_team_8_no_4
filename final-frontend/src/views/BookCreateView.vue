<script setup>
import { onMounted, onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import BookForm from '../components/BookForm.vue'
import { api } from '../services/api.js'

const router = useRouter()
const categories = ref(null)
const confirmed = ref(null)
const complete = ref(false)
const busy = ref(false)
const message = ref('')
const errors = ref({})
const scope = new AbortController()
let pending

function back() {
  pending = undefined
  confirmed.value = null
}

function fail(error) {
  if (error.kind === 'forbidden') return router.replace('/login')
  errors.value = error.errors ?? {}
  message.value = error.message
}

async function loadCategories() {
  busy.value = true
  try {
    const { data } = await api.request('books.php?action=categories', { signal: scope.signal })
    categories.value = data
  } catch (error) {
    if (!scope.signal.aborted) fail(error)
  } finally {
    busy.value = false
  }
}

async function submit(action, body) {
  if (busy.value || !body) return
  busy.value = true
  message.value = ''
  errors.value = {}
  try {
    const { data } = await api.request('books.php?action=' + action, { method: 'POST', body })
    if (scope.signal.aborted) return
    if (action === 'validate') {
      pending = body
      confirmed.value = data
    } else {
      back()
      complete.value = true
    }
  } catch (error) {
    if (!scope.signal.aborted) {
      back()
      fail(error)
    }
  } finally {
    busy.value = false
  }
}

onMounted(loadCategories)
onUnmounted(() => {
  scope.abort()
  back()
})
</script>

<template>
  <section class="book-editor" aria-labelledby="book-title" :aria-busy="busy">
    <h1 id="book-title">SÁCH &gt; ĐĂNG KÝ</h1>
    <ol class="steps" aria-label="Các bước đăng ký sách">
      <li :aria-current="!confirmed && !complete ? 'step' : undefined">Nhập thông tin</li>
      <li :aria-current="confirmed ? 'step' : undefined">Xác nhận thông tin</li>
      <li :aria-current="complete ? 'step' : undefined">Hoàn tất</li>
    </ol>
    <p v-if="message" role="alert">{{ message }}</p>
    <template v-if="complete">
      <h2>3) HOÀN TẤT</h2>
      <p role="status">Bạn đã đăng ký thành công sách.</p>
      <RouterLink to="/admin">Trở về trang chủ</RouterLink>
    </template>
    <BookForm v-else-if="categories" :categories="categories" :busy="busy" :confirmed="confirmed"
      :errors="errors" save-label="Đăng ký" @validate="submit('validate', $event)" @back="back"
      @save="submit('create', pending)" />
    <p v-else-if="busy" role="status">Đang tải thể loại…</p>
    <p><RouterLink :to="{ name: 'admin-books' }">Trở về danh sách sách</RouterLink></p>
  </section>
</template>

<style scoped>
.book-editor { max-width: 55rem; margin: 1rem auto; padding: 1.5rem; border: 1px solid #bfe0f7; border-radius: 8px; }
h1, h2 { color: #1a5f9e; font-size: 1.1rem; }
.steps { display: flex; gap: 2rem; flex-wrap: wrap; padding-left: 1.25rem; }
[aria-current=step] { font-weight: bold; color: #1a5f9e; }
[role=alert] { color: #a21a20; }
</style>
