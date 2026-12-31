<script setup lang="ts">
import Heading from '@/components/Heading.vue';
import MonitorForm, {
    type EditedMonitor,
} from '@/pages/Monitors/MonitorForm.vue';
import { edit, index as monitorsIndex } from '@/routes/monitors';
import { Head } from '@inertiajs/vue3';

interface Props {
    monitor: EditedMonitor;
}

defineProps<Props>();

defineOptions({
    layout: ({ monitor }: Props) => ({
        breadcrumbs: [
            { title: 'Monitors', href: monitorsIndex() },
            {
                title: 'Edit monitor',
                href: edit(monitor.id),
            },
        ],
    }),
});
</script>

<template>
    <Head title="Edit monitor" />

    <div>
        <Heading title="Edit monitor" :description="monitor.name" />

        <MonitorForm :key="monitor.id" :monitor="monitor" />
    </div>
</template>
