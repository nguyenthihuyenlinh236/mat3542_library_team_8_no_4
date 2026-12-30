<script setup>
import { ref, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import { api } from '../services/api'

const items = ref([])
const pagination = ref({ page: 1, per_page: 10, total: 0, total_pages: 1 })
const bookQ = ref('')
const userQ = ref('')
const showBorrowed = ref(true)
const showOverdue = ref(true)
const showReturned = ref(false)
const overdueBand = ref('')
const borrowedFrom = ref('')
const borrowedTo = ref('')
const perPage = ref(10)
const loading = ref(false)
const busyId = ref(null)
const errorMsg = ref('')
const successMsg = ref('')
const confirmModal = ref(null) // { row, action }
let loadSeq = 0

const statusLabels = {
  borrowed: 'Đang mượn',
  overdue: 'Quá hạn',
  returned_on_time: 'Đã trả đúng hạn',
  returned_late: 'Đã trả muộn',
}

async function loadLedger(page = 1) {
  const seq = ++loadSeq
  loading.value = true
  errorMsg.value = ''
  try {
    const params = new URLSearchParams()
    params.set('page', String(page))
    params.set('per_page', String(perPage.value))
    if (bookQ.value.trim()) params.set('book_q', bookQ.value.trim())
    if (userQ.value.trim()) params.set('user_q', userQ.value.trim())
    const selectedStatuses = []
    if (showBorrowed.value) selectedStatuses.push('borrowed')
    if (showOverdue.value) selectedStatuses.push('overdue')
    if (showReturned.value) {
      selectedStatuses.push('returned_on_time', 'returned_late')
    }
    if (selectedStatuses.length) params.set('status', selectedStatuses.join(','))
    if (overdueBand.value) params.set('overdue_band', overdueBand.value)
    if (borrowedFrom.value) params.set('borrowed_from', borrowedFrom.value)
    if (borrowedTo.value) params.set('borrowed_to', borrowedTo.value)

    const res = await api.request(`ledger.php?${params.toString()}`)
    if (seq !== loadSeq) return
    const loadedItems = res.data?.items || []
    const loadedPage = res.data?.pagination || { page: 1, per_page: perPage.value, total: 0, total_pages: 1 }
    if (loadedItems.length === 0 && loadedPage.page > 1) {
      await loadLedger(loadedPage.page - 1)
      return
    }
    items.value = loadedItems
    pagination.value = loadedPage
  } catch (e) {
    if (seq !== loadSeq) return
    errorMsg.value = e.message || 'Không thể tải sổ cái.'
  } finally {
    if (seq === loadSeq) {
      loading.value = false
    }
  }
}

function openConfirm(row, action) {
  if (busyId.value !== null) return
  confirmModal.value = { row, action }
}

function closeConfirm() {
  if (busyId.value !== null) return
  confirmModal.value = null
}

async function submitConfirm() {
  if (!confirmModal.value || busyId.value !== null) return
  const { row, action } = confirmModal.value
  busyId.value = row.id
  errorMsg.value = ''
  successMsg.value = ''
  try {
    await api.request(`ledger.php?action=${action}`, { method: 'POST', body: { id: row.id } })
    successMsg.value = action === 'return' ? `Đã nhận trả phiếu #${row.id}.` : `Đã gia hạn phiếu #${row.id}.`
    confirmModal.value = null
    await loadLedger(pagination.value.page)
  } catch (e) {
    errorMsg.value = e.message || 'Thao tác thất bại.'
    confirmModal.value = null
  } finally {
    busyId.value = null
  }
}

onMounted(() => loadLedger(1))
</script>

<template>
  <section class="ledger-page">
    <div class="page-head">
      <h1>Sổ cái mượn / trả</h1>
      <RouterLink to="/admin/lend" class="btn-link">Mượn sách</RouterLink>
    </div>

    <p v-if="errorMsg" class="error-banner">{{ errorMsg }}</p>
    <p v-if="successMsg" class="success-banner">{{ successMsg }}</p>

    <form class="filters" @submit.prevent="loadLedger(1)">
      <input v-model="bookQ" type="text" placeholder="Tên sách hoặc ISBN" />
      <input v-model="userQ" type="text" placeholder="Mã, tên hoặc email bạn đọc" />
      <select v-model="overdueBand">
        <option value="">Tất cả nhóm quá hạn</option>
        <option value="1-3">Quá hạn 1–3 ngày</option>
        <option value="4-7">Quá hạn 4–7 ngày</option>
        <option value="8-14">Quá hạn 8–14 ngày</option>
        <option value=">14">Quá hạn &gt;14 ngày</option>
      </select>
      <input v-model="borrowedFrom" type="date" aria-label="Từ ngày" />
      <input v-model="borrowedTo" type="date" aria-label="Đến ngày" />
      <select v-model.number="perPage">
        <option :value="10">10 / trang</option>
        <option :value="20">20 / trang</option>
      </select>
      <button type="submit" :disabled="loading">Lọc</button>
    </form>

    <div class="status-checks">
      <label><input v-model="showBorrowed" type="checkbox" /> Đang mượn</label>
      <label><input v-model="showOverdue" type="checkbox" /> Quá hạn</label>
      <label><input v-model="showReturned" type="checkbox" /> Đã trả</label>
    </div>

    <table class="ledger-table">
      <thead>
        <tr>
          <th>#</th>
          <th>Sách (ISBN)</th>
          <th>Bạn đọc</th>
          <th>Ngày mượn</th>
          <th>Hạn trả</th>
          <th>Ngày trả</th>
          <th>Gia hạn</th>
          <th>Trạng thái</th>
          <th>Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in items" :key="row.id">
          <td>{{ row.id }}</td>
          <td>{{ row.book.name }} <small v-if="row.book.isbn">({{ row.book.isbn }})</small></td>
          <td>{{ row.user.user_code || '-' }} — {{ row.user.name }}</td>
          <td>{{ row.borrowed_date }}</td>
          <td>{{ row.return_plan_date }}</td>
          <td>{{ row.return_actual_date || '-' }}</td>
          <td>{{ row.renew_count }}</td>
          <td>
            <span :class="'status-badge status-' + row.status">
              {{ statusLabels[row.status] || row.status }}
              <span v-if="row.overdue_days > 0">(quá {{ row.overdue_days }} ngày)</span>
              <span v-else-if="row.late_days > 0">(muộn {{ row.late_days }} ngày)</span>
            </span>
          </td>
          <td>
            <button v-if="row.allowed_actions.can_return" type="button" :disabled="busyId === row.id" @click="openConfirm(row, 'return')">Trả</button>
            <button v-if="row.allowed_actions.can_renew" type="button" :disabled="busyId === row.id" @click="openConfirm(row, 'renew')">Gia hạn</button>
          </td>
        </tr>
        <tr v-if="!loading && items.length === 0">
          <td colspan="9">Không có phiếu phù hợp.</td>
        </tr>
      </tbody>
    </table>

    <div class="pager">
      <button type="button" :disabled="pagination.page <= 1 || loading" @click="loadLedger(pagination.page - 1)">Trước</button>
      <span>Trang {{ pagination.page }} / {{ pagination.total_pages }} ({{ pagination.total }} phiếu)</span>
      <button type="button" :disabled="pagination.page >= pagination.total_pages || loading" @click="loadLedger(pagination.page + 1)">Sau</button>
    </div>

    <div v-if="confirmModal" class="modal-backdrop">
      <div class="modal-box">
        <h2>{{ confirmModal.action === 'return' ? 'Xác nhận nhận trả sách' : 'Xác nhận gia hạn' }}</h2>
        <p><strong>Bạn đọc:</strong> {{ confirmModal.row.user.user_code || '-' }} — {{ confirmModal.row.user.name }}</p>
        <p><strong>Sách:</strong> {{ confirmModal.row.book.name }}</p>
        <template v-if="confirmModal.action === 'return'">
          <p v-if="confirmModal.row.overdue_days > 0">
            <strong>Số ngày quá hạn:</strong> {{ confirmModal.row.overdue_days }} ngày
          </p>
        </template>
        <template v-else>
          <p><strong>Hạn trả hiện tại:</strong> {{ confirmModal.row.return_plan_date }}</p>
          <p><strong>Hạn trả mới:</strong> {{ confirmModal.row.new_return_plan_date }}</p>
        </template>
        <div class="modal-actions">
          <button type="button" :disabled="busyId !== null" @click="closeConfirm">Hủy</button>
          <button type="button" :disabled="busyId !== null" @click="submitConfirm">Xác nhận</button>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.status-overdue {
  color: #dc2626;
  font-weight: 600;
}
.status-returned_late {
  color: #ea580c;
  font-weight: 600;
}
</style>
