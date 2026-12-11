import { Controller } from '@hotwired/stimulus';

/*
 * The rating line's tooltip per rated match (design/daylight README "Rating
 * line: a tooltip per match"). The mouse shows the step nearest to the
 * pointer at once; a tap shows it, and a finger sliding along the line moves
 * from step to step. A touch outside the line, Escape, or a change of size
 * closes it. The texts come from data-tips on the figure, one per rated match
 * in played order, the same HTML for every viewer. The graphic stays hidden
 * from screen readers: the sentence above and the match list carry the same
 * facts. On disconnect everything it added goes, so a cached page never comes
 * back with a tooltip open.
 */
const SVG_NS = 'http://www.w3.org/2000/svg';

export default class extends Controller {
    connect() {
        let tips;
        try {
            tips = JSON.parse(this.element.dataset.tips || '[]');
        } catch {
            tips = [];
        }
        const line = this.element.querySelector('.rline__svg .rline__line');
        // Never "undefined" in a tip: the texts must match the steps.
        if (!line || tips.length !== line.points.numberOfItems - 1) {
            return;
        }
        this.tips = tips;
        this.ring = null;
        this.touching = false;

        this.tip = document.createElement('div');
        this.tip.className = 'rline-tip';
        this.tip.hidden = true;
        this.tip.setAttribute('aria-hidden', 'true');
        this.element.append(this.tip);

        this.listeners = [];
        const listen = (target, type, handler) => {
            target.addEventListener(type, handler);
            this.listeners.push(() => target.removeEventListener(type, handler));
        };
        this.element.querySelectorAll('.rline__svg').forEach((svg) => {
            listen(svg, 'pointerdown', (event) => {
                this.touching = event.pointerType !== 'mouse';
                this.show(svg, this.nearest(svg, event.clientX));
            });
            listen(svg, 'pointermove', (event) => {
                if (event.pointerType === 'mouse' || this.touching) {
                    this.show(svg, this.nearest(svg, event.clientX));
                }
            });
            listen(svg, 'pointerup', () => { this.touching = false; });
            listen(svg, 'pointercancel', () => { this.touching = false; });
            listen(svg, 'pointerleave', (event) => {
                if (event.pointerType === 'mouse') {
                    this.hide();
                }
            });
        });
        // A touch outside closes it: phones often send no click for a tap on the page background.
        listen(document, 'pointerdown', (event) => {
            if (!this.element.contains(event.target)) {
                this.hide();
            }
        });
        listen(document, 'keydown', (event) => {
            if (event.key === 'Escape') {
                this.hide();
            }
        });
        // A new size can swap the visible line; the ring and the tip would point at the old one.
        let width = this.element.getBoundingClientRect().width;
        this.resize = new ResizeObserver(() => {
            const now = this.element.getBoundingClientRect().width;
            if (now !== width) {
                width = now;
                this.hide();
            }
        });
        this.resize.observe(this.element);
    }

    disconnect() {
        this.listeners?.forEach((remove) => remove());
        this.resize?.disconnect();
        this.ring?.remove();
        this.tip?.remove();
        this.listeners = this.resize = this.ring = this.tip = null;
    }

    nearest(svg, clientX) {
        const at = new DOMPoint(clientX, 0).matrixTransform(svg.getScreenCTM().inverse());
        const points = svg.querySelector('.rline__line').points;
        let best = 1;
        let bestDistance = Infinity;
        for (let i = 1; i < points.numberOfItems; i++) {
            const distance = Math.abs(points.getItem(i).x - at.x);
            if (distance < bestDistance) {
                bestDistance = distance;
                best = i;
            }
        }
        return best;
    }

    hide() {
        if (this.tip) {
            this.tip.hidden = true;
        }
        this.ring?.remove();
        this.ring = null;
    }

    show(svg, index) {
        const point = svg.querySelector('.rline__line').points.getItem(index);
        if (!this.ring || this.ring.ownerSVGElement !== svg) {
            this.ring?.remove();
            this.ring = document.createElementNS(SVG_NS, 'circle');
            this.ring.setAttribute('class', 'rline__focus');
            this.ring.setAttribute('r', '7');
            svg.append(this.ring);
        }
        this.ring.setAttribute('cx', point.x);
        this.ring.setAttribute('cy', point.y);
        this.tip.textContent = this.tips[index - 1];
        this.tip.hidden = false;

        const screen = new DOMPoint(point.x, point.y).matrixTransform(svg.getScreenCTM());
        const box = this.element.getBoundingClientRect();
        const width = this.tip.offsetWidth;
        const height = this.tip.offsetHeight;
        const left = Math.min(Math.max(screen.x - box.left - width / 2, 0), Math.max(box.width - width, 0));
        let top = screen.y - box.top - height - 14;
        if (top < 0) {
            top = screen.y - box.top + 14;
        }
        // The style object, not a style attribute: the site's CSP allows it.
        this.tip.style.left = `${left}px`;
        this.tip.style.top = `${top}px`;
    }
}
