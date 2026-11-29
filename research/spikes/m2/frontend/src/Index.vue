<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
const props = defineProps<{ showUrl: string; action: string; title: string; csrf?: string; tasks?: { title: string }[]; invalidUrl?: string; errors?: { title?: string } }>()
const form = useForm({ title: '' })
function submit() {
  form.post(props.action, props.csrf ? { headers: { 'X-CSRF-Token': props.csrf } } : {})
}
</script>

<template>
  <UApp>
    <UContainer>
      <UCard>
        <h1 class="text-xl font-bold">{{ title }}</h1>
        <ULink :to="showUrl">Show task</ULink>
        <ULink v-if="invalidUrl" :to="invalidUrl">Invalid response</ULink>
        <ul v-if="tasks"><li v-for="(task, index) in tasks" :key="index">{{ task.title }}</li></ul>
        <UForm :state="form" @submit="submit">
          <UFormField label="Title" name="title" :error="form.errors.title ?? props.errors?.title">
            <UInput v-model="form.title" />
          </UFormField>
          <UButton type="submit" :loading="form.processing">Save</UButton>
        </UForm>
      </UCard>
    </UContainer>
  </UApp>
</template>
