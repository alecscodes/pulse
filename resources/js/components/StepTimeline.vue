<script setup lang="ts" generic="Step extends TimelineStep">
import type { TimelineStep } from '@/lib/monitors';
import { Check, Info, Send, TriangleAlert, X } from 'lucide-vue-next';
import { computed } from 'vue';

interface Props {
    steps: Step[];
}

const props = defineProps<Props>();

const STEPS = {
    up: { icon: Check, class: 'bg-foreground text-background' },
    down: {
        icon: X,
        class: 'bg-destructive text-destructive-foreground',
    },
    message: { icon: Send, class: 'bg-secondary text-secondary-foreground' },
    warning: {
        icon: TriangleAlert,
        class: 'bg-secondary text-secondary-foreground',
    },
    info: { icon: Info, class: 'bg-secondary text-secondary-foreground' },
};

/** The steps in the order they came, split where the day changes. */
const days = computed(() =>
    props.steps.reduce<{ date: string; steps: Step[] }[]>((days, step) => {
        const date = new Date(step.at).toLocaleDateString(undefined, {
            weekday: 'long',
            month: 'long',
            day: 'numeric',
        });
        const lastDay = days.at(-1);

        if (lastDay?.date === date) {
            lastDay.steps.push(step);
        } else {
            days.push({ date, steps: [step] });
        }

        return days;
    }, []),
);

const formatClock = (at: string): string =>
    new Date(at).toLocaleTimeString(undefined, {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });
</script>

<template>
    <div class="space-y-10">
        <section v-for="day in days" :key="day.date">
            <h3 class="mb-5 font-bold text-muted-foreground">{{ day.date }}</h3>
            <ol>
                <li
                    v-for="(step, index) in day.steps"
                    :key="`${step.at} ${index}`"
                    class="group grid grid-cols-[1.75rem_1fr] gap-x-4 sm:grid-cols-[6.5rem_1.75rem_1fr]"
                >
                    <time
                        :datetime="step.at"
                        class="hidden pt-1 text-sm whitespace-nowrap text-muted-foreground sm:block"
                    >
                        {{ formatClock(step.at) }}
                    </time>
                    <div class="flex flex-col items-center">
                        <span
                            :class="[
                                'flex size-7 shrink-0 items-center justify-center rounded-full',
                                STEPS[step.type].class,
                            ]"
                        >
                            <component
                                :is="STEPS[step.type].icon"
                                class="size-4"
                                aria-hidden="true"
                            />
                        </span>
                        <span
                            class="w-0.5 flex-1 bg-border group-last:hidden"
                            aria-hidden="true"
                        />
                    </div>
                    <div class="min-w-0 pb-7 group-last:pb-0">
                        <p class="text-lg leading-7 font-bold wrap-anywhere">
                            {{ step.title }}
                        </p>
                        <p
                            v-if="step.detail !== null"
                            class="wrap-anywhere text-muted-foreground"
                        >
                            {{ step.detail }}
                        </p>
                        <time
                            :datetime="step.at"
                            class="text-sm text-muted-foreground sm:hidden"
                        >
                            {{ formatClock(step.at) }}
                        </time>
                        <slot :step="step" />
                    </div>
                </li>
            </ol>
        </section>
    </div>
</template>
