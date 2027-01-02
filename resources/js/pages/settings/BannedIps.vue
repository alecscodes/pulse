<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import { Button } from '@/components/ui/button';
import { formatTime } from '@/lib/monitors';
import { destroy } from '@/routes/banned-ips';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

interface BannedIp {
    ip: string;
    reason: string | null;
    banned_at: string;
}

interface Props {
    bannedIps: BannedIp[];
}

defineProps<Props>();

const isConfirmingUnban = ref(false);
const ipToUnban = ref('');

const askToUnban = (ip: string): void => {
    ipToUnban.value = ip;
    isConfirmingUnban.value = true;
};

const unban = (): void => {
    router.delete(destroy.url(), {
        data: { ip: ipToUnban.value },
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Banned IPs" />

    <div>
        <HeadingSmall
            :title="`Banned IP addresses (${bannedIps.length})`"
            description="Addresses that were banned automatically."
        />

        <p v-if="bannedIps.length === 0" class="text-lg text-muted-foreground">
            No address is banned.
        </p>
        <ul v-else class="divide-y divide-border">
            <li
                v-for="bannedIp in bannedIps"
                :key="bannedIp.ip"
                class="flex flex-wrap items-center justify-between gap-4 py-4 first:pt-0"
            >
                <div class="min-w-0">
                    <p class="text-xl font-bold break-all">
                        {{ bannedIp.ip }}
                    </p>
                    <p class="wrap-anywhere text-muted-foreground">
                        {{ bannedIp.reason ?? 'No reason provided' }} ·
                        {{ formatTime(bannedIp.banned_at) }}
                    </p>
                </div>
                <Button variant="outline" @click="askToUnban(bannedIp.ip)">
                    Unban
                </Button>
            </li>
        </ul>

        <ConfirmDialog
            v-model:open="isConfirmingUnban"
            :title="`Unban ${ipToUnban}?`"
            description="This address can open Pulse again."
            confirm-label="Unban"
            @confirm="unban"
        />
    </div>
</template>
