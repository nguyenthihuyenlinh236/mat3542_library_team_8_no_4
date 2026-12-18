<script setup>
import { computed, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, ApiError } from '../services/api.js'

const route = useRoute()
const router = useRouter()
const keyword = ref('')
const items = ref([])
const pagination = ref({ page: 1, per_page: 10, total: 0, total_pages: 1 })
const loading = ref(false)
const loaded = ref(false)
const deleting = ref(null)
const message = ref('')
const errors = ref({})
const notice = ref('')
const busy = computed(() => loading.value || deleting.value !== null)
let request
let disposed = false

function handleError(error) {
  if (error instanceof ApiError) {
    if (error.status === 401) return // main.js handles expired sessions.
    if (error.kind === 'forbidden') return router.replace('/login')
    message.value = error.message
    errors.value = error.errors
  } else {
    message.value = 'Không thể tải danh sách thể loại. Vui lòng thử lại.'
  }
}

async function load() {
  request?.abort()
  const current = new AbortController()
  request = current
  loading.value = true
  loaded.value = false
  message.value = ''
  errors.value = {}
  const query = new URLSearchParams({
    q: route.query.q ?? '',
    page: route.query.page ?? '1',
    per_page: route.query.per_page ?? '10',
  })
  try {
    const { data } = await api.request('categories.php?' + query, { signal: current.signal })
    if (current.signal.aborted) return
    // Deleting the final row of a page, or a concurrent deletion, can shrink
    // the result set. Keep the URL on an existing page without losing filters.
    if (Number(query.get('page')) > data.pagination.total_pages) {
      await router.replace({ name: 'admin-categories', query: {
        ...route.query, page: String(data.pagination.total_pages),
      } })
      return
    }
    items.value = data.items
    pagination.value = data.pagination
    loaded.value = true
  } catch (error) {
    if (!current.signal.aborted) handleError(error)
  } finally {
    if (request === current) loading.value = false
  }
}

function search() {
  notice.value = ''
  const query = { q: keyword.value.trim(), page: '1', per_page: String(pagination.value.per_page) }
  if (route.query.q === query.q && route.query.page === query.page && route.query.per_page === query.per_page) {
    load()
  } else {
    router.push({ name: 'admin-categories', query })
  }
}

function changePage(page) {
  notice.value = ''
  router.push({ name: 'admin-categories', query: { ...route.query, page: String(page) } })
}

function changePageSize(event) {
  notice.value = ''
  router.push({ name: 'admin-categories', query: {
    ...route.query, page: '1', per_page: event.target.value,
  } })
}

async function remove(item) {
  if (busy.value || !window.confirm(`Bạn có chắc chắn muốn xóa thể loại ${item.code} — ${item.name}?`)) return
  deleting.value = item.id
  notice.value = ''
  message.value = ''
  errors.value = {}
  try {
    const result = await api.request('categories.php?action=delete', { method: 'POST', body: { id: item.id } })
    if (disposed) return
    notice.value = result.message
    await load()
  } catch (error) {
    if (!disposed) handleError(error)
  } finally {
    deleting.value = null
  }
}

watch(() => route.fullPath, () => {
  keyword.value = typeof route.query.q === 'string' ? route.query.q : ''
  load()
}, { immediate: true })
onUnmounted(() => {
  disposed = true
  request?.abort()
})
</script>

<template>
  <section class="categories" aria-labelledby="categories-title" :aria-busy="busy">
    <div class="heading">
      <h1 id="categories-title">THỂ LOẠI &gt; TÌM KIẾM</h1>
      <RouterLink to="/admin">Trở về trang chủ</RouterLink>
      <RouterLink v-if="router.hasRoute('admin-category-create')" :to="{ name: 'admin-category-create' }">Thêm mới</RouterLink>
    </div>
    <form @submit.prevent="search">
      <label for="category-keyword">Từ khóa</label>
      <input id="category-keyword" v-model="keyword" name="q" type="search" maxlength="100" :disabled="busy">
      <button :disabled="busy">Tìm kiếm</button>
    </form>
    <p v-if="message" role="alert">{{ message }}</p>
    <dl v-if="Object.keys(errors).length" class="errors">
      <template v-for="(error, field) in errors" :key="field">
        <dt>{{ field }}</dt><dd>{{ error }}</dd>
      </template>
    </dl>
    <p v-if="notice" role="status">{{ notice }}</p>
    <p v-if="loading" role="status">Đang tải danh sách…</p>
    <template v-if="!loading && loaded">
      <p class="count">Số thể loại tìm thấy: {{ pagination.total }}</p>
      <div class="table-scroll">
        <table>
          <caption class="sr-only">Kết quả tìm kiếm thể loại</caption>
          <thead><tr><th>STT</th><th>Mã</th><th>Tên thể loại</th><th>Thứ tự</th><th>Số đầu sách</th><th>Thao tác</th></tr></thead>
          <tbody>
            <tr v-for="(item, index) in items" :key="item.id">
              <td>{{ (pagination.page - 1) * pagination.per_page + index + 1 }}</td>
              <td>{{ item.code }}</td><td>{{ item.name }}</td><td>{{ item.sort_order }}</td><td>{{ item.book_count }}</td>
              <td class="actions">
                <button :disabled="busy" :aria-label="'Xóa thể loại ' + item.code" @click="remove(item)">Xóa</button>
                <RouterLink v-if="router.hasRoute('admin-category-edit')" :to="{ name: 'admin-category-edit', params: { id: item.id } }">Sửa</RouterLink>
              </td>
            </tr>
            <tr v-if="!items.length"><td colspan="6">Không tìm thấy thể loại.</td></tr>
          </tbody>
        </table>
      </div>
      <nav class="pagination" aria-label="Phân trang thể loại">
        <label>Số dòng mỗi trang
          <select :value="pagination.per_page" :disabled="busy" @change="changePageSize">
            <option :value="10">10</option><option :value="20">20</option>
          </select>
        </label>
        <span>Trang {{ pagination.page }} / {{ pagination.total_pages }}</span>
        <button :disabled="busy || pagination.page <= 1" @click="changePage(pagination.page - 1)">Trang trước</button>
        <button :disabled="busy || pagination.page >= pagination.total_pages" @click="changePage(pagination.page + 1)">Trang sau</button>
      </nav>
    </template>
  </section>
</template>

<style scoped>
.categories { margin: 1rem; padding: 1.25rem; border: 1px solid #bfe0f7; border-radius: 8px; }
h1 { font-size: 1.1rem; color: #1a5f9e; }
.heading, form, .pagination { display: flex; align-items: center; flex-wrap: wrap; gap: .75rem; margin-bottom: 1rem; }
.heading h1 { margin-right: auto; }
input { max-width: 100%; padding: .4rem; border: 1px solid #8cc4ee; }
button, select { padding: .4rem .7rem; color: #1a5f9e; border: 1px solid #8cc4ee; background: white; border-radius: 3px; }
button:enabled { cursor: pointer; }
button:disabled { opacity: .5; }
.table-scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
th { background: #2b8adb; color: white; text-align: left; white-space: nowrap; }
th, td { padding: .6rem; border-bottom: 1px solid #ddeefb; }
.actions { white-space: nowrap; }
.actions a { margin-left: .75rem; }
.pagination { margin-top: 1rem; }
.count { font-weight: bold; }
[role="alert"], .errors { color: #ad2323; }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
</style>
