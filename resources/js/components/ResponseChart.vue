<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';
import { formatTime, type ResponseTime } from '@/lib/monitors';
import { computed, ref } from 'vue';

interface Props {
    /** The average response every few minutes, or nothing while it loads. */
    points?: ResponseTime[];
    /** Seconds between two checks. Several monitors together use the longest one allowed. */
    checkInterval?: number;
}

const props = withDefaults(defineProps<Props>(), {
    checkInterval: 3600,
});

const WIDTH = 1000;
const HEIGHT = 200;
const TOP_SPACE = 10;
/** Each point stands for this many seconds. */
const POINT_SECONDS = 600;

const chart = computed(() => {
    const points = props.points ?? [];
    const times = points.map((point) => new Date(point.at).getTime());
    const start = times[0];
    const span = Math.max(times[times.length - 1] - start, 1);
    const peak = Math.max(...points.map((point) => point.response_time), 1);

    return {
        peak,
        coordinates: points.map((point, index) => ({
            ...point,
            time: times[index],
            left: ((times[index] - start) / span) * WIDTH,
            top: HEIGHT - (point.response_time / peak) * (HEIGHT - TOP_SPACE),
        })),
    };
});

/** The line breaks where an answer is missing. */
const line = computed(() => {
    const longestGap = (props.checkInterval + POINT_SECONDS) * 1000;

    return chart.value.coordinates
        .map(({ left, top, time }, index, coordinates) =>
            index > 0 && time - coordinates[index - 1].time <= longestGap
                ? `L${left} ${top}`
                : `M${left} ${top}h0`,
        )
        .join('');
});

const activeIndex = ref<number | null>(null);
const activePoint = computed(() =>
    activeIndex.value === null
        ? null
        : (chart.value.coordinates[activeIndex.value] ?? null),
);

const pointAt = (event: PointerEvent): void => {
    const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
    const left = ((event.clientX - box.left) / box.width) * WIDTH;
    const distances = chart.value.coordinates.map((point) =>
        Math.abs(point.left - left),
    );

    activeIndex.value = distances.indexOf(Math.min(...distances));
};
</script>

<template>
    <Skeleton v-if="points === undefined" class="h-60 w-full" />
    <p v-else-if="points.length < 2" class="text-muted-foreground">
        Not enough answers in the last 24 hours to draw a line.
    </p>
    <figure v-else>
        <div
            aria-hidden="true"
            class="relative border-b-2 border-foreground pt-8"
            @pointermove="pointAt"
            @pointerdown="pointAt"
            @pointerleave="activeIndex = null"
        >
            <span
                class="absolute top-0 left-0 bg-background pr-2 text-sm text-muted-foreground"
            >
                Slowest {{ chart.peak }} ms
            </span>
            <svg
                :viewBox="`0 0 ${WIDTH} ${HEIGHT}`"
                preserveAspectRatio="none"
                class="h-50 w-full overflow-visible"
            >
                <line
                    v-if="activePoint !== null"
                    :x1="activePoint.left"
                    :x2="activePoint.left"
                    y1="0"
                    :y2="HEIGHT"
                    vector-effect="non-scaling-stroke"
                    class="stroke-muted-foreground"
                />
                <path
                    :d="line"
                    fill="none"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    vector-effect="non-scaling-stroke"
                    class="stroke-foreground"
                />
            </svg>
            <div
                v-if="activePoint !== null"
                :class="[
                    'pointer-events-none absolute top-0 bg-foreground px-3 py-1 text-sm whitespace-nowrap text-background',
                    activePoint.left > WIDTH / 2
                        ? '-translate-x-full'
                        : 'translate-x-0',
                ]"
                :style="{ left: `${(activePoint.left / WIDTH) * 100}%` }"
            >
                <strong>{{ activePoint.response_time }} ms</strong>
                at {{ formatTime(activePoint.at) }}
            </div>
        </div>
        <figcaption
            class="mt-2 flex justify-between text-sm text-muted-foreground"
        >
            <span>{{ formatTime(points[0].at) }}</span>
            <span class="sr-only">to</span>
            <span>{{ formatTime(points[points.length - 1].at) }}</span>
        </figcaption>
        <div v-memo="[points]" class="sr-only">
            <table>
                <caption>
                    Response time in the last 24 hours
                </caption>
                <thead>
                    <tr>
                        <th scope="col">Time</th>
                        <th scope="col">Response</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="point in points" :key="point.at">
                        <td>{{ formatTime(point.at) }}</td>
                        <td>{{ point.response_time }} ms</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </figure>
</template>
