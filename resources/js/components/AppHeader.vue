<script setup lang="ts">
import CommandPalette from '@/components/CommandPalette.vue';
import ContentsMenu from '@/components/ContentsMenu.vue';
import PulseStrip from '@/components/PulseStrip.vue';
import { Button } from '@/components/ui/button';
import { useNavigation } from '@/composables/useNavigation';
import { toUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import { create, index as monitorsIndex } from '@/routes/monitors';
import type { NavItem } from '@/types';
import { Link, usePage, usePoll } from '@inertiajs/vue3';
import { Menu, Plus, Search } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const SHORTCUT = navigator.userAgent.includes('Mac') ? '⌘ K' : 'Ctrl K';

const page = usePage();
const { downCount, sections } = useNavigation();

const isContentsOpen = ref(false);
const isPaletteOpen = ref(false);

usePoll(60_000, { only: ['watchlist'] });

const pulse = computed(() => {
    const total = page.props.watchlist.length;

    if (total === 0) {
        return 'No monitors yet';
    }

    return downCount.value > 0
        ? `${downCount.value} of ${total} down`
        : 'No outages';
});

const firstSegment = (url: string): string => url.split(/[/?]/)[1];

/** The settings have several pages, and all of them belong to the same section. */
const isCurrent = ({ href }: NavItem): boolean =>
    firstSegment(toUrl(href)) === firstSegment(page.url);
</script>

<template>
    <div class="contents">
        <a
            href="#content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:bg-primary focus:px-5 focus:py-3 focus:text-primary-foreground"
        >
            Skip to content
        </a>

        <header class="sticky top-0 z-40 bg-background">
            <div class="mx-auto max-w-[1440px] px-4 md:px-12">
                <div
                    class="flex h-14 items-center gap-6 border-b-3 border-foreground md:h-18"
                >
                    <Link
                        :href="dashboard()"
                        class="text-[1.75rem] leading-none font-black tracking-[-0.05em] md:text-[2.5rem]"
                    >
                        Pulse
                    </Link>
                    <PulseStrip />
                    <p
                        role="status"
                        :class="[
                            'hidden shrink-0 font-semibold md:block',
                            downCount > 0
                                ? 'text-destructive'
                                : 'text-muted-foreground',
                        ]"
                    >
                        {{ pulse }}
                    </p>
                    <div class="ml-auto hidden shrink-0 md:flex">
                        <Button variant="ghost" @click="isPaletteOpen = true">
                            <Search /> Search
                            <kbd
                                class="hidden font-sans text-sm text-muted-foreground lg:inline"
                            >
                                {{ SHORTCUT }}
                            </kbd>
                        </Button>
                        <Button variant="ghost" @click="isContentsOpen = true">
                            Contents <Menu />
                        </Button>
                    </div>
                </div>
            </div>
        </header>

        <nav
            aria-label="Sections"
            class="mx-auto hidden w-full max-w-[1440px] px-12 md:block"
        >
            <div class="flex h-12 items-stretch gap-8 border-b border-border">
                <Link
                    v-for="section in sections"
                    :key="section.title"
                    :href="section.href"
                    :aria-current="isCurrent(section) ? 'page' : undefined"
                    class="flex items-center border-b-4 border-transparent pt-1 font-semibold hover:border-border aria-[current=page]:border-foreground"
                >
                    {{ section.title }}
                </Link>
                <Link
                    :href="create()"
                    class="ml-auto flex items-center gap-1.5 font-semibold hover:underline"
                >
                    <Plus class="size-4" /> Add monitor
                </Link>
            </div>
        </nav>

        <div
            class="fixed inset-x-0 bottom-0 z-40 grid grid-cols-3 border-t-3 border-foreground bg-background pb-[env(safe-area-inset-bottom)] font-semibold md:hidden"
        >
            <Link
                :href="monitorsIndex()"
                :class="[
                    'flex h-14 items-center justify-center',
                    { 'text-destructive': downCount > 0 },
                ]"
            >
                {{ pulse }}
            </Link>
            <button
                type="button"
                class="flex h-14 items-center justify-center gap-2"
                @click="isPaletteOpen = true"
            >
                <Search class="size-4" /> Search
            </button>
            <button
                type="button"
                class="flex h-14 items-center justify-center gap-2 bg-primary text-primary-foreground"
                @click="isContentsOpen = true"
            >
                Contents <Menu class="size-4" />
            </button>
        </div>

        <ContentsMenu v-model:open="isContentsOpen" />
        <CommandPalette v-model:open="isPaletteOpen" />
    </div>
</template>
