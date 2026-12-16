<script setup>
import Header from './Header.vue'
</script>

<template>
  <Header required-role="admin">
    <RouterView />
  </Header>
</template>
