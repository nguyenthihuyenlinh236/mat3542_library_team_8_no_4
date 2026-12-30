<script setup>
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import CategoryForm from '../components/CategoryForm.vue'
import { api, ApiError } from '../services/api.js'

const props = defineProps({ id: String })
const router = useRouter()
const values = ref(null)
const confirmed = ref(null)
const step = ref('input')
const busy = ref(false)
const message = ref('')
const errors = ref({})
let requestScope

watch(() => props.id, (id, _previous, onCleanup) => {
  const scope = new AbortController()
  requestScope = scope
  const { signal } = scope
  onCleanup(() => scope.abort())
  confirmed.value = null
  step.value = 'input'
  message.value = ''
  errors.value = {}
  busy.value = id !== undefined
  values.value = id === undefined ? { code: '', name: '', sort_order: '' } : null
  if (id !== undefined) load(id, signal)
}, { immediate: true, flush: 'sync' })

async function load(id, signal) {
  try {
    const { data } = await api.request(`categories.php?id=${encodeURIComponent(id)}`, { signal })
    if (!signal.aborted) values.value = data
  } catch (error) {
    if (!signal.aborted) handleError(error)
  } finally {
    if (!signal.aborted) busy.value = false
  }
}

function handleError(error) {
  if (error instanceof ApiError) {
    if (error.status === 401) return // main.js handles expired sessions.
    if (error.kind === 'forbidden') return router.replace('/login')
    if (props.id !== undefined && (error.status === 404 || error.errors.id)) {
      return router.replace({ name: 'admin-categories' })
    }
    message.value = error.message
    errors.value = error.errors
    if (Object.keys(error.errors).length) step.value = 'input'
  } else {
    message.value = 'Không thể hoàn tất thao tác. Vui lòng thử lại.'
  }
}

async function confirm() {
  if (busy.value || !values.value) return
  busy.value = true
  message.value = ''
  errors.value = {}
  const { signal } = requestScope
  const body = props.id === undefined ? values.value : { ...values.value, id: props.id }
  try {
    const { data } = await api.request('categories.php?action=validate', {
      method: 'POST', body, signal,
    })
    if (signal.aborted) return
    confirmed.value = data
    step.value = 'confirm'
  } catch (error) {
    if (!signal.aborted) handleError(error)
  } finally {
    if (!signal.aborted) busy.value = false
  }
}

function edit() {
  if (busy.value) return
  step.value = 'input'
  message.value = ''
  errors.value = {}
}

async function save() {
  if (busy.value || step.value !== 'confirm') return
  busy.value = true
  message.value = ''
  errors.value = {}
  const { signal } = requestScope
  const action = props.id === undefined ? 'create' : 'update'
  const body = action === 'create' ? confirmed.value : { ...confirmed.value, id: props.id }
  try {
    // A save already sent to PHP is not cancelled by leaving the page.
    await api.request(`categories.php?action=${action}`, { method: 'POST', body })
    if (!signal.aborted) step.value = 'complete'
  } catch (error) {
    if (!signal.aborted) handleError(error)
  } finally {
    if (!signal.aborted) busy.value = false
  }
}
</script>

<template>
  <section class="category-editor" aria-labelledby="category-editor-title" :aria-busy="busy">
    <h1 id="category-editor-title">THỂ LOẠI &gt; {{ id === undefined ? 'ĐĂNG KÝ' : 'SỬA' }}</h1>
    <ol class="steps" aria-label="Các bước lưu thể loại">
      <li :aria-current="step === 'input' ? 'step' : undefined">Nhập thông tin</li>
      <li :aria-current="step === 'confirm' ? 'step' : undefined">Xác nhận thông tin</li>
      <li :aria-current="step === 'complete' ? 'step' : undefined">Hoàn tất</li>
    </ol>
    <p v-if="message" role="alert">{{ message }}</p>
    <p v-if="busy && !values" role="status">Đang tải thể loại…</p>
    <template v-if="step === 'input' && values">
      <h2>1) NHẬP THÔNG TIN</h2>
      <CategoryForm v-model="values" :errors="errors" :busy="busy" @submit="confirm" />
    </template>
    <template v-else-if="step === 'confirm'">
      <h2>2) XÁC NHẬN THÔNG TIN</h2>
      <dl>
        <dt>Mã thể loại</dt><dd>{{ confirmed.code }}</dd>
        <dt>Tên thể loại</dt><dd>{{ confirmed.name }}</dd>
        <dt>Thứ tự hiển thị</dt><dd>{{ confirmed.sort_order }}</dd>
      </dl>
      <div class="actions">
        <button :disabled="busy" @click="edit">Sửa lại</button>
        <button :disabled="busy" @click="save">
          {{ busy ? 'Đang lưu…' : id === undefined ? 'Đăng ký' : 'Cập nhật' }}
        </button>
      </div>
    </template>
    <template v-else-if="step === 'complete'">
      <h2>3) HOÀN TẤT</h2>
      <p role="status">Bạn đã {{ id === undefined ? 'đăng ký' : 'cập nhật' }} thành công thể loại.</p>
      <RouterLink to="/admin">Trở về trang chủ</RouterLink>
    </template>
    <p><RouterLink :to="{ name: 'admin-categories' }">Trở về danh sách thể loại</RouterLink></p>
  </section>
</template>

<style scoped>
.category-editor { max-width: 55rem; margin: 1rem auto; padding: 1.5rem; border: 1px solid #bfe0f7; border-radius: 8px; }
h1, h2 { color: #1a5f9e; font-size: 1.1rem; }
.steps { display: flex; gap: 2rem; flex-wrap: wrap; padding-left: 1.25rem; }
[aria-current="step"] { font-weight: bold; color: #1a5f9e; }
dt { font-weight: bold; margin-top: 1rem; }
dd { margin: .3rem 0 1rem; overflow-wrap: anywhere; }
.actions { display: flex; flex-wrap: wrap; gap: .75rem; }
button { padding: .5rem 1rem; color: #1a5f9e; border: 1px solid #8cc4ee; background: white; border-radius: 3px; }
button:disabled { opacity: .5; }
[role="alert"] { color: #ad2323; }
</style>
