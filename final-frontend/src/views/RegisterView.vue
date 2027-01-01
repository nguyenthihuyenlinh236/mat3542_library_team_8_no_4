<script setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { registrationRedirect } from '../router/registration.js'
import { api } from '../services/api.js'

const router = useRouter()
const form = ref(null)
const step = ref(0)
const busy = ref(false)
const message = ref('')
const errors = ref({})
const summary = ref({})
const fields = [
  ['email', 'Email', 'email'],
  ['password', 'Mật khẩu', 'password'],
  ['password_confirmation', 'Nhập lại mật khẩu', 'password'],
  ['name', 'Họ và tên', 'text'],
  ['avatar', 'Avatar', 'file'],
]

async function checkSession() {
  busy.value = true
  try {
    const { data } = await api.request('auth.php?action=session')
    const destination = registrationRedirect(router, data.role)
    if (destination) return router.replace(destination)
    step.value = 1
    message.value = ''
  } catch (error) {
    message.value = error.message
  } finally {
    busy.value = false
  }
}

async function submit() {
  if (busy.value || !form.value) return
  const saving = step.value === 2
  const body = new FormData(form.value)
  busy.value = true
  message.value = ''
  errors.value = {}
  try {
    const action = saving ? 'create' : 'validate'
    const { data } = await api.request('user/register.php?action=' + action, { method: 'POST', body })
    if (saving) {
      form.value?.reset()
      summary.value = { email: data.email }
      step.value = 3
    } else {
      summary.value = { ...data, avatar: body.get('avatar')?.name || 'Không chọn' }
      step.value = 2
    }
  } catch (error) {
    if (error.kind === 'forbidden') return checkSession()
    errors.value = error.errors || {}
    message.value = error.message
    step.value = 1
  } finally {
    busy.value = false
  }
}

onMounted(checkSession)
</script>

<template>
  <article :aria-busy="busy">
    <h1>ĐĂNG KÝ TÀI KHOẢN</h1>
    <p v-if="message" role="alert">{{ message }}</p>
    <button v-if="!step && !busy" @click="checkSession">Thử lại</button>
    <!-- Keep the native file input mounted while confirming. -->
    <form v-if="step === 1 || step === 2" v-show="step === 1" ref="form"
      method="post" novalidate autocomplete="off" @submit.prevent="submit">
      <h2>1) NHẬP THÔNG TIN</h2>
      <fieldset :disabled="busy">
        <label v-for="[key, label, type] in fields" :key="key">
          {{ label }}
          <input :type="type" :name="key" :aria-invalid="!!errors[key]"
            :autocomplete="type === 'password' ? 'new-password' : 'off'"
            :accept="type === 'file' ? '.jpg,.jpeg,.png,.gif' : undefined">
          <span v-if="errors[key]">{{ errors[key] }}</span>
        </label>
        <small>Avatar tùy chọn · JPG, JPEG, PNG hoặc GIF · Tối đa 2MB</small>
        <button>Xác nhận</button>
      </fieldset>
    </form>
    <section v-if="step === 2">
      <h2>2) XÁC NHẬN THÔNG TIN</h2>
      <dl>
        <template v-for="[key, label, type] in fields" :key="key">
          <dt>{{ label }}</dt>
          <dd>{{ type === 'password' ? '••••••••' : summary[key] }}</dd>
        </template>
      </dl>
      <button :disabled="busy" @click="step = 1">Sửa lại</button>
      <button :disabled="busy" @click="submit">{{ busy ? 'Đang đăng ký…' : 'Đăng ký' }}</button>
    </section>
    <section v-if="step === 3">
      <h2>3) HOÀN TẤT</h2>
      <p>Đăng ký thành công. Email kích hoạt đã được gửi tới {{ summary.email }}. Vui lòng bấm vào liên kết trong email trong vòng 24 giờ.</p>
    </section>
    <RouterLink to="/login">Đến trang đăng nhập</RouterLink>
  </article>
</template>

<style scoped>
article { max-width: 32rem; margin: 2rem auto; padding: 1.5rem; border: 1px solid #bfd7ed; overflow-wrap: anywhere; }
h1, h2 { color: #1a5f9e; font-size: 1.2rem; }
h2 { font-size: 1rem; }
fieldset { border: 0; padding: 0; min-width: 0; }
label, dt { display: block; margin-top: .8rem; font-weight: 600; }
input { display: block; width: 100%; box-sizing: border-box; padding: .5rem; margin: .3rem 0; }
span, [role=alert] { color: #ad2323; }
button { padding: .6rem 1rem; margin: 1rem .5rem 1rem 0; }
small, a { display: block; }
</style>
