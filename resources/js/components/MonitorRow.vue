<script setup lang="ts">
import UptimeBar from '@/components/UptimeBar.vue';
import {
    formatTime,
    formatUptime,
    STATUSES,
    type MonitorDay,
    type MonitorStatus,
} from '@/lib/monitors';
import { show } from '@/routes/monitors';
import { Link } from '@inertiajs/vue3';

export interface ListedMonitor {
    id: number;
    name: string;
    url: string;
    status: MonitorStatus;
    error_message: string | null;
    /** Null unless the monitor is down. */
    down_since: string | null;
    uptime: number | null;
    daily_status: MonitorDay[];
}

interface Props {
    monitor: ListedMonitor;
    /** The place of the monitor in the list. */
    number: number;
    /** What else to say about the monitor, after its address. */
    details?: string[];
}

withDefaults(defineProps<Props>(), {
    details: () => [],
});
</script>

<template>
    <li
        class="relative grid grid-cols-[2rem_1fr_4.75rem] items-start gap-x-3 gap-y-4 border-b border-border py-5 hover:bg-muted md:grid-cols-[3rem_1fr_minmax(12rem,22rem)_7rem_auto] md:items-center md:gap-x-6"
    >
        <span class="pt-0.5 text-lg text-muted-foreground md:pt-0">
            {{ number }}
        </span>
        <div class="min-w-0">
            <h3
                class="line-clamp-2 text-xl leading-tight font-bold wrap-anywhere md:text-[1.625rem]"
            >
                <Link
                    :href="show(monitor.id)"
                    class="after:absolute after:inset-0"
                >
                    {{ monitor.name }}
                </Link>
            </h3>
            <p
                v-if="monitor.status === 'down'"
                class="mt-1 line-clamp-2 font-semibold wrap-anywhere text-destructive"
            >
                Down since {{ formatTime(monitor.down_since!)
                }}<template v-if="monitor.error_message !== null">
                    · {{ monitor.error_message }}</template
                >
            </p>
            <p v-else-if="monitor.status !== 'up'" class="mt-1 font-semibold">
                {{ STATUSES[monitor.status].label }}
            </p>
            <p
                class="mt-1 line-clamp-2 text-sm wrap-anywhere text-muted-foreground"
            >
                {{ [monitor.url, ...details].join(' · ') }}
            </p>
        </div>
        <UptimeBar
            :days="monitor.daily_status"
            :class="[
                'relative md:col-auto',
                $slots.default ? 'col-span-2' : 'col-span-full',
            ]"
        />
        <p
            class="col-start-3 row-start-1 text-right text-xl font-bold md:col-auto md:row-auto md:text-[1.625rem]"
        >
            <span class="sr-only">Uptime</span>
            {{ formatUptime(monitor.uptime) }}
        </p>
        <slot />
    </li>
</template>
