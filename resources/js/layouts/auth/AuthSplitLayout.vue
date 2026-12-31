<script setup lang="ts">
import { Toaster } from '@/components/ui/sonner';
import { home } from '@/routes';
import { Link } from '@inertiajs/vue3';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="grid min-h-dvh grid-rows-[auto_1fr] lg:grid-cols-[1.1fr_1fr] lg:grid-rows-1"
    >
        <div
            class="dark flex flex-col justify-between gap-6 border-border bg-background px-4 py-6 text-foreground md:px-12 md:py-10 lg:border-r"
        >
            <Link
                :href="home()"
                class="text-[clamp(4.75rem,13vw,11rem)] leading-[0.85] font-black tracking-[-0.06em]"
            >
                Pulse
            </Link>
            <p class="text-section">Up, or down. Nothing else.</p>
        </div>
        <main class="flex flex-col px-4 py-10 md:justify-center md:px-12">
            <div class="mx-auto w-full max-w-md space-y-8">
                <div class="space-y-2">
                    <h1
                        v-if="title"
                        class="text-4xl font-extrabold tracking-tight"
                    >
                        {{ title }}
                    </h1>
                    <p v-if="description" class="text-muted-foreground">
                        {{ description }}
                    </p>
                </div>
                <slot />
            </div>
            <Toaster
                position="top-right"
                close-button
                data-testid="app-toaster"
            />
        </main>
    </div>
</template>
