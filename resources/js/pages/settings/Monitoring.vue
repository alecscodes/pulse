<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit, test, update } from '@/routes/monitoring';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface Props {
    has_telegram_bot_token: boolean;
    telegram_chat_id: string | null;
    digest_hour: number;
    timezone: string;
    timezones: string[];
}

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Monitoring settings',
                href: edit(),
            },
        ],
    },
});

const DIGEST_HOURS = Array.from({ length: 15 }, (_, index) => index + 6);

const SELECT_CLASSES =
    'h-9 w-full rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

const form = useForm({
    telegram_bot_token: '',
    remove_telegram_bot_token: false,
    telegram_chat_id: props.telegram_chat_id ?? '',
    digest_hour: props.digest_hour,
    timezone: props.timezone,
});

const isTesting = ref(false);

const canTest = computed(
    () =>
        form.telegram_chat_id.trim() !== '' &&
        (form.telegram_bot_token.trim() !== '' ||
            (props.has_telegram_bot_token && !form.remove_telegram_bot_token)),
);

function save(): void {
    form.submit(update(), {
        preserveScroll: true,
        onSuccess: () => {
            form.telegram_bot_token = '';
            form.remove_telegram_bot_token = false;
        },
    });
}

function sendTestMessage(): void {
    router.post(
        test.url(),
        {
            telegram_bot_token: form.telegram_bot_token,
            telegram_chat_id: form.telegram_chat_id,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (isTesting.value = true),
            onFinish: () => (isTesting.value = false),
        },
    );
}
</script>

<template>
    <Head title="Monitoring settings" />

    <div class="space-y-6">
        <HeadingSmall
            title="Monitoring settings"
            description="Configure Telegram notifications for monitor alerts"
        />

        <form class="space-y-6" @submit.prevent="save">
            <div class="grid gap-2">
                <Label for="telegram_bot_token">Telegram Bot Token</Label>
                <div class="flex gap-2">
                    <Input
                        id="telegram_bot_token"
                        v-model="form.telegram_bot_token"
                        name="telegram_bot_token"
                        type="password"
                        autocomplete="off"
                        :disabled="form.remove_telegram_bot_token"
                        :placeholder="
                            form.remove_telegram_bot_token
                                ? 'Will be removed when you save'
                                : has_telegram_bot_token
                                  ? 'Saved. Type a new one to replace it'
                                  : '123456789:ABCdefGHIjklMNOpqrsTUVwxyz'
                        "
                    />
                    <Button
                        v-if="has_telegram_bot_token"
                        type="button"
                        variant="outline"
                        @click="
                            form.remove_telegram_bot_token =
                                !form.remove_telegram_bot_token
                        "
                    >
                        {{ form.remove_telegram_bot_token ? 'Keep' : 'Remove' }}
                    </Button>
                </div>
                <InputError
                    class="mt-2"
                    :message="form.errors.telegram_bot_token"
                />
                <p class="text-sm text-muted-foreground">
                    Create a bot using @BotFather on Telegram to get your bot
                    token
                </p>
            </div>

            <div class="grid gap-2">
                <Label for="telegram_chat_id">Telegram Chat ID</Label>
                <Input
                    id="telegram_chat_id"
                    v-model="form.telegram_chat_id"
                    name="telegram_chat_id"
                    placeholder="123456789"
                />
                <InputError
                    class="mt-2"
                    :message="form.errors.telegram_chat_id"
                />
                <p class="text-sm wrap-anywhere text-muted-foreground">
                    Send a message to your bot and visit
                    https://api.telegram.org/bot&lt;your_bot_token&gt;/getUpdates
                    to find your chat ID
                </p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid content-start gap-2">
                    <Label for="digest_hour">Daily summary</Label>
                    <select
                        id="digest_hour"
                        v-model="form.digest_hour"
                        name="digest_hour"
                        :class="SELECT_CLASSES"
                    >
                        <option
                            v-for="hour in DIGEST_HOURS"
                            :key="hour"
                            :value="hour"
                        >
                            {{ String(hour).padStart(2, '0') }}:00
                        </option>
                    </select>
                    <InputError :message="form.errors.digest_hour" />
                </div>
                <div class="grid content-start gap-2">
                    <Label for="timezone">Timezone</Label>
                    <select
                        id="timezone"
                        v-model="form.timezone"
                        name="timezone"
                        :class="SELECT_CLASSES"
                    >
                        <option
                            v-for="name in timezones"
                            :key="name"
                            :value="name"
                        >
                            {{ name }}
                        </option>
                    </select>
                    <InputError :message="form.errors.timezone" />
                </div>
                <p class="text-sm text-muted-foreground sm:col-span-2">
                    Domains and SSL certificates that expire soon arrive in one
                    message at this time. Alerts about monitors going down are
                    always sent right away.
                </p>
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="form.processing">Save</Button>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="!canTest || isTesting || form.processing"
                    @click="sendTestMessage"
                >
                    {{ isTesting ? 'Sending...' : 'Test Message' }}
                </Button>
            </div>
        </form>
    </div>
</template>
