<template>
  <Header required-role="admin">
    <section class="history-page">
      <h1>Lịch sử mượn</h1>

      <form class="history-filters" @submit.prevent="loadSummary">
        <label>
          Sách (tên / ISBN)
          <input v-model.trim="filters.book_q" type="search" maxlength="100" />
        </label>
        <label>
          Bạn đọc (mã / tên)
          <input v-model.trim="filters.user_q" type="search" maxlength="100" />
        </label>
        <label>
          Từ ngày
          <input v-model="filters.borrowed_from" type="date" required />
        </label>
        <label>
          Đến ngày
          <input v-model="filters.borrowed_to" type="date" required />
        </label>
        <button type="submit" :disabled="loading">Tìm kiếm</button>
      </form>

      <label class="history-group">
        Hiển thị
        <select v-model="groupBy" @change="loadSummary">
          <option value="book">Theo sách</option>
          <option value="user">Theo bạn đọc</option>
        </select>
      </label>

      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <p v-if="loading">Đang tải...</p>
      <template v-else-if="summaryLoaded">
        <p>Số kết quả: {{ resultCount }}</p>
        <p v-if="items.length === 0">Không có kết quả.</p>

        <table v-else>
          <thead>
            <tr v-if="appliedGroupBy === 'book'">
              <th>Tên sách</th><th>Thể loại</th><th>Số lượt mượn</th><th>Đang mượn</th>
              <th>Trả muộn</th><th>Lần mượn gần nhất</th><th></th>
            </tr>
            <tr v-else>
              <th>Mã - tên</th><th>Loại</th><th>Số lượt mượn</th><th>Đang mượn</th>
              <th>Trả muộn</th><th>Lần mượn gần nhất</th><th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in items" :key="item.id">
              <template v-if="appliedGroupBy === 'book'">
                <td>{{ item.name }}</td>
                <td>{{ item.category_name }}</td>
                <td>{{ item.loan_count }}</td>
                <td>{{ item.open_count }}</td>
                <td>{{ item.late_count }}</td>
                <td>{{ item.last_borrowed }}</td>
                <td><button type="button" @click="openDetail('book', item)">Chi tiết</button></td>
              </template>
              <template v-else>
                <td>{{ item.user_code || '-' }} - {{ item.name }}</td>
                <td>{{ item.type === 1 ? 'Giáo viên' : 'Sinh viên' }}</td>
                <td>{{ item.loan_count }}</td>
                <td>{{ item.open_count }}</td>
                <td>{{ item.late_count }}</td>
                <td>{{ item.last_borrowed }}</td>
                <td><button type="button" @click="openDetail('user', item)">Chi tiết</button></td>
              </template>
            </tr>
          </tbody>
        </table>
      </template>

      <div v-if="detailOpen" class="history-modal" role="dialog" aria-modal="true" aria-labelledby="detail-title"
           @click.self="closeDetail">
        <div class="history-modal-card">
          <button class="modal-close" type="button" aria-label="Đóng" @click="closeDetail">×</button>
          <h2 id="detail-title">{{ detailTitle }}</h2>
          <p v-if="detailError" class="error" role="alert">{{ detailError }}</p>
          <template v-else-if="detailLoaded">
            <p>Số phiếu: {{ detailCount }}</p>
            <p v-if="detailItems.length === 0">Không có phiếu trong khoảng lọc.</p>
            <table v-else>
              <thead>
                <tr><th>Bạn đọc / Sách</th><th>Ngày mượn</th><th>Hạn trả</th><th>Ngày trả</th><th>Gia hạn</th><th>Tình trạng</th></tr>
              </thead>
              <tbody>
                <tr v-for="row in detailItems" :key="row.id">
                  <td>{{ appliedGroupBy === 'book' ? row.user_code + ' - ' + row.user_name : row.book_name }}</td>
                  <td>{{ row.borrowed_date }}</td>
                  <td>{{ row.return_plan_date }}</td>
                  <td>{{ row.return_actual_date || '-' }}</td>
                  <td>{{ row.renew_count }}</td>
                  <td>{{ row.status }}</td>
                </tr>
              </tbody>
            </table>
          </template>
          <p v-else>Đang tải chi tiết...</p>
          <button type="button" @click="closeDetail">Đóng</button>
        </div>
      </div>
    </section>
  </Header>
</template>

<script setup>
import { onMounted, onBeforeUnmount, reactive, ref } from 'vue'
import Header from '../components/Header.vue'
import { api } from '../services/api'

const today = new Date()
const from = new Date(today)
from.setMonth(from.getMonth() - 12)
const toDate = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`

const filters = reactive({
  book_q: '',
  user_q: '',
  borrowed_from: toDate(from),
  borrowed_to: toDate(today),
})
const groupBy = ref('book')
const appliedGroupBy = ref('book')
const items = ref([])
const resultCount = ref(0)
const summaryLoaded = ref(false)
const loading = ref(false)
const error = ref('')
const detailOpen = ref(false)
const detailTitle = ref('')
const detailItems = ref([])
const detailCount = ref(0)
const detailLoaded = ref(false)
const detailError = ref('')
const appliedFilters = ref(null)
let summaryRequestId = 0
let detailRequestId = 0

function queryParams(extra = {}, queryFilters = filters, queryGroup = groupBy.value) {
  return new URLSearchParams({
    ...queryFilters,
    group_by: queryGroup,
    ...extra,
  }).toString()
}

async function loadSummary() {
  const requestId = ++summaryRequestId
  const requestFilters = { ...filters }
  const requestGroup = groupBy.value
  items.value = []
  resultCount.value = 0
  summaryLoaded.value = false
  appliedFilters.value = null
  error.value = ''
  closeDetail()

  if (requestFilters.borrowed_from > requestFilters.borrowed_to) {
    error.value = 'Từ ngày không được lớn hơn đến ngày.'
    loading.value = false
    return
  }

  loading.value = true
  try {
    const result = await api.request(`ledger_history.php?${queryParams({}, requestFilters, requestGroup)}`)
    if (requestId === summaryRequestId) {
      items.value = result.data.items
      resultCount.value = result.data.count
      appliedFilters.value = requestFilters
      appliedGroupBy.value = requestGroup
      summaryLoaded.value = true
    }
  } catch (cause) {
    if (requestId === summaryRequestId) {
      items.value = []
      resultCount.value = 0
      error.value = cause.message
    }
  } finally {
    if (requestId === summaryRequestId) {
      loading.value = false
    }
  }
}

async function openDetail(type, item) {
  if (!summaryLoaded.value || !appliedFilters.value) return
  const requestId = ++detailRequestId
  detailOpen.value = true
  detailTitle.value = type === 'book' ? item.name : `${item.user_code || '-'} - ${item.name}`
  detailItems.value = []
  detailCount.value = 0
  detailLoaded.value = false
  detailError.value = ''
  try {
    const extra = type === 'book' ? { book_id: item.id } : { user_id: item.id }
    const result = await api.request(
      `ledger_history.php?${queryParams(extra, appliedFilters.value, appliedGroupBy.value)}`
    )
    if (requestId === detailRequestId) {
      detailItems.value = result.data.items
      detailCount.value = result.data.count
      detailLoaded.value = true
    }
  } catch (cause) {
    if (requestId === detailRequestId) {
      detailError.value = cause.message
    }
  }
}

function closeDetail() {
  ++detailRequestId
  detailOpen.value = false
}

function handleEscape(event) {
  if (event.key === 'Escape') closeDetail()
}

onMounted(() => {
  document.addEventListener('keydown', handleEscape)
  loadSummary()
})
onBeforeUnmount(() => document.removeEventListener('keydown', handleEscape))
</script>

<style scoped>
.history-page { max-width: 1100px; margin: 2rem auto; padding: 0 1rem; }
.history-filters { display: grid; grid-template-columns: repeat(4, minmax(150px, 1fr)) auto; gap: 1rem; align-items: end; }
.history-filters label { display: grid; gap: .35rem; }
.history-group { display: block; margin: 1rem 0; }
.history-page table { width: 100%; border-collapse: collapse; }
.history-page th, .history-page td { border: 1px solid #b9c6d2; padding: .5rem; text-align: left; }
.error { color: #b00020; }
.history-modal { position: fixed; inset: 0; z-index: 20; display: grid; place-items: center; background: rgba(0,0,0,.45); }
.history-modal-card { width: min(960px, calc(100% - 2rem)); max-height: 80vh; overflow: auto; background: #fff; padding: 1.25rem; position: relative; }
.modal-close { position: absolute; right: 1rem; top: .75rem; }
@media (max-width: 800px) {
  .history-filters { grid-template-columns: 1fr; }
  .history-page table { display: block; overflow-x: auto; }
}
</style>
