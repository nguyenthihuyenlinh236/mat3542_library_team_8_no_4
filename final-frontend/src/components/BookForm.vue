<script setup>
import { onUnmounted, reactive, ref } from 'vue'

const props = defineProps({
  categories: { type: Array, required: true },
  initial: { type: Object, default: () => ({}) },
  currentCoverUrl: { type: String, default: '' },
  confirmed: Object,
  errors: { type: Object, default: () => ({}) },
  busy: Boolean,
  saveLabel: { type: String, required: true },
})
const emit = defineEmits(['validate', 'back', 'save'])
const fields = [
  ['category_id', 'Thể loại'], ['isbn', 'ISBN'], ['name', 'Tên sách'], ['author', 'Tác giả'],
  ['publisher', 'Nhà xuất bản'], ['publish_year', 'Năm xuất bản', 'number'], ['shelf', 'Vị trí kệ'],
  ['quantity', 'Số lượng', 'number'], ['cover', 'Ảnh bìa'], ['description', 'Mô tả'],
]
const draft = reactive(Object.fromEntries(fields.map(([field]) => [field, props.initial[field] ?? ''])))
const preview = ref('')

function clearPreview() {
  if (preview.value) URL.revokeObjectURL(preview.value)
  preview.value = ''
}

function confirm(event) {
  if (props.busy || props.confirmed) return
  const body = new FormData(event.currentTarget)
  clearPreview()
  const file = body.get('cover')
  if (file?.name) preview.value = URL.createObjectURL(file)
  emit('validate', body)
}

onUnmounted(clearPreview)
</script>

<template>
  <form v-show="!confirmed" method="post" enctype="multipart/form-data" novalidate @submit.prevent="confirm">
    <h2>1) NHẬP THÔNG TIN</h2>
    <fieldset :disabled="busy">
      <div v-for="[field, label, type] in fields" :key="field" class="field">
        <label :for="'book-' + field">{{ label }}</label>
        <div>
          <select v-if="field === 'category_id'" id="book-category_id" :name="field" v-model="draft[field]"
            :aria-invalid="!!errors[field]" :aria-describedby="errors[field] ? 'book-error-' + field : undefined">
            <option value="">-- Chọn --</option>
            <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
          </select>
          <template v-else-if="field === 'cover'">
            <img v-if="currentCoverUrl" :src="currentCoverUrl" alt="Ảnh bìa hiện tại">
            <input id="book-cover" type="file" :name="field" accept=".jpg,.jpeg,.png"
              :aria-invalid="!!errors[field]" :aria-describedby="errors[field] ? 'book-error-' + field : undefined">
            <small>JPG, JPEG hoặc PNG · Tối đa 2 MiB</small>
          </template>
          <textarea v-else-if="field === 'description'" id="book-description" :name="field" v-model="draft[field]"
            rows="4" :aria-invalid="!!errors[field]" :aria-describedby="errors[field] ? 'book-error-' + field : undefined"></textarea>
          <input v-else :id="'book-' + field" :type="type ?? 'text'" :name="field" v-model="draft[field]"
            :aria-invalid="!!errors[field]" :aria-describedby="errors[field] ? 'book-error-' + field : undefined">
          <p v-if="errors[field]" :id="'book-error-' + field" role="alert">{{ errors[field] }}</p>
        </div>
      </div>
      <button>Xác nhận</button>
    </fieldset>
  </form>
  <section v-if="confirmed">
    <h2>2) XÁC NHẬN THÔNG TIN</h2>
    <dl>
      <div v-for="[field, label] in fields" :key="field" class="field">
        <dt>{{ label }}</dt>
        <dd v-if="field === 'cover'">
          <img v-if="preview || currentCoverUrl" :src="preview || currentCoverUrl" alt="Ảnh bìa">
          <span v-else>Không có ảnh</span>
        </dd>
        <dd v-else>{{ (field === 'category_id' ? confirmed.category_name : confirmed[field]) ?? '' }}</dd>
      </div>
    </dl>
    <button type="button" :disabled="busy" @click="emit('back')">Sửa lại</button>
    <button type="button" :disabled="busy" @click="emit('save')">{{ saveLabel }}</button>
  </section>
</template>

<style scoped>
h2 { font-size: 1.1rem; color: #1a5f9e; }
fieldset { border: 0; margin: 0; padding: 0; min-width: 0; }
.field { display: grid; grid-template-columns: 10rem minmax(0, 1fr); gap: .6rem; margin: .8rem 0; }
label, dt { font-weight: 600; }
dd { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; }
input, textarea, select { width: 100%; box-sizing: border-box; }
img { display: block; max-width: 8rem; max-height: 10rem; object-fit: contain; }
small { display: block; }
[role=alert] { color: #a21a20; margin: .25rem 0; }
button { margin-right: .5rem; padding: .5rem .8rem; }
@media (max-width: 36rem) { .field { grid-template-columns: 1fr; } }
</style>
