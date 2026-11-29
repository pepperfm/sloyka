<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
const props = defineProps<{ showUrl: string; action: string; title: string }>()
const form = useForm({ title: '' })
</script>

<template>
  <UApp>
    <UContainer>
      <UCard>
        <h1 class="text-xl font-bold">{{ title }}</h1>
        <ULink :to="showUrl">Show task</ULink>
        <UForm :state="form" @submit="form.post(props.action)">
          <UFormField label="Title" name="title" :error="form.errors.title">
            <UInput v-model="form.title" />
          </UFormField>
          <UButton type="submit" :loading="form.processing">Save</UButton>
        </UForm>
      </UCard>
    </UContainer>
  </UApp>
</template>
