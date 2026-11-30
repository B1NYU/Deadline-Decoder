export function formatDate(iso: string | null): string {
    if (!iso) {
        return '-';
    }

    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(
        new Date(iso),
    );
}

/**
 * Format a plain "YYYY-MM-DD" date without shifting it by the viewer's time zone.
 */
export function formatDateOnly(date: string): string {
    const [year = 0, month = 1, day = 1] = date.split('-').map(Number);

    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'full' }).format(
        new Date(year, month - 1, day),
    );
}
