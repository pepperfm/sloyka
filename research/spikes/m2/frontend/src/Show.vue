<script setup lang="ts">
defineProps<{ backUrl: string; title: string }>()
</script>

<template>
  <UApp>
    <UContainer>
      <UCard>
        <h1>{{ title }}</h1>
        <ULink :to="backUrl">Back to tasks</ULink>
      </UCard>
    </UContainer>
  </UApp>
</template>
