/*
 * A pressed submit button stays locked until the answer is on screen, so a
 * second press cannot send the form twice, and it says what is happening
 * while it waits (docs/infrastructure/frontend-stack.md; Daylight, "A button
 * while its form is on its way").
 *
 * Turbo disables the button only until the answer's headers arrive: it enables
 * it again in the finally block of the request, which does not wait for the
 * page to be read and shown. A press in that moment sent the form again, and
 * Turbo dropped the first answer.
 * https://github.com/hotwired/turbo/blob/v7.3.0/src/http/fetch_request.ts
 * https://github.com/hotwired/turbo/blob/v7.3.0/src/core/drive/form_submission.ts
 *
 * The lock is aria-disabled, not disabled: a disabled button loses the focus,
 * and screen readers no longer find it. So the page itself refuses every
 * further submit while a form is on its way, also another form's (Decline
 * beside Accept): a second submission would abort the first one, whose answer
 * may already be on its way.
 *
 * All forms inside frames target the whole page (target="_top"). A form that
 * renders into a frame would stay locked for the full 30 seconds; it needs a
 * release on turbo:frame-load first. The same holds for a form answered with a
 * Turbo Stream (none is today): it needs a release on turbo:before-stream-render.
 */

// The busy word comes after half a second, as Turbo's progress bar did: a
// faster answer shows no word at all. Players asked 5 to 4 for this over "at
// once" (Daylight, 2026-11-14).
const SHOW_WORD_AFTER_MS = 500;
// Then a quiet line says the website is still being waited for.
const STILL_WAITING_AFTER_MS = 8_000;
// An answer that never shows a page (not HTML, a cancelled visit, none at all)
// must not leave the button dead until a reload. Not sooner: on a slow phone
// the page itself can take several seconds, and a free button then sends the
// form again. Counted from the press, so a request that never gets headers
// does not wait for the browser's own timeout.
const GIVE_UP_AFTER_MS = 30_000;

// Each locked button (or form, when sent without a button) with the
// submission that locked it and its timers. A form sent without a button
// shows no word or line, but blocks the page like any other.
const locked = new Map();

// What had the focus when the form was sent, to give it back (see lock()).
let focusedAtSubmit = null;

const root = document.documentElement;

// The lines under the button, rendered with it by
// components/submit_button.html.twig.
function linesOf(button) {
    const next = button.nextElementSibling;
    return next?.classList.contains('send-lines') ? next : null;
}

function lineText(text, icon) {
    const span = document.createElement('span');
    span.className = 'send-line__text';
    if (icon) {
        span.append(icon.content.cloneNode(true));
        const words = document.createElement('span');
        words.textContent = text;
        span.append(words);
    } else {
        span.textContent = text;
    }
    return span;
}

function clearLines(lines) {
    lines?.querySelectorAll('.send-line').forEach((line) => line.replaceChildren());
}

function showWord(button) {
    const word = button.querySelector('.btn__busy')?.textContent.trim();
    if (!word) {
        return;
    }
    button.dataset.busy = '';
    // Said once, together with the visible word; the button keeps its name.
    const spoken = document.createElement('span');
    spoken.className = 'visually-hidden';
    spoken.textContent = word;
    linesOf(button)?.querySelector('[role="status"]')?.replaceChildren(spoken);
}

function showStillWaiting(button) {
    const lines = linesOf(button);
    if (lines?.dataset.waiting) {
        lines.querySelector('[role="status"]').replaceChildren(lineText(lines.dataset.waiting));
    }
}

function showFailure(button, key) {
    const lines = linesOf(button);
    const text = lines?.dataset[key];
    if (!text) {
        return;
    }
    const full = lines.dataset.kept ? `${text} ${lines.dataset.kept}` : text;
    lines.querySelector('[role="status"]').replaceChildren();
    const alert = lines.querySelector('[role="alert"]');
    alert.replaceChildren(lineText(full, lines.querySelector('template')));
    // It warns against pressing again, so it must not stand below the edge.
    alert.scrollIntoView({ block: 'nearest' });
}

function lock(target, submission) {
    release(target);
    if (target instanceof HTMLButtonElement) {
        // Turbo set disabled just before turbo:submit-start; it would take
        // the focus away.
        target.disabled = false;
        // Chromium already moved the focus away from the disabled button.
        if (focusedAtSubmit === target && document.activeElement !== target) {
            target.focus({ preventScroll: true });
        }
        target.setAttribute('aria-disabled', 'true');
        target.dataset.submitting = '';
        // Also under the other buttons: an old warning is no answer to this press.
        document.querySelectorAll('.send-lines').forEach(clearLines);
    }
    root.dataset.submitting = '';
    locked.set(target, { submission, timers: [
        setTimeout(() => target instanceof HTMLButtonElement && showWord(target), SHOW_WORD_AFTER_MS),
        setTimeout(() => target instanceof HTMLButtonElement && showStillWaiting(target), STILL_WAITING_AFTER_MS),
        setTimeout(() => {
            release(target);
            if (target instanceof HTMLButtonElement) {
                showFailure(target, 'noAnswer');
            }
        }, GIVE_UP_AFTER_MS),
    ] });
}

function release(target) {
    locked.get(target)?.timers.forEach(clearTimeout);
    locked.delete(target);
    if (target instanceof HTMLButtonElement) {
        target.removeAttribute('aria-disabled');
        delete target.dataset.busy;
        delete target.dataset.submitting;
        linesOf(target)?.querySelector('[role="status"]')?.replaceChildren();
    }
}

function releaseAll() {
    [...locked.keys()].forEach(release);
    delete root.dataset.submitting;
}

// Before Turbo or the browser keep a copy of the page: no lock, word or line
// may come back with it.
function forgetAll() {
    releaseAll();
    document.querySelectorAll('.send-lines').forEach(clearLines);
}

// On window and in the capture phase, so it runs before Turbo's own submit
// listener on document; Turbo then skips the event, as it is cancelled.
// https://github.com/hotwired/turbo/blob/v7.3.0/src/observers/form_submit_observer.ts
// It covers a press, Enter in a field, and requestSubmit().
window.addEventListener('submit', (event) => {
    if (locked.size > 0) {
        event.preventDefault();
        event.stopImmediatePropagation();
        return;
    }
    focusedAtSubmit = document.activeElement;
}, true);

document.addEventListener('turbo:submit-start', ({ detail }) => {
    const { submitter, formElement } = detail.formSubmission;
    lock(submitter ?? formElement, detail.formSubmission);
});

document.addEventListener('turbo:submit-end', ({ detail }) => {
    const { submitter, formElement } = detail.formSubmission;
    const target = submitter ?? formElement;
    // Any answer counts, also a refused form (HTTP 422) or an error page after
    // the redirect: the form may have gone through. The lock holds until the
    // answer is on screen; one Turbo does not show (not HTML) gives up after
    // 30 seconds.
    // An earlier submission of the same button, given up after 30 seconds and
    // aborted by a new press, must not free the new one or speak under it.
    if (detail.fetchResponse || locked.get(target)?.submission !== detail.formSubmission) {
        return;
    }
    release(target);
    // The request failed: no connection, a website out of reach, or a
    // connection that broke after the form arrived. The page cannot tell
    // which, so it says only that no answer came, as after 30 seconds
    // (Daylight, "Lazy parts: only what the page knows"). Without an error
    // the submission was cancelled or refused by Turbo itself; nothing changed
    // on screen, so nothing is said.
    if (detail.error && target instanceof HTMLButtonElement) {
        showFailure(target, 'noAnswer');
    }
});

// A request given up after 30 seconds goes on, and Turbo's bar with it: it
// stays hidden (_send-lines.scss) until the next page or link.
document.addEventListener('turbo:click', () => {
    delete root.dataset.submitting;
});

// Every page Turbo shows fires turbo:render, also a refused form or an error
// page, which get no turbo:load. A cached copy shown before the next page
// fires it too; the old page is gone by then.
document.addEventListener('turbo:render', releaseAll);
// A refused form's summary has the focus, but Turbo scrolls to the top after
// focusing it, and the summary can stand further down.
// https://github.com/hotwired/turbo/blob/v7.3.0/src/core/drive/navigator.ts
document.addEventListener('turbo:render', () => {
    requestAnimationFrame(() => {
        document.querySelector('.alert--error[autofocus]')?.scrollIntoView({ block: 'nearest', behavior: 'instant' });
    });
});
// Turbo caches a copy of the page, which this Map does not know: a locked
// copy would come back on Back and never be freed.
document.addEventListener('turbo:before-cache', forgetAll);
// The copy's summary is an old answer: on Back it must not take the focus or
// move the page, nor scroll the fresh form that follows a shown copy.
document.addEventListener('turbo:before-cache', () => {
    document.querySelector('.alert--error[autofocus]')?.removeAttribute('autofocus');
});
// The same for the browser's back-forward cache, after a full page load.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        forgetAll();
    }
});
