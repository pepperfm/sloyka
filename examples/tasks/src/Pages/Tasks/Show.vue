<script setup lang="ts">
import type { Task } from '../../types'

defineProps<{ task: Task; backUrl: string }>()
</script>

<template>
  <UApp>
    <UContainer class="max-w-2xl py-10 space-y-6">
      <ULink :to="backUrl">Back to tasks</ULink>
      <UCard>
        <h1 class="text-2xl font-semibold break-words">{{ task.title }}</h1>
        <p class="text-muted mt-3">{{ task.completed ? 'Completed' : 'Open' }}</p>
      </UCard>
    </UContainer>
  </UApp>
</template>
