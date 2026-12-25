const day = new Intl.DateTimeFormat(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
/** A deadline in the reader's own time zone. */
export const when = (iso: string) => day.format(new Date(iso));

export function left(iso: string, now: number): string {
    const minutes = Math.floor((Date.parse(iso) - now) / 60000);
    if (minutes < 0) return 'resolving now';
    const [d, h, m] = [Math.floor(minutes / 1440), Math.floor(minutes / 60) % 24, minutes % 60];
    return d ? `${d} d ${h} h left` : h ? `${h} h ${m} min left` : `${m} min left`;
}
