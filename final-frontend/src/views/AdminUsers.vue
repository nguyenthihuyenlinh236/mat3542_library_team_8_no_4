<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../services/api.js'

const router = useRouter()
const types = { 1: 'Giáo viên', 2: 'Sinh viên' }
const statuses = ['Chưa kích hoạt', 'Hoạt động', 'Bị khóa']
const form = reactive({ type: '', status: '', q: '', reset: false })
const rows = ref([])
const pages = ref(null)
const size = ref(10)
const busy = ref(false)
const message = ref('')
let applied = {}

async function load(page) {
  const query = new URLSearchParams({ ...applied, page, per_page: size.value })
  const { data } = await api.request('users.php?' + query)
  if (!data.items.length && page > data.pagination.total_pages) {
    return load(data.pagination.total_pages)
  }
  rows.value = data.items
  pages.value = data.pagination
}

async function refresh(page, action, reader) {
  if (busy.value) return
  busy.value = true
  message.value = ''
  try {
    if (action) {
      try {
        const result = await api.request('users.php?action=' + action, {
          method: 'POST', body: { id: reader.id },
        })
        message.value = result.message
      } catch (error) {
        if (error.status === 401 || error.kind === 'forbidden') throw error
        message.value = error.message
      }
    }
    await load(page)
  } catch (error) {
    rows.value = []
    pages.value = null
    if (error.kind === 'forbidden') return router.replace('/login')
    message.value = [message.value, error.message].filter(Boolean).join(' ')
  } finally {
    busy.value = false
  }
}

function search() {
  applied = { type: form.type, status: form.status, q: form.q.trim() }
  if (form.reset) applied.reset_requested = 1
  refresh(1)
}

function confirmAction(action, reader) {
  const prompts = {
    lock: 'Bạn có chắc chắn muốn khóa tài khoản ' + reader.email + '?',
    unlock: 'Mở khóa tài khoản ' + reader.email + '?',
    delete: 'Bạn có chắc chắn muốn xóa tài khoản ' + reader.email + '?',
    reset: 'Cấp lại mật khẩu cho ' + reader.email + '? Mật khẩu mới sẽ được gửi qua email.',
  }
  if (window.confirm(prompts[action])) refresh(pages.value.page, action, reader)
}

onMounted(search)
</script>

<template>
  <main :aria-busy="busy">
    <RouterLink to="/admin">Trở về trang chủ</RouterLink>
    <h1>NGƯỜI DÙNG &gt; TÌM KIẾM</h1>
    <form @submit.prevent="search">
      <fieldset :disabled="busy">
        <label>Phân loại
          <select v-model="form.type">
            <option value="">Tất cả</option>
            <option v-for="(label, id) in types" :key="id" :value="id">{{ label }}</option>
          </select>
        </label>
        <label>Trạng thái
          <select v-model="form.status">
            <option value="">Tất cả</option>
            <option v-for="(label, id) in statuses" :key="id" :value="String(id)">{{ label }}</option>
          </select>
        </label>
        <label>Từ khóa <input v-model="form.q" type="search" maxlength="100"></label>
        <label><input v-model="form.reset" type="checkbox"> Yêu cầu reset</label>
        <button>Tìm kiếm</button>
      </fieldset>
    </form>
    <p role="status">{{ busy ? 'Đang xử lý…' : message }}</p>
    <template v-if="pages">
      <p>Số người dùng tìm thấy: {{ pages.total }}</p>
      <div class="scroll">
        <table>
          <thead><tr>
            <th>STT</th><th>Mã</th><th>Tên người dùng</th><th>Email</th>
            <th>Phân loại</th><th>Trạng thái</th><th>Thao tác</th>
          </tr></thead>
          <tbody>
            <tr v-for="(reader, index) in rows" :key="reader.id">
              <td>{{ (pages.page - 1) * pages.per_page + index + 1 }}</td>
              <td>{{ reader.user_code || '(chưa cấp)' }}</td>
              <td>{{ reader.name }}</td><td>{{ reader.email }}</td>
              <td>{{ types[reader.type] }}</td><td>{{ statuses[reader.status] }}</td>
              <td>
                <RouterLink v-if="router.hasRoute('admin-user-edit')"
                  :to="{ name: 'admin-user-edit', params: { id: reader.id } }">Sửa</RouterLink>
                <button v-if="reader.reset_requested" :disabled="busy || reader.status !== 1"
                  @click="confirmAction('reset', reader)">Reset mật khẩu</button>
                <button v-if="reader.status === 1" :disabled="busy" @click="confirmAction('lock', reader)">Khóa</button>
                <button v-if="reader.status === 2" :disabled="busy" @click="confirmAction('unlock', reader)">Mở khóa</button>
                <button :disabled="busy" @click="confirmAction('delete', reader)">Xóa</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <nav aria-label="Phân trang">
        <label>Số dòng
          <select v-model="size" :disabled="busy" @change="refresh(1)">
            <option :value="10">10</option><option :value="20">20</option>
          </select>
        </label>
        <button :disabled="busy || pages.page === 1" @click="refresh(pages.page - 1)">Trang trước</button>
        {{ pages.page }} / {{ pages.total_pages }}
        <button :disabled="busy || pages.page >= pages.total_pages" @click="refresh(pages.page + 1)">Trang sau</button>
      </nav>
    </template>
  </main>
</template>

<style scoped>
main { max-width: 78rem; margin: 1.5rem auto; padding: 1rem; }
h1 { color: #1a5f9e; font-size: 1.25rem; }
fieldset, nav { display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; border: 0; padding: 1rem; background: #eef6ff; }
button, select, input { font: inherit; padding: .4rem; }
button { color: #164d81; border: 1px solid #86b4dc; background: white; margin: .2rem; cursor: pointer; }
button:disabled { opacity: .55; cursor: default; }
.scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
th, td { text-align: left; padding: .6rem; border: 1px solid #bfd7ed; }
th { background: #e1f1ff; }
td { overflow-wrap: anywhere; min-width: 5rem; }
td:last-child { min-width: 11rem; }
</style>
