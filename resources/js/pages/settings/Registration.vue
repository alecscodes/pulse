<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { update } from '@/routes/registration';
import { Head, useForm } from '@inertiajs/vue3';

interface Props {
    registration_enabled: boolean;
}

const props = defineProps<Props>();

const form = useForm({ registration_enabled: props.registration_enabled });

const save = (): void => {
    form.submit(update(), { preserveScroll: true });
};
</script>

<template>
    <Head title="Registration settings" />

    <div class="space-y-6">
        <HeadingSmall
            title="Registration settings"
            description="Control whether users can register new accounts"
        />

        <form class="space-y-6" @submit.prevent="save">
            <div class="flex items-start gap-x-4">
                <Checkbox
                    id="registration_enabled"
                    v-model="form.registration_enabled"
                    name="registration_enabled"
                />
                <div class="space-y-1">
                    <Label for="registration_enabled" class="text-lg">
                        Enable user registration
                    </Label>
                    <p class="text-muted-foreground">
                        When enabled, anyone who can open this site can create
                        an account. When disabled, nobody can, except for the
                        very first account.
                    </p>
                    <InputError :message="form.errors.registration_enabled" />
                </div>
            </div>

            <Button type="submit" :disabled="form.processing">Save</Button>
        </form>
    </div>
</template>
