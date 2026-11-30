<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import type { Task } from '../../types'
import { index, complete } from '../../routes/tasks'
const props = defineProps<{ task: Task }>()
const form = useForm({})
function submit() {
  if (form.processing || props.task.completed) return
  form.post(complete(props.task.id).url)
}
</script>
<template>
  <UApp>
    <UContainer class="max-w-2xl py-10 space-y-6">
      <ULink :to="index().url">Back to tasks</ULink>
      <UCard>
        <h1 class="text-2xl font-semibold break-words">{{ task.title }}</h1>
        <p class="text-muted mt-3">{{ task.completed ? 'Completed' : 'Open' }}</p>
        <p class="text-muted text-sm mt-2"><time :datetime="task.created_at">{{ task.created_at }}</time></p>
        <UButton v-if="!task.completed" class="mt-4" :loading="form.processing" :disabled="form.processing" @click="submit">Complete</UButton>
      </UCard>
    </UContainer>
  </UApp>
</template>
