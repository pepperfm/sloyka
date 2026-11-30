<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import type { IndexProps, CreateTaskWire } from '../../typed-fixture/generated/contracts'
import type { ProtocolProps } from '../../typed-fixture/generated/pages'
import { route } from '../../typed-fixture/generated/routes'

const props = defineProps<IndexProps & ProtocolProps & { readonly csrf: string }>()
type FormState = { -readonly [K in keyof CreateTaskWire]: CreateTaskWire[K] }
const form = useForm<FormState>({ title: '' })
</script>

<template>
  <div>
    <a v-for="task in props.tasks" :key="task.id" :href="route('tasks.show', { id: task.id })">{{ task.title }}</a>
    <input v-model="form.title">
    <p>{{ props.errors.title?.trim() }}</p>
  </div>
</template>
