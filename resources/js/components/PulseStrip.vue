<script setup lang="ts">
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { STATUSES } from '@/lib/monitors';
import { show } from '@/routes/monitors';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();

const LIMIT = 40;

/** Too many squares cannot be told apart, so only the monitors in trouble stay. */
const monitors = computed(() =>
    page.props.watchlist.length > LIMIT
        ? page.props.watchlist
              .filter(({ status }) => status === 'down')
              .slice(0, LIMIT)
        : page.props.watchlist,
);
</script>

<template>
    <TooltipProvider :delay-duration="0">
        <nav aria-label="Monitors at a glance" class="flex min-w-0">
            <Tooltip v-for="monitor in monitors" :key="monitor.id">
                <TooltipTrigger as-child>
                    <Link
                        :href="show(monitor.id)"
                        :aria-label="`${monitor.name}, ${STATUSES[monitor.status].label}`"
                        class="group flex h-8 w-4 min-w-1.5 items-center pr-1"
                    >
                        <span
                            :class="[
                                'h-3 w-full transition-[height] group-hover:h-5 group-focus-visible:h-5',
                                STATUSES[monitor.status].square,
                            ]"
                        />
                    </Link>
                </TooltipTrigger>
                <TooltipContent>
                    {{ monitor.name }} ·
                    {{ STATUSES[monitor.status].label }}
                </TooltipContent>
            </Tooltip>
        </nav>
    </TooltipProvider>
</template>
