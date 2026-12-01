<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3'
import { route } from '../generated/routes'

import type { PageMap } from '../generated/pages'

const props = defineProps<PageMap['Tasks']>()
const form = useForm({ title: '' })

function submit() {
  form.post(route('tasks.store'), {
    headers: { 'X-CSRF-Token': props.taskToken },
    onSuccess: () => form.reset()
  })
}

function complete(id: number) {
  router.post(route('tasks.complete', { id }), {}, { headers: { 'X-CSRF-Token': props.taskToken } })
}

function logout() {
  router.post(route('logout'), {}, { headers: { 'X-CSRF-Token': props.logoutToken } })
}
</script>

<template>
  <UApp>
    <UContainer class="max-w-2xl py-10 space-y-4">
      <h1 class="text-2xl">Tasks for {{ user }}</h1>
      <UButton @click="logout">Sign out</UButton>
      <form class="space-y-4" @submit.prevent="submit">
        <label>Title <input v-model="form.title" name="title"></label>
        <UButton type="submit" :disabled="form.processing">Create task</UButton>
      </form>
      <ul class="space-y-2">
        <li v-for="task in tasks" :key="task.id">
          <span>{{ task.title }}</span>
          <span v-if="task.completed"> Completed</span>
          <UButton v-else @click="complete(task.id)">Complete</UButton>
        </li>
      </ul>
    </UContainer>
  </UApp>
</template>
