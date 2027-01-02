<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as monitorsIndex, show, store, update } from '@/routes/monitors';
import { Link, useForm } from '@inertiajs/vue3';
import { Plus, X } from 'lucide-vue-next';
import { computed, reactive } from 'vue';

type KeyValuePair = {
    key: string;
    value: string;
};

export interface EditedMonitor {
    id: number;
    name: string;
    type: 'website' | 'ip';
    url: string;
    method: 'GET' | 'POST';
    headers: KeyValuePair[];
    parameters: KeyValuePair[];
    check_interval: number;
    is_active: boolean;
    enable_content_validation: boolean;
    expected_title: string | null;
    expected_content: string | null;
    domain_manual_expires_at: string | null;
}

interface Props {
    /** The monitor to change, or nothing to add one. */
    monitor?: EditedMonitor;
}

const props = defineProps<Props>();

const form = useForm({
    name: props.monitor?.name ?? '',
    type: props.monitor?.type ?? 'website',
    url: props.monitor?.url ?? '',
    method: props.monitor?.method ?? 'GET',
    check_interval: props.monitor?.check_interval ?? 60,
    is_active: props.monitor?.is_active ?? true,
    enable_content_validation:
        props.monitor?.enable_content_validation ?? false,
    expected_title: props.monitor?.expected_title ?? '',
    expected_content: props.monitor?.expected_content ?? '',
    domain_manual_expires_at: props.monitor?.domain_manual_expires_at ?? '',
});

const METHODS = ['GET', 'POST'] as const;

type PairList = 'headers' | 'parameters';

const PAIR_LISTS: { field: PairList; label: string }[] = [
    { field: 'headers', label: 'Header' },
    { field: 'parameters', label: 'Parameter' },
];

/** The last row is always empty, ready to be filled in. */
const pairs = reactive<Record<PairList, KeyValuePair[]>>({
    headers: [...(props.monitor?.headers ?? []), { key: '', value: '' }],
    parameters: [...(props.monitor?.parameters ?? []), { key: '', value: '' }],
});

const isWebsite = computed(() => form.type === 'website');

const isFilled = ({ key, value }: KeyValuePair) =>
    key.trim() !== '' || value.trim() !== '';

const filledPairs = (list: PairList): KeyValuePair[] =>
    pairs[list]
        .filter(isFilled)
        .map(({ key, value }) => ({ key: key.trim(), value }));

/** Empty rows are not sent, so the server's row numbers skip them. */
const pairError = (list: PairList, index: number): string | undefined => {
    if (!isFilled(pairs[list][index])) {
        return undefined;
    }

    const errors: Record<string, string | undefined> = form.errors;
    const row = pairs[list].slice(0, index).filter(isFilled).length;

    return errors[`${list}.${row}.key`] ?? errors[`${list}.${row}.value`];
};

const save = (): void => {
    form.transform((data) => {
        const checksContent = isWebsite.value && data.enable_content_validation;

        return {
            ...data,
            method: isWebsite.value ? data.method : 'GET',
            headers: isWebsite.value ? filledPairs('headers') : [],
            parameters: isWebsite.value ? filledPairs('parameters') : [],
            enable_content_validation: checksContent,
            expected_title: checksContent ? data.expected_title || null : null,
            expected_content: checksContent
                ? data.expected_content || null
                : null,
            domain_manual_expires_at: isWebsite.value
                ? data.domain_manual_expires_at || null
                : null,
        };
    }).submit(
        props.monitor === undefined ? store() : update(props.monitor.id),
        { preserveScroll: true },
    );
};
</script>

<template>
    <form class="space-y-14" @submit.prevent="save">
        <fieldset class="grid gap-x-12 gap-y-6 lg:grid-cols-[1fr_2fr]">
            <legend class="contents">
                <HeadingSmall title="Where" />
            </legend>
            <div class="space-y-8">
                <div class="grid gap-3">
                    <span id="monitor-type" class="text-sm font-semibold">
                        Type
                    </span>
                    <div
                        role="group"
                        aria-labelledby="monitor-type"
                        class="flex gap-3"
                    >
                        <Button
                            type="button"
                            :variant="isWebsite ? 'default' : 'outline'"
                            :aria-pressed="isWebsite"
                            @click="form.type = 'website'"
                        >
                            Website
                        </Button>
                        <Button
                            type="button"
                            :variant="isWebsite ? 'outline' : 'default'"
                            :aria-pressed="!isWebsite"
                            @click="form.type = 'ip'"
                        >
                            IP
                        </Button>
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label for="monitor-url">
                        {{ isWebsite ? 'URL' : 'IP Address' }}
                    </Label>
                    <Input
                        id="monitor-url"
                        v-model="form.url"
                        name="url"
                        type="text"
                        required
                        :placeholder="
                            isWebsite
                                ? 'https://example.com'
                                : 'e.g. 192.168.1.1'
                        "
                        :aria-invalid="form.errors.url !== undefined"
                    />
                    <InputError :message="form.errors.url" />
                </div>
                <div class="grid gap-2">
                    <Label for="monitor-name">Name</Label>
                    <Input
                        id="monitor-name"
                        v-model="form.name"
                        name="name"
                        type="text"
                        required
                        :placeholder="isWebsite ? 'My Website' : 'My Server'"
                        :aria-invalid="form.errors.name !== undefined"
                    />
                    <InputError :message="form.errors.name" />
                </div>
            </div>
        </fieldset>

        <fieldset class="grid gap-x-12 gap-y-6 lg:grid-cols-[1fr_2fr]">
            <legend class="contents">
                <HeadingSmall title="How often" />
            </legend>
            <div class="space-y-8">
                <div class="grid gap-2">
                    <Label for="monitor-check_interval">
                        Check Interval (seconds)
                    </Label>
                    <Input
                        id="monitor-check_interval"
                        v-model.number="form.check_interval"
                        name="check_interval"
                        type="number"
                        required
                        min="30"
                        max="3600"
                        :aria-invalid="form.errors.check_interval !== undefined"
                    />
                    <InputError :message="form.errors.check_interval" />
                </div>
                <div>
                    <Label for="monitor-is_active" class="text-base">
                        <Checkbox
                            id="monitor-is_active"
                            v-model="form.is_active"
                        />
                        Active
                    </Label>
                    <InputError :message="form.errors.is_active" />
                </div>
            </div>
        </fieldset>

        <template v-if="isWebsite">
            <fieldset class="grid gap-x-12 gap-y-6 lg:grid-cols-[1fr_2fr]">
                <legend class="contents">
                    <HeadingSmall
                        title="What to send"
                        description="Headers and query or POST parameters, if the website needs them."
                    />
                </legend>
                <div class="min-w-0 space-y-8">
                    <div class="grid gap-3">
                        <span id="monitor-method" class="text-sm font-semibold">
                            HTTP Method
                        </span>
                        <div
                            role="group"
                            aria-labelledby="monitor-method"
                            class="flex gap-3"
                        >
                            <Button
                                v-for="method in METHODS"
                                :key="method"
                                type="button"
                                :variant="
                                    form.method === method
                                        ? 'default'
                                        : 'outline'
                                "
                                :aria-pressed="form.method === method"
                                @click="form.method = method"
                            >
                                {{ method }}
                            </Button>
                        </div>
                    </div>
                    <div v-for="{ field, label } in PAIR_LISTS" :key="field">
                        <div
                            v-for="(pair, index) in pairs[field]"
                            :key="index"
                            class="mb-3"
                        >
                            <div class="flex items-center gap-4">
                                <Input
                                    v-model="pair.key"
                                    :placeholder="`${label} Name`"
                                    :aria-label="`${label} Name`"
                                    class="flex-1"
                                />
                                <Input
                                    v-model="pair.value"
                                    :placeholder="`${label} Value`"
                                    :aria-label="`${label} Value`"
                                    class="flex-1"
                                />
                                <Button
                                    v-if="pairs[field].length > 1"
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    :aria-label="`Remove ${label} ${index + 1}`"
                                    @click="pairs[field].splice(index, 1)"
                                >
                                    <X />
                                </Button>
                            </div>
                            <InputError :message="pairError(field, index)" />
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="pairs[field].push({ key: '', value: '' })"
                        >
                            <Plus /> Add {{ label }}
                        </Button>
                    </div>
                </div>
            </fieldset>

            <fieldset class="grid gap-x-12 gap-y-6 lg:grid-cols-[1fr_2fr]">
                <legend class="contents">
                    <HeadingSmall
                        title="What it should say"
                        description="A page can answer and still be wrong. Pulse can check its title and its text."
                    />
                </legend>
                <div class="space-y-8">
                    <Label
                        for="monitor-enable_content_validation"
                        class="text-base"
                    >
                        <Checkbox
                            id="monitor-enable_content_validation"
                            v-model="form.enable_content_validation"
                        />
                        Enable Content Validation
                    </Label>
                    <template v-if="form.enable_content_validation">
                        <div class="grid gap-2">
                            <Label for="monitor-expected_title">
                                Expected Page Title
                            </Label>
                            <Input
                                id="monitor-expected_title"
                                v-model="form.expected_title"
                                name="expected_title"
                                type="text"
                                placeholder="Welcome to My Site"
                                :aria-invalid="
                                    form.errors.expected_title !== undefined
                                "
                            />
                            <InputError :message="form.errors.expected_title" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="monitor-expected_content">
                                Expected Content
                            </Label>
                            <textarea
                                id="monitor-expected_content"
                                v-model="form.expected_content"
                                name="expected_content"
                                rows="3"
                                class="w-full border-b-2 border-input bg-transparent py-2 text-lg placeholder:text-muted-foreground aria-invalid:border-destructive"
                                placeholder="Text that should appear in the response"
                                :aria-invalid="
                                    form.errors.expected_content !== undefined
                                "
                            />
                            <InputError
                                :message="form.errors.expected_content"
                            />
                        </div>
                    </template>
                </div>
            </fieldset>

            <fieldset class="grid gap-x-12 gap-y-6 lg:grid-cols-[1fr_2fr]">
                <legend class="contents">
                    <HeadingSmall
                        title="When the domain expires"
                        description="Pulse reads this date from the registry. Some registries, such as .de and .eu, do not publish it: enter it here to be reminded anyway."
                    />
                </legend>
                <div class="grid content-start gap-1">
                    <Label for="monitor-domain_manual_expires_at">
                        Expiration date (optional)
                    </Label>
                    <Input
                        id="monitor-domain_manual_expires_at"
                        v-model="form.domain_manual_expires_at"
                        name="domain_manual_expires_at"
                        type="date"
                        :aria-invalid="
                            form.errors.domain_manual_expires_at !== undefined
                        "
                    />
                    <InputError
                        :message="form.errors.domain_manual_expires_at"
                    />
                </div>
            </fieldset>
        </template>

        <div class="flex flex-wrap gap-4 border-t-3 border-foreground pt-6">
            <Button type="submit" size="lg" :disabled="form.processing">
                <template v-if="form.processing">Saving…</template>
                <template v-else>
                    {{ monitor === undefined ? 'Create' : 'Update' }} Monitor
                </template>
            </Button>
            <Button as-child variant="outline" size="lg">
                <Link
                    :href="
                        monitor === undefined
                            ? monitorsIndex()
                            : show(monitor.id)
                    "
                >
                    Cancel
                </Link>
            </Button>
        </div>
    </form>
</template>
