<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import ResponseChart from '@/components/ResponseChart.vue';
import StepTimeline from '@/components/StepTimeline.vue';
import { Button } from '@/components/ui/button';
import UptimeBar from '@/components/UptimeBar.vue';
import { useRefresh } from '@/composables/useRefresh';
import {
    describeCertificate,
    describeDomain,
    formatDuration,
    formatTime,
    formatUptime,
    STATUSES,
    type MonitorDay,
    type MonitorSummary,
    type ResponseTime,
    type TimelineStep,
} from '@/lib/monitors';
import { destroy, edit, index as monitorsIndex, show } from '@/routes/monitors';
import { update as updateActive } from '@/routes/monitors/active';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface Check {
    id: number;
    status: 'up' | 'down';
    response_time: number | null;
    status_code: number | null;
    error_message: string | null;
    checked_at: string;
}

interface Downtime {
    id: number;
    started_at: string;
    ended_at: string | null;
    duration_seconds: number | null;
}

interface Monitor extends MonitorSummary {
    type: 'website' | 'ip';
    method: string;
    domain_name: string | null;
    domain_source: string | null;
    domain_last_checked_at: string | null;
    ssl_issuer: string | null;
    ssl_last_checked_at: string | null;
    enable_content_validation: boolean;
    expected_title: string | null;
    expected_content: string | null;
    uptime: number | null;
    last_response_time: number | null;
    recent_downtimes_count: number;
    daily_status: MonitorDay[];
    checks: Check[];
    downtimes: Downtime[];
}

interface LastDowntime {
    started_at: string;
    ended_at: string | null;
    steps: TimelineStep[];
}

interface Props {
    monitor: Monitor;
    lastDowntime: LastDowntime | null;
    responseTimes?: ResponseTime[];
}

const props = defineProps<Props>();

defineOptions({
    layout: ({ monitor }: Props) => ({
        breadcrumbs: [
            { title: 'Monitors', href: monitorsIndex() },
            { title: monitor.name, href: show(monitor.id) },
        ],
    }),
});

useRefresh(['monitor', 'lastDowntime', 'responseTimes']);

const DOWNTIMES_PER_PAGE = 10;

const statusLine = computed(() =>
    props.monitor.status === 'down' && props.lastDowntime !== null
        ? `Down since ${formatTime(props.lastDowntime.started_at)}`
        : STATUSES[props.monitor.status].label,
);

/** The longer the name, the smaller it is written. */
const nameSize = computed(() => {
    if (props.monitor.name.length > 40) {
        return 'text-figure';
    }

    return props.monitor.name.length > 16 ? 'text-title' : 'text-name';
});

const figures = computed(() => [
    { label: 'Uptime, 30 days', value: formatUptime(props.monitor.uptime) },
    {
        label: 'Last response',
        value:
            props.monitor.last_response_time === null
                ? '–'
                : `${props.monitor.last_response_time} ms`,
    },
    {
        label: 'Downtimes, 30 days',
        value: String(props.monitor.recent_downtimes_count),
    },
    {
        label: `Checked with ${props.monitor.type === 'ip' ? 'a ping' : props.monitor.method}`,
        value: formatDuration(props.monitor.check_interval),
    },
]);

const expiries = computed(() =>
    [
        {
            name: 'Domain',
            subject: props.monitor.domain_name,
            info: describeDomain(props.monitor),
            note:
                props.monitor.domain_source === 'manual'
                    ? 'Date entered by hand'
                    : null,
            checkedAt: props.monitor.domain_last_checked_at,
        },
        {
            name: 'Certificate',
            subject: props.monitor.ssl_issuer,
            info: describeCertificate(props.monitor),
            note: null,
            checkedAt: props.monitor.ssl_last_checked_at,
        },
    ].filter((expiry) => expiry.info !== null),
);

const downtimePage = ref(1);
const downtimePages = computed(() =>
    Math.ceil(props.monitor.downtimes.length / DOWNTIMES_PER_PAGE),
);
const listedDowntimes = computed(() =>
    props.monitor.downtimes.slice(
        (downtimePage.value - 1) * DOWNTIMES_PER_PAGE,
        downtimePage.value * DOWNTIMES_PER_PAGE,
    ),
);

const isChangingActive = ref(false);

const toggleActive = (): void => {
    router.patch(
        updateActive.url(props.monitor.id),
        { is_active: !props.monitor.is_active },
        {
            preserveScroll: true,
            onStart: () => (isChangingActive.value = true),
            onFinish: () => (isChangingActive.value = false),
        },
    );
};

const isConfirmingDelete = ref(false);

const deleteMonitor = (): void => {
    router.delete(destroy.url(props.monitor.id));
};
</script>

<template>
    <Head :title="monitor.name" />

    <div class="space-y-14">
        <section>
            <p
                :class="[
                    'text-section',
                    { 'text-destructive': monitor.status === 'down' },
                ]"
            >
                {{ statusLine }}
            </p>
            <h1 :class="['mt-3 wrap-anywhere', nameSize]">
                {{ monitor.name }}
            </h1>
            <div
                class="mt-6 flex flex-wrap items-center justify-between gap-x-8 gap-y-5"
            >
                <p class="min-w-0 text-xl wrap-anywhere">
                    <template v-if="monitor.type === 'ip'">
                        {{ monitor.url }}
                    </template>
                    <a
                        v-else
                        :href="monitor.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="underline underline-offset-4"
                    >
                        {{ monitor.url }}
                    </a>
                </p>
                <div class="flex flex-wrap gap-3">
                    <Button
                        variant="outline"
                        :disabled="isChangingActive"
                        @click="toggleActive"
                    >
                        {{ monitor.is_active ? 'Pause' : 'Resume' }}
                    </Button>
                    <Button as-child variant="outline">
                        <Link :href="edit(monitor.id)">Edit</Link>
                    </Button>
                    <Button
                        variant="destructive"
                        @click="isConfirmingDelete = true"
                    >
                        Delete
                    </Button>
                </div>
            </div>
        </section>

        <dl
            class="grid grid-cols-2 gap-x-6 gap-y-8 border-t-3 border-foreground pt-6 lg:grid-cols-4"
        >
            <div
                v-for="figure in figures"
                :key="figure.label"
                class="flex flex-col-reverse justify-end gap-2"
            >
                <dt class="text-muted-foreground">{{ figure.label }}</dt>
                <dd class="text-figure whitespace-nowrap">
                    {{ figure.value }}
                </dd>
            </div>
        </dl>

        <section>
            <HeadingSmall title="Last 90 days" />
            <UptimeBar :days="monitor.daily_status" class="h-14" />
        </section>

        <section class="min-w-0">
            <HeadingSmall title="Response time" description="Last 24 hours" />
            <ResponseChart
                :points="responseTimes"
                :check-interval="monitor.check_interval"
            />
        </section>

        <div class="grid gap-x-12 gap-y-14 lg:grid-cols-2">
            <section class="min-w-0">
                <HeadingSmall title="What happened last time" />
                <StepTimeline
                    v-if="lastDowntime !== null"
                    :steps="lastDowntime.steps"
                />
                <p v-else class="text-muted-foreground">
                    It has never been down.
                </p>
            </section>

            <div class="min-w-0 space-y-14">
                <section v-if="monitor.type === 'website'">
                    <HeadingSmall title="Domain and certificate" />
                    <p
                        v-if="expiries.length === 0"
                        class="text-muted-foreground"
                    >
                        No expiry dates known yet.
                    </p>
                    <ul v-else class="divide-y divide-border">
                        <li
                            v-for="expiry in expiries"
                            :key="expiry.name"
                            class="py-4 first:pt-0"
                        >
                            <div
                                class="flex items-baseline justify-between gap-6"
                            >
                                <h3 class="text-lg font-bold">
                                    {{ expiry.name }}
                                </h3>
                                <p
                                    :class="[
                                        'text-right text-lg font-bold',
                                        {
                                            'text-destructive':
                                                expiry.info!.tone === 'danger',
                                        },
                                    ]"
                                >
                                    {{ expiry.info!.label }}
                                </p>
                            </div>
                            <div
                                class="flex justify-between gap-6 text-muted-foreground"
                            >
                                <span class="wrap-anywhere">
                                    {{ expiry.subject }}
                                </span>
                                <span class="text-right wrap-anywhere">
                                    {{ expiry.info!.detail }}
                                </span>
                            </div>
                            <p
                                v-if="expiry.note !== null"
                                class="text-sm text-muted-foreground"
                            >
                                {{ expiry.note }}
                            </p>
                            <p
                                v-if="expiry.checkedAt !== null"
                                class="text-sm text-muted-foreground"
                            >
                                Checked at {{ formatTime(expiry.checkedAt) }}
                            </p>
                        </li>
                    </ul>
                </section>

                <section v-if="monitor.enable_content_validation">
                    <HeadingSmall title="What it should say" />
                    <dl class="space-y-3">
                        <div v-if="monitor.expected_title !== null">
                            <dt class="text-muted-foreground">Page title</dt>
                            <dd class="text-lg font-bold wrap-anywhere">
                                {{ monitor.expected_title }}
                            </dd>
                        </div>
                        <div v-if="monitor.expected_content !== null">
                            <dt class="text-muted-foreground">Text</dt>
                            <dd class="line-clamp-4 text-lg wrap-anywhere">
                                {{ monitor.expected_content }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section>
                    <HeadingSmall title="Recent checks" />
                    <p
                        v-if="monitor.checks.length === 0"
                        class="text-muted-foreground"
                    >
                        No checks yet.
                    </p>
                    <ul v-else class="divide-y divide-border">
                        <li
                            v-for="check in monitor.checks"
                            :key="check.id"
                            class="flex items-baseline justify-between gap-6 py-2.5 first:pt-0"
                        >
                            <span class="min-w-0 wrap-anywhere">
                                <strong
                                    :class="{
                                        'text-destructive':
                                            check.status === 'down',
                                    }"
                                >
                                    {{ STATUSES[check.status].label }}
                                </strong>
                                {{
                                    [
                                        check.status_code,
                                        check.status === 'down'
                                            ? null
                                            : `${check.response_time} ms`,
                                        check.error_message,
                                    ]
                                        .filter((detail) => detail !== null)
                                        .join(' · ')
                                }}
                            </span>
                            <time
                                :datetime="check.checked_at"
                                class="shrink-0 text-muted-foreground"
                            >
                                {{ formatTime(check.checked_at) }}
                            </time>
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <section v-if="monitor.downtimes.length > 0">
            <HeadingSmall title="Latest downtimes" />
            <ul class="divide-y divide-border">
                <li
                    v-for="downtime in listedDowntimes"
                    :key="downtime.id"
                    class="flex items-baseline justify-between gap-6 py-3 text-lg first:pt-0"
                >
                    <time :datetime="downtime.started_at">
                        {{ formatTime(downtime.started_at) }}
                    </time>
                    <strong
                        v-if="downtime.ended_at === null"
                        class="text-destructive"
                    >
                        Still down
                    </strong>
                    <strong v-else>
                        {{ formatDuration(downtime.duration_seconds ?? 0) }}
                    </strong>
                </li>
            </ul>
            <div v-if="downtimePages > 1" class="mt-6 flex items-center gap-4">
                <Button
                    variant="outline"
                    :disabled="downtimePage === 1"
                    @click="downtimePage--"
                >
                    Previous
                </Button>
                <span>{{ downtimePage }} of {{ downtimePages }}</span>
                <Button
                    variant="outline"
                    :disabled="downtimePage === downtimePages"
                    @click="downtimePage++"
                >
                    Next
                </Button>
            </div>
        </section>

        <ConfirmDialog
            v-model:open="isConfirmingDelete"
            :title="`Delete ${monitor.name}?`"
            description="Its checks and downtimes are deleted with it. This cannot be undone."
            confirm-label="Delete monitor"
            @confirm="deleteMonitor"
        />
    </div>
</template>
