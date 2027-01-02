<script setup lang="ts">
import Heading from '@/components/Heading.vue';
import { useNavigation } from '@/composables/useNavigation';
import { toUrl, urlIsActive } from '@/lib/utils';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const { settings } = useNavigation();
</script>

<template>
    <div>
        <Heading title="Settings" />

        <nav
            aria-label="Settings"
            class="mb-10 flex gap-x-6 gap-y-1 overflow-x-auto border-b border-border md:flex-wrap md:gap-x-8"
        >
            <Link
                v-for="item in settings"
                :key="toUrl(item.href)"
                :href="item.href"
                :aria-current="
                    urlIsActive(item.href, page.url) ? 'page' : undefined
                "
                class="border-b-4 border-transparent py-3 text-lg font-semibold whitespace-nowrap text-muted-foreground hover:text-foreground aria-[current=page]:border-foreground aria-[current=page]:text-foreground"
            >
                {{ item.title }}
            </Link>
        </nav>

        <div class="max-w-3xl space-y-14">
            <slot />
        </div>
    </div>
</template>
