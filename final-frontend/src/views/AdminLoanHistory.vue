<template>
  <Header required-role="admin">
    <section class="history-page">
      <template v-if="isDetailRoute">
        <RouterLink :to="summaryLocation">← Quay lại lịch sử mượn</RouterLink>
        <h1>{{ detailTitle }}</h1>
        <p>Hiển thị: {{ appliedGroupBy === 'book' ? 'Theo sách' : 'Theo bạn đọc' }}</p>
        <p>Bộ lọc đã áp dụng: {{ appliedFilterSummary }}</p>
        <p v-if="detailError" class="error" role="alert">{{ detailError }}</p>
        <p v-else-if="detailLoading">Đang tải chi tiết...</p>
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
      </template>
      <template v-else>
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
      </template>
    </section>
  </Header>
</template>

<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Header from '../components/Header.vue'
import { api } from '../services/api'

const route = useRoute()
const router = useRouter()
const defaultFilters = {
  book_q: '',
  user_q: '',
  borrowed_from: '',
  borrowed_to: '',
}

const filters = reactive({ ...defaultFilters })
const groupBy = ref('book')
const appliedGroupBy = ref('book')
const items = ref([])
const resultCount = ref(0)
const summaryLoaded = ref(false)
const loading = ref(false)
const error = ref('')
const detailItems = ref([])
const detailCount = ref(0)
const detailLoaded = ref(false)
const detailLoading = ref(false)
const detailError = ref('')
const appliedFilters = ref(null)
let summaryRequestId = 0
let detailRequestId = 0

const isDetailRoute = computed(() => (
  route.name === 'admin-loan-history-book-detail' || route.name === 'admin-loan-history-user-detail'
))
const detailTitle = computed(() => route.name === 'admin-loan-history-book-detail'
  ? `Chi tiết lịch sử theo sách #${route.params.bookId}`
  : `Chi tiết lịch sử theo bạn đọc #${route.params.userId}`)
const appliedFilterSummary = computed(() => [
  `Sách: ${appliedFilters.value?.book_q || 'Tất cả'}`,
  `Bạn đọc: ${appliedFilters.value?.user_q || 'Tất cả'}`,
  `Ngày mượn: ${appliedFilters.value?.borrowed_from || '-'} – ${appliedFilters.value?.borrowed_to || '-'}`,
].join(' · '))
const summaryLocation = computed(() => ({
  name: 'admin-loan-history',
  query: routeQuery(appliedFilters.value || readRouteFilters(), readRouteGroup()),
}))

function queryString(value, fallback) {
  return typeof value === 'string' ? value : fallback
}

function readRouteFilters() {
  return {
    book_q: queryString(route.query.book_q, defaultFilters.book_q),
    user_q: queryString(route.query.user_q, defaultFilters.user_q),
    borrowed_from: queryString(route.query.borrowed_from, defaultFilters.borrowed_from),
    borrowed_to: queryString(route.query.borrowed_to, defaultFilters.borrowed_to),
  }
}

function readRouteGroup() {
  if (route.name === 'admin-loan-history-user-detail') return 'user'
  if (route.name === 'admin-loan-history-book-detail') return 'book'
  return queryString(route.query.group_by, 'book')
}

function routeQuery(queryFilters, queryGroup) {
  return { ...queryFilters, group_by: queryGroup }
}

function apiQuery(extra, queryFilters, queryGroup) {
  return new URLSearchParams({
    ...queryFilters,
    group_by: queryGroup,
    ...extra,
  }).toString()
}

function clearSummary() {
  ++summaryRequestId
  items.value = []
  resultCount.value = 0
  summaryLoaded.value = false
  loading.value = false
  error.value = ''
}

function clearDetail() {
  ++detailRequestId
  detailItems.value = []
  detailCount.value = 0
  detailLoaded.value = false
  detailLoading.value = false
  detailError.value = ''
}

async function loadSummaryFromRoute(requestFilters, requestGroup) {
  const requestId = ++summaryRequestId
  items.value = []
  resultCount.value = 0
  summaryLoaded.value = false
  error.value = ''

  if (requestFilters.borrowed_from && requestFilters.borrowed_to && requestFilters.borrowed_from > requestFilters.borrowed_to) {
    error.value = 'Từ ngày không được lớn hơn đến ngày.'
    loading.value = false
    return
  }

  loading.value = true
  try {
    const result = await api.request(`ledger_history.php?${apiQuery({}, requestFilters, requestGroup)}`)
    if (requestId === summaryRequestId) {
      items.value = result.data.items
      resultCount.value = result.data.count
      const resolvedFrom = result.data.borrowed_from || requestFilters.borrowed_from
      const resolvedTo = result.data.borrowed_to || requestFilters.borrowed_to
      if (!filters.borrowed_from && resolvedFrom) filters.borrowed_from = resolvedFrom
      if (!filters.borrowed_to && resolvedTo) filters.borrowed_to = resolvedTo
      appliedFilters.value = { ...requestFilters, borrowed_from: resolvedFrom, borrowed_to: resolvedTo }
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

async function loadDetailFromRoute(requestFilters, requestGroup) {
  const requestId = ++detailRequestId
  const isBook = route.name === 'admin-loan-history-book-detail'
  const id = Number(isBook ? route.params.bookId : route.params.userId)
  if (!Number.isSafeInteger(id) || id < 1) {
    detailError.value = 'Mã chi tiết không hợp lệ.'
    return
  }

  detailLoading.value = true
  try {
    const extra = isBook ? { book_id: id } : { user_id: id }
    const result = await api.request(
      `ledger_history.php?${apiQuery(extra, requestFilters, requestGroup)}`
    )
    if (requestId === detailRequestId) {
      detailItems.value = result.data.items
      detailCount.value = result.data.count
      const resolvedFrom = result.data.borrowed_from || requestFilters.borrowed_from
      const resolvedTo = result.data.borrowed_to || requestFilters.borrowed_to
      if (!filters.borrowed_from && resolvedFrom) filters.borrowed_from = resolvedFrom
      if (!filters.borrowed_to && resolvedTo) filters.borrowed_to = resolvedTo
      appliedFilters.value = { ...requestFilters, borrowed_from: resolvedFrom, borrowed_to: resolvedTo }
      detailLoaded.value = true
    }
  } catch (cause) {
    if (requestId === detailRequestId) {
      detailError.value = cause.message
    }
  } finally {
    if (requestId === detailRequestId) {
      detailLoading.value = false
    }
  }
}

async function syncRoute() {
  const requestFilters = readRouteFilters()
  const requestGroup = readRouteGroup()
  if (!['book', 'user'].includes(requestGroup)) {
    clearSummary()
    clearDetail()
    if (isDetailRoute.value) {
      detailError.value = 'Kiểu hiển thị trong URL không hợp lệ.'
    } else {
      error.value = 'Kiểu hiển thị trong URL không hợp lệ.'
    }
    return
  }

  const routeTarget = {
    name: route.name,
    params: route.params,
    query: routeQuery(requestFilters, requestGroup),
  }
  if (router.resolve(routeTarget).fullPath !== route.fullPath) {
    await router.replace(routeTarget)
    return
  }

  Object.assign(filters, requestFilters)
  groupBy.value = requestGroup
  appliedFilters.value = requestFilters
  appliedGroupBy.value = requestGroup

  if (isDetailRoute.value) {
    clearSummary()
    clearDetail()
    await loadDetailFromRoute(requestFilters, requestGroup)
  } else {
    clearDetail()
    await loadSummaryFromRoute(requestFilters, requestGroup)
  }
}

function loadSummary() {
  const requestFilters = { ...filters }
  const requestGroup = groupBy.value
  if (requestFilters.borrowed_from && requestFilters.borrowed_to && requestFilters.borrowed_from > requestFilters.borrowed_to) {
    clearSummary()
    clearDetail()
    error.value = 'Từ ngày không được lớn hơn đến ngày.'
    return
  }

  const target = {
    name: 'admin-loan-history',
    query: routeQuery(requestFilters, requestGroup),
  }
  if (router.resolve(target).fullPath === route.fullPath) {
    void loadSummaryFromRoute(requestFilters, requestGroup)
  } else {
    void router.push(target)
  }
}

function openDetail(type, item) {
  if (!summaryLoaded.value || !appliedFilters.value) return
  const target = type === 'book'
    ? { name: 'admin-loan-history-book-detail', params: { bookId: item.id } }
    : { name: 'admin-loan-history-user-detail', params: { userId: item.id } }
  void router.push({
    ...target,
    query: routeQuery(appliedFilters.value, appliedGroupBy.value),
  })
}

watch(() => route.fullPath, () => {
  void syncRoute()
}, { immediate: true })

onBeforeUnmount(() => {
  ++summaryRequestId
  ++detailRequestId
})
</script>

<style scoped>
.history-page { max-width: 1100px; margin: 2rem auto; padding: 0 1rem; }
.history-filters { display: grid; grid-template-columns: repeat(4, minmax(150px, 1fr)) auto; gap: 1rem; align-items: end; }
.history-filters label { display: grid; gap: .35rem; }
.history-group { display: block; margin: 1rem 0; }
.history-page table { width: 100%; border-collapse: collapse; }
.history-page th, .history-page td { border: 1px solid #b9c6d2; padding: .5rem; text-align: left; }
.error { color: #b00020; }
@media (max-width: 800px) {
  .history-filters { grid-template-columns: 1fr; }
  .history-page table { display: block; overflow-x: auto; }
}
</style>
