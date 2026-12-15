<script setup>
defineProps({
  modelValue: { type: Object, required: true },
  errors: { type: Object, default: () => ({}) },
  busy: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue', 'submit'])
function update(values, field, event) {
  emit('update:modelValue', { ...values, [field]: event.target.value })
}
</script>

<template>
  <form novalidate @submit.prevent="emit('submit')">
    <fieldset :disabled="busy">
      <legend>Thông tin thể loại</legend>
      <div class="field">
        <label for="category-code">Mã thể loại</label>
        <p v-if="errors.code" id="category-code-error" class="error">{{ errors.code }}</p>
        <input id="category-code" name="code" :value="modelValue.code" maxlength="10" :aria-invalid="!!errors.code"
          :aria-describedby="errors.code ? 'category-code-error' : undefined" @input="update(modelValue, 'code', $event)">
      </div>
      <div class="field">
        <label for="category-name">Tên thể loại</label>
        <p v-if="errors.name" id="category-name-error" class="error">{{ errors.name }}</p>
        <input id="category-name" name="name" :value="modelValue.name" maxlength="50" :aria-invalid="!!errors.name"
          :aria-describedby="errors.name ? 'category-name-error' : undefined" @input="update(modelValue, 'name', $event)">
      </div>
      <div class="field">
        <label for="category-order">Thứ tự hiển thị</label>
        <p v-if="errors.sort_order" id="category-order-error" class="error">{{ errors.sort_order }}</p>
        <input id="category-order" name="sort_order" inputmode="numeric" :value="modelValue.sort_order" :aria-invalid="!!errors.sort_order"
          :aria-describedby="errors.sort_order ? 'category-order-error' : undefined" @input="update(modelValue, 'sort_order', $event)">
      </div>
      <button>{{ busy ? 'Đang kiểm tra…' : 'Xác nhận' }}</button>
    </fieldset>
  </form>
</template>

<style scoped>
fieldset { border: 0; padding: 0; margin: 0; }
legend { margin-bottom: 1rem; }
.field { margin-bottom: 1rem; }
label { display: block; margin-bottom: .3rem; }
input { width: 26rem; max-width: 100%; padding: .5rem; border: 1px solid #8cc4ee; }
.error { color: #ad2323; margin: .3rem 0; }
button { padding: .5rem 1rem; background: #1a5f9e; color: white; border: 0; border-radius: 3px; }
button:disabled, fieldset:disabled button { opacity: .5; }
</style>
