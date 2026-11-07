/*
 * A pressed submit button stays locked until the answer is on screen, so a
 * second press cannot send the form twice (docs/infrastructure/frontend-stack.md).
 *
 * Turbo disables the button only until the answer's headers arrive: it enables
 * it again in the finally block of the request, which does not wait for the
 * page to be read and shown. A press in that moment sent the form again, and
 * Turbo dropped the first answer.
 * https://github.com/hotwired/turbo/blob/v7.3.0/src/http/fetch_request.ts
 * https://github.com/hotwired/turbo/blob/v7.3.0/src/core/drive/form_submission.ts
 *
 * All forms inside frames target the whole page (target="_top"). A form that
 * renders into a frame would stay locked for the full 30 seconds; it needs a
 * release on turbo:frame-load first. The same holds for a form answered with a
 * Turbo Stream (none is today): it needs a release on turbo:before-stream-render.
 */

// An answer that never shows a page (not HTML, a cancelled visit) must not
// leave the button dead until a reload. Not sooner: on a slow phone the page
// itself can take several seconds, and a free button then sends the form again.
const GIVE_UP_AFTER_MS = 30_000;

// Each locked button with the timer that frees it.
const locked = new Map();

function lock(button) {
    clearTimeout(locked.get(button));
    button.disabled = true;
    locked.set(button, setTimeout(() => release(button), GIVE_UP_AFTER_MS));
}

function release(button) {
    clearTimeout(locked.get(button));
    locked.delete(button);
    button.disabled = false;
    delete button.dataset.submitting;
}

function releaseAll() {
    [...locked.keys()].forEach(release);
}

document.addEventListener('turbo:submit-start', ({ detail }) => {
    const button = detail.formSubmission.submitter;
    if (button) {
        button.dataset.submitting = '';
    }
});

document.addEventListener('turbo:submit-end', ({ detail }) => {
    const button = detail.formSubmission.submitter;
    if (!button) {
        return;
    }
    // Any answer counts, also a refused form (HTTP 422) or an error page after
    // the redirect: the form may have gone through. One Turbo does not show
    // (not HTML) waits 30 seconds. With no answer, or one Turbo refuses itself,
    // nothing changes on screen, so the button is free at once.
    if (detail.fetchResponse) {
        lock(button);
    } else {
        delete button.dataset.submitting;
    }
});

// Every page Turbo shows fires turbo:render, also a refused form or an error
// page, which get no turbo:load.
document.addEventListener('turbo:render', releaseAll);
// Turbo caches a copy of the page, which this Map does not know: a locked
// copy would come back on Back and never be freed.
document.addEventListener('turbo:before-cache', releaseAll);
// The same for the browser's back-forward cache, after a full page load.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        releaseAll();
    }
});
