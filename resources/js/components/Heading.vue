<script setup lang="ts">
interface Props {
    title: string;
    description?: string;
}

defineProps<Props>();
</script>

<template>
    <div class="mb-10 flex flex-wrap items-end justify-between gap-6">
        <div class="min-w-0">
            <h1 class="text-title wrap-anywhere">{{ title }}</h1>
            <p
                v-if="description"
                class="mt-4 max-w-2xl text-lg text-muted-foreground"
            >
                {{ description }}
            </p>
        </div>
        <slot />
    </div>
</template>
