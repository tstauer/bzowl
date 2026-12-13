/*
 * A part that loads after the page asks the server, never the browser's own
 * store (fetch's "no-store"): a browser without a connection may answer from
 * there, as Firefox does, and the old answer would count as a new one
 * (assets/controllers/live_frame_controller.js; docs/infrastructure/
 * frontend-stack.md "Lazy frames with states").
 *
 * Here and not in the controller: a frame that is not lazy starts its first
 * load as soon as Turbo starts, before any controller connects. So
 * assets/app.js imports this file first, ahead of Turbo.
 */
document.addEventListener('turbo:before-fetch-request', (event) => {
    if (event.target instanceof Element && event.target.matches('[data-live-frame-target~="frame"]')) {
        event.detail.fetchOptions.cache = 'no-store';
    }
});
