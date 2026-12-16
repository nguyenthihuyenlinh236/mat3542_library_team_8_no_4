<script setup>
import Header from '../components/Header.vue'
</script>

<template>
  <Header required-role="user">
    <nav class="library-home" aria-label="Trang chủ bạn đọc">
      <section>
        <h2>Sách</h2>
        <RouterLink to="/opac">Tra cứu sách</RouterLink>
      </section>
      <section>
        <h2>Mượn sách</h2>
        <RouterLink to="/user/my-books">Sách của tôi</RouterLink>
      </section>
      <section>
        <h2>Tài khoản</h2>
        <RouterLink to="/user/profile">Hồ sơ</RouterLink>
      </section>
    </nav>
  </Header>
</template>
