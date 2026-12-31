<script setup lang="ts">
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useAppearance } from '@/composables/useAppearance';
import { useNavigation } from '@/composables/useNavigation';
import { STATUSES } from '@/lib/monitors';
import { toUrl } from '@/lib/utils';
import { logout } from '@/routes';
import { create, edit, show } from '@/routes/monitors';
import { update as updateActive } from '@/routes/monitors/active';
import type { NavItem } from '@/types';
import { router, usePage } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import {
    ListboxContent,
    ListboxFilter,
    ListboxGroup,
    ListboxGroupLabel,
    ListboxItem,
    ListboxRoot,
    useFilter,
} from 'reka-ui';
import { computed, ref, watch } from 'vue';

interface Command {
    label: string;
    note?: string;
    run: () => void;
}

const page = usePage();
const { sections, settings } = useNavigation();
const { updateAppearance } = useAppearance();
const { contains } = useFilter({ sensitivity: 'base' });

const isOpen = defineModel<boolean>('open', { required: true });
const search = ref('');

watch(isOpen, () => {
    search.value = '';
});

useEventListener('keydown', (event: KeyboardEvent) => {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        isOpen.value = !isOpen.value;
    }
});

const visitCommand = ({ title, href, note }: NavItem): Command => ({
    label: title,
    note,
    run: () => router.visit(toUrl(href)),
});

/** What can be done with the monitor whose page is open. */
const currentMonitorCommands = computed<Command[]>(() => {
    const monitor = page.props.watchlist.find(({ id }) =>
        [show.url(id), edit.url(id)].includes(page.url),
    );

    if (monitor === undefined) {
        return [];
    }

    const isPaused = monitor.status === 'paused';

    return [
        {
            label: `${isPaused ? 'Resume' : 'Pause'} ${monitor.name}`,
            run: () =>
                router.patch(updateActive.url(monitor.id), {
                    is_active: isPaused,
                }),
        },
        {
            label: `Edit ${monitor.name}`,
            run: () => router.visit(edit.url(monitor.id)),
        },
    ];
});

const groups = computed(() =>
    [
        { name: 'This monitor', commands: currentMonitorCommands.value },
        {
            name: 'Monitors',
            commands: [
                ...page.props.watchlist.map((monitor) => ({
                    label: monitor.name,
                    note: STATUSES[monitor.status].label,
                    run: () => router.visit(show.url(monitor.id)),
                })),
                {
                    label: 'Add monitor',
                    run: () => router.visit(create.url()),
                },
            ],
        },
        { name: 'Pages', commands: sections.value.map(visitCommand) },
        { name: 'Settings', commands: settings.value.map(visitCommand) },
        {
            name: 'Theme',
            commands: [
                { label: 'Light', run: () => updateAppearance('light') },
                { label: 'Dark', run: () => updateAppearance('dark') },
                { label: 'System', run: () => updateAppearance('system') },
            ],
        },
        {
            name: 'Account',
            commands: [
                {
                    label: 'Log out',
                    run: () => {
                        router.flushAll();
                        router.post(logout.url());
                    },
                },
            ],
        },
    ]
        .map(({ name, commands }) => ({
            name,
            commands: commands.filter(({ label }) =>
                contains(`${name} ${label}`, search.value.trim()),
            ),
        }))
        .filter(({ commands }) => commands.length > 0),
);

const run = (command: Command): void => {
    isOpen.value = false;
    command.run();
};
</script>

<template>
    <Dialog v-model:open="isOpen">
        <DialogContent class="top-[12vh] translate-y-0 gap-0 p-0 sm:max-w-2xl">
            <DialogTitle class="sr-only">Search</DialogTitle>
            <DialogDescription class="sr-only">
                Find a page, a monitor or an action
            </DialogDescription>
            <ListboxRoot highlight-on-hover>
                <ListboxFilter
                    v-model="search"
                    auto-focus
                    aria-label="Search pages, monitors and actions"
                    placeholder="Search pages, monitors, actions"
                    class="h-16 w-full border-b-3 border-foreground bg-transparent pr-14 pl-5 text-xl font-semibold outline-none placeholder:font-normal placeholder:text-muted-foreground"
                />
                <ListboxContent
                    class="max-h-[60vh] scroll-py-10 overflow-y-auto pb-3"
                >
                    <p
                        v-if="groups.length === 0"
                        class="px-5 pt-5 pb-2 text-muted-foreground"
                    >
                        Nothing matches “{{ search }}”.
                    </p>
                    <ListboxGroup v-for="group in groups" :key="group.name">
                        <ListboxGroupLabel
                            class="px-5 pt-4 pb-1 text-sm font-semibold text-muted-foreground"
                        >
                            {{ group.name }}
                        </ListboxGroupLabel>
                        <ListboxItem
                            v-for="(command, index) in group.commands"
                            :key="`${index} ${command.label} ${command.note}`"
                            :value="`${group.name} ${index}`"
                            class="flex min-h-11 cursor-pointer items-center justify-between gap-4 px-5 text-lg data-highlighted:bg-primary data-highlighted:text-primary-foreground"
                            @select="run(command)"
                        >
                            <span class="truncate font-semibold">
                                {{ command.label }}
                            </span>
                            <span class="shrink-0 text-base opacity-75">
                                {{ command.note }}
                            </span>
                        </ListboxItem>
                    </ListboxGroup>
                </ListboxContent>
            </ListboxRoot>
        </DialogContent>
    </Dialog>
</template>
