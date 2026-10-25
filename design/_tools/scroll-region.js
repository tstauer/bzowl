// Wide tables, as the website handles them (assets/controllers/
// scroll_region_controller.js, rule "Wide tables" in docs/design/daylight.md):
// while a table is wider than its frame, the frame is a tab stop named by the
// table's caption, so the arrow keys scroll it, and a shadow marks each side
// where more is hidden. A table that fits is no tab stop.
(function () {
    var captionCount = 0;

    function markEdges(box) {
        var wide = box.classList.contains('is-wide');
        var rest = box.scrollWidth - box.clientWidth;
        var scrolled = Math.abs(box.scrollLeft);
        box.classList.toggle('has-more-start', wide && scrolled > 1);
        box.classList.toggle('has-more-end', wide && scrolled < rest - 1);
    }

    function isWide(box) {
        return window.getComputedStyle(box).overflowX !== 'visible' && box.scrollWidth - box.clientWidth > 1;
    }

    function apply(box, wide) {
        var caption = box.querySelector('caption');
        box.classList.toggle('is-wide', wide);
        if (!wide) {
            box.removeAttribute('tabindex');
            box.removeAttribute('role');
            box.removeAttribute('aria-labelledby');
            return;
        }
        box.setAttribute('tabindex', '0');
        if (caption) {
            if (!caption.id) {
                captionCount += 1;
                caption.id = 'table-caption-' + captionCount;
            }
            box.setAttribute('role', 'region');
            box.setAttribute('aria-labelledby', caption.id);
        }
    }

    // Never while the frame has focus: it would drop out of the tab order.
    function measure(box) {
        if (box !== document.activeElement) {
            apply(box, isWide(box));
        }
        markEdges(box);
    }

    document.addEventListener('DOMContentLoaded', function () {
        Array.prototype.forEach.call(document.querySelectorAll('.table-wrap'), function (box) {
            var observer = new ResizeObserver(function () { measure(box); });
            observer.observe(box);
            var table = box.querySelector('table');
            if (table) {
                observer.observe(table);
            }
            box.addEventListener('focusout', function () { measure(box); });
            box.addEventListener('scroll', function () { markEdges(box); }, { passive: true });
            measure(box);
        });
    });
}());
