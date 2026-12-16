<script setup>
import Header from '../components/Header.vue'
</script>

<template>
  <Header required-role="admin">
    <nav class="library-home" aria-label="Trang chủ thủ thư">
      <section>
        <h2>Thể loại</h2>
        <RouterLink to="/admin/categories">Tìm kiếm</RouterLink>
        <RouterLink to="/admin/categories/new">Thêm mới</RouterLink>
      </section>
      <section>
        <h2>Sách</h2>
        <RouterLink to="/admin/books">Tìm kiếm</RouterLink>
        <RouterLink to="/admin/books/new">Thêm mới</RouterLink>
      </section>
      <section>
        <h2>Người dùng</h2>
        <RouterLink to="/admin/users">Tìm kiếm</RouterLink>
        <RouterLink to="/admin/users/new">Thêm mới</RouterLink>
      </section>
      <section>
        <h2>Mượn / trả</h2>
        <RouterLink to="/admin/lend">Mượn sách</RouterLink>
        <RouterLink to="/admin/ledger">Sổ cái</RouterLink>
      </section>
      <section>
        <h2>Lịch sử mượn</h2>
        <RouterLink to="/admin/ledger-history">Xem lịch sử</RouterLink>
      </section>
    </nav>
  </Header>
</template>
