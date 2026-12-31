<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    describeDomain,
    STATUS_BADGES,
    TONE_VARIANTS,
    type MonitorStatus,
    type MonitorSummary,
} from '@/lib/monitors';
import { dashboard } from '@/routes';
import { create, index as monitorsIndex, show } from '@/routes/monitors';
import { Head, Link } from '@inertiajs/vue3';
import {
    Activity,
    AlertCircle,
    AlertTriangle,
    Calendar,
    CheckCircle2,
    Globe,
    Plus,
    TrendingDown,
    TrendingUp,
} from 'lucide-vue-next';
import { computed } from 'vue';

interface Monitor {
    id: number;
    name: string;
    url: string;
    status: MonitorStatus;
    response_time: number | null;
}

interface DownMonitor {
    id: number;
    name: string;
    url: string;
    started_at?: string;
}

type Domain = Pick<
    MonitorSummary,
    | 'id'
    | 'name'
    | 'domain_name'
    | 'domain_status'
    | 'domain_expires_at'
    | 'domain_days_until_expiration'
>;

interface Stats {
    total_monitors: number;
    up_monitors: number;
    down_monitors: number;
    paused_monitors: number;
    pending_monitors: number;
    expiring_domains: number;
    expiring_certificates: number;
}

interface Props {
    stats: Stats;
    monitors: Monitor[];
    downMonitors: DownMonitor[];
    domains: Domain[];
}

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard().url,
            },
        ],
    },
});

const inactiveSummary = computed(() => {
    const { paused_monitors: paused, pending_monitors: pending } = props.stats;
    const parts = [
        paused > 0 ? `${paused} paused` : null,
        pending > 0 ? `${pending} pending` : null,
    ].filter(Boolean);

    return parts.length > 0 ? parts.join(', ') : 'All are being checked';
});

const domainRows = computed(() =>
    props.domains.map((domain) => ({
        ...domain,
        info: describeDomain(domain)!,
    })),
);
</script>

<template>
    <Head title="Dashboard" />

    <div
        class="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl p-4"
    >
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-3xl font-bold">Dashboard</h1>
                <p class="text-muted-foreground">
                    Overview of your monitoring system
                </p>
            </div>
            <Link :href="create()">
                <Button>
                    <Plus class="mr-2 h-4 w-4" />
                    Add Monitor
                </Button>
            </Link>
        </div>

        <div
            v-if="props.stats.total_monitors === 0"
            class="flex flex-col items-center justify-center rounded-xl border border-sidebar-border/70 p-12 dark:border-sidebar-border"
        >
            <Activity class="mb-4 h-12 w-12 text-muted-foreground" />
            <h2 class="mb-2 text-xl font-semibold">No monitors yet</h2>
            <p class="mb-4 text-center text-muted-foreground">
                Get started by creating your first monitor to track website
                uptime.
            </p>
            <Link :href="create()">
                <Button>Create Your First Monitor</Button>
            </Link>
        </div>

        <div v-else class="space-y-6">
            <!-- Stats Cards -->
            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium">
                            Total Monitors
                        </CardTitle>
                        <Activity class="h-4 w-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <div class="text-2xl font-bold">
                            {{ props.stats.total_monitors }}
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ inactiveSummary }}
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium"
                            >Up Monitors</CardTitle
                        >
                        <CheckCircle2
                            class="h-4 w-4 text-green-600 dark:text-green-400"
                        />
                    </CardHeader>
                    <CardContent>
                        <div
                            class="text-2xl font-bold text-green-600 dark:text-green-400"
                        >
                            {{ props.stats.up_monitors }}
                        </div>
                        <p class="text-xs text-muted-foreground">
                            <TrendingUp class="mr-1 inline h-3 w-3" />
                            Operational
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium"
                            >Down Monitors</CardTitle
                        >
                        <AlertTriangle class="h-4 w-4 text-destructive" />
                    </CardHeader>
                    <CardContent>
                        <div class="text-2xl font-bold text-destructive">
                            {{ props.stats.down_monitors }}
                        </div>
                        <p class="text-xs text-muted-foreground">
                            <TrendingDown class="mr-1 inline h-3 w-3" />
                            Requires attention
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium"
                            >Expiring Soon</CardTitle
                        >
                        <Calendar
                            class="h-4 w-4 text-orange-600 dark:text-orange-400"
                        />
                    </CardHeader>
                    <CardContent>
                        <div
                            class="text-2xl font-bold text-orange-600 dark:text-orange-400"
                        >
                            {{
                                props.stats.expiring_domains +
                                props.stats.expiring_certificates
                            }}
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ props.stats.expiring_domains }} domains,
                            {{ props.stats.expiring_certificates }} certificates
                            within 30 days
                        </p>
                    </CardContent>
                </Card>
            </div>

            <!-- Main Content Grid -->
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <!-- Recent Monitors -->
                <Card>
                    <CardHeader>
                        <div class="flex items-center justify-between">
                            <div>
                                <CardTitle>Recent Monitors</CardTitle>
                                <CardDescription>
                                    Latest monitored websites
                                </CardDescription>
                            </div>
                            <Link :href="monitorsIndex()">
                                <Button variant="ghost" size="sm">
                                    View All
                                </Button>
                            </Link>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <div
                            v-if="monitors.length === 0"
                            class="py-8 text-center text-sm text-muted-foreground"
                        >
                            No monitors found
                        </div>
                        <div v-else class="space-y-3">
                            <div
                                v-for="monitor in props.monitors"
                                :key="monitor.id"
                                class="group flex items-center justify-between gap-3 rounded-lg border p-3 transition-colors hover:bg-accent"
                            >
                                <Link
                                    :href="show(monitor.id)"
                                    class="flex min-w-0 flex-1 items-center gap-3"
                                >
                                    <div
                                        :class="[
                                            'flex h-10 w-10 shrink-0 items-center justify-center rounded-lg',
                                            monitor.status === 'down'
                                                ? 'bg-destructive/10 text-destructive'
                                                : monitor.status === 'up'
                                                  ? 'bg-green-500/10 text-green-600 dark:text-green-400'
                                                  : 'bg-muted text-muted-foreground',
                                        ]"
                                    >
                                        <Globe class="h-5 w-5" />
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <div class="truncate font-medium">
                                            {{ monitor.name }}
                                        </div>
                                        <div
                                            class="truncate text-sm text-muted-foreground"
                                        >
                                            {{ monitor.url }}
                                        </div>
                                    </div>
                                </Link>
                                <div class="flex items-center gap-2">
                                    <div
                                        v-if="monitor.response_time"
                                        class="text-xs text-muted-foreground"
                                    >
                                        {{ monitor.response_time }}ms
                                    </div>
                                    <Badge
                                        :variant="
                                            STATUS_BADGES[monitor.status]
                                                .variant
                                        "
                                        class="text-xs"
                                    >
                                        {{
                                            STATUS_BADGES[monitor.status].label
                                        }}
                                    </Badge>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <!-- Down Monitors -->
                <Card v-if="props.downMonitors.length > 0">
                    <CardHeader>
                        <div class="flex items-center gap-2">
                            <AlertTriangle class="h-5 w-5 text-destructive" />
                            <CardTitle>Down Monitors</CardTitle>
                        </div>
                        <CardDescription>
                            Monitors currently experiencing downtime
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div class="space-y-2">
                            <div
                                v-for="website in props.downMonitors"
                                :key="website.id"
                                class="flex items-center justify-between rounded-lg border border-destructive/20 bg-destructive/5 p-3 dark:border-destructive/30 dark:bg-destructive/10"
                            >
                                <Link :href="show(website.id)" class="flex-1">
                                    <div class="font-medium">
                                        {{ website.name }}
                                    </div>
                                    <div class="text-sm text-muted-foreground">
                                        {{ website.url }}
                                    </div>
                                    <div
                                        v-if="website.started_at"
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        Down since:
                                        {{
                                            new Date(
                                                website.started_at,
                                            ).toLocaleString()
                                        }}
                                    </div>
                                </Link>
                                <Badge variant="destructive" class="ml-2">
                                    Down
                                    <AlertCircle class="ml-1 h-3 w-3" />
                                </Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <!-- Domain Expiration -->
                <Card v-if="props.domains.length > 0">
                    <CardHeader>
                        <div class="flex items-center gap-2">
                            <Calendar class="h-5 w-5" />
                            <CardTitle>Domain Expiration</CardTitle>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <div class="space-y-2">
                            <div
                                v-for="domain in domainRows"
                                :key="domain.id"
                                class="flex items-center justify-between gap-2 rounded-lg border border-sidebar-border/70 p-3 transition-colors hover:bg-accent/50 dark:border-sidebar-border"
                            >
                                <Link :href="show(domain.id)" class="flex-1">
                                    <div class="font-medium">
                                        {{ domain.domain_name ?? domain.name }}
                                    </div>
                                    <div class="text-sm text-muted-foreground">
                                        {{ domain.info.detail }}
                                    </div>
                                </Link>
                                <Badge
                                    :variant="TONE_VARIANTS[domain.info.tone]"
                                    class="text-xs"
                                >
                                    {{ domain.info.label }}
                                </Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>
