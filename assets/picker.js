/*
 * Picker: the look and feel of the player and team fields
 * (docs/design/daylight.md#pickers).
 *
 * The fields are ux-autocomplete fields, which build a Tom Select. Two of its
 * events let us step in: "autocomplete:pre-connect" hands over the options
 * before Tom Select starts, "autocomplete:connect" the finished Tom Select.
 * Only fields marked with data-picker (PickerAttributes.php) are touched.
 *
 * The texts come translated from the server as data attributes; "%name%" and
 * "%query%" are filled in here.
 */

// Lucide icons (ISC), the same set the templates use via ux_icon().
const ICON_X = '<svg class="picker__remove-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6 6 18M6 6l12 12"/></svg>';
const ICON_TEAM = '<svg class="picker__team-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><g fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M16 3.128a4 4 0 0 1 0 7.744M22 21v-2a4 4 0 0 0-3-3.87"/><circle cx="9" cy="7" r="4"/></g></svg>';

function fill(template, values) {
    return Object.entries(values).reduce((text, [key, value]) => text.replaceAll(`%${key}%`, value), template ?? '');
}

// The avatar shows the first letter of the callsign, skipping leading
// punctuation ("_Q" shows "Q").
function avatar(name, escape) {
    const initial = (name.replace(/^[^\p{L}\p{N}]+/u, '') || name).charAt(0).toUpperCase();

    return `<span class="picker__avatar" aria-hidden="true">${escape(initial)}</span>`;
}

// Makes the typed part of a name bold: "k" in "tankgirl" → tan<b>k</b>girl.
// Only the name, not the meta line below it.
function highlight(name, query, escape) {
    const index = query ? name.toLocaleLowerCase().indexOf(query.toLocaleLowerCase()) : -1;
    if (index < 0) {
        return escape(name);
    }
    const end = index + query.length;

    return `${escape(name.slice(0, index))}<span class="highlight">${escape(name.slice(index, end))}</span>${escape(name.slice(end))}`;
}

document.addEventListener('autocomplete:pre-connect', (event) => {
    const select = event.target;
    if (!(select instanceof HTMLSelectElement) || !select.dataset.picker) {
        return;
    }

    const { options } = event.detail;
    const text = select.dataset;
    // The "To" picker mixes players and teams; each entry says which it is.
    const isTeam = (item) => item.kind === 'team';
    const lead = (item, escape) => (isTeam(item) ? ICON_TEAM : avatar(item.text, escape));

    // Chosen entries are read from the page with kind and meta line: the
    // JSON in each option's data-data attribute (Tom Select wants the dataset
    // key, "data").
    options.dataAttr = 'data';
    // We highlight the name ourselves; Tom Select would also mark the meta line.
    options.highlight = false;
    options.hideSelected = true;
    // The server has already filtered and ranked; an empty field shows no list
    // (not the leftovers of the last search).
    // … except a team's members, once they are what the server answered.
    const members = text.pickerMembers;
    // With no league team chosen there are no members to be "other" than.
    const hint = () => (teamOf(select) ? members : text.pickerNoTeam);
    options.score = function (query) {
        const show = query.trim() !== '' || (members && this.pickerAnswered === '');

        return () => (show ? 1 : 0);
    };
    // Several players: the list stays open for the next one; one player: done.
    options.closeAfterSelect = !select.multiple;
    // Our chips bring their own remove button with a proper label.
    options.plugins = { ...options.plugins };
    delete options.plugins.remove_button;

    // Remember which search the server has answered (see no_results).
    const load = options.load;
    options.load = function (query, callback) {
        // The package answers a failed search with an empty list, as if nobody
        // matched. Only after a real answer it notes the address of the next part.
        let answered = false;
        const noting = Object.create(this, {
            setNextUrl: {
                value: (...next) => {
                    answered = true;
                    this.setNextUrl(...next);
                },
            },
        });
        load.call(noting, query, (...results) => {
            const typed = this.inputValue();
            if (query === typed) {
                // A failed next part is no failed search: the names found stay.
                this.pickerFailed = !answered && this.pickerAnswered !== query;
                if (!answered) {
                    // The same letters again ask again.
                    delete this.loadedSearches[query];
                }
                // Not the next part of the same list: nothing of the search before stays.
                if (this.pickerAnswered !== query) {
                    this.clearOptions();
                }
                this.pickerAnswered = query;
                callback(...results);
                return;
            }
            // Too late: the field says something else by now. Tom Select must
            // hear of an end, which empties its list, so what was already found
            // for the field is asked again.
            const again = this.pickerAnswered === typed;
            this.pickerAnswered = undefined;
            this.clearPagination();
            this.loadedSearches = {};
            callback([], []);
            if (again) {
                this.load(typed);
            }
        });
    };

    options.render = {
        ...options.render,
        // "Players", "Teams": named for a screen reader too, not only on screen.
        optgroup(data) {
            const group = document.createElement('div');
            group.className = 'optgroup';
            group.append(data.options);
            group.setAttribute('role', 'group');
            group.setAttribute('aria-label', group.querySelector('.optgroup-header')?.textContent.trim() ?? '');

            return group;
        },
        option(item, escape) {
            return `<div>${lead(item, escape)}<span class="picker__text">`
                + `<span class="picker__name">${highlight(item.text, this.lastQuery, escape)}</span>`
                + `<span class="picker__meta">${escape(item.meta ?? '')}</span></span></div>`;
        },
        item(item, escape) {
            const kind = isTeam(item) ? `<span class="picker__kind">${escape(text.pickerKindLabel)}</span>` : '';
            const label = escape(fill(text.pickerRemove, { name: item.text }));

            return `<div>${lead(item, escape)}<span class="picker__name">${escape(item.text)}</span>${kind}`
                + `<button type="button" class="remove" tabindex="-1" aria-label="${label}">${ICON_X}</button></div>`;
        },
        // The end of a long list needs no notice; after a team's members, the
        // field says how to reach everyone else.
        no_more_results(data, escape) {
            return members && this.inputValue().trim() === '' && this.pickerAnswered === ''
                ? `<div class="loading">${escape(hint())}</div>` : '';
        },
        loading(data, escape) {
            return `<div class="loading">${escape(text.pickerSearching)}</div>`;
        },
        no_results(data, escape) {
            // After a choice the field is empty again, while Tom Select still
            // hands over the last search: then there is nothing to say.
            const query = this.inputValue();
            if (query.trim() === '' || query !== data.input) {
                return '';
            }
            // Tom Select waits a moment after each key before it asks the
            // server; until the answer is in, it is not "no match" but "searching".
            if (this.loading || this.pickerAnswered !== data.input) {
                return `<div class="loading">${escape(text.pickerSearching)}</div>`;
            }

            return `<div class="no-results">${escape(nobody(this, text))}</div>`;
        },
    };
});

// Why the list is empty although the server was asked.
function nobody(tomSelect, text) {
    return tomSelect.pickerFailed ? text.pickerFailed : fill(text.pickerNoResults, { query: tomSelect.inputValue() });
}

// The league team chosen in the same box of the form: its id, or nothing.
function teamOf(select) {
    const chosen = select.closest('fieldset')?.querySelector('select[name$="[team]"]')?.value;

    return /^\d+$/.test(chosen ?? '') ? chosen : null;
}

// The members shown are those of the team chosen in the same box of the form.
// Writing the address builds the picker anew; the chosen players stay.
const following = new WeakSet();
function followTeam(select) {
    const team = select.closest('fieldset')?.querySelector('select[name$="[team]"]');
    const attribute = [...select.attributes].find((a) => a.name.endsWith('--autocomplete-url-value'))?.name;
    if (!team || !attribute) {
        return;
    }
    const update = () => {
        const url = new URL(select.getAttribute(attribute), window.location.origin);
        const chosen = teamOf(select);
        if (url.searchParams.get('team') !== chosen) {
            if (chosen === null) {
                url.searchParams.delete('team');
            } else {
                url.searchParams.set('team', chosen);
            }
            select.setAttribute(attribute, url.pathname + url.search);
        }
    };
    update();
    if (!following.has(select)) {
        following.add(select);
        team.addEventListener('change', update);
    }
}

document.addEventListener('autocomplete:connect', (event) => {
    const select = event.target;
    if (!(select instanceof HTMLSelectElement)) {
        return;
    }

    const { tomSelect } = event.detail;
    // A screen reader lands on Tom Select's input box, not on the hidden
    // <select>, so the box takes over the field's invalid mark and what it
    // points to: its error, then its hint (Daylight "Errors at the field").
    // Tom Select sets neither itself. Copied on every connect, also after Turbo
    // brings the page back.
    for (const name of ['aria-invalid', 'aria-describedby']) {
        if (select.hasAttribute(name)) {
            tomSelect.control_input.setAttribute(name, select.getAttribute(name));
        } else {
            tomSelect.control_input.removeAttribute(name);
        }
    }
    // The error summary's link to the field focuses the <select>, which Tom
    // Select hides but which can still take the focus: the <select> passes it
    // on to the box, whenever it comes.
    select.addEventListener('focus', () => tomSelect.control_input.focus());

    if (!select.dataset.picker) {
        return;
    }
    const text = select.dataset;

    tomSelect.control_input.setAttribute('enterkeyhint', 'done');
    // Names stay as typed: no capital, no autocorrect, no red line.
    tomSelect.control_input.setAttribute('autocapitalize', 'none');
    tomSelect.control_input.setAttribute('autocorrect', 'off');
    tomSelect.control_input.setAttribute('spellcheck', 'false');
    // The original <select> only carries the value for the form; screen
    // readers use the field and its chips instead.
    select.setAttribute('aria-hidden', 'true');

    // The × on a chip. Caught before Tom Select sees the press, which would
    // otherwise select the chip instead of removing it.
    tomSelect.control.addEventListener('mousedown', (pressEvent) => {
        if (pressEvent.target.closest('.remove')) {
            pressEvent.preventDefault();
            pressEvent.stopPropagation();
        }
    }, true);
    tomSelect.control.addEventListener('click', (clickEvent) => {
        const button = clickEvent.target.closest('.remove');
        if (!button || tomSelect.isLocked) {
            return;
        }
        clickEvent.preventDefault();
        clickEvent.stopPropagation();
        tomSelect.removeItem(button.closest('[data-value]').dataset.value);
        tomSelect.refreshOptions(false);
        tomSelect.inputState();
    }, true);

    // Until the answer is in, the list still holds what was found before, and
    // Enter would choose its first entry instead of the name just typed.
    tomSelect.control_input.addEventListener('keydown', (keyEvent) => {
        const query = tomSelect.inputValue();
        if (keyEvent.key === 'Enter' && query !== '' && query !== tomSelect.pickerAnswered) {
            keyEvent.preventDefault();
            keyEvent.stopPropagation();
        }
    }, true);

    // Screen readers hear what changed: "vhackett added." The list of chips
    // itself is not announced by Tom Select.
    // A picker built anew (another team was chosen) brings its own line.
    tomSelect.wrapper.parentElement.querySelector('.picker__live')?.remove();
    const live = document.createElement('p');
    live.className = 'picker__live';
    live.setAttribute('role', 'status');
    tomSelect.wrapper.after(live);
    const say = (template, value) => {
        const option = tomSelect.options[value];
        live.textContent = fill(template, { name: option ? option.text : value });
    };
    // "No player matches …" stands in the list, where a screen reader does not
    // hear it: said once the answer is in, and taken back with the next key.
    const sayNobody = () => {
        const query = tomSelect.inputValue();
        if (query.trim() !== '' && tomSelect.pickerAnswered === query && Object.keys(tomSelect.options).every((value) => tomSelect.items.includes(value))) {
            live.textContent = nobody(tomSelect, text);
        }
    };
    tomSelect.on('load', sayNobody);
    tomSelect.on('type', () => {
        live.textContent = '';
        if (tomSelect.pickerFailed) {
            tomSelect.pickerAnswered = undefined;
        }
        // Typed back to a search already answered: no other answer will come.
        sayNobody();
    });
    // The empty field shows the members again, not what is left of the last search.
    const showMembers = () => {
        tomSelect.lastValue = '';
        tomSelect.clearPagination();
        tomSelect.load('');
    };
    // Tom Select empties the field when it closes the list (Tab, Escape), but
    // remembers that it has searched: the same letters again would find nobody.
    const forget = () => {
        tomSelect.clearPagination();
        tomSelect.pickerAnswered = undefined;
    };
    tomSelect.on('dropdown_close', () => {
        if (tomSelect.inputValue() !== '') {
            return;
        }
        // A key pressed just before would still search, and open the list again.
        window.clearTimeout(tomSelect.refreshTimeout);
        // An answer without members closes the list too: that one was for the empty field.
        if (tomSelect.pickerAnswered !== '') {
            forget();
        }
    });
    if (text.pickerMembers) {
        tomSelect.on('type', (query) => {
            if (query === '') {
                showMembers();
            }
        });
        followTeam(select);
    } else {
        tomSelect.on('type', (query) => {
            if (query === '') {
                forget();
            }
        });
    }
    tomSelect.on('item_add', (value) => {
        say(text.pickerAdded, value);
        // Tom Select empties the field only after it has redrawn the list for
        // the old text; redraw once more so no stale "no match" line stays.
        window.setTimeout(() => (text.pickerMembers ? showMembers() : tomSelect.refreshOptions(false)));
    });
    tomSelect.on('item_remove', (value) => say(text.pickerRemoved, value));
});
