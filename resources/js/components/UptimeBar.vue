<script setup lang="ts">
import { formatDate, type MonitorDay } from '@/lib/monitors';
import { computed } from 'vue';

interface Props {
    days: MonitorDay[];
}

const props = defineProps<Props>();

const DAYS = {
    up: { label: 'Up', class: 'bg-foreground' },
    down: { label: 'Had a downtime', class: 'bg-down' },
    none: { label: 'No data', class: 'bg-idle' },
};

const summary = computed(() => {
    const downDays = props.days
        .filter((day) => day.status === 'down')
        .map((day) => formatDate(day.date));

    return downDays.length === 0
        ? `Last ${props.days.length} days: no downtime`
        : `Last ${props.days.length} days: downtime on ${downDays.join(', ')}`;
});
</script>

<template>
    <div
        role="img"
        :aria-label="summary"
        class="flex h-6.5 gap-px sm:gap-[3px]"
    >
        <span
            v-for="day in days"
            :key="day.date"
            :title="`${formatDate(day.date)}: ${DAYS[day.status].label}`"
            :class="['flex-1', DAYS[day.status].class]"
        />
    </div>
</template>
