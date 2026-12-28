/*
 * Turns UTC instants into the viewer's local time, day first.
 *
 * The server writes every date in UTC (src/Service/DateTimeFormatter.php), so the
 * HTML is the same for all visitors and can be cached. This module writes the same
 * styles in the viewer's zone. Keep both in step:
 *
 *   full      "Sun, 27 Sep 2026, 01:30 UTC+2"
 *   datetime  "Sun 27 Sep, 01:30 UTC+2"   (year only when it is not this year)
 *   short     "27 Sep"                    (year only when it is not this year)
 *   month     "Sep 2026"
 *   day       "Sun 27 Sep"                (year only when it is not this year)
 *   ago       "just now", "12 min ago", "3 h ago" (same day), "yesterday",
 *             "3 days ago" up to a week, then as short; days by the viewer's calendar
 *   age       as ago, but after a week "8 days ago", "2 months ago", "1 year ago";
 *             ahead the same steps with "in": "in 3 h", "tomorrow", "in 5 days"
 *
 * Every clock time carries its zone as UTC±n ("UTC", "UTC+2", "UTC−4", "UTC+5:30"),
 * never an abbreviation: "CST" can mean China, Cuba, or Central Standard Time. The
 * minus is U+2212, like the rating changes.
 */

// Names that all mean UTC itself.
const UTC_NAMES = /^(?:Etc\/)?(?:UTC|UCT|Universal|Zulu|Greenwich|GMT(?:[+-]?0)?)$/;

export function isUtc(zone) {
    return UTC_NAMES.test(zone);
}

export function isValidZone(zone) {
    try {
        new Intl.DateTimeFormat('en-US', { timeZone: zone });
        return true;
    } catch {
        return false;
    }
}

/**
 * The zone to show times in: the one a logged-in player chose in their profile
 * (<html data-user-timezone>), else the browser's, else UTC.
 */
export function viewerTimeZone(root = document.documentElement) {
    let browserZone;
    try {
        browserZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    } catch {
        browserZone = undefined;
    }

    for (const zone of [root.dataset.userTimezone, browserZone]) {
        if (zone && isValidZone(zone)) {
            return zone;
        }
    }

    return 'UTC';
}

const formatters = new Map();

// Every part of one moment in one zone, e.g. { weekday: 'Sun', day: '27', ... }.
// en-US spells months and weekdays like PHP ("Sep", not the British "Sept").
function partsOf(date, zone) {
    let formatter = formatters.get(zone);
    if (!formatter) {
        formatter = new Intl.DateTimeFormat('en-US', {
            timeZone: zone,
            weekday: 'short',
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
            timeZoneName: 'shortOffset',
        });
        formatters.set(zone, formatter);
    }

    const parts = {};
    for (const { type, value } of formatter.formatToParts(date)) {
        parts[type] = value;
    }

    // Some engines wrote midnight as "24"; always two digits, 00 to 23.
    parts.hour = parts.hour === '24' ? '00' : parts.hour.padStart(2, '0');
    parts.minute = parts.minute.padStart(2, '0');

    return parts;
}

/**
 * A zone as the time zone field lists it: "America/New_York" is "America / New York".
 * The server side has the same (DateTimeExtension::zoneName).
 */
export function zoneName(zone) {
    return zone.replaceAll('/', ' / ').replaceAll('_', ' ');
}

/**
 * The zone's offset at that moment as UTC±n: "UTC+2" in a Berlin summer, "UTC+1" in
 * its winter, and plain "UTC" whenever the offset is zero.
 */
export function zoneLabel(zone, date = new Date()) {
    // The browser writes "GMT", "GMT+2", "GMT-4", or "GMT+5:30".
    const offset = partsOf(date, zone).timeZoneName.replace(/^GMT/, '');
    if (offset === '' || /^[+\-\u2212]0(?::00)?$/.test(offset)) {
        return 'UTC';
    }

    return `UTC${offset.replace('-', '\u2212')}`;
}

/** The time of day in a zone: "22:00 UTC+2". A line break never parts the two. */
export function localClock(date, zone) {
    const p = partsOf(date, zone);

    return `${p.hour}:${p.minute}\u00a0${zoneLabel(zone, date)}`;
}

/**
 * @param {Date} date the moment to show
 * @param {string} style full, datetime, short, month, day, ago, or age
 * @param {string} zone an IANA zone such as "Europe/Berlin"
 * @param {Date} now decides whether the year is needed – in the viewer's zone,
 *                   so a date on 1 January is "this year" by the viewer's calendar
 * @returns {string|null} null for an unknown style
 */
export function formatLocal(date, style, zone, now = new Date()) {
    const parts = localParts(date, style, zone, now);

    return parts === null ? null : parts.map((part) => part.text).join(' ');
}

/**
 * The same text in its parts, in reading order: a date with a clock is the date
 * and the clock with its zone, any other date is one part. A page may break the
 * line between two parts and nowhere else. The order, and the comma that leads
 * from one part to the next, are decided here only; nothing else may know which
 * part comes first. The server's side is DateTimeFormatter::parts().
 *
 * @param {Date} date
 * @param {string} style
 * @param {string} zone
 * @param {Date} now
 * @returns {{kind: 'date'|'clock', text: string}[]|null} null for an unknown style
 */
export function localParts(date, style, zone, now = new Date()) {
    const p = partsOf(date, zone);
    const year = p.year !== partsOf(now, zone).year ? ` ${p.year}` : '';
    const only = (text) => [{ kind: 'date', text }];
    const withClock = (text) => [{ kind: 'date', text }, { kind: 'clock', text: localClock(date, zone) }];

    switch (style) {
        case 'full':
            return withClock(`${p.weekday}, ${p.day} ${p.month} ${p.year},`);
        case 'datetime':
            return withClock(`${p.weekday} ${p.day} ${p.month}${year},`);
        case 'short':
            return only(`${p.day} ${p.month}${year}`);
        case 'month':
            return only(`${p.month} ${p.year}`);
        case 'day':
            return only(`${p.weekday} ${p.day} ${p.month}${year}`);
        case 'ago':
            return only(calendarDays(date, now, zone) <= 7 ? age(date, zone, now) : `${p.day} ${p.month}${year}`);
        case 'age':
            return only(age(date, zone, now));
        default:
            return null;
    }
}

/**
 * The nodes that show a date's parts in a page. One part is plain text. Two
 * are marked, in the order given, with one space between, as time_tag()
 * writes them: neither breaks inside (components/_time.scss), and a narrow
 * list breaks the line between them. Read aloud or copied it is the same text
 * as formatLocal() gives.
 *
 * @param {{kind: string, text: string}[]} parts from localParts()
 * @returns {(string|HTMLSpanElement)[]}
 */
export function writtenParts(parts) {
    if (parts.length === 1) {
        return [parts[0].text];
    }

    return parts.flatMap((part, index) => {
        const span = document.createElement('span');
        span.className = `when__part when__part--${part.kind}`;
        span.textContent = part.text;

        return index === 0 ? [span] : [' ', span];
    });
}

// Calendar days between two moments in one zone (summer time does not matter:
// the days are counted from their dates).
function calendarDays(from, to, zone) {
    const day = (date) => {
        const p = partsOf(date, zone);
        return Date.UTC(Number(p.year), MONTHS.indexOf(p.month), Number(p.day));
    };

    return Math.round((day(to) - day(from)) / 86_400_000);
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

// How long ago, or how long ahead ("in 5 days"), as DateTimeFormatter::age().
function age(date, zone, now) {
    const ahead = date.getTime() > now.getTime();
    const minutes = Math.floor(Math.abs(now.getTime() - date.getTime()) / 60_000);
    if (minutes < 1) {
        return 'just now';
    }

    const days = Math.abs(calendarDays(date, now, zone));
    if (minutes >= 60 && days === 1) {
        return ahead ? 'tomorrow' : 'yesterday';
    }
    const years = Math.round(days / 365);
    let span;
    if (minutes < 60) {
        span = `${minutes} min`;
    } else if (days === 0) {
        span = `${Math.floor(minutes / 60)} h`;
    } else if (days < 60) {
        span = `${days} days`;
    } else if (days < 365) {
        span = `${Math.round(days / 30.4)} months`;
    } else {
        span = years === 1 ? '1 year' : `${years} years`;
    }

    return ahead ? `in ${span}` : `${span} ago`;
}

/**
 * How long since a moment, for "Not updated for 8 min": "8 min", "2 h", "1 day",
 * "3 days"; rounded, and never under a minute.
 */
export function howLong(since, now = new Date()) {
    const minutes = Math.round((now.getTime() - since.getTime()) / 60_000);
    if (minutes < 60) {
        return `${Math.max(minutes, 1)} min`;
    }
    if (minutes < 60 * 24) {
        return `${Math.round(minutes / 60)} h`;
    }
    const days = Math.round(minutes / (60 * 24));

    return days === 1 ? '1 day' : `${days} days`;
}
