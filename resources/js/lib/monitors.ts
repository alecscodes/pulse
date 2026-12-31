export type MonitorStatus = 'up' | 'down' | 'paused' | 'pending';

export interface MonitorSummary {
    id: number;
    name: string;
    type: 'website' | 'ip';
    url: string;
    method: string;
    is_active: boolean;
    check_interval: number;
    status: MonitorStatus;
    domain_name: string | null;
    domain_status:
        | 'registered'
        | 'expired'
        | 'not_published'
        | 'not_registered'
        | 'failed'
        | 'not_applicable'
        | null;
    domain_source: string | null;
    domain_expires_at: string | null;
    domain_days_until_expiration: number | null;
    domain_error_message: string | null;
    domain_last_checked_at: string | null;
    ssl_status: 'valid' | 'expired' | 'invalid' | 'unreachable' | null;
    ssl_issuer: string | null;
    ssl_expires_at: string | null;
    ssl_days_until_expiration: number | null;
    ssl_error_message: string | null;
    ssl_last_checked_at: string | null;
}

export interface ExpiryInfo {
    tone: 'ok' | 'warning' | 'danger' | 'muted';
    label: string;
    /** The date, or why there is none. */
    detail: string;
}

type BadgeVariant = 'default' | 'secondary' | 'destructive';

const EXPIRES_SOON_DAYS = 30;

export const STATUS_BADGES: Record<
    MonitorStatus,
    { label: string; variant: BadgeVariant }
> = {
    up: { label: 'Up', variant: 'default' },
    down: { label: 'Down', variant: 'destructive' },
    paused: { label: 'Paused', variant: 'secondary' },
    pending: { label: 'Pending', variant: 'secondary' },
};

export const TONE_VARIANTS: Record<ExpiryInfo['tone'], BadgeVariant> = {
    ok: 'secondary',
    warning: 'default',
    danger: 'destructive',
    muted: 'secondary',
};

/** Format a calendar date (YYYY-MM-DD) without moving it to another day in the visitor's timezone. */
export function formatDate(date: string): string {
    return new Date(`${date.slice(0, 10)}T00:00:00Z`).toLocaleDateString(
        undefined,
        { year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC' },
    );
}

function describeDays(days: number, date: string): ExpiryInfo {
    const label =
        days < 0
            ? 'Expired'
            : days === 0
              ? 'Expires today'
              : days === 1
                ? '1 day left'
                : `${days} days left`;

    return {
        tone:
            days < 0 ? 'danger' : days <= EXPIRES_SOON_DAYS ? 'warning' : 'ok',
        label,
        detail: formatDate(date),
    };
}

export function describeDomain(
    monitor: Pick<
        MonitorSummary,
        'domain_status' | 'domain_expires_at' | 'domain_days_until_expiration'
    > &
        Partial<Pick<MonitorSummary, 'domain_error_message'>>,
): ExpiryInfo | null {
    const {
        domain_status: status,
        domain_expires_at: expiresAt,
        domain_days_until_expiration: days,
    } = monitor;

    if (status === 'expired') {
        return {
            tone: 'danger',
            label: 'Expired',
            detail: 'Expired at the registry, renew it now',
        };
    }

    if (expiresAt !== null && days !== null) {
        return describeDays(days, expiresAt);
    }

    switch (status) {
        case 'not_published':
            return {
                tone: 'muted',
                label: 'Not published',
                detail: 'Not public for this domain, enter it by hand',
            };
        case 'not_registered':
            return {
                tone: 'danger',
                label: 'Not registered',
                detail: 'The registry does not know this domain',
            };
        case 'failed':
            return {
                tone: 'muted',
                label: 'Unavailable',
                detail:
                    monitor.domain_error_message ??
                    'The registry did not answer',
            };
        default:
            return null;
    }
}

export function describeCertificate(
    monitor: Pick<
        MonitorSummary,
        | 'ssl_status'
        | 'ssl_expires_at'
        | 'ssl_days_until_expiration'
        | 'ssl_error_message'
    >,
): ExpiryInfo | null {
    const {
        ssl_status: status,
        ssl_expires_at: expiresAt,
        ssl_days_until_expiration: days,
    } = monitor;

    if (status === 'invalid') {
        return {
            tone: 'danger',
            label: 'Invalid',
            detail: monitor.ssl_error_message ?? 'Certificate is not valid',
        };
    }

    if (expiresAt !== null && days !== null) {
        return describeDays(days, expiresAt);
    }

    return status === 'unreachable'
        ? {
              tone: 'muted',
              label: 'Unavailable',
              detail: monitor.ssl_error_message ?? 'The server did not answer',
          }
        : null;
}
