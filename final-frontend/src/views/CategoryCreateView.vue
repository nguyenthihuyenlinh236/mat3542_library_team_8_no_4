<script setup>
import { onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import CategoryForm from '../components/CategoryForm.vue'
import { api, ApiError } from '../services/api.js'

const router = useRouter()
const values = ref({ code: '', name: '', sort_order: '' })
const confirmed = ref(null)
const step = ref('input')
const busy = ref(false)
const message = ref('')
const errors = ref({})
let validationRequest
let disposed = false

function handleError(error) {
  if (error instanceof ApiError) {
    if (error.status === 401) return // main.js handles expired sessions.
    if (error.kind === 'forbidden') return router.replace('/login')
    message.value = error.message
    errors.value = error.errors
    if (Object.keys(error.errors).length) step.value = 'input'
  } else {
    message.value = 'Không thể hoàn tất thao tác. Vui lòng thử lại.'
  }
}

async function confirm() {
  if (busy.value) return
  busy.value = true
  message.value = ''
  errors.value = {}
  validationRequest = new AbortController()
  try {
    const { data } = await api.request('categories.php?action=validate', {
      method: 'POST', body: values.value, signal: validationRequest.signal,
    })
    if (disposed) return
    confirmed.value = data
    step.value = 'confirm'
  } catch (error) {
    if (!disposed) handleError(error)
  } finally {
    busy.value = false
  }
}

function edit() {
  if (busy.value) return
  step.value = 'input'
  message.value = ''
  errors.value = {}
}

async function create() {
  if (busy.value || step.value !== 'confirm') return
  busy.value = true
  message.value = ''
  errors.value = {}
  try {
    await api.request('categories.php?action=create', { method: 'POST', body: confirmed.value })
    if (!disposed) step.value = 'complete'
  } catch (error) {
    if (!disposed) handleError(error)
  } finally {
    busy.value = false
  }
}

onUnmounted(() => {
  disposed = true
  validationRequest?.abort()
  // A create already sent to PHP is not a cancellable/rolled-back operation.
})
</script>

<template>
  <section class="category-create" aria-labelledby="category-create-title" :aria-busy="busy">
    <h1 id="category-create-title">THỂ LOẠI &gt; ĐĂNG KÝ</h1>
    <ol class="steps" aria-label="Các bước đăng ký">
      <li :aria-current="step === 'input' ? 'step' : undefined">Nhập thông tin</li>
      <li :aria-current="step === 'confirm' ? 'step' : undefined">Xác nhận thông tin</li>
      <li :aria-current="step === 'complete' ? 'step' : undefined">Hoàn tất</li>
    </ol>
    <p v-if="message" role="alert">{{ message }}</p>
    <template v-if="step === 'input'">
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
        <button :disabled="busy" @click="create">{{ busy ? 'Đang đăng ký…' : 'Đăng ký' }}</button>
      </div>
    </template>
    <template v-else>
      <h2>3) HOÀN TẤT</h2>
      <p role="status">Bạn đã đăng ký thành công thể loại.</p>
      <RouterLink to="/admin">Trở về trang chủ</RouterLink>
    </template>
    <p><RouterLink :to="{ name: 'admin-categories' }">Trở về danh sách thể loại</RouterLink></p>
  </section>
</template>

<style scoped>
.category-create { max-width: 55rem; margin: 1rem auto; padding: 1.5rem; border: 1px solid #bfe0f7; border-radius: 8px; }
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
