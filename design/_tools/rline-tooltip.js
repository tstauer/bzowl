// The rating line's tooltip per match step (in the app a Stimulus
// controller). The mouse shows the step nearest to the pointer at once; a
// tap shows it, and a finger sliding along the line moves from step to step.
// A touch outside the line, Escape, or a change of size closes it. The texts
// come from data-tips on the figure, one per rated match in played order, the
// same HTML for every viewer. The graphic stays hidden from screen readers:
// the sentence above and the match list below carry the same facts.
(function () {
    function setup(figure) {
        var tips;
        try { tips = JSON.parse(figure.getAttribute('data-tips') || '[]'); } catch (e) { tips = []; }
        var anySvg = figure.querySelector('.rline__svg');
        // Never "undefined" in a tip: the texts must match the steps.
        if (!anySvg || tips.length !== anySvg.querySelector('.rline__line').points.numberOfItems - 1) { return; }

        var tip = document.createElement('div');
        tip.className = 'rline-tip';
        tip.hidden = true;
        tip.setAttribute('aria-hidden', 'true');
        figure.appendChild(tip);
        var ring = null;
        var touching = false;

        function nearest(svg, clientX) {
            var at = new DOMPoint(clientX, 0).matrixTransform(svg.getScreenCTM().inverse());
            var pts = svg.querySelector('.rline__line').points, best = 1, bestDist = Infinity;
            for (var i = 1; i < pts.numberOfItems; i++) {
                var dist = Math.abs(pts.getItem(i).x - at.x);
                if (dist < bestDist) { bestDist = dist; best = i; }
            }
            return best;
        }

        function hide() {
            tip.hidden = true;
            if (ring) { ring.remove(); ring = null; }
        }

        function show(svg, index) {
            var p = svg.querySelector('.rline__line').points.getItem(index);
            if (!ring || ring.ownerSVGElement !== svg) {
                if (ring) { ring.remove(); }
                ring = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                ring.setAttribute('class', 'rline__focus');
                ring.setAttribute('r', '7');
                svg.appendChild(ring);
            }
            ring.setAttribute('cx', p.x);
            ring.setAttribute('cy', p.y);
            tip.textContent = tips[index - 1];
            tip.hidden = false;
            var screen = new DOMPoint(p.x, p.y).matrixTransform(svg.getScreenCTM());
            var box = figure.getBoundingClientRect();
            var w = tip.offsetWidth, h = tip.offsetHeight;
            var left = Math.min(Math.max(screen.x - box.left - w / 2, 0), Math.max(box.width - w, 0));
            var top = screen.y - box.top - h - 14;
            if (top < 0) { top = screen.y - box.top + 14; }
            // The style object, not a style attribute: allowed by the site's CSP.
            tip.style.left = left + 'px';
            tip.style.top = top + 'px';
        }

        figure.querySelectorAll('.rline__svg').forEach(function (svg) {
            svg.addEventListener('pointerdown', function (event) {
                touching = event.pointerType !== 'mouse';
                show(svg, nearest(svg, event.clientX));
            });
            svg.addEventListener('pointermove', function (event) {
                if (event.pointerType === 'mouse' || touching) { show(svg, nearest(svg, event.clientX)); }
            });
            svg.addEventListener('pointerup', function () { touching = false; });
            svg.addEventListener('pointercancel', function () { touching = false; });
            svg.addEventListener('pointerleave', function (event) {
                if (event.pointerType === 'mouse') { hide(); }
            });
        });
        // A touch outside closes it: phones often send no click for a tap on the page background.
        document.addEventListener('pointerdown', function (event) {
            if (!figure.contains(event.target)) { hide(); }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') { hide(); }
        });
        // A new size can swap the visible line; the ring and the tip would point at the old one.
        var width = figure.getBoundingClientRect().width;
        new ResizeObserver(function () {
            var now = figure.getBoundingClientRect().width;
            if (now !== width) { width = now; hide(); }
        }).observe(figure);
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.rline[data-tips]').forEach(setup);
    });
}());
