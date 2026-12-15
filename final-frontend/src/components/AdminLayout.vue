<script setup>
import { defineAsyncComponent } from 'vue'
import IntegrationStatus from '../views/IntegrationStatus.vue'

// Header belongs to Linh (#9). Keep protected children unmounted until
// that component is integrated and its real session check renders the slot.
const headers = import.meta.glob('./Header.vue')
const Header = headers['./Header.vue'] ? defineAsyncComponent(headers['./Header.vue']) : null
</script>

<template>
  <Header v-if="Header" required-role="admin">
    <RouterView />
  </Header>
  <IntegrationStatus v-else />
</template>
