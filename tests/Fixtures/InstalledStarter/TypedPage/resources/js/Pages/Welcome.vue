<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { route } from '../generated/routes'
</script>

<template>
  <UApp>
    <UContainer>
      <h1>Your application is ready.</h1>
      <Link :href="route('about', { name: 'Ada' })">Open about page</Link>
    </UContainer>
  </UApp>
</template>
