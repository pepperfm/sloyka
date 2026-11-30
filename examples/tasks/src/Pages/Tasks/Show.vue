<script setup lang="ts">
import type { PageMap } from '../../generated/pages'
import { route } from '../../generated/routes'

defineProps<PageMap['Tasks/Show']>()
</script>

<template>
  <UApp>
    <UContainer class="max-w-2xl py-10 space-y-6">
      <ULink :to="route('tasks.index')">Back to tasks</ULink>
      <UCard>
        <h1 class="text-2xl font-semibold break-words">{{ task.title }}</h1>
        <p class="text-muted mt-3">{{ task.completed ? 'Completed' : 'Open' }}</p>
      </UCard>
    </UContainer>
  </UApp>
</template>
