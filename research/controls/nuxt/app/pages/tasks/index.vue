<script setup lang="ts">
const { data: tasks, error } = await useFetch('/api/tasks', { default: () => [] })
if (error.value) throw createError({ statusCode: 500 })
const state = reactive({ title: '' })
const titleError = ref('')
const processing = ref(false)
const { $csrfFetch } = useNuxtApp()
async function submit() {
  if (processing.value) return
  processing.value = true
  titleError.value = ''
  try {
    const created = await $csrfFetch<{ id: number }>('/api/tasks', { method: 'POST', body: state })
    await navigateTo({ name: 'tasks-id', params: { id: created.id } })
  } catch (error) {
    const failure = error as { statusCode?: number, data?: { data?: { errors?: { title?: string } } } }
    if (failure.statusCode === 422) titleError.value = failure.data?.data?.errors?.title ?? 'Enter a title.'
    else throw createError({ statusCode: failure.statusCode ?? 500 })
  } finally { processing.value = false }
}
</script>
<template>
  <UContainer class="max-w-2xl py-10 space-y-6">
    <h1 class="text-2xl font-semibold">Tasks</h1>
    <UCard>
      <UForm :state="state" class="space-y-4" @submit="submit">
        <UFormField label="Title" name="title" :error="titleError || undefined">
          <UInput v-model="state.title" class="w-full" />
        </UFormField>
        <UButton type="submit" :loading="processing" :disabled="processing">Save</UButton>
      </UForm>
    </UCard>
    <UCard>
      <h2 class="font-semibold mb-4">Task list</h2>
      <p v-if="!tasks.length" class="text-muted">No tasks yet.</p>
      <ul v-else class="space-y-3">
        <li v-for="task in tasks" :key="task.id">
          <ULink :to="{ name: 'tasks-id', params: { id: task.id } }" class="break-words">{{ task.title }}</ULink>
          <UBadge color="neutral" variant="subtle" class="ml-2">{{ task.completed ? 'Completed' : 'Open' }}</UBadge>
        </li>
      </ul>
    </UCard>
  </UContainer>
</template>
