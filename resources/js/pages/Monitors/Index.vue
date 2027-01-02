<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Heading from '@/components/Heading.vue';
import MonitorRow, { type ListedMonitor } from '@/components/MonitorRow.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useRefresh } from '@/composables/useRefresh';
import {
    describeCertificate,
    describeDomain,
    formatDuration,
    formatTime,
    type ExpiryInfo,
    type MonitorSummary,
} from '@/lib/monitors';
import { create, destroy, edit } from '@/routes/monitors';
import { update as updateActive } from '@/routes/monitors/active';
import { Head, Link, router } from '@inertiajs/vue3';
import { MoreHorizontal, Plus } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Monitor extends MonitorSummary, ListedMonitor {
    last_checked_at: string | null;
    /** Null when the last check failed. */
    response_time: number | null;
    last_downtime_at: string | null;
}

interface Props {
    monitors: Monitor[];
}

const props = defineProps<Props>();

useRefresh(['monitors']);

type FilterName = 'All' | 'Down' | 'Up' | 'Not checked';

const activeFilter = ref<FilterName>('All');

const filters = computed<Record<FilterName, Monitor[]>>(() => ({
    All: props.monitors,
    Down: props.monitors.filter(({ status }) => status === 'down'),
    Up: props.monitors.filter(({ status }) => status === 'up'),
    'Not checked': props.monitors.filter(({ status }) =>
        ['paused', 'pending'].includes(status),
    ),
}));

const needsAttention = (expiry: ExpiryInfo | null): expiry is ExpiryInfo =>
    expiry?.tone === 'warning' || expiry?.tone === 'danger';

/** What is worth knowing without opening the monitor. */
const details = (monitor: Monitor): string[] => {
    const domain = describeDomain(monitor);
    const certificate = describeCertificate(monitor);

    return [
        `Every ${formatDuration(monitor.check_interval)}`,
        monitor.response_time === null ? null : `${monitor.response_time} ms`,
        monitor.last_checked_at === null
            ? null
            : `Checked at ${formatTime(monitor.last_checked_at)}`,
        monitor.last_downtime_at === null
            ? null
            : `Last downtime ended ${formatTime(monitor.last_downtime_at)}`,
        needsAttention(domain) ? `Domain: ${domain.label}` : null,
        needsAttention(certificate)
            ? `Certificate: ${certificate.label}`
            : null,
    ].filter((detail) => detail !== null);
};

const setActive = (monitor: Monitor): void => {
    router.patch(
        updateActive.url(monitor.id),
        { is_active: !monitor.is_active },
        { preserveScroll: true },
    );
};

const isConfirmingDelete = ref(false);
const monitorToDelete = ref<Monitor | null>(null);

const askToDelete = (monitor: Monitor): void => {
    monitorToDelete.value = monitor;
    isConfirmingDelete.value = true;
};

const deleteMonitor = (): void => {
    if (monitorToDelete.value !== null) {
        router.delete(destroy.url(monitorToDelete.value.id));
    }
};
</script>

<template>
    <Head title="Monitors" />

    <div>
        <Heading title="Monitors">
            <Button as-child size="lg">
                <Link :href="create()"><Plus /> Add monitor</Link>
            </Button>
        </Heading>

        <section
            v-if="monitors.length === 0"
            class="border-t-3 border-foreground pt-6"
        >
            <h2 class="text-section">Nothing to watch yet</h2>
            <p class="mt-2 text-muted-foreground">
                Add a website or a server and Pulse checks it for you.
            </p>
        </section>

        <template v-else>
            <div
                role="group"
                aria-label="Show"
                class="flex flex-wrap gap-x-6 border-b-3 border-foreground"
            >
                <button
                    v-for="(filtered, name) in filters"
                    :key="name"
                    type="button"
                    :aria-pressed="activeFilter === name"
                    class="border-b-4 border-transparent py-3 text-lg font-semibold text-muted-foreground hover:text-foreground aria-pressed:border-foreground aria-pressed:text-foreground"
                    @click="activeFilter = name"
                >
                    {{ name }}
                    <span>{{ filtered.length }}</span>
                </button>
            </div>

            <p
                v-if="filters[activeFilter].length === 0"
                class="py-8 text-lg text-muted-foreground"
            >
                No monitors here.
            </p>
            <ol v-else>
                <MonitorRow
                    v-for="(monitor, index) in filters[activeFilter]"
                    :key="monitor.id"
                    :monitor="monitor"
                    :number="index + 1"
                    :details="details(monitor)"
                >
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="`Actions for ${monitor.name}`"
                                class="relative -my-2 justify-self-end"
                            >
                                <MoreHorizontal />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem @select="setActive(monitor)">
                                {{ monitor.is_active ? 'Pause' : 'Resume' }}
                            </DropdownMenuItem>
                            <DropdownMenuItem as-child>
                                <Link :href="edit(monitor.id)">Edit</Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                variant="destructive"
                                @select="askToDelete(monitor)"
                            >
                                Delete
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </MonitorRow>
            </ol>
        </template>

        <ConfirmDialog
            v-model:open="isConfirmingDelete"
            :title="`Delete ${monitorToDelete?.name}?`"
            description="Its checks and downtimes are deleted with it. This cannot be undone."
            confirm-label="Delete monitor"
            @confirm="deleteMonitor"
        />
    </div>
</template>
