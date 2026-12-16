/*
 * The unread count this browser tab remembers, so the envelope keeps its number
 * from page to page (inbox_count_controller.js).
 *
 * - One count at a time, with the player it belongs to: recall() gives it to
 *   nobody else.
 * - The count the server made last wins. A page from the browser's memory may
 *   bring an old one, and two answers may arrive in the wrong order.
 * - It is recalled for 20 minutes. PHP keeps an unused login for 24 by default
 *   (session.gc_maxlifetime), so the number does not outlive the login.
 * - It lives in the tab's session storage and goes with the tab. After a
 *   logout it goes at once (assets/player_change.js).
 */
const KEY = 'unread-count';
const EXPIRES_AFTER = 20 * 60 * 1000;

// Null where the browser blocks cookies and storage together. Nobody can log in
// there, but the pages for visitors still call forget().
function storage() {
    try {
        return window.sessionStorage;
    } catch {
        return null;
    }
}

function read() {
    return JSON.parse(storage()?.getItem(KEY) ?? 'null');
}

/** @param {{viewerId: number, count: number, countedAt: number}} answer App\Dto\UnreadInboxViewData */
export function remember(answer) {
    if ((read()?.countedAt ?? 0) <= answer.countedAt) {
        storage()?.setItem(KEY, JSON.stringify({ ...answer, checkedAt: Date.now() }));
    }
}

/**
 * The player's count and when the browser got it, or null.
 *
 * @returns {{count: number, checkedAt: number}|null}
 */
export function recall(viewerId) {
    const kept = read();
    if (!kept || String(kept.viewerId) !== String(viewerId)) {
        return null;
    }
    const age = Date.now() - kept.checkedAt;

    // Below 0: the computer's clock was set back.
    return age >= 0 && age < EXPIRES_AFTER ? kept : null;
}

export function forget() {
    storage()?.removeItem(KEY);
}
