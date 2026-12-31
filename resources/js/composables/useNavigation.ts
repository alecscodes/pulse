import { dashboard } from '@/routes';
import { edit as editAppearance } from '@/routes/appearance';
import { index as bannedIpsIndex } from '@/routes/banned-ips';
import { index as logsIndex } from '@/routes/logs';
import { edit as editMonitoring } from '@/routes/monitoring';
import { index as monitorsIndex } from '@/routes/monitors';
import { edit as editProfile } from '@/routes/profile';
import { edit as editRegistration } from '@/routes/registration';
import { show as showTwoFactor } from '@/routes/two-factor';
import { edit as editPassword } from '@/routes/user-password';
import type { NavItem } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * The pages the user can open, shared by the menu, the settings and the command palette.
 */
export function useNavigation() {
    const page = usePage();

    const downCount = computed(
        () =>
            page.props.watchlist.filter(({ status }) => status === 'down')
                .length,
    );

    const isAdmin = computed(() => page.props.auth.user.is_admin);

    const sections = computed<NavItem[]>(() => [
        {
            title: 'Front page',
            href: dashboard(),
            note: 'What is happening now',
        },
        {
            title: 'Monitors',
            href: monitorsIndex(),
            note:
                downCount.value > 0
                    ? `${downCount.value} down`
                    : `${page.props.watchlist.length} watched`,
        },
        ...(isAdmin.value
            ? [
                  {
                      title: 'Logs',
                      href: logsIndex(),
                      note: 'Everything that happened, step by step',
                  },
              ]
            : []),
        {
            title: 'Settings',
            href: editProfile(),
            note:
                page.props.digestHour === null
                    ? 'Your account'
                    : `Summary at ${String(page.props.digestHour).padStart(2, '0')}:00`,
        },
    ]);

    const settings = computed<NavItem[]>(() => [
        { title: 'Profile', href: editProfile() },
        ...(isAdmin.value
            ? [
                  { title: 'Monitoring', href: editMonitoring() },
                  { title: 'Registration', href: editRegistration() },
                  { title: 'Banned IPs', href: bannedIpsIndex() },
              ]
            : []),
        { title: 'Password', href: editPassword() },
        { title: 'Two-Factor Auth', href: showTwoFactor() },
        { title: 'Appearance', href: editAppearance() },
    ]);

    return { downCount, sections, settings };
}
