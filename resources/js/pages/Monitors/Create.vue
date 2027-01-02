<script setup lang="ts">
import Heading from '@/components/Heading.vue';
import MonitorForm from '@/pages/Monitors/MonitorForm.vue';
import { create, index as monitorsIndex } from '@/routes/monitors';
import { Head } from '@inertiajs/vue3';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Monitors',
                href: monitorsIndex(),
            },
            {
                title: 'Add monitor',
                href: create(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Add monitor" />

    <div>
        <Heading
            title="Add monitor"
            description="A website or a server that Pulse checks for you."
        />

        <MonitorForm />
    </div>
</template>
