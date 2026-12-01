import type { ContactMethod, ReportReason } from '@/types/discovery';

/**
 * Parse a timestamp sent by the server. ISO 8601 strings carry their own
 * offset; bare database timestamps ("2026-01-31 12:00:00") are in UTC.
 */
export function parseServerDate(value: string | null | undefined): Date | null {
    if (!value) {
        return null;
    }

    const hasZone = /(?:Z|[+-]\d{2}:?\d{2})$/i.test(value);
    const normalized = hasZone ? value : `${value.replace(' ', 'T')}Z`;
    const date = new Date(normalized);

    return Number.isNaN(date.getTime()) ? null : date;
}

const dateFormatter = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
});

const dateTimeFormatter = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

const timeFormatter = new Intl.DateTimeFormat(undefined, {
    timeStyle: 'short',
});

export function formatDate(value: string | null | undefined): string {
    const date = parseServerDate(value);

    return date ? dateFormatter.format(date) : '—';
}

export function formatDateTime(value: string | null | undefined): string {
    const date = parseServerDate(value);

    return date ? dateTimeFormatter.format(date) : '—';
}

export function formatTime(value: string | null | undefined): string {
    const date = parseServerDate(value);

    return date ? timeFormatter.format(date) : '';
}

const relativeFormatter = new Intl.RelativeTimeFormat(undefined, {
    numeric: 'auto',
    style: 'short',
});

/**
 * Compact relative time ("5 min. ago", "yesterday") falling back to a date
 * once the moment is more than a week old.
 */
export function formatRelativeTime(
    value: string | null | undefined,
    now: number = Date.now(),
): string {
    const date = parseServerDate(value);

    if (!date) {
        return '';
    }

    const seconds = Math.round((date.getTime() - now) / 1000);
    const elapsed = Math.abs(seconds);

    if (elapsed < 45) {
        return 'now';
    }

    if (elapsed < 3600) {
        return relativeFormatter.format(Math.round(seconds / 60), 'minute');
    }

    if (elapsed < 86_400) {
        return relativeFormatter.format(Math.round(seconds / 3600), 'hour');
    }

    if (elapsed < 604_800) {
        return relativeFormatter.format(Math.round(seconds / 86_400), 'day');
    }

    return dateFormatter.format(date);
}

/**
 * A calendar-day label for separating groups of messages.
 */
export function formatDayLabel(value: string, now: Date = new Date()): string {
    const date = parseServerDate(value);

    if (!date) {
        return '';
    }

    const startOfDay = (day: Date): number =>
        new Date(day.getFullYear(), day.getMonth(), day.getDate()).getTime();
    const days = Math.round((startOfDay(now) - startOfDay(date)) / 86_400_000);

    if (days === 0) {
        return 'Today';
    }

    if (days === 1) {
        return 'Yesterday';
    }

    return dateFormatter.format(date);
}

let regionNames: Intl.DisplayNames | null | undefined;

/**
 * English country name for an ISO 3166-1 alpha-2 code, or the code itself
 * when the browser cannot resolve it.
 */
export function countryName(code: string | null | undefined): string {
    if (!code) {
        return '';
    }

    if (regionNames === undefined) {
        try {
            regionNames = new Intl.DisplayNames(['en'], { type: 'region' });
        } catch {
            regionNames = null;
        }
    }

    try {
        return regionNames?.of(code.toUpperCase()) ?? code;
    } catch {
        return code;
    }
}

/**
 * "failed_job" → "Failed job".
 */
export function humanize(value: string | null | undefined): string {
    if (!value) {
        return '';
    }

    const words = value.replace(/[_-]+/g, ' ').trim();

    return words.charAt(0).toUpperCase() + words.slice(1);
}

// Labels the server substitutes when a member does not share their name.
const PLACEHOLDER_LABELS = [
    'Anonymous match',
    'FaceMatch member',
    'Deleted account',
];

/**
 * How to refer to someone in a sentence: their shared name, or "this member"
 * when all we have is a placeholder label.
 */
export function personReference(label: string): string {
    return isPlaceholderLabel(label) ? 'this member' : label;
}

export function isPlaceholderLabel(label: string): boolean {
    return PLACEHOLDER_LABELS.includes(label);
}

export const REPORT_REASONS: { value: ReportReason; label: string }[] = [
    { value: 'fake_profile', label: 'Fake profile' },
    { value: 'harassment', label: 'Harassment' },
    { value: 'spam', label: 'Spam' },
    { value: 'inappropriate_content', label: 'Inappropriate content' },
    { value: 'impersonation', label: 'Impersonation' },
    { value: 'underage', label: 'Appears to be under 18' },
    { value: 'other', label: 'Something else' },
];

export function reportReasonLabel(reason: string): string {
    return (
        REPORT_REASONS.find((option) => option.value === reason)?.label ??
        humanize(reason)
    );
}

const CONTACT_LABELS: Record<ContactMethod, string> = {
    email: 'Email',
    phone: 'Phone',
    instagram: 'Instagram',
    telegram: 'Telegram',
    other: 'Contact',
};

export function contactMethodLabel(method: string): string {
    return CONTACT_LABELS[method as ContactMethod] ?? humanize(method);
}
