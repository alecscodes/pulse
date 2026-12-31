<script setup lang="ts">
import { useAppearance } from '@/composables/useAppearance';
import { Monitor, Moon, Sun } from 'lucide-vue-next';

const { appearance, updateAppearance } = useAppearance();

const tabs = [
    { value: 'light', Icon: Sun, label: 'Light' },
    { value: 'dark', Icon: Moon, label: 'Dark' },
    { value: 'system', Icon: Monitor, label: 'System' },
] as const;
</script>

<template>
    <div
        role="group"
        aria-label="Theme"
        class="inline-flex border-2 border-input"
    >
        <button
            v-for="{ value, Icon, label } in tabs"
            :key="value"
            type="button"
            :aria-pressed="appearance === value"
            class="flex h-11 items-center gap-2 px-4 font-semibold hover:bg-accent focus-visible:z-10 aria-pressed:bg-primary aria-pressed:text-primary-foreground"
            @click="updateAppearance(value)"
        >
            <component :is="Icon" class="size-4" aria-hidden="true" />
            {{ label }}
        </button>
    </div>
</template>
