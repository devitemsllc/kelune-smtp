/**
 * dayjs locale for the WordPress site locale, derived at runtime from `Intl`.
 *
 * @mantine/dates formats month and weekday names through dayjs. Shipping
 * `dayjs/locale/*` is not an option: the IIFE build would inline every pack.
 */
import dayjs from 'dayjs';

/** The dayjs locale registered under this name; the built-in `en` needs no work. */
const FALLBACK_LOCALE = 'en';

/**
 * WordPress writes locales as `pt_BR`, and adds variants BCP 47 has no subtag
 * for (`de_DE_formal`, `nl_NL_formal`), so anything past the region is dropped.
 */
function toBcp47(wpLocale: string): string {
  return wpLocale.split('_').slice(0, 2).join('-');
}

/**
 * Format a run of dates in one locale, in calendar order.
 *
 * `calendar: 'gregory'` is required: Intl otherwise picks the locale's own calendar
 * (Persian for fa_IR, Islamic/Hebrew for ar_SA / he_IL) and mislabels Mantine's grid.
 */
function names(bcp47: string, option: Intl.DateTimeFormatOptions, dates: Date[]): string[] {
  const formatter = new Intl.DateTimeFormat(bcp47, { ...option, timeZone: 'UTC', calendar: 'gregory' });
  return dates.map((date) => formatter.format(date));
}

/** dayjs locale built from `Intl`, or `en`. Never throws. */
function registerSiteLocale(): string {
  const wpLocale = window.keluneSmtp?.locale || 'en_US';

  // `en` is dayjs's built-in default.
  if ('en_US' === wpLocale || 'en' === wpLocale) {
    return FALLBACK_LOCALE;
  }

  const bcp47 = toBcp47(wpLocale);

  try {
    // Fixtures only: the dates are never shown, just the names they format to.
    const now = new Date();
    const year = now.getUTCFullYear();
    const months = Array.from({ length: 12 }, (_, i) => new Date(Date.UTC(year, i, 1)));

    // dayjs orders weekday arrays from Sunday; Date.UTC normalises a day-of-month
    // at or below zero back into the previous month, so no clamping is needed.
    const sunday = now.getUTCDate() - now.getUTCDay();
    const weekdays = Array.from(
      { length: 7 },
      (_, i) => new Date(Date.UTC(year, now.getUTCMonth(), sunday + i))
    );

    // Registered, not switched to: the third argument keeps global dayjs on `en`.
    dayjs.locale(
      bcp47,
      {
        name: bcp47,
        months: names(bcp47, { month: 'long' }, months),
        monthsShort: names(bcp47, { month: 'short' }, months),
        weekdays: names(bcp47, { weekday: 'long' }, weekdays),
        weekdaysShort: names(bcp47, { weekday: 'short' }, weekdays),
        // dayjs maps `dd` to weekdaysMin; Intl's `narrow` collides (T for both
        // Tuesday and Thursday), so the short form is used for both.
        weekdaysMin: names(bcp47, { weekday: 'short' }, weekdays),
      },
      true
    );

    return bcp47;
  } catch {
    return FALLBACK_LOCALE;
  }
}

/** Locale for `<DatesProvider>`, resolved once: registering is a side effect. */
let resolved: string | null = null;

export function datesLocale(): string {
  if (null === resolved) {
    resolved = registerSiteLocale();
  }
  return resolved;
}
