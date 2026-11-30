<script setup lang="ts">
definePageMeta({ key: route => route.path })
const route = useRoute('tasks-id')
const raw = route.params.id
if (typeof raw !== 'string' || !/^[1-9]/.test(raw) || /[^0-9]/.test(raw)
  || raw.length > 16 || (raw.length === 16 && raw > '9007199254740991')) {
  throw createError({ statusCode: 404, fatal: true })
}
const { data: task, error, refresh } = await useFetch(`/api/tasks/${raw}` as const)
if (error.value) throw createError({ statusCode: error.value.statusCode === 404 ? 404 : 500, fatal: true })
const processing = ref(false)
const { $csrfFetch } = useNuxtApp()
async function submit() {
  if (!task.value || task.value.completed || processing.value) return
  processing.value = true
  try {
    await $csrfFetch(`/api/tasks/${task.value.id}/complete`, { method: 'POST' })
    await refresh()
  } finally { processing.value = false }
}
</script>
<template>
  <UContainer class="max-w-2xl py-10 space-y-6">
    <ULink :to="{ name: 'tasks' }">Back to tasks</ULink>
    <UCard v-if="task">
      <h1 class="text-2xl font-semibold break-words">{{ task.title }}</h1>
      <p class="text-muted mt-3">{{ task.completed ? 'Completed' : 'Open' }}</p>
      <p class="text-muted text-sm mt-2"><time :datetime="task.created_at">{{ task.created_at }}</time></p>
      <UButton v-if="!task.completed" class="mt-4" :loading="processing" :disabled="processing" @click="submit">Complete</UButton>
    </UCard>
  </UContainer>
</template>
