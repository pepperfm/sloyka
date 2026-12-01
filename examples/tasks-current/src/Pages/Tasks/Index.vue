<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import type { CreateTaskWire } from '../../generated/contracts'
import type { PageMap } from '../../generated/pages'
import { route } from '../../generated/routes'

const props = defineProps<PageMap['Tasks/Index']>()
type FormState = { -readonly [K in keyof CreateTaskWire]: CreateTaskWire[K] }
const form = useForm<FormState>({ title: '' })

function submit() {
  if (form.processing) return
  form.post(route('tasks.store'), {
    headers: { 'X-CSRF-Token': props.csrf },
    onSuccess: () => { form.reset(); form.clearErrors() }
  })
}
</script>

<template>
  <UApp>
    <UContainer class="max-w-2xl py-10 space-y-6">
      <h1 class="text-2xl font-semibold">Tasks</h1>
      <UCard>
        <UForm :state="form" class="space-y-4" @submit="submit">
          <UFormField label="Title" name="title" :error="form.errors.title ?? props.errors.title">
            <UInput v-model="form.title" class="w-full" />
          </UFormField>
          <UButton type="submit" :loading="form.processing" :disabled="form.processing">Save</UButton>
        </UForm>
      </UCard>
      <UCard>
        <h2 class="font-semibold mb-4">Task list</h2>
        <p v-if="!tasks.length" class="text-muted">No tasks yet.</p>
        <ul v-else class="space-y-3">
          <li v-for="task in tasks" :key="task.id">
            <ULink :to="route('tasks.show', { id: task.id })" class="break-words">{{ task.title }}</ULink>
            <UBadge color="neutral" variant="subtle" class="ml-2">{{ task.completed ? 'Completed' : 'Open' }}</UBadge>
          </li>
        </ul>
      </UCard>
    </UContainer>
  </UApp>
</template>
