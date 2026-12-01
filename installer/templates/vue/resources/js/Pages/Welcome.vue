<script setup lang="ts">
import { route } from '../generated/routes'
</script>

<template>
  <UApp>
    <UContainer class="min-h-screen flex items-center justify-center py-12">
      <div class="w-full max-w-xl space-y-6">
        <div class="space-y-3">
          <UBadge color="neutral" variant="subtle">Sloyka</UBadge>
          <h1 class="text-4xl font-semibold tracking-tight">Your application is ready.</h1>
          <p class="text-muted">
            PHP, Inertia, Vue and Nuxt UI are ready to use. Start building your application.
          </p>
        </div>

        <UCard>
          <template #header>
            <h2 class="font-semibold">Tasks example</h2>
          </template>
          <p class="text-muted mb-4">
            Configure PostgreSQL and run the migrations described in README.md before opening the tasks example.
          </p>
          <UButton :to="route('tasks.index')">Open tasks</UButton>
        </UCard>
      </div>
    </UContainer>
  </UApp>
</template>
