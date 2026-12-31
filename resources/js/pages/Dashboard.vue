<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import MonitorRow, { type ListedMonitor } from '@/components/MonitorRow.vue';
import ResponseChart from '@/components/ResponseChart.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/composables/useRefresh';
import {
    daysTone,
    describeDaysLeft,
    formatDuration,
    formatTime,
    formatUptime,
    type ResponseTime,
} from '@/lib/monitors';
import { create, index as monitorsIndex, show } from '@/routes/monitors';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Stats {
    total_monitors: number;
    up_monitors: number;
    down_monitors: number;
    paused_monitors: number;
    pending_monitors: number;
    uptime: number | null;
}

interface Renewal {
    monitor_id: number;
    type: 'Domain' | 'Certificate';
    name: string;
    /** Null when the certificate is not valid. */
    days: number | null;
}

interface Downtime {
    id: number;
    monitor_id: number;
    monitor_name: string;
    started_at: string;
    ended_at: string | null;
    duration_seconds: number | null;
}

interface Props {
    stats: Stats;
    /** The latest downtime comes first. */
    monitors: ListedMonitor[];
    renewals: Renewal[];
    recentDowntimes: Downtime[];
    responseTimes?: ResponseTime[];
}

const props = defineProps<Props>();

useRefresh(['stats', 'monitors', 'renewals', 'recentDowntimes']);
// The chart reads a day of checks, and gets a new point every ten minutes.
useRefresh(['responseTimes'], 10);

const LONG_HEADLINE = 60;

/** The first thing to know, written as the headline of a newspaper. */
const news = computed(() => {
    const { total_monitors, up_monitors, down_monitors, pending_monitors } =
        props.stats;
    const [latest] = props.monitors;

    if (total_monitors === 0) {
        return {
            headline: 'Nothing to watch yet',
            summary: 'Add a website or a server and Pulse checks it for you.',
        };
    }

    if (down_monitors > 0) {
        const others = down_monitors - 1;

        return {
            headline: `${latest.name} stops answering at ${formatTime(latest.down_since!)}`,
            summary: [
                latest.error_message,
                others > 0
                    ? `${others} more ${others === 1 ? 'monitor is' : 'monitors are'} down.`
                    : null,
            ]
                .filter((sentence) => sentence !== null)
                .join(' · '),
        };
    }

    if (up_monitors > 0) {
        return {
            headline: 'Everything is up',
            summary:
                up_monitors === 1
                    ? 'The monitor answers.'
                    : `All ${up_monitors} active monitors answer.`,
        };
    }

    return pending_monitors > 0
        ? {
              headline: 'The first checks are on their way',
              summary: 'The results show up here within a minute.',
          }
        : {
              headline: 'Everything is paused',
              summary: 'Resume a monitor to have it checked again.',
          };
});

const describeRenewal = ({ days }: Renewal) =>
    days === null
        ? { label: 'Invalid', tone: 'danger' }
        : { label: describeDaysLeft(days), tone: daysTone(days) };
</script>

<template>
    <Head title="Front page" />

    <div class="space-y-14">
        <section
            class="grid gap-10 lg:grid-cols-[1fr_auto] lg:items-end lg:gap-16"
        >
            <div class="min-w-0">
                <h1
                    :class="[
                        'text-balance wrap-anywhere',
                        news.headline.length > LONG_HEADLINE
                            ? 'text-figure'
                            : 'max-w-[14ch] text-title',
                        { 'text-destructive': stats.down_monitors > 0 },
                    ]"
                >
                    {{ news.headline }}
                </h1>
                <p class="mt-5 max-w-2xl text-xl wrap-anywhere">
                    {{ news.summary }}
                </p>
            </div>
            <div v-if="stats.uptime !== null">
                <p
                    class="text-[clamp(4rem,8vw,7.25rem)] leading-none font-extrabold tracking-[-0.05em]"
                >
                    {{ formatUptime(stats.uptime) }}
                </p>
                <p class="mt-2 text-muted-foreground">
                    Uptime in the last 30 days
                </p>
            </div>
            <Button v-if="stats.total_monitors === 0" as-child size="lg">
                <Link :href="create()">Add monitor</Link>
            </Button>
        </section>

        <template v-if="stats.total_monitors > 0">
            <div class="grid gap-x-12 gap-y-14 lg:grid-cols-2">
                <section class="min-w-0 lg:col-span-2">
                    <HeadingSmall
                        title="Response time"
                        description="All monitors, last 24 hours"
                    />
                    <ResponseChart :points="responseTimes" />
                </section>

                <section class="min-w-0">
                    <HeadingSmall title="Last 24 hours" />
                    <p
                        v-if="recentDowntimes.length === 0"
                        class="text-muted-foreground"
                    >
                        No downtime.
                    </p>
                    <ul v-else class="divide-y divide-border">
                        <li
                            v-for="downtime in recentDowntimes"
                            :key="downtime.id"
                            class="flex items-baseline justify-between gap-6 py-3 first:pt-0"
                        >
                            <Link
                                :href="show(downtime.monitor_id)"
                                class="min-w-0 truncate text-lg font-bold hover:underline"
                            >
                                {{ downtime.monitor_name }}
                            </Link>
                            <span class="shrink-0 text-right">
                                {{ formatTime(downtime.started_at) }} ·
                                <strong
                                    v-if="downtime.ended_at === null"
                                    class="text-destructive"
                                >
                                    still down
                                </strong>
                                <template v-else>
                                    {{
                                        formatDuration(
                                            downtime.duration_seconds ?? 0,
                                        )
                                    }}
                                </template>
                            </span>
                        </li>
                    </ul>
                </section>

                <section class="min-w-0">
                    <HeadingSmall title="Renews next" />
                    <p
                        v-if="renewals.length === 0"
                        class="text-muted-foreground"
                    >
                        No expiry dates known yet.
                    </p>
                    <ul v-else class="divide-y divide-border">
                        <li
                            v-for="renewal in renewals"
                            :key="`${renewal.type} ${renewal.monitor_id}`"
                            class="flex items-baseline justify-between gap-6 py-3 first:pt-0"
                        >
                            <Link
                                :href="show(renewal.monitor_id)"
                                class="min-w-0 truncate text-lg font-bold hover:underline"
                            >
                                {{ renewal.name }}
                            </Link>
                            <span class="shrink-0 text-right">
                                {{ renewal.type }} ·
                                <span
                                    :class="{
                                        'font-bold':
                                            describeRenewal(renewal).tone !==
                                            'ok',
                                        'text-destructive':
                                            describeRenewal(renewal).tone ===
                                            'danger',
                                    }"
                                >
                                    {{ describeRenewal(renewal).label }}
                                </span>
                            </span>
                        </li>
                    </ul>
                </section>
            </div>

            <section>
                <HeadingSmall title="Monitors">
                    <TextLink :href="monitorsIndex()">
                        All {{ stats.total_monitors }}
                    </TextLink>
                </HeadingSmall>
                <ol class="-mt-5">
                    <MonitorRow
                        v-for="(monitor, index) in monitors"
                        :key="monitor.id"
                        :monitor="monitor"
                        :number="index + 1"
                    />
                </ol>
            </section>
        </template>
    </div>
</template>
