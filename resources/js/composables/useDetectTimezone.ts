import { timezone } from '@/routes/monitoring';
import { router, usePage } from '@inertiajs/vue3';
import { onMounted } from 'vue';

/**
 * Tell the server which timezone an administrator is in, until one is chosen in the settings.
 */
export function useDetectTimezone(): void {
    const page = usePage();

    onMounted(() => {
        const detected = Intl.DateTimeFormat().resolvedOptions().timeZone;

        if (page.props.needsTimezone && detected) {
            router.patch(
                timezone.url(),
                { timezone: detected },
                {
                    async: true,
                    preserveScroll: true,
                    preserveState: true,
                    showProgress: false,
                },
            );
        }
    });
}
