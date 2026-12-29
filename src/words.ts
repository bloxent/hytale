import { httpErrorToHuman } from '@pterodactyl/sdk';
import { aboutOf, stopOf } from './api';
import { useExtensionTranslation } from './spoken';

export type Say = (key: string, values?: Record<string, string | number>) => string;

/** The words of resources/lang/<language>/ui.php, from the build. Text for people never stands in the code. */
export function useWords() {
    const { t: say, locale, ready } = useExtensionTranslation('ui');
    // The panel itself always reads from left to right, so the page says how its own words run.
    const dir = locale.slice(0, 2).toLowerCase() === 'ar' ? ('rtl' as const) : undefined;
    // Names, versions and folders keep their own direction inside an Arabic sentence. What has no letter at all, such as ">=0.7.0 <0.8.2", runs from the left.
    const t: Say = dir ? (key, values = {}) => say(key, Object.fromEntries(Object.entries(values).map(([name, value]) => [name, typeof value === 'string' ? `${/\p{L}/u.test(value) ? '\u2068' : '\u2066'}${value}\u2069` : value]))) : say;
    return { t, silent: !ready, locale, dir, problem: (error: unknown) => problem(t, error), stopped: (stop: string, about?: Record<string, string | number>) => stopped(t, stop, about) };
}

/** Why something was not done. The server names a setting by its short word; people know it by the name on the page. */
function stopped(t: Say, stop: string, about: Record<string, string | number> = {}): string {
    const name = typeof about.name === 'string' && /^\w+$/.test(about.name) ? t(`set.${about.name}`) : '';
    return t(`stops.${stop}`, name && !name.startsWith('set.') ? { ...about, name } : about);
}

function problem(t: Say, error: unknown): string {
    const stop = stopOf(error);
    if (stop) return stopped(t, stop, aboutOf(error));
    const status = (error as { response?: { status?: number } } | null)?.response?.status;
    if (status === undefined) return t('trouble.away');
    if (status === 403) return t('trouble.right');
    // "Too Many Attempts." is the panel's own, in English.
    if (status === 429) return t('trouble.other');
    // What the panel itself says is only worth reading when it is about the request, for example that the server is being installed.
    return (status < 500 && status !== 404 && httpErrorToHuman(error).trim()) || t('trouble.other');
}

const steps: [Intl.RelativeTimeFormatUnit, number][] = [
    ['year', 31_536_000],
    ['month', 2_592_000],
    ['day', 86_400],
    ['hour', 3600],
    ['minute', 60],
];

/** Seconds as the server counts them, or a date in words. */
const moment = (date: string | number) => new Date(typeof date === 'number' ? date * 1000 : date);

/** "3 hours ago", in the language of the reader. */
export function ago(date: string | number, locale: string): string {
    const seconds = (moment(date).getTime() - Date.now()) / 1000;
    const format = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
    const [unit, size] = steps.find(([, size]) => Math.abs(seconds) >= size) ?? ['second', 0];
    return format.format(size ? Math.trunc(seconds / size) : 0, unit);
}

/** "10 Dec 2026": the American order can be read in two ways. */
const dates = (locale: string) => (locale.startsWith('en') ? 'en-GB' : locale);
export const exactly = (date: string | number, locale: string) => new Intl.DateTimeFormat(dates(locale), { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }).format(moment(date));
/** "one, two", with the comma of the language. */
export const listed = (all: string[], locale: string) => {
    if (!locale.startsWith('ar')) return all.join(locale.startsWith('zh') ? '、' : ', ');
    return all.length ? `\u2067${all.map((one) => `\u2068${one}\u2069`).join('، ')}\u2069` : '';
};

export const size = (bytes: number, locale: string) => {
    const [value, unit] = bytes >= 1_073_741_824 ? [bytes / 1_073_741_824, 'gigabyte'] : bytes >= 1_048_576 ? [bytes / 1_048_576, 'megabyte'] : [bytes / 1024, 'kilobyte'];
    return new Intl.NumberFormat(locale, { style: 'unit', unit, maximumFractionDigits: 1 }).format(value);
};
/** From megabytes, the way the panel keeps memory. A little is not said to be nothing. */
export const gigabytes = (megabytes: number, locale: string) => (megabytes > 0 && megabytes < 1024 ? new Intl.NumberFormat(locale, { style: 'unit', unit: 'megabyte', maximumFractionDigits: 0 }).format(megabytes) : new Intl.NumberFormat(locale, { style: 'unit', unit: 'gigabyte', maximumFractionDigits: 1 }).format(megabytes / 1024));
export const span = (minutes: number, locale: string) => {
    const [value, unit] = minutes >= 2880 ? [minutes / 1440, 'day'] : minutes >= 120 ? [minutes / 60, 'hour'] : [minutes, 'minute'];
    return new Intl.NumberFormat(locale, { style: 'unit', unit, unitDisplay: 'long', maximumFractionDigits: 0 }).format(Math.floor(value));
};
