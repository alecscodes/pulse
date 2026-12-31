<script setup lang="ts">
interface Props {
    title: string;
    description?: string;
}

defineProps<Props>();
</script>

<template>
    <header
        class="mb-6 flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 self-start border-t-3 border-foreground pt-3"
    >
        <h2 class="text-section">{{ title }}</h2>
        <slot />
        <p v-if="description" class="basis-full text-muted-foreground">
            {{ description }}
        </p>
    </header>
</template>
