<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import Header from '../components/Header.vue'
import { api } from '../services/api.js'

const router = useRouter()
const profile = ref(null)
const name = ref('')
const busy = ref(false)
const errors = ref({})
const notice = ref('')
const failure = ref('')
const passwordFields = [
  ['current_password', 'Mật khẩu hiện tại'],
  ['new_password', 'Mật khẩu mới'],
  ['password_confirmation', 'Nhập lại mật khẩu mới'],
]

async function request(action = '', form, updateReader) {
  if (busy.value) return
  busy.value = true
  errors.value = {}
  notice.value = failure.value = ''
  try {
    let options
    if (form) {
      const body = new FormData(form)
      options = { method: 'POST', body: action === 'update' ? body : Object.fromEntries(body) }
    }
    const path = action ? 'profile.php?action=' + action : 'profile.php'
    const result = await api.request(path, options)
    if (action === 'change_password') {
      form.reset()
    } else {
      profile.value = result.data
      name.value = result.data.name
      if (action === 'update') {
        updateReader(result.data)
        form.elements.avatar.value = ''
      }
    }
    if (action) notice.value = result.message
  } catch (error) {
    if (error.kind === 'forbidden') return router.replace('/login')
    errors.value = error.errors ?? {}
    failure.value = error.message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Header required-role="user" @authenticated="request()" v-slot="{ updateReader, avatar }">
    <main :aria-busy="busy">
      <RouterLink to="/user">← Trang chủ</RouterLink>
      <h1>Hồ sơ</h1>
      <p v-if="failure" role="alert">{{ failure }}</p>
      <p v-if="notice" role="status">{{ notice }}</p>
      <button v-if="!profile && !busy" @click="request()">Thử lại</button>
      <div v-if="profile" class="panels">
        <form @submit.prevent="request('update', $event.currentTarget, updateReader)">
          <h2>Thông tin tài khoản</h2>
          <fieldset :disabled="busy">
            <dl>
              <dt>Email</dt><dd>{{ profile.email }}</dd>
              <dt>Mã</dt><dd>{{ profile.user_code ?? '(chưa cấp)' }}</dd>
              <dt>Phân loại</dt><dd>{{ profile.type === 1 ? 'Giáo viên' : 'Sinh viên' }}</dd>
            </dl>
            <label>Họ và tên
              <input name="name" v-model="name" autocomplete="name">
              <span v-if="errors.name">{{ errors.name }}</span>
            </label>
            <label>Avatar
              <img v-if="avatar" :src="avatar" alt="Ảnh hiện tại">
              <input name="avatar" type="file" accept=".jpg,.jpeg,.png,.gif">
              <small>JPG, JPEG, PNG hoặc GIF, tối đa 2 MB. Bỏ trống để giữ ảnh cũ.</small>
              <span v-if="errors.avatar">{{ errors.avatar }}</span>
            </label>
            <button>Cập nhật</button>
          </fieldset>
        </form>
        <form @submit.prevent="request('change_password', $event.currentTarget)">
          <h2>Đổi mật khẩu</h2>
          <fieldset :disabled="busy">
            <label v-for="[key, title] in passwordFields" :key="key">{{ title }}
              <input :name="key" type="password"
                :autocomplete="key === 'current_password' ? 'current-password' : 'new-password'">
              <small v-if="key === 'new_password'">8–32 ký tự, gồm chữ và số, khác mật khẩu hiện tại.</small>
              <span v-if="errors[key]">{{ errors[key] }}</span>
            </label>
            <button>Đổi mật khẩu</button>
          </fieldset>
        </form>
      </div>
    </main>
  </Header>
</template>

<style scoped>
main { max-width: 64rem; margin: 2rem auto; padding: 0 1rem; }
h1 { margin: 1rem 0; }
.panels { display: grid; gap: 1.25rem; align-items: start; }
@media (min-width: 48rem) { .panels { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
form { min-width: 0; border: 1px solid #bfe0f7; border-radius: 8px; overflow: hidden; }
h2 { margin: 0; padding: 1rem 1.25rem; font-size: 1.1rem; color: white; background: #1a5f9e; }
fieldset { display: grid; gap: 1.1rem; min-width: 0; padding: 1.25rem; border: 0; }
dl { display: grid; grid-template-columns: auto 1fr; gap: .7rem 1rem; margin: 0; }
dt, small { color: #496279; }
dd { margin: 0; overflow-wrap: anywhere; }
label { display: grid; min-width: 0; gap: .45rem; }
input { width: 100%; min-width: 0; padding: .65rem; border: 1px solid #91abc2; border-radius: 5px; }
img { width: 64px; height: 64px; object-fit: cover; border-radius: 50%; }
button { justify-self: start; padding: .65rem 1.25rem; color: white; background: #18578f; border: none; border-radius: 5px; cursor: pointer; }
button:disabled { opacity: .6; cursor: wait; }
span, [role=alert] { color: #ad2323; }
[role=status] { color: #116238; }
</style>
