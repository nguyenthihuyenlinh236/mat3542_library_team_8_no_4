<script setup>
import { ref, computed } from 'vue'
import { api } from '../services/api'

const step = ref(1) // 1: input, 2: confirm, 3: done
const readerQuery = ref('')
const bookQuery = ref('')
const readers = ref([])
const books = ref([])
const selectedReader = ref(null)
const selectedBook = ref(null)
const readerSummary = ref(null)

const returnPlanDate = ref('')
const description = ref('')
const errors = ref({})
const generalError = ref('')
const busy = ref(false)
const createdResult = ref(null)
const validatedSnapshot = ref(null)
let summarySeq = 0

const maxReturnDate = computed(() => readerSummary.value?.max_return_plan_date || '')
const borrowedDate = computed(() => readerSummary.value?.borrowed_date || '')

async function searchReaders() {
  generalError.value = ''
  try {
    const qs = new URLSearchParams({ action: 'readers', q: readerQuery.value }).toString()
    const res = await api.request(`lend.php?${qs}`)
    readers.value = res.data?.items || []
  } catch (e) {
    generalError.value = e.message || 'Không thể tìm bạn đọc.'
  }
}

async function selectReader(r) {
  if (busy.value) return
  const seq = ++summarySeq
  selectedReader.value = r
  readerSummary.value = null
  validatedSnapshot.value = null
  errors.value = {}
  generalError.value = ''
  try {
    const res = await api.request(`lend.php?action=reader_summary&id=${encodeURIComponent(r.id)}`)
    if (seq !== summarySeq) return
    readerSummary.value = res.data || null
    if (readerSummary.value?.max_return_plan_date) {
      returnPlanDate.value = readerSummary.value.max_return_plan_date
    }
  } catch (e) {
    if (seq !== summarySeq) return
    readerSummary.value = null
    generalError.value = e.message || 'Không thể tải quy định bạn đọc.'
  }
}

async function searchBooks() {
  generalError.value = ''
  try {
    const qs = new URLSearchParams({ action: 'books', q: bookQuery.value }).toString()
    const res = await api.request(`lend.php?${qs}`)
    books.value = res.data?.items || []
  } catch (e) {
    generalError.value = e.message || 'Không thể tìm sách.'
  }
}

async function validateLend() {
  if (busy.value) return
  busy.value = true
  errors.value = {}
  generalError.value = ''
  try {
    const res = await api.request('lend.php?action=validate', {
      method: 'POST',
      body: {
        user_id: selectedReader.value?.id || 0,
        book_id: selectedBook.value?.id || 0,
        return_plan_date: returnPlanDate.value,
        description: description.value,
      },
    })
    validatedSnapshot.value = res.data || null
    step.value = 2
  } catch (e) {
    errors.value = e.errors || {}
    generalError.value = e.message || 'Dữ liệu chưa hợp lệ.'
  } finally {
    busy.value = false
  }
}

async function confirmLend() {
  if (busy.value) return
  const snap = validatedSnapshot.value
  if (!snap?.user?.id || !snap?.book?.id || !snap?.return_plan_date) {
    generalError.value = 'Thiếu dữ liệu xác nhận từ server.'
    step.value = 1
    return
  }
  busy.value = true
  errors.value = {}
  generalError.value = ''
  try {
    const res = await api.request('lend.php?action=create', {
      method: 'POST',
      body: {
        user_id: snap.user.id,
        book_id: snap.book.id,
        return_plan_date: snap.return_plan_date,
        description: snap.description ?? '',
      },
    })
    createdResult.value = res.data || null
    step.value = 3
  } catch (e) {
    errors.value = e.errors || {}
    generalError.value = e.message || 'Không thể tạo phiếu mượn.'
    step.value = 1
  } finally {
    busy.value = false
  }
}

function resetForm() {
  step.value = 1
  selectedReader.value = null
  selectedBook.value = null
  readerSummary.value = null
  returnPlanDate.value = ''
  description.value = ''
  errors.value = {}
  generalError.value = ''
  createdResult.value = null
  validatedSnapshot.value = null
}
</script>

<template>
  <section class="lend-page">
    <h1>Mượn sách tại quầy</h1>
    <p v-if="generalError" class="error-banner">{{ generalError }}</p>

    <div v-if="step === 1" class="lend-form">
      <div class="field-group">
        <label>Tìm bạn đọc hoạt động</label>
        <div class="search-row">
          <input v-model="readerQuery" type="text" :disabled="busy" placeholder="Mã bạn đọc, tên hoặc email" @keyup.enter="searchReaders" />
          <button type="button" :disabled="busy" @click="searchReaders">Tìm bạn đọc</button>
        </div>
        <p v-if="errors.user_id" class="field-error">{{ errors.user_id }}</p>
        <ul v-if="readers.length" class="pick-list">
          <li v-for="r in readers" :key="r.id">
            <button type="button" :disabled="busy" :class="{ active: selectedReader?.id === r.id }" @click="selectReader(r)">
              {{ r.user_code || 'Chưa có mã' }} — {{ r.name }} ({{ r.type === 1 ? 'Giáo viên' : 'Sinh viên' }})
            </button>
          </li>
        </ul>
      </div>

      <div v-if="readerSummary" class="rule-box">
        <p><strong>Quy định:</strong> tối đa {{ readerSummary.rule.max_books }} cuốn / {{ readerSummary.rule.loan_days }} ngày</p>
        <p><strong>Đang mượn:</strong> {{ readerSummary.open_count }} | <strong>Quá hạn:</strong> {{ readerSummary.overdue_count }}</p>
        <p><strong>Ngày mượn (server):</strong> {{ borrowedDate }} | <strong>Hạn tối đa:</strong> {{ maxReturnDate }}</p>
      </div>

      <div class="field-group">
        <label>Tìm sách còn trong kho</label>
        <div class="search-row">
          <input v-model="bookQuery" type="text" :disabled="busy" placeholder="Tên sách, tác giả hoặc ISBN" @keyup.enter="searchBooks" />
          <button type="button" :disabled="busy" @click="searchBooks">Tìm sách</button>
        </div>
        <p v-if="errors.book_id" class="field-error">{{ errors.book_id }}</p>
        <ul v-if="books.length" class="pick-list">
          <li v-for="b in books" :key="b.id">
            <button type="button" :disabled="busy" :class="{ active: selectedBook?.id === b.id }" @click="selectedBook = b">
              {{ b.name }} — {{ b.author }} ({{ b.isbn || 'Không ISBN' }}, kệ {{ b.shelf }}) — Còn {{ b.available_quantity }}
            </button>
          </li>
        </ul>
      </div>

      <div class="field-group">
        <label>Hạn trả dự kiến</label>
        <input v-model="returnPlanDate" type="date" :disabled="busy" :min="borrowedDate" :max="maxReturnDate" />
        <p v-if="errors.return_plan_date" class="field-error">{{ errors.return_plan_date }}</p>
      </div>

      <div class="field-group">
        <label>Ghi chú (tối đa 500 ký tự)</label>
        <textarea v-model="description" rows="3" :disabled="busy" maxlength="500" />
        <p v-if="errors.description" class="field-error">{{ errors.description }}</p>
      </div>

      <button type="button" :disabled="busy" @click="validateLend">Kiểm tra &amp; Xác nhận</button>
    </div>

    <div v-else-if="step === 2" class="lend-confirm">
      <h2>Xác nhận phiếu mượn</h2>
      <p><strong>Bạn đọc:</strong> {{ validatedSnapshot?.user?.name }} ({{ validatedSnapshot?.user?.user_code }})</p>
      <p><strong>Sách:</strong> {{ validatedSnapshot?.book?.name }} (kệ {{ validatedSnapshot?.book?.shelf || '-' }})</p>
      <p><strong>Ngày mượn:</strong> {{ validatedSnapshot?.borrowed_date }} | <strong>Hạn trả:</strong> {{ validatedSnapshot?.return_plan_date }}</p>
      <p><strong>Ghi chú:</strong> {{ validatedSnapshot?.description || '(Không có)' }}</p>
      <div class="actions">
        <button type="button" :disabled="busy" @click="step = 1">Quay lại sửa</button>
        <button type="button" :disabled="busy" @click="confirmLend">Lưu phiếu mượn</button>
      </div>
    </div>

    <div v-else class="lend-done">
      <h2>Đã tạo phiếu mượn thành công</h2>
      <p>Mã phiếu: #{{ createdResult?.transaction_id }}</p>
      <p>Ngày mượn: {{ createdResult?.borrowed_date }} — Hạn trả: {{ createdResult?.return_plan_date }}</p>
      <button type="button" @click="resetForm">Tạo phiếu mượn mới</button>
    </div>
  </section>
</template>
