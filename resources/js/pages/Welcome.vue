<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { GITHUB_REPO_URL } from '@/lib/constants';
import { dashboard, login, register } from '@/routes';
import { Head, Link, usePage } from '@inertiajs/vue3';

withDefaults(
    defineProps<{
        canRegister: boolean;
    }>(),
    {
        canRegister: true,
    },
);

const page = usePage();

const PROMISES = [
    {
        title: 'Every minute',
        text: 'Pulse opens your websites and pings your servers, and can check what the page says.',
    },
    {
        title: 'Within seconds',
        text: 'When something stops answering, Telegram tells you at once and again until it is back.',
    },
    {
        title: 'Every morning',
        text: 'Domains and certificates that expire soon arrive in one message, never in the middle of the night.',
    },
];
</script>

<template>
    <Head title="Up, or down" />

    <div
        class="mx-auto flex min-h-dvh max-w-[1440px] flex-col px-4 pb-10 md:px-12"
    >
        <header
            class="flex h-16 items-center justify-between border-b-3 border-foreground md:h-20"
        >
            <span
                class="text-[1.75rem] leading-none font-black tracking-[-0.05em] md:text-[2.5rem]"
            >
                Pulse
            </span>
            <nav class="flex gap-3">
                <Button v-if="page.props.auth.user" as-child>
                    <Link :href="dashboard()">Front page</Link>
                </Button>
                <template v-else>
                    <Button v-if="canRegister" as-child variant="ghost">
                        <Link :href="register()">Sign up</Link>
                    </Button>
                    <Button as-child>
                        <Link :href="login()">Log in</Link>
                    </Button>
                </template>
            </nav>
        </header>

        <main class="flex flex-1 flex-col justify-between gap-16 pt-10">
            <h1
                class="text-[clamp(4rem,12vw,10.5rem)] leading-[0.98] font-extrabold tracking-[-0.06em]"
            >
                Up, or down. Nothing else.
            </h1>

            <ul class="grid gap-8 md:grid-cols-3 md:gap-12">
                <li
                    v-for="promise in PROMISES"
                    :key="promise.title"
                    class="border-t-3 border-foreground pt-4"
                >
                    <h2 class="text-section">{{ promise.title }}</h2>
                    <p class="mt-2 text-lg text-muted-foreground">
                        {{ promise.text }}
                    </p>
                </li>
            </ul>
        </main>

        <footer
            class="mt-16 flex flex-wrap items-center justify-between gap-6 border-t border-border pt-6"
        >
            <p class="max-w-2xl text-muted-foreground">
                This instance is for personal use only, not a public service. To
                watch your own websites, clone the repository and host it
                yourself.
            </p>
            <Button as-child variant="outline">
                <a
                    :href="GITHUB_REPO_URL"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    Clone the repository
                </a>
            </Button>
        </footer>
    </div>
</template>
