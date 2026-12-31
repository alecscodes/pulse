<script setup lang="ts">
import AppHeader from '@/components/AppHeader.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { Toaster } from '@/components/ui/sonner';
import { useDetectTimezone } from '@/composables/useDetectTimezone';
import type { BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

useDetectTimezone();
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <AppHeader />
        <main
            id="content"
            tabindex="-1"
            class="mx-auto w-full max-w-[1440px] flex-1 px-4 pt-6 pb-32 outline-none md:px-12 md:pt-8 md:pb-20"
        >
            <Breadcrumbs
                v-if="breadcrumbs.length > 1"
                :breadcrumbs="breadcrumbs"
                class="mb-6"
            />
            <slot />
        </main>
        <Toaster position="top-right" close-button data-testid="app-toaster" />
    </div>
</template>
