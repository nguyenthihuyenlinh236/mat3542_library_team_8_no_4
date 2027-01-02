<script setup>
import { computed, onUnmounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import BookForm from '../components/BookForm.vue'
import { api, resolveApiBase } from '../services/api.js'

const props = defineProps({ id: String })
const router = useRouter()
const editing = computed(() => props.id !== undefined)
const book = ref(null)
const coverUrl = computed(() => {
  if (!book.value?.cover) return ''
  const base = resolveApiBase(import.meta.env.VITE_API_BASE_URL, window.location)
  return new URL('../../web/cover/' + encodeURIComponent(book.value.cover), base).href
})
const categories = ref(null)
const confirmed = ref(null)
const complete = ref(false)
const busy = ref(false)
const message = ref('')
const errors = ref({})
let scope
let pending

function back() {
  pending = undefined
  confirmed.value = null
}

function fail(error) {
  if (error.kind === 'forbidden') return router.replace('/login')
  if (editing.value && (error.status === 404 || error.errors?.id)) {
    return router.replace({ name: 'admin-books' })
  }
  errors.value = error.errors ?? {}
  message.value = error.message
}

async function load(id, signal) {
  busy.value = true
  try {
    const [options, detail] = await Promise.all([
      api.request('books.php?action=categories', { signal }),
      id === undefined ? null : api.request('books.php?id=' + encodeURIComponent(id), { signal }),
    ])
    if (signal.aborted) return
    book.value = detail?.data ?? null
    categories.value = options.data
  } catch (error) {
    if (!signal.aborted) fail(error)
  } finally {
    if (!signal.aborted) busy.value = false
  }
}

async function submit(action, body) {
  if (busy.value || !body) return
  const { signal } = scope
  if (editing.value) body.set('id', props.id)
  busy.value = true
  message.value = ''
  errors.value = {}
  try {
    const { data } = await api.request('books.php?action=' + action, { method: 'POST', body })
    if (signal.aborted) return
    if (action === 'validate') {
      pending = body
      confirmed.value = data
    } else {
      back()
      complete.value = true
    }
  } catch (error) {
    if (!signal.aborted) {
      back()
      fail(error)
    }
  } finally {
    if (!signal.aborted) busy.value = false
  }
}

watch(() => props.id, (id, _previous, onCleanup) => {
  const current = new AbortController()
  scope = current
  onCleanup(() => current.abort())
  back()
  categories.value = null
  book.value = null
  complete.value = false
  message.value = ''
  errors.value = {}
  load(id, current.signal)
}, { immediate: true, flush: 'sync' })
onUnmounted(() => {
  scope.abort()
  back()
})
</script>

<template>
  <section class="book-editor" aria-labelledby="book-title" :aria-busy="busy">
    <h1 id="book-title">SÁCH &gt; {{ editing ? 'SỬA' : 'ĐĂNG KÝ' }}</h1>
    <ol class="steps" aria-label="Các bước lưu sách">
      <li :aria-current="!confirmed && !complete ? 'step' : undefined">Nhập thông tin</li>
      <li :aria-current="confirmed ? 'step' : undefined">Xác nhận thông tin</li>
      <li :aria-current="complete ? 'step' : undefined">Hoàn tất</li>
    </ol>
    <p v-if="message" role="alert">{{ message }}</p>
    <template v-if="complete">
      <h2>3) HOÀN TẤT</h2>
      <p role="status">Bạn đã {{ editing ? 'cập nhật' : 'đăng ký' }} thành công sách.</p>
      <RouterLink to="/admin">Trở về trang chủ</RouterLink>
    </template>
    <BookForm v-else-if="categories" :key="id" :categories="categories" :initial="book ?? undefined"
      :current-cover-url="coverUrl" :busy="busy" :confirmed="confirmed" :errors="errors"
      :save-label="editing ? 'Cập nhật' : 'Đăng ký'" @validate="submit('validate', $event)" @back="back"
      @save="submit(editing ? 'update' : 'create', pending)" />
    <p v-else-if="busy" role="status">{{ editing ? 'Đang tải sách…' : 'Đang tải thể loại…' }}</p>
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
