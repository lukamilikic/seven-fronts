const day = new Intl.DateTimeFormat(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
/** A deadline in the reader's own time zone. */
export const when = (iso: string) => day.format(new Date(iso)).replace(/\s(?=[AP]M)/, '\u00a0');

/** The time to a deadline, or null once it has passed. */
export function left(iso: string, now: number): string | null {
    const minutes = Math.floor((Date.parse(iso) - now) / 60000);
    if (minutes < 0) return null;
    const [d, h, m] = [Math.floor(minutes / 1440), Math.floor(minutes / 60) % 24, minutes % 60];
    return d ? `${d} d ${h} h` : h ? `${h} h ${m} min` : `${m} min`;
}

/** A time zone in words: "Europe/Podgorica" is "Podgorica time". */
export const zone = (id: string) => (id === 'UTC' || id.startsWith('Etc/') ? id.replace('Etc/', '') : `${id.split('/').at(-1)!.replaceAll('_', ' ')} time`);
