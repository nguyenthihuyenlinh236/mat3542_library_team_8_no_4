<script setup>
import { ref, onMounted } from 'vue'
import { api } from '../services/api'

const items = ref([])
const pagination = ref({ page: 1, per_page: 10, total: 0, total_pages: 1 })
const bookQ = ref('')
const userQ = ref('')
const statuses = ref(['borrowed', 'overdue'])
const overdueBand = ref('')
const borrowedFrom = ref('')
const borrowedTo = ref('')
const perPage = ref(10)
const loading = ref(false)
const busyId = ref(null)
const errorMsg = ref('')
const successMsg = ref('')

async function loadLedger(page = 1) {
  loading.value = true
  errorMsg.value = ''
  try {
    const params = new URLSearchParams()
    params.set('page', String(page))
    params.set('per_page', String(perPage.value))
    if (bookQ.value.trim()) params.set('book_q', bookQ.value.trim())
    if (userQ.value.trim()) params.set('user_q', userQ.value.trim())
    if (statuses.value.length) params.set('status', statuses.value.join(','))
    if (overdueBand.value) params.set('overdue_band', overdueBand.value)
    if (borrowedFrom.value) params.set('borrowed_from', borrowedFrom.value)
    if (borrowedTo.value) params.set('borrowed_to', borrowedTo.value)

    const res = await api.request(`ledger.php?${params.toString()}`)
    items.value = res.data?.items || []
    pagination.value = res.data?.pagination || { page: 1, per_page: perPage.value, total: 0, total_pages: 1 }
  } catch (e) {
    errorMsg.value = e.message || 'Không thể tải sổ cái.'
  } finally {
    loading.value = false
  }
}

async function handleAction(id, action) {
  if (busyId.value !== null) return
  busyId.value = id
  errorMsg.value = ''
  successMsg.value = ''
  try {
    await api.request(`ledger.php?action=${action}`, { method: 'POST', body: { id } })
    successMsg.value = action === 'return' ? `Đã nhận trả phiếu #${id}.` : `Đã gia hạn phiếu #${id}.`
    await loadLedger(pagination.value.page)
  } catch (e) {
    errorMsg.value = e.message || 'Thao tác thất bại.'
  } finally {
    busyId.value = null
  }
}

onMounted(() => loadLedger(1))
</script>

<template>
  <section class="ledger-page">
    <h1>Sổ cái mượn / trả</h1>
    <p v-if="errorMsg" class="error-banner">{{ errorMsg }}</p>
    <p v-if="successMsg" class="success-banner">{{ successMsg }}</p>

    <form class="filters" @submit.prevent="loadLedger(1)">
      <input v-model="bookQ" type="text" placeholder="Tên sách hoặc ISBN" />
      <input v-model="userQ" type="text" placeholder="Mã hoặc tên bạn đọc" />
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
      <label><input v-model="statuses" type="checkbox" value="borrowed" /> Đang mượn</label>
      <label><input v-model="statuses" type="checkbox" value="overdue" /> Quá hạn</label>
      <label><input v-model="statuses" type="checkbox" value="returned_on_time" /> Đã trả đúng hạn</label>
      <label><input v-model="statuses" type="checkbox" value="returned_late" /> Đã trả muộn</label>
    </div>

    <table class="ledger-table">
      <thead>
        <tr>
          <th>#</th>
          <th>Sách</th>
          <th>Bạn đọc</th>
          <th>Ngày mượn</th>
          <th>Hạn trả</th>
          <th>Ngày trả</th>
          <th>Trạng thái</th>
          <th>Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in items" :key="row.id">
          <td>{{ row.id }}</td>
          <td>{{ row.book.name }}</td>
          <td>{{ row.user.user_code || '-' }} — {{ row.user.name }}</td>
          <td>{{ row.borrowed_date }}</td>
          <td>{{ row.return_plan_date }}</td>
          <td>{{ row.return_actual_date || '-' }}</td>
          <td>{{ row.status }} <span v-if="row.overdue_days > 0">({{ row.overdue_days }}d)</span></td>
          <td>
            <button v-if="row.allowed_actions.can_return" type="button" :disabled="busyId === row.id" @click="handleAction(row.id, 'return')">Trả</button>
            <button v-if="row.allowed_actions.can_renew" type="button" :disabled="busyId === row.id" @click="handleAction(row.id, 'renew')">Gia hạn</button>
          </td>
        </tr>
        <tr v-if="!loading && items.length === 0">
          <td colspan="8">Không có phiếu phù hợp.</td>
        </tr>
      </tbody>
    </table>

    <div class="pager">
      <button type="button" :disabled="pagination.page <= 1 || loading" @click="loadLedger(pagination.page - 1)">Trước</button>
      <span>Trang {{ pagination.page }} / {{ pagination.total_pages }} ({{ pagination.total }} phiếu)</span>
      <button type="button" :disabled="pagination.page >= pagination.total_pages || loading" @click="loadLedger(pagination.page + 1)">Sau</button>
    </div>
  </section>
</template>
