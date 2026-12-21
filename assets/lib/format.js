/** 45 min, 3 h 20, 2 j 4 h (same rules as the "duration" Twig filter) */
export function formatDuration(minutes) {
    const m = Math.round(minutes);
    if (m < 60) return `${m} min`;
    if (m < 1440) return `${Math.trunc(m / 60)} h${m % 60 ? ` ${String(m % 60).padStart(2, '0')}` : ''}`;
    const hours = Math.trunc((m % 1440) / 60);
    return `${Math.trunc(m / 1440)} j${hours ? ` ${hours} h` : ''}`;
}
