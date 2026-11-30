<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import type { PageMap } from '../../generated/pages'
import { route } from '../../generated/routes'

const props = defineProps<PageMap['Tasks/Show']>()
const form = useForm({})

function complete() {
  if (form.processing || props.task.completed) return
  form.post(route('tasks.complete', { id: props.task.id }), {
    headers: { 'X-CSRF-Token': props.csrf }
  })
}
</script>

<template>
  <UApp>
    <UContainer class="max-w-2xl py-10 space-y-6">
      <ULink :to="route('tasks.index')">Back to tasks</ULink>
      <UCard>
        <h1 class="text-2xl font-semibold break-words">{{ task.title }}</h1>
        <p class="text-muted mt-3">{{ task.completed ? 'Completed' : 'Open' }}</p>
        <p class="text-muted text-sm mt-2"><time :datetime="task.created_at">{{ task.created_at }}</time></p>
        <UButton v-if="!task.completed" class="mt-4" :loading="form.processing" :disabled="form.processing" @click="complete">Complete</UButton>
      </UCard>
    </UContainer>
  </UApp>
</template>
