<script setup lang="ts">
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import { Button } from '@/components/ui/button';
import { useNavigation } from '@/composables/useNavigation';
import { STATUSES } from '@/lib/monitors';
import { toUrl } from '@/lib/utils';
import { logout } from '@/routes';
import { create, index as monitorsIndex, show } from '@/routes/monitors';
import { edit as editProfile } from '@/routes/profile';
import { Link, router, usePage } from '@inertiajs/vue3';
import { X } from 'lucide-vue-next';
import {
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { computed } from 'vue';

const page = usePage();
const { sections } = useNavigation();

const isOpen = defineModel<boolean>('open', { required: true });

const LISTED_MONITORS = 8;

const listedMonitors = computed(() =>
    page.props.watchlist.slice(0, LISTED_MONITORS),
);

const close = (): void => {
    isOpen.value = false;
};
</script>

<template>
    <DialogRoot v-model:open="isOpen">
        <DialogPortal>
            <DialogContent
                class="dark fixed inset-0 z-50 overflow-y-auto bg-background text-foreground data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:slide-in-from-top-8"
            >
                <div
                    class="mx-auto flex min-h-full max-w-[1440px] flex-col px-4 pb-10 md:px-12"
                >
                    <div
                        class="flex h-16 items-center justify-between border-b-3 border-foreground"
                    >
                        <DialogTitle class="text-xl font-extrabold">
                            Contents
                        </DialogTitle>
                        <DialogDescription class="sr-only">
                            Every page, your monitors and your account
                        </DialogDescription>
                        <DialogClose as-child>
                            <Button variant="ghost">Close <X /></Button>
                        </DialogClose>
                    </div>

                    <div
                        class="grid flex-1 gap-12 pt-8 lg:grid-cols-[1fr_20rem]"
                    >
                        <nav aria-label="Contents">
                            <ul>
                                <li
                                    v-for="section in sections"
                                    :key="section.title"
                                    class="border-b border-border"
                                >
                                    <Link
                                        :href="section.href"
                                        class="group flex flex-col gap-x-8 py-3 sm:flex-row sm:items-baseline sm:justify-between"
                                        @click="close"
                                    >
                                        <span
                                            class="text-title transition-transform group-hover:translate-x-3 group-focus-visible:translate-x-3"
                                        >
                                            {{ section.title }}
                                        </span>
                                        <span
                                            class="text-lg text-muted-foreground group-hover:text-foreground"
                                        >
                                            {{ section.note }}
                                        </span>
                                    </Link>
                                </li>
                            </ul>
                        </nav>

                        <div class="flex flex-col gap-10">
                            <section>
                                <h2 class="mb-3 text-section">Your monitors</h2>
                                <ul v-if="listedMonitors.length > 0">
                                    <li
                                        v-for="monitor in listedMonitors"
                                        :key="monitor.id"
                                    >
                                        <Link
                                            :href="show(monitor.id)"
                                            class="flex items-center gap-3 py-1.5 text-lg hover:underline"
                                            @click="close"
                                        >
                                            <span
                                                :class="[
                                                    'size-3 shrink-0',
                                                    STATUSES[monitor.status]
                                                        .square,
                                                ]"
                                            />
                                            <span class="truncate">
                                                {{ monitor.name }}
                                            </span>
                                            <span
                                                v-if="monitor.status !== 'up'"
                                                class="ml-auto text-base text-muted-foreground"
                                            >
                                                {{
                                                    STATUSES[monitor.status]
                                                        .label
                                                }}
                                            </span>
                                        </Link>
                                    </li>
                                </ul>
                                <Link
                                    v-if="
                                        page.props.watchlist.length >
                                        LISTED_MONITORS
                                    "
                                    :href="monitorsIndex()"
                                    class="block py-1.5 text-lg underline underline-offset-4"
                                    @click="close"
                                >
                                    All {{ page.props.watchlist.length }}
                                </Link>
                                <Link
                                    :href="create()"
                                    class="block py-1.5 text-lg underline underline-offset-4"
                                    @click="close"
                                >
                                    Add monitor
                                </Link>
                            </section>

                            <section>
                                <h2 class="mb-3 text-section">Theme</h2>
                                <AppearanceTabs />
                            </section>

                            <section class="min-w-0">
                                <h2 class="mb-1 text-section">
                                    <Link
                                        :href="editProfile()"
                                        class="block truncate hover:underline"
                                        @click="close"
                                    >
                                        {{ page.props.auth.user.name }}
                                    </Link>
                                </h2>
                                <p class="truncate text-muted-foreground">
                                    {{ page.props.auth.user.email }}
                                </p>
                                <Button as-child variant="outline" class="mt-4">
                                    <Link
                                        :href="toUrl(logout())"
                                        method="post"
                                        as="button"
                                        data-test="logout-button"
                                        @click="router.flushAll()"
                                    >
                                        Log out
                                    </Link>
                                </Button>
                            </section>
                        </div>
                    </div>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
