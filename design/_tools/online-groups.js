// "Online now" on a busy evening (the user after the nine, 2026-11-04): each
// group is closed behind a button in its heading. The button opens and
// closes the list; a search in the page that finds a name opens the list by
// itself (hidden="until-found"), and the button follows. A browser without
// "until-found" treats it as plain hidden: the button still works.
(function () {
    document.addEventListener('click', function (event) {
        var button = event.target.closest('.online-group__toggle');
        if (!button) {
            return;
        }
        var list = document.getElementById(button.getAttribute('aria-controls'));
        var open = button.getAttribute('aria-expanded') !== 'true';
        button.setAttribute('aria-expanded', String(open));
        if (open) {
            list.removeAttribute('hidden');
        } else {
            list.setAttribute('hidden', 'until-found');
        }
    });

    document.addEventListener('beforematch', function (event) {
        var button = document.querySelector('[aria-controls="' + event.target.id + '"]');
        if (button) {
            button.setAttribute('aria-expanded', 'true');
        }
    }, true);
}());
