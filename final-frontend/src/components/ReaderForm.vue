<script setup>
import { onUnmounted, reactive, ref } from 'vue'

const props = defineProps({
  mode: { type: String, required: true, validator: value => ['create', 'edit'].includes(value) },
  initial: { type: Object, default: () => ({}) },
  currentAvatarUrl: { type: String, default: '' },
  errors: { type: Object, default: () => ({}) },
  busy: Boolean,
  confirmed: Object,
})
const emit = defineEmits(['validate', 'back', 'save'])
const draft = reactive({
  name: props.initial.name ?? '',
  type: String(props.initial.type ?? ''),
  user_code: props.initial.user_code ?? '',
  email: props.initial.email ?? '',
  description: props.initial.description ?? '',
})
const types = { 1: 'Giáo viên', 2: 'Sinh viên' }
const preview = ref('')
const hasPassword = ref(false)
const fields = [
  ['name', 'Họ và tên'],
  ['type', 'Phân loại'],
  ['user_code', 'Mã người dùng'],
  ['email', 'Email'],
  ['password', props.mode === 'create' ? 'Mật khẩu ban đầu' : 'Mật khẩu mới'],
  ['description', 'Mô tả chi tiết'],
  ['avatar', 'Avatar'],
]

function clearPreview() {
  if (preview.value) URL.revokeObjectURL(preview.value)
  preview.value = ''
}

function validate(event) {
  if (props.busy || props.confirmed) return
  const body = new FormData(event.currentTarget)
  hasPassword.value = Boolean(body.get('password'))
  const file = body.get('avatar')
  clearPreview()
  if (file?.name) preview.value = URL.createObjectURL(file)
  emit('validate', body)
}

onUnmounted(clearPreview)
</script>

<template>
  <!-- Keep controls mounted so Back preserves the original File and password. -->
  <form v-show="!confirmed" method="post" enctype="multipart/form-data" autocomplete="off"
    novalidate @submit.prevent="validate">
    <h2>1) NHẬP THÔNG TIN</h2>
    <fieldset :disabled="busy">
      <div v-for="[key, label] in fields" :key="key" class="field">
        <span v-if="key === 'type'" id="reader-type">{{ label }}</span>
        <label v-else :for="'reader-' + key">{{ label }}</label>
        <div>
          <div v-if="key === 'type'" role="radiogroup" aria-labelledby="reader-type">
            <label v-for="(text, id) in types" :key="id">
              <input type="radio" name="type" :value="id" v-model="draft.type"> {{ text }}
            </label>
          </div>
          <textarea v-else-if="key === 'description'" id="reader-description" name="description"
            v-model="draft.description" rows="4"></textarea>
          <template v-else-if="key === 'avatar'">
            <img v-if="mode === 'edit' && currentAvatarUrl" :src="currentAvatarUrl" alt="Avatar hiện tại">
            <input id="reader-avatar" type="file" name="avatar" accept=".jpg,.jpeg,.png,.gif">
            <small>JPG, JPEG, PNG hoặc GIF · Tối đa 2 MiB</small>
          </template>
          <input v-else-if="key === 'password'" id="reader-password" name="password"
            type="password" autocomplete="new-password">
          <input v-else :id="'reader-' + key" :name="key" v-model="draft[key]"
            :type="key === 'email' ? 'email' : 'text'">
          <small v-if="mode === 'edit' && ['password', 'avatar'].includes(key)">Bỏ trống để giữ nguyên.</small>
          <p v-if="errors[key]" role="alert">{{ errors[key] }}</p>
        </div>
      </div>
      <button>Xác nhận</button>
    </fieldset>
  </form>
  <section v-if="confirmed">
    <h2>2) XÁC NHẬN THÔNG TIN</h2>
    <dl>
      <div v-for="[key, label] in fields" :key="key" class="field">
        <dt>{{ label }}</dt>
        <dd v-if="key === 'avatar'">
          <img v-if="preview || currentAvatarUrl" :src="preview || currentAvatarUrl" alt="Avatar">
          <span v-else>Không có ảnh</span>
        </dd>
        <dd v-else-if="key === 'password'">{{ hasPassword ? '••••••••' : 'Giữ nguyên' }}</dd>
        <dd v-else-if="key === 'type'">{{ types[confirmed.type] }}</dd>
        <dd v-else>{{ confirmed[key] }}</dd>
      </div>
    </dl>
    <button type="button" :disabled="busy" @click="emit('back')">Sửa lại</button>
    <button type="button" :disabled="busy" @click="emit('save')">{{ mode === 'create' ? 'Đăng ký' : 'Cập nhật' }}</button>
  </section>
</template>

<style scoped>
h2 { font-size: 1.05rem; color: #1a5f9e; }
fieldset { border: 0; padding: 0; min-width: 0; }
.field { display: grid; grid-template-columns: 11rem minmax(0, 1fr); gap: .6rem; margin: 1rem 0; }
.field > :first-child { font-weight: 600; }
dd { white-space: pre-wrap; overflow-wrap: anywhere; margin: 0; }
input:not([type=radio]), textarea { width: 100%; box-sizing: border-box; padding: .5rem; font: inherit; }
label { margin-right: 1rem; }
img { display: block; width: 6rem; height: 6rem; object-fit: contain; }
small { display: block; margin-top: .25rem; }
p { margin: .25rem 0; color: #a21a20; }
button { padding: .65rem 1rem; margin-right: .5rem; color: white; background: #17588c; border: 0; border-radius: 4px; }
button:disabled { opacity: .6; }
@media (max-width: 36rem) { .field { grid-template-columns: minmax(0, 1fr); } }
</style>
