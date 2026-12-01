<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { route } from '../generated/routes'

import type { PageMap } from '../generated/pages'

const props = defineProps<PageMap['Login']>()
const form = useForm({ login: '', password: '' })

function submit() {
  form.post(route('login.submit'), {
    headers: { 'X-CSRF-Token': props.loginToken },
    onFinish: () => form.reset('password')
  })
}
</script>

<template>
  <UApp>
    <UContainer class="max-w-md py-10 space-y-4">
      <h1 class="text-2xl">Sign in</h1>
      <form class="space-y-4" @submit.prevent="submit">
        <label class="block">Login <input v-model="form.login" name="login" autocomplete="username"></label>
        <label class="block">Password <input v-model="form.password" name="password" type="password" autocomplete="current-password"></label>
        <p v-if="form.errors.login ?? props.errors.login" role="alert">{{ form.errors.login ?? props.errors.login }}</p>
        <UButton type="submit" :disabled="form.processing">Sign in</UButton>
      </form>
    </UContainer>
  </UApp>
</template>
