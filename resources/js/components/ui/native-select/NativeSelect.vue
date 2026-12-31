<script setup lang="ts">
import type { HTMLAttributes } from 'vue'
import { cn } from '@/lib/utils'

const props = defineProps<{ class?: HTMLAttributes['class'] }>()

const modelValue = defineModel<string | number>()
</script>

<template>
  <select
    v-model="modelValue"
    data-slot="native-select"
    :class="cn('border-input h-12 w-full min-w-0 border-b-2 bg-background text-lg aria-invalid:border-destructive disabled:cursor-not-allowed disabled:opacity-50', props.class)"
  >
    <slot />
  </select>
</template>
