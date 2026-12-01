<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import type { PageMap } from '../generated/pages'
import { route } from '../generated/routes'

const props = defineProps<PageMap['About']>()
</script>

<template>
  <UApp>
    <UContainer>
      <h1>About {{ props.name }}</h1>
      <Link :href="route('home')">Back home</Link>
    </UContainer>
  </UApp>
</template>
