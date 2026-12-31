<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Heading from '@/components/Heading.vue';
import StepTimeline from '@/components/StepTimeline.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import type { TimelineStep } from '@/lib/monitors';
import { destroy, index as logsIndex } from '@/routes/logs';
import { Head, router } from '@inertiajs/vue3';
import { formatDate, watchDebounced } from '@vueuse/core';
import { computed, reactive, ref } from 'vue';

interface Log {
    id: number;
    level: string;
    category: string;
    message: string;
    context: Record<string, unknown> | null;
    user: {
        id: number;
        name: string;
        email: string;
    } | null;
    ip_address: string | null;
    user_agent: string | null;
    created_at: string;
}

interface PaginatedLogs {
    data: Log[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number;
    to: number;
}

interface Monitor {
    id: number;
    name: string;
}

interface User {
    id: number;
    name: string;
    email: string;
}

interface Props {
    logs: PaginatedLogs;
    categories: string[];
    monitors: Monitor[];
    users: User[];
    levels: string[];
    /** Only the filters in use. */
    filters: {
        search?: string;
        category?: string;
        level?: string;
        user_id?: number;
        monitor_id?: number;
        date_from?: string;
        date_to?: string;
    };
}

const props = defineProps<Props>();

const NO_FILTERS = {
    search: '',
    category: '',
    level: '',
    monitor_id: '',
    user_id: '',
    date_from: '',
    date_to: '',
};

const toLocalTime = (date?: string): string =>
    date === undefined ? '' : formatDate(new Date(date), 'YYYY-MM-DDTHH:mm');

/** What the fields hold. The dates are in the visitor's time here, and in UTC on the server. */
const filters = reactive({
    ...NO_FILTERS,
    ...props.filters,
    date_from: toLocalTime(props.filters.date_from),
    date_to: toLocalTime(props.filters.date_to),
});
const activeFilters = computed(() =>
    Object.fromEntries(
        Object.entries(filters)
            .filter(([, value]) => value !== '')
            .map(([name, value]) => [
                name,
                ['date_from', 'date_to'].includes(name)
                    ? new Date(value).toISOString()
                    : value,
            ]),
    ),
);
const hasActiveFilters = computed(
    () => Object.keys(activeFilters.value).length > 0,
);

const showFilters = ref(false);
const showDeleteDialog = ref(false);

/** The kind of step each level is; the levels between are plain information. */
const STEP_TYPES: Record<string, TimelineStep['type']> = {
    emergency: 'down',
    alert: 'down',
    critical: 'down',
    error: 'down',
    warning: 'warning',
};

const steps = computed(() =>
    props.logs.data.map((log) => ({
        type: STEP_TYPES[log.level] ?? 'info',
        title: log.message,
        detail:
            [log.context?.monitor_name, log.context?.error]
                .filter((detail) => typeof detail === 'string')
                .join(' · ') || null,
        at: log.created_at,
        log,
    })),
);

const applyFilters = (): void => {
    router.get(logsIndex.url(), activeFilters.value, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const clearFilters = (): void => {
    Object.assign(filters, NO_FILTERS);
    applyFilters();
};

const goToPage = (page: number): void => {
    router.get(
        logsIndex.url(),
        { ...activeFilters.value, page },
        { preserveState: true },
    );
};

const deleteLogs = (): void => {
    router.delete(destroy.url(), {
        data: activeFilters.value,
        preserveScroll: true,
        onSuccess: clearFilters,
    });
};

watchDebounced(
    () => filters.search,
    (search) => {
        if (search !== (props.filters.search ?? '')) {
            applyFilters();
        }
    },
    { debounce: 400 },
);
</script>

<template>
    <Head title="Logs" />

    <div>
        <Heading title="Logs">
            <Button
                variant="outline"
                size="lg"
                :disabled="logs.total === 0"
                @click="showDeleteDialog = true"
            >
                Clear logs
            </Button>
        </Heading>

        <div class="mb-10 border-y-3 border-foreground pb-5">
            <div class="flex flex-wrap items-center gap-3">
                <Input
                    v-model="filters.search"
                    type="search"
                    aria-label="Search messages and categories"
                    placeholder="Search messages and categories"
                    class="h-16 min-w-60 flex-1 border-b-0 text-xl font-semibold placeholder:font-normal"
                />
                <Button
                    variant="outline"
                    :aria-expanded="showFilters"
                    aria-controls="log-filters"
                    @click="showFilters = !showFilters"
                >
                    Filters
                </Button>
                <Button
                    v-if="hasActiveFilters"
                    variant="ghost"
                    @click="clearFilters"
                >
                    Clear
                </Button>
            </div>

            <div
                v-show="showFilters"
                id="log-filters"
                class="grid gap-x-8 gap-y-6 pt-5 sm:grid-cols-2 lg:grid-cols-3"
            >
                <div class="grid gap-2">
                    <Label for="log-category">Category</Label>
                    <NativeSelect
                        id="log-category"
                        v-model="filters.category"
                        @change="applyFilters"
                    >
                        <option value="">All Categories</option>
                        <option
                            v-for="category in categories"
                            :key="category"
                            :value="category"
                        >
                            {{ category }}
                        </option>
                    </NativeSelect>
                </div>
                <div class="grid gap-2">
                    <Label for="log-monitor">Monitor</Label>
                    <NativeSelect
                        id="log-monitor"
                        v-model="filters.monitor_id"
                        @change="applyFilters"
                    >
                        <option value="">All Monitors</option>
                        <option
                            v-for="monitor in monitors"
                            :key="monitor.id"
                            :value="monitor.id"
                        >
                            {{ monitor.name }}
                        </option>
                    </NativeSelect>
                </div>
                <div class="grid gap-2">
                    <Label for="log-user">User</Label>
                    <NativeSelect
                        id="log-user"
                        v-model="filters.user_id"
                        @change="applyFilters"
                    >
                        <option value="">All Users</option>
                        <option
                            v-for="user in users"
                            :key="user.id"
                            :value="user.id"
                        >
                            {{ user.name }} ({{ user.email }})
                        </option>
                    </NativeSelect>
                </div>
                <div class="grid gap-2">
                    <Label for="log-level">Level</Label>
                    <NativeSelect
                        id="log-level"
                        v-model="filters.level"
                        @change="applyFilters"
                    >
                        <option value="">All Levels</option>
                        <option
                            v-for="level in levels"
                            :key="level"
                            :value="level"
                        >
                            {{ level }}
                        </option>
                    </NativeSelect>
                </div>
                <div class="grid gap-2">
                    <Label for="log-date-from">Date From</Label>
                    <Input
                        id="log-date-from"
                        v-model="filters.date_from"
                        type="datetime-local"
                        @change="applyFilters"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="log-date-to">Date To</Label>
                    <Input
                        id="log-date-to"
                        v-model="filters.date_to"
                        type="datetime-local"
                        @change="applyFilters"
                    />
                </div>
            </div>
        </div>

        <p v-if="steps.length === 0" class="text-lg text-muted-foreground">
            {{
                hasActiveFilters
                    ? 'No logs match these filters.'
                    : 'Nothing has happened yet.'
            }}
        </p>
        <StepTimeline v-else v-slot="{ step }" :steps="steps">
            <details class="mt-1">
                <summary
                    class="w-fit cursor-pointer text-sm text-muted-foreground hover:text-foreground"
                >
                    {{ step.log.level }} · {{ step.log.category }} ·
                    {{ step.log.user?.name ?? 'System' }}
                </summary>
                <dl
                    class="mt-3 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 text-sm wrap-anywhere"
                >
                    <template v-if="step.log.user !== null">
                        <dt class="text-muted-foreground">User</dt>
                        <dd>{{ step.log.user.email }}</dd>
                    </template>
                    <template v-if="step.log.ip_address !== null">
                        <dt class="text-muted-foreground">IP address</dt>
                        <dd>{{ step.log.ip_address }}</dd>
                    </template>
                    <template v-if="step.log.user_agent !== null">
                        <dt class="text-muted-foreground">Browser</dt>
                        <dd>{{ step.log.user_agent }}</dd>
                    </template>
                </dl>
                <pre
                    v-if="step.log.context !== null"
                    class="mt-3 overflow-x-auto bg-muted p-4 text-sm"
                    >{{ JSON.stringify(step.log.context, null, 2) }}</pre
                >
            </details>
        </StepTimeline>

        <div
            v-if="logs.last_page > 1"
            class="mt-10 flex flex-wrap items-center gap-4 border-t-3 border-foreground pt-6"
        >
            <Button
                variant="outline"
                :disabled="logs.current_page === 1"
                @click="goToPage(logs.current_page - 1)"
            >
                Previous
            </Button>
            <span>{{ logs.from }} to {{ logs.to }} of {{ logs.total }}</span>
            <Button
                variant="outline"
                :disabled="logs.current_page === logs.last_page"
                @click="goToPage(logs.current_page + 1)"
            >
                Next
            </Button>
        </div>

        <ConfirmDialog
            v-model:open="showDeleteDialog"
            :title="
                hasActiveFilters ? 'Delete these logs?' : 'Delete all logs?'
            "
            :description="
                hasActiveFilters
                    ? 'Every log that matches the filters is deleted. This cannot be undone.'
                    : 'Every log is deleted. This cannot be undone.'
            "
            confirm-label="Delete logs"
            @confirm="deleteLogs"
        />
    </div>
</template>
