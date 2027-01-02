<script setup>
import { computed, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, ApiError, resolveApiBase } from '../services/api.js'

const route = useRoute()
const router = useRouter()
const categoryId = ref('')
const keyword = ref('')
const availability = ref([])
const result = ref(null)
const categories = ref([])
const loading = ref(false)
const deleting = ref(false)
const error = ref('')
const notice = ref('')
const busy = computed(() => loading.value || deleting.value)
let request
let disposed = false

function handleError(failure) {
  if (failure instanceof ApiError) {
    if (failure.status === 401) return // main.js handles expired sessions.
    if (failure.kind === 'forbidden') return router.replace('/login')
  }
  error.value = failure.message
}

function coverUrl(basename) {
  const base = resolveApiBase(import.meta.env.VITE_API_BASE_URL, window.location)
  return new URL('../../web/cover/' + encodeURIComponent(basename), base).href
}

async function load() {
  request?.abort()
  const current = new AbortController()
  request = current
  loading.value = true
  result.value = null
  error.value = ''
  const query = new URLSearchParams({
    category_id: route.query.category_id ?? '',
    q: route.query.q ?? '',
    page: route.query.page ?? '1',
    per_page: route.query.per_page ?? '10',
  })
  for (const status of [route.query.availability].flat()) {
    if (status != null) query.append('availability[]', status)
  }
  try {
    const { data } = await api.request('books.php?' + query, { signal: current.signal })
    if (current.signal.aborted) return
    categories.value = data.categories
    if (data.pagination.page > data.pagination.total_pages) {
      await router.replace({ name: 'admin-books', query: {
        ...route.query, page: String(data.pagination.total_pages),
      } })
      return
    }
    result.value = data
  } catch (failure) {
    if (!current.signal.aborted) handleError(failure)
  } finally {
    if (request === current) loading.value = false
  }
}

function search() {
  notice.value = ''
  const destination = { name: 'admin-books', query: {
    category_id: categoryId.value || undefined,
    q: keyword.value.trim() || undefined,
    availability: availability.value.length ? availability.value : undefined,
    page: '1',
    per_page: route.query.per_page ?? '10',
  } }
  if (router.resolve(destination).fullPath === route.fullPath) load()
  else router.push(destination)
}

function changePage(page, perPage = route.query.per_page ?? '10') {
  notice.value = ''
  router.push({ name: 'admin-books', query: { ...route.query, page: String(page), per_page: perPage } })
}

async function remove(book) {
  if (busy.value || !window.confirm(`Bạn có chắc chắn muốn xóa sách ${book.name}?`)) return
  deleting.value = true
  notice.value = ''
  error.value = ''
  try {
    const response = await api.request('books.php?action=delete', { method: 'POST', body: { id: book.id } })
    if (disposed) return
    notice.value = response.message
    await load()
  } catch (failure) {
    if (!disposed) handleError(failure)
  } finally {
    deleting.value = false
  }
}

watch(() => route.fullPath, () => {
  categoryId.value = typeof route.query.category_id === 'string' ? route.query.category_id : ''
  keyword.value = typeof route.query.q === 'string' ? route.query.q : ''
  availability.value = [route.query.availability].flat().filter((value) => value != null)
  load()
}, { immediate: true })
onUnmounted(() => {
  disposed = true
  request?.abort()
})
</script>

<template>
  <section class="catalog" aria-labelledby="catalog-title" :aria-busy="busy">
    <div class="heading">
      <h1 id="catalog-title">SÁCH &gt; TÌM KIẾM</h1>
      <RouterLink :to="{ name: 'admin-book-create' }">Thêm mới</RouterLink>
      <RouterLink to="/admin">Trở về trang chủ</RouterLink>
    </div>
    <form @submit.prevent="search">
      <label>Thể loại
        <select v-model="categoryId" :disabled="busy">
          <option value="">-- Chọn --</option>
          <option v-for="category in categories" :key="category.id" :value="String(category.id)">{{ category.name }}</option>
        </select>
      </label>
      <label>Từ khóa
        <input v-model="keyword" type="search" maxlength="100" :disabled="busy">
      </label>
      <fieldset :disabled="busy">
        <legend>Tình trạng</legend>
        <label><input v-model="availability" type="checkbox" value="available"> Còn sách</label>
        <label><input v-model="availability" type="checkbox" value="unavailable"> Hết sách (đang được mượn hết)</label>
      </fieldset>
      <button :disabled="busy">Tìm kiếm</button>
    </form>
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-if="notice" role="status">{{ notice }}</p>
    <p v-if="loading" role="status">Đang tải danh sách…</p>
    <template v-if="result">
      <p class="count">Số sách tìm thấy: {{ result.pagination.total }}</p>
      <div class="table-scroll">
        <table aria-label="Kết quả tìm kiếm sách">
          <thead>
            <tr>
              <th>STT</th><th>Ảnh bìa</th><th>Tên sách</th><th>Tác giả</th><th>Thể loại</th>
              <th>Vị trí</th><th>Số lượng</th><th>Đang mượn</th><th>Còn lại</th><th>Thao tác</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(book, index) in result.items" :key="book.id">
              <td>{{ (result.pagination.page - 1) * result.pagination.per_page + index + 1 }}</td>
              <td><img v-if="book.cover" :src="coverUrl(book.cover)" :alt="'Bìa sách ' + book.name" loading="lazy"><span v-else>—</span></td>
              <td>{{ book.name }}<small v-if="book.isbn">ISBN {{ book.isbn }}</small></td>
              <td>{{ book.author }}</td><td>{{ book.category_name }}</td><td>{{ book.shelf }}</td>
              <td>{{ book.quantity }}</td><td>{{ book.borrowed_quantity }}</td>
              <td><span :class="['stock', { available: book.available_quantity > 0 }]">
                {{ book.available_quantity > 0 ? `Còn ${book.available_quantity}` : 'Hết' }}
              </span></td>
              <td class="actions">
                <RouterLink :to="{ name: 'admin-book-edit', params: { id: book.id } }" :aria-label="'Sửa sách ' + book.name">Sửa</RouterLink>
                <button :disabled="busy" :aria-label="'Xóa sách ' + book.name" @click="remove(book)">Xóa</button>
              </td>
            </tr>
            <tr v-if="!result.items.length"><td colspan="10">Không tìm thấy sách.</td></tr>
          </tbody>
        </table>
      </div>
      <nav class="pagination" aria-label="Phân trang sách">
        <label>Số dòng mỗi trang
          <select :value="result.pagination.per_page" :disabled="busy" @change="changePage(1, $event.target.value)">
            <option :value="10">10</option><option :value="20">20</option>
          </select>
        </label>
        <span>Trang {{ result.pagination.page }} / {{ result.pagination.total_pages }}</span>
        <button :disabled="busy || result.pagination.page <= 1" @click="changePage(result.pagination.page - 1)">Trang trước</button>
        <button :disabled="busy || result.pagination.page >= result.pagination.total_pages" @click="changePage(result.pagination.page + 1)">Trang sau</button>
      </nav>
    </template>
  </section>
</template>

<style scoped>
.catalog { margin: 1rem; padding: 1.25rem; border: 1px solid #bfe0f7; border-radius: 8px; }
h1 { font-size: 1.1rem; color: #1a5f9e; }
.heading, form, fieldset, .pagination { display: flex; align-items: center; flex-wrap: wrap; gap: .75rem; }
.heading, form { margin-bottom: 1rem; }
.heading h1 { margin-right: auto; }
fieldset { margin: 0; border: 1px solid #bfe0f7; border-radius: 4px; }
input[type='search'], select, button { padding: .4rem .7rem; border: 1px solid #8cc4ee; border-radius: 3px; }
button { color: #1a5f9e; background: white; }
button:enabled { cursor: pointer; }
button:disabled { opacity: .5; }
.table-scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
th { background: #2b8adb; color: white; text-align: left; white-space: nowrap; }
th, td { padding: .6rem; border-bottom: 1px solid #ddeefb; }
img { width: 42px; height: 58px; object-fit: contain; }
small { display: block; color: #465c70; }
.actions, .stock { white-space: nowrap; }
.actions a { margin-left: .75rem; }
.stock { color: #ad2323; }
.stock.available { color: #176642; }
.pagination { margin-top: 1rem; }
.count { font-weight: bold; }
[role='alert'] { color: #ad2323; }
</style>
