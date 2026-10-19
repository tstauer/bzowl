import { Controller } from '@hotwired/stimulus';

/*
 * A lazy Turbo frame with honest states: loading, could not load (with
 * "Try again"), and no connection. Wraps the <turbo-frame> and two
 * <template>s (error, offline); the rest of the page keeps working whatever
 * the frame does. Used by "Your team" on the home page.
 *
 * - The loading note is hidden in the HTML and shown here, so a browser
 *   without JavaScript only sees the <noscript> note.
 * - A response without the matching frame (a server error page, the login
 *   page after the session ended) fires turbo:frame-missing. Turbo would then
 *   replace the whole page with it; preventDefault keeps the page and shows
 *   the error state instead.
 * - A network failure fires turbo:fetch-request-error: the offline state.
 * - "Try again" loads the frame again, eagerly: it is in view already.
 */
export default class extends Controller {
    static targets = ['frame', 'loading', 'error', 'offline'];

    connect() {
        // Kept for "Try again": the note itself goes once the frame loads.
        this.loadingText = this.hasLoadingTarget ? this.loadingTarget.textContent.trim() : '';
        this.loadingTargets.forEach((element) => {
            element.hidden = false;
        });

        this.onMissing = (event) => {
            event.preventDefault();
            this.show(this.errorTarget);
        };
        this.onRequestError = () => this.show(this.offlineTarget);

        this.frameTarget.addEventListener('turbo:frame-missing', this.onMissing);
        this.frameTarget.addEventListener('turbo:fetch-request-error', this.onRequestError);
    }

    disconnect() {
        this.frameTarget.removeEventListener('turbo:frame-missing', this.onMissing);
        this.frameTarget.removeEventListener('turbo:fetch-request-error', this.onRequestError);
    }

    retry() {
        const frame = this.frameTarget;
        this.showLoading();

        // A frame that failed on the network never counted as loaded, so a
        // lazy frame would wait for the viewport again; eager loads it now.
        // A frame that got an answer is marked complete and needs reload().
        const complete = frame.hasAttribute('complete');
        frame.loading = 'eager';
        if (complete) {
            frame.reload();
        }
    }

    showLoading() {
        const note = document.createElement('p');
        note.className = 'live-state live-state--loading';
        note.textContent = this.loadingText;
        this.frameTarget.replaceChildren(note);
    }

    show(template) {
        this.frameTarget.replaceChildren(template.content.cloneNode(true));
        this.frameTarget.removeAttribute('busy');
        this.frameTarget.removeAttribute('aria-busy');
    }
}
