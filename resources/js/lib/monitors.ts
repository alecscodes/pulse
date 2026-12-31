export type MonitorStatus = 'up' | 'down' | 'paused' | 'pending';

export interface MonitorSummary {
    id: number;
    name: string;
    url: string;
    is_active: boolean;
    check_interval: number;
    status: MonitorStatus;
    domain_status:
        | 'registered'
        | 'expired'
        | 'not_published'
        | 'not_registered'
        | 'failed'
        | 'not_applicable'
        | null;
    domain_expires_at: string | null;
    domain_days_until_expiration: number | null;
    domain_error_message: string | null;
    ssl_status: 'valid' | 'expired' | 'invalid' | 'unreachable' | null;
    ssl_expires_at: string | null;
    ssl_days_until_expiration: number | null;
    ssl_error_message: string | null;
}

/** A monitor as every page gets it, for the menu and the command palette. */
export interface WatchedMonitor {
    id: number;
    name: string;
    status: MonitorStatus;
}

export interface MonitorDay {
    date: string;
    status: 'up' | 'down' | 'none';
}

export interface ResponseTime {
    at: string;
    response_time: number;
}

export interface TimelineStep {
    type: 'up' | 'down' | 'message' | 'warning' | 'info';
    title: string;
    detail: string | null;
    at: string;
}

export interface ExpiryInfo {
    tone: 'ok' | 'warning' | 'danger' | 'muted';
    label: string;
    /** The date, or why there is none. */
    detail: string;
}

const EXPIRES_SOON_DAYS = 30;

/** The label of a status and its square in the menu. */
export const STATUSES: Record<
    MonitorStatus,
    { label: string; square: string }
> = {
    up: { label: 'Up', square: 'bg-foreground' },
    down: { label: 'Down', square: 'bg-down' },
    paused: { label: 'Paused', square: 'border-2 border-muted-foreground' },
    pending: { label: 'Not checked yet', square: 'bg-idle' },
};

/** Made once, because a list of monitors formats thousands of dates. */
const CALENDAR_DATE = new Intl.DateTimeFormat(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    timeZone: 'UTC',
});
const DAY = new Intl.DateTimeFormat(undefined, {
    month: 'short',
    day: 'numeric',
});
const DAY_AND_YEAR = new Intl.DateTimeFormat(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
});
const TIME = new Intl.DateTimeFormat(undefined, {
    hour: '2-digit',
    minute: '2-digit',
});

/** Format a calendar date (YYYY-MM-DD) without moving it to another day in the visitor's timezone. */
export function formatDate(date: string): string {
    return CALENDAR_DATE.format(new Date(`${date.slice(0, 10)}T00:00:00Z`));
}

/** Format the time of day, with the day in front when it is not today, and the year when it is not this year. */
export function formatTime(at: string): string {
    const date = new Date(at);
    const now = new Date();
    const time = TIME.format(date);

    if (date.toDateString() === now.toDateString()) {
        return time;
    }

    return date.getFullYear() === now.getFullYear()
        ? `${DAY.format(date)}, ${time}`
        : `${DAY_AND_YEAR.format(date)}, ${time}`;
}

/** Format a number of seconds with its two largest units, such as "2 h 14 min". */
export function formatDuration(seconds: number): string {
    const units = [
        { name: 'd', amount: Math.floor(seconds / 86400) },
        { name: 'h', amount: Math.floor(seconds / 3600) % 24 },
        { name: 'min', amount: Math.floor(seconds / 60) % 60 },
        { name: 's', amount: Math.floor(seconds) % 60 },
    ];
    const largest = units.findIndex(({ amount }) => amount > 0);

    return largest === -1
        ? '0 s'
        : units
              .slice(largest, largest + 2)
              .filter(({ amount }) => amount > 0)
              .map(({ name, amount }) => `${amount} ${name}`)
              .join(' ');
}

export function formatUptime(uptime: number | null): string {
    return uptime === null ? '–' : `${uptime}%`;
}

export function describeDaysLeft(days: number): string {
    if (days < 0) {
        return 'Expired';
    }

    if (days === 0) {
        return 'Expires today';
    }

    return days === 1 ? '1 day left' : `${days} days left`;
}

export function daysTone(days: number): ExpiryInfo['tone'] {
    if (days < 0) {
        return 'danger';
    }

    return days <= EXPIRES_SOON_DAYS ? 'warning' : 'ok';
}

const describeDays = (days: number, date: string): ExpiryInfo => ({
    tone: daysTone(days),
    label: describeDaysLeft(days),
    detail: formatDate(date),
});

export function describeDomain(monitor: MonitorSummary): ExpiryInfo | null {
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
    monitor: MonitorSummary,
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
