<script setup>
import { useRoute } from 'vue-router'
const route = useRoute()
</script>

<template>
  <article>
    <h1>KÍCH HOẠT EMAIL</h1>
    <template v-if="route.query.result === 'success'">
      <p>Kích hoạt tài khoản thành công. Bạn có thể đăng nhập.</p>
      <RouterLink to="/login">Đăng nhập</RouterLink>
    </template>
    <template v-else-if="route.query.result === 'expired'">
      <p>Liên kết kích hoạt đã hết hạn. Vui lòng đăng ký lại.</p>
      <RouterLink to="/register">Đăng ký</RouterLink>
    </template>
    <p v-else>Liên kết kích hoạt không hợp lệ hoặc đã được sử dụng.</p>
  </article>
</template>

<style scoped>
article { max-width: 34rem; margin: 4rem auto; padding: 2rem; border: 1px solid #bfd7ed; }
h1 { font-size: 1.25rem; color: #1a5f9e; }
</style>
