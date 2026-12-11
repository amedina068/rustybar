const numberFormat = new Intl.NumberFormat('en-US');
const compactFormat = new Intl.NumberFormat('en-US', {
    notation: 'compact',
    maximumFractionDigits: 1,
});

export function formatNumber(value: number): string {
    return numberFormat.format(value);
}

/** 1,240 becomes 1.2K. Numbers below 10,000 stay exact. */
export function formatCount(value: number): string {
    return value < 10000
        ? numberFormat.format(value)
        : compactFormat.format(value);
}

/** A short age, for example "4m ago", or "in 3d" for a future time. */
export function timeAgo(
    iso: string | null | undefined,
    now: number = Date.now(),
): string {
    if (!iso) {
        return '—';
    }

    const diff = Math.round((now - new Date(iso).getTime()) / 1000);
    const span = duration(Math.abs(diff));

    return diff < 0 ? `in ${span}` : `${span} ago`;
}

function duration(seconds: number): string {
    if (seconds < 60) {
        return `${seconds}s`;
    }

    const minutes = Math.floor(seconds / 60);

    if (minutes < 60) {
        return `${minutes}m`;
    }

    const hours = Math.floor(minutes / 60);

    if (hours < 48) {
        return `${hours}h`;
    }

    const days = Math.floor(hours / 24);

    return days < 60 ? `${days}d` : `${Math.floor(days / 30)}mo`;
}

/** The full date and time in UTC, for a title attribute. */
export function formatDateTime(iso: string | null | undefined): string {
    if (!iso) {
        return '';
    }

    return new Date(iso)
        .toISOString()
        .replace('T', ' ')
        .replace(/\.\d+Z$/, ' UTC')
        .replace(/Z$/, ' UTC');
}

export function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / 1024 / 1024).toFixed(2)} MB`;
}

/** A value of a free-form JSON object as one line. */
export function stringify(value: unknown): string {
    if (value === null || value === undefined) {
        return 'null';
    }

    if (typeof value === 'string') {
        return value;
    }

    return JSON.stringify(value);
}
