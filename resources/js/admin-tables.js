/**
 * Filters, totals, exports, load errors, row and bulk actions for server-side admin tables (DataTables 3, Buttons 4, Bootstrap 5).
 *
 * In the admin bundle, once jQuery has jquery-confirm and DataTables, and before the pages' own scripts run:
 *
 *   import installAdminTables from '.../admin-tables.js';
 *   installAdminTables($);
 *
 * Then in a page:
 *
 *   $('#tblList').DataTable({ ajax: url, columns, buttons: adminTables.buttons('Members') });
 *   adminTables.rowAction(table, { url, confirm: 'Approve this?' });
 *   adminTables.bulkActions(table, { url, actions: [{ name: 'approve', label: 'Approve', confirm: 'Approve :count rows?' }] });
 *   adminTables.reorder(table, { url, column: 'position' });
 *
 * It uses DataTables' public API only: its internals change between versions.
 */
let $;
const buttonTypes = () => $.fn.dataTable.ext.buttons;

const text = (key) =>
    (window.adminTablesText || {})[key] ||
    {
        export: 'Export',
        print: 'Print',
        copy: 'Copy',
        failed: 'The list could not be loaded.',
        retry: 'Retry',
        fileFailed: 'The file could not be made. Please try again.',
        tooLong: 'This list has :rows rows. This file type holds at most :limit. Download it as CSV, or choose fewer rows with the filters.',
        tooLongNoCsv: 'This list has :rows rows. This file type holds at most :limit. Choose fewer rows with the filters.',
        downloadCsv: 'Download CSV',
        pdfLetters: 'PDF cannot show some letters in this list. Use Print and choose "Save as PDF".',
        pdfLettersNoPrint: 'PDF cannot show some letters in this list.',
        confirm: 'Confirm',
        cancel: 'Cancel',
        close: 'Close',
        success: 'Success',
        error: 'Error',
        required: 'This field is required.',
        actionFailed: 'Something went wrong. Please try again.',
        unsure: 'Please check',
        actionUnsure: 'The server did not say if it worked. Check the list before you try again.',
        columns: 'Columns',
        standardColumns: 'Show the standard columns',
        refresh: 'Refresh',
        selected: ':count selected',
        selectPage: 'Select all rows on this page',
        clear: 'Clear',
        from: 'from :from',
        upTo: 'up to :to',
        fromTo: ':from to :to',
        removeFilter: 'Remove the filter :name',
        all: 'All',
        loading: 'Loading...',
        noMatches: 'No matches',
        typeMore: 'Type more to find others',
        moveRow: 'Move this row',
        sortToMove: 'Sort by this column to change the order: :name',
        saveFilters: 'Save these filters',
        filterName: 'Name',
        save: 'Save',
        nothingSaved: 'Nothing is saved yet.',
        removeSaved: 'Remove :name',
        tooManySaved: 'At most :count can be saved. Remove one first.',
        notSaved: 'This browser could not save it.',
    }[key];

/** jquery-confirm reads titles and content as HTML, and messages can hold names people typed. */
const escapeHtml = (value) => $('<div>').text(value ?? '').html();

const message = (type, title, content) =>
    $.confirm({ title: escapeHtml(title), content: escapeHtml(content), type, buttons: { close: { text: text('close') } } });

/* ── filters ─────────────────────────────────────────────────────────────── */

const barsOf = (table) => $('.admin-table-filters').filter((i, bar) => $(table).is($(bar).attr('data-table')));
const inputsOf = (bar) => $(bar).find('[data-table-filter]');
const nameOf = (input) => input.getAttribute('data-table-filter');

const valuesIn = (options) => options.map((option) => option.value);

/** What a filter is set to: a text, or a list for a menu with tick boxes. */
export const valueOf = (input) => (input.multiple ? valuesIn([...input.options].filter((option) => option.selected)) : input.value);

/** What a filter held when the page opened, before the address or the browser filled it. */
export const openingValue = (input) => {
    if (input.multiple) return valuesIn([...input.options].filter((option) => option.defaultSelected));
    if (input.tagName !== 'SELECT') return input.defaultValue;
    const chosen = [...input.options].find((option) => option.defaultSelected) || input.options[0];
    return chosen ? chosen.value : '';
};

const setValue = (input, value) => {
    if (input.multiple) {
        for (const option of input.options) option.selected = value.includes(option.value);
        showChoices(input);
        return;
    }
    // A drop-down that searches on the server only knows the choices it has shown so far.
    if (takesAnyValue(input) && !hasOption(input, value)) input.add(new Option(`#${value}`, value));
    input.value = value;
    if (takesAnyValue(input)) showFound(input);
    showTabs(input);
};

const takesAnyValue = (input) => input.dataset?.anyValue !== undefined;
const hasOption = (input, value) => [...input.options].some((option) => option.value === value);

/** Whether a filter can have this value. A drop-down that searches takes any, but "nothing" only when it can be chosen. */
const isKnown = (input, value) => input.tagName !== 'SELECT' || (takesAnyValue(input) && value !== '') || hasOption(input, value);

const sameValue = (a, b) => JSON.stringify(a) === JSON.stringify(b);

/** What the page address holds for a filter, or null when it says nothing the filter knows. "?status=" is: nothing chosen. */
export const valueInAddress = (address, name, input) => {
    if (!address.has(name)) return null;
    const known = (value) => isKnown(input, value);
    if (!input.multiple) return known(address.get(name)) ? address.get(name) : null;
    const asked = address.getAll(name).filter((value) => value !== '');
    const chosen = asked.filter(known);
    return asked.length > 0 && chosen.length === 0 ? null : chosen;
};

/** Only what differs from how the page opens. An empty value is written too: "All" on a page that opens on "Pending" is a
 * choice. */
export const putInAddress = (address, name, value, opening) => {
    address.delete(name);
    if (sameValue(value, opening)) return;
    const values = [value].flat();
    for (const one of values.length ? values : ['']) address.append(name, one);
};

const datesWrongWay = ({ date_from: from, date_to: to }) => Boolean(from && to && from > to);

/** While a year is typed the box already holds dates such as 0002-05-01. */
const datesAreTyped = (dates) => Object.values(dates).every((date) => !date || date >= '1900');

/** Dates a list can be asked for. */
export const datesAreReady = (dates) => datesAreTyped(dates) && !datesWrongWay(dates);

/** Whether two numbers can be asked for. */
export const numbersAreReady = (from, to) => from === '' || to === '' || Number(from) <= Number(to);

/** Until the dates in the boxes are ready, sorting and paging go on with the last ones sent, or with none. */
export const datesToSend = (dates, last) => (datesAreReady(dates) ? dates : last || Object.fromEntries(Object.keys(dates).map((name) => [name, ''])));

/**
 * The From and To boxes of a bar: { part, name, from, to, kind }. <x-admin-tables::dates> and <x-admin-tables::range> mark
 * theirs. In a bar written by hand it is only date_from and date_to: other boxes are never paired by their names, but each
 * date box of its own still waits until its year is typed.
 */
const rangesOf = (bar) => {
    const marked = $(bar).find('[data-filter-range]').toArray();
    const boxes = inputsOf(bar).toArray();
    const named = (list, name) => list.find((input) => nameOf(input) === name);
    const ranges = marked.map((part) => {
        const name = part.getAttribute('data-filter-range');
        const own = inputsOf(part).toArray();
        const [from, to] = [named(own, `${name}_from`), named(own, `${name}_to`)];
        return { part, name, from, to, kind: (from || to)?.type };
    });

    const loose = boxes.filter((input) => !input.closest('[data-filter-range]'));
    const [from, to] = [named(loose, 'date_from'), named(loose, 'date_to')];
    if (from || to) ranges.push({ part: bar, name: 'date', from, to, kind: (from || to).type === 'date' ? 'date' : null });
    const alone = loose.filter((input) => input.type === 'date' && input !== from && input !== to);

    return [...ranges, ...alone.map((input) => ({ part: bar, name: nameOf(input), from: input, kind: 'date', alone: true }))].filter((range) => range.from || range.to);
};

/** What belongs to a range in the page, such as its note. A bar's own does not reach into the marked ones. */
const inRange = ({ part, alone }, selector) => (alone ? $() : $(part).find(selector).filter((i, element) => (element.closest('[data-filter-range]') || part) === part));

const pairOf = ({ from, to }) => ({ date_from: from?.value ?? '', date_to: to?.value ?? '' });

const isWrongWay = (range) => {
    const pair = pairOf(range);
    if (range.kind === 'date') return datesWrongWay(pair);
    return range.kind === 'number' && !numbersAreReady(pair.date_from, pair.date_to);
};

/** What each range last sent, by its first box. */
const sentRanges = new WeakMap();

/** Each range stands alone: one that is not ready goes on with what it last sent, and holds back no other filter. */
const rangeToSend = (range) => {
    const key = range.from || range.to;
    const pair = pairOf(range);
    let send = pair;
    if (range.kind === 'date') send = datesToSend(pair, sentRanges.get(key));
    else if (isWrongWay(range)) send = sentRanges.get(key) || { date_from: '', date_to: '' };
    sentRanges.set(key, send);
    return send;
};

/** What to ask the server for. */
const valuesOf = (bar) => {
    const values = Object.fromEntries(inputsOf(bar).toArray().map((input) => [nameOf(input), valueOf(input)]));
    for (const range of rangesOf(bar)) {
        const { date_from: from, date_to: to } = rangeToSend(range);
        if (range.from) values[nameOf(range.from)] = from;
        if (range.to) values[nameOf(range.to)] = to;
    }
    return values;
};

/** Says so when From is after To. The note may be folded away: then its part opens. */
const showRangeNote = (range) => {
    const wrong = isWrongWay(range);
    inRange(range, '[data-dates-note]').prop('hidden', !wrong);
    const fold = (range.from || range.to).closest('[data-filters-fold]');
    // By its own button: not every app gives the page a Bootstrap object.
    if (wrong && fold && !fold.classList.contains('show')) fold.closest('.admin-table-filters').querySelector('[data-filters-more]').click();
    return wrong;
};

const boxesOf = (range) => inRange(range, '[data-range-box]');

/** Shows the period that belongs to the two dates. Compact From and To are only there for dates that are no period; while
 * someone types in them (`keep`), they stay. */
const showPeriod = (range, keep = false) => {
    const { date_from: from, date_to: to } = pairOf(range);
    const compact = range.part.hasAttribute('data-compact');
    inRange(range, '[data-filter-period]').each(function () {
        const match = [...this.options].find((option) => option.value !== 'custom' && option.dataset.from === from && option.dataset.to === to);
        this.value = match && !(compact && keep && !boxesOf(range).hasClass('d-none')) ? match.value : 'custom';
        if (compact) boxesOf(range).toggleClass('d-none', this.value !== 'custom');
    });
};

const applyFilters = (bar) => {
    rangesOf(bar).forEach(showRangeNote);
    const table = $($(bar).attr('data-table'));
    if (table.length && $.fn.dataTable.isDataTable(table)) table.DataTable().draw();
};

const remembers = (bar) => $(bar).attr('data-remember') === '1';

/** With several bars on a page, each keeps its values under its table's name. */
const addressName = (bar, input) => ($('.admin-table-filters').length > 1 ? $(bar).attr('data-table').replace(/^[#.]/, '') + '.' : '') + nameOf(input);

const readAddress = () => {
    const address = new URLSearchParams(window.location.search);

    $('.admin-table-filters').each((i, bar) => {
        inputsOf(bar).each(function () {
            // The browser refills boxes on reload and Back; the address decides instead.
            setValue(this, (remembers(bar) ? valueInAddress(address, addressName(bar, this), this) : null) ?? openingValue(this));
        });
        for (const range of rangesOf(bar)) {
            showPeriod(range);
            showRangeNote(range);
        }
    });
};

const writeAddress = (bar, values) => {
    const address = new URL(window.location.href);
    inputsOf(bar).each(function () {
        putInAddress(address.searchParams, addressName(bar, this), values[nameOf(this)], openingValue(this));
    });
    if (address.href !== window.location.href) window.history.replaceState(window.history.state, '', address);
};

/* A menu with tick boxes: the hidden <select multiple> is the filter, the menu only shows and changes it. */

const choicesOf = (input) => $(input).closest('[data-table-choices]');

/** What the button of a menu says: the names of up to two choices, or how many there are. */
export const choicesText = (names, { all, chosen }) => (names.length === 0 ? all : names.length > 2 ? chosen.replace(':count', names.length) : names.join(', '));

const showChoices = (input) => {
    const menu = choicesOf(input);
    const chosen = [...input.options].filter((option) => option.selected);
    menu.find('[data-choice]').each(function () {
        this.checked = chosen.some((option) => option.value === this.value);
    });
    menu.find('[data-choices-button]').text(choicesText(chosen.map((option) => option.text), input.dataset));
};

/** What each menu held when it opened. */
const opened = new WeakMap();

const listenToChoices = () => {
    const inputIn = (element) => element.closest?.('[data-table-choices]')?.querySelector('[data-table-filter]');

    // Bootstrap's own events: they reach the document with and without jQuery.
    document.addEventListener('show.bs.dropdown', ({ target }) => {
        const input = inputIn(target);
        if (input) opened.set(input, valueOf(input));
    });
    document.addEventListener('shown.bs.dropdown', ({ target }) => {
        if (inputIn(target)) choicesOf(target).find('[data-choices-search]').trigger('focus');
    });
    document.addEventListener('hidden.bs.dropdown', ({ target }) => {
        const input = inputIn(target);
        if (!input) return;
        choicesOf(input).find('[data-choices-search]').val('').trigger('input');
        // One request for all ticks together.
        const before = opened.get(input);
        if (before && !sameValue(before, valueOf(input))) applyFilters(input.closest('.admin-table-filters'));
    });
    $(document)
        .on('change', '[data-table-choices] [data-choice]', function () {
            const input = inputIn(this);
            [...input.options].find((option) => option.value === this.value).selected = this.checked;
            showChoices(input);
        })
        .on('input', '[data-choices-search]', function () {
            const asked = this.value.trim().toLowerCase();
            $(this)
                .closest('[data-table-choices]')
                .find('[data-choices-row]')
                .each(function () {
                    // d-flex wins from the `hidden` attribute.
                    $(this).toggleClass('d-none', !this.textContent.toLowerCase().includes(asked));
                });
        });
};

/* A drop-down that searches on the server: the hidden <select> is the filter, and holds the choices seen so far. */

const searchIn = (element) => element.closest('[data-table-search]');
const foundInput = (box) => box.querySelector('[data-table-filter]');
const searchBox = (box) => box.querySelector('[role=combobox]');
const isOpen = (box) => searchBox(box).getAttribute('aria-expanded') === 'true';

/** The number of the last question of each box: an answer to an older one comes too late. */
const asking = new WeakMap();
const waiting = new WeakMap();

const askChoices = (box, data) => $.ajax({ url: box.getAttribute('data-table-search'), data, dataType: 'json' });

/** Shows the choice in the text box. A value that came from an address has no name yet: that is asked for once. */
const showFound = (input) => {
    const box = searchIn(input);
    const option = [...input.options].find((one) => one.value === input.value);
    searchBox(box).value = input.value === '' || !option ? '' : option.text;
    if (!option || option.value === '' || option.text !== `#${option.value}` || option.dataset.asked) return;
    option.dataset.asked = '1';
    askChoices(box, { id: option.value }).done((answer) => {
        const found = answer?.options?.[0];
        if (!found) return;
        option.text = found.text;
        if (input.value !== option.value) return;
        if (!isOpen(box)) searchBox(box).value = found.text;
        // The label was written when the list was asked for, before the name was here.
        const bar = input.closest('.admin-table-filters');
        if (sentValues.has(bar)) showLabels(bar, sentValues.get(bar));
    });
};

const showActive = (box, option) => {
    $(box).find('[role=option]').removeClass('active').attr('aria-selected', 'false');
    if (!option) return void $(searchBox(box)).removeAttr('aria-activedescendant');
    $(option).addClass('active').attr('aria-selected', 'true');
    $(searchBox(box)).attr('aria-activedescendant', option.id);
    option.scrollIntoView?.({ block: 'nearest' });
};

const closeChoices = (box) => {
    clearTimeout(waiting.get(box));
    asking.set(box, (asking.get(box) || 0) + 1);
    $(box).find('[data-search-menu]').removeClass('show');
    $(searchBox(box)).attr('aria-expanded', 'false');
    showActive(box, null);
};

const openChoices = (box, asked) => {
    const turn = (asking.get(box) || 0) + 1;
    asking.set(box, turn);
    const menu = $(box).find('[data-search-menu]').addClass('show');
    const [list, note] = [menu.find('[role=listbox]'), menu.find('[role=status]')];
    if (!list.children().length) note.text(text('loading'));
    $(searchBox(box)).attr('aria-expanded', 'true');

    askChoices(box, { search: asked })
        .done((answer) => {
            if (asking.get(box) !== turn) return;
            const found = Array.isArray(answer?.options) ? answer.options : [];
            const choices = asked === '' && box.hasAttribute('data-all') ? [{ id: '', text: text('all') }, ...found] : found;
            list.empty().append(
                choices.map(({ id, text: name }, i) =>
                    $('<li class="dropdown-item text-truncate" role="option" aria-selected="false"></li>')
                        .attr({ id: `${list[0].id}_${i}`, 'data-value': id })
                        .text(name),
                ),
            );
            note.text(answer?.more ? text('typeMore') : found.length ? '' : text('noMatches'));
            showActive(box, asked === '' ? null : list.children()[0]);
        })
        .fail(() => {
            if (asking.get(box) !== turn) return;
            list.empty();
            note.text(text('failed'));
        });
};

const choose = (box, value, name) => {
    const input = foundInput(box);
    const changed = input.value !== value;
    closeChoices(box);
    // With :all="false" there is always a choice.
    if (value === '' && !hasOption(input, '')) return showFound(input);
    const option = [...input.options].find((one) => one.value === value);
    if (!option) input.add(new Option(name, value));
    else if (value !== '') option.text = name;
    setValue(input, value);
    if (changed) applyFilters(input.closest('.admin-table-filters'));
};

const listenToSearches = () => {
    const boxes = '.admin-table-filters [data-table-search]';
    $(document)
        .on('click', `${boxes} [role=combobox]`, function () {
            const box = searchIn(this);
            if (isOpen(box)) return;
            this.select();
            openChoices(box, '');
        })
        .on('input', `${boxes} [role=combobox]`, function () {
            const box = searchIn(this);
            clearTimeout(waiting.get(box));
            // Enter must not take a choice of the text before.
            asking.set(box, (asking.get(box) || 0) + 1);
            showActive(box, null);
            waiting.set(box, setTimeout(() => openChoices(box, this.value.trim()), 300));
        })
        .on('keydown', `${boxes} [role=combobox]`, function (event) {
            const box = searchIn(this);
            const options = $(box).find('[role=option]').toArray();
            const at = options.findIndex((option) => option.classList.contains('active'));
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (!isOpen(box)) openChoices(box, '');
                else if (options.length) showActive(box, options[event.key === 'ArrowDown' ? (at + 1) % options.length : (at <= 0 ? options.length : at) - 1]);
            } else if (event.key === 'Enter') {
                event.preventDefault();
                if (isOpen(box) && at >= 0) choose(box, options[at].getAttribute('data-value'), options[at].textContent);
                else if (this.value.trim() === '') choose(box, '', '');
            } else if (event.key === 'Escape') {
                closeChoices(box);
                showFound(foundInput(box));
            }
        })
        .on('focusout', `${boxes} [role=combobox]`, function () {
            const box = searchIn(this);
            // Emptied and left: no choice. Any other text that was not chosen goes back to the choice there was.
            if (this.value.trim() === '' && foundInput(box).value !== '') return choose(box, '', '');
            closeChoices(box);
            showFound(foundInput(box));
        })
        // The text box keeps the keyboard, or it would close the menu before the click.
        .on('mousedown', `${boxes} [data-search-menu]`, (event) => event.preventDefault())
        .on('click', `${boxes} [role=option]`, function () {
            choose(searchIn(this), this.getAttribute('data-value'), this.textContent);
        });
};

/* Tabs: the hidden <select> is the filter, the buttons show and change it. */

const showTabs = (input) =>
    $(input)
        .closest('[data-table-tabs]')
        .find('[data-tab]')
        .each(function () {
            const open = this.getAttribute('data-tab') === input.value;
            $(this).toggleClass('active', open).attr('aria-pressed', String(open));
        });

const listenToTabs = () => {
    $(document)
        .on('click', '.admin-table-filters [data-table-tabs] [data-tab]', function () {
            const input = this.closest('[data-table-tabs]').querySelector('[data-table-filter]');
            if (input.value === this.getAttribute('data-tab')) return;
            setValue(input, this.getAttribute('data-tab'));
            applyFilters(input.closest('.admin-table-filters'));
        })
        .on('draw.dt', (event, settings) => {
            const counts = new $.fn.dataTable.Api(settings).ajax.json()?.tabs;
            if (!counts) return;
            barsOf(event.target)
                .find('[data-table-tabs]')
                .each(function () {
                    const own = counts[nameOf(this.querySelector('[data-table-filter]'))];
                    if (!own) return;
                    $(this)
                        .find('[data-tab]')
                        .each(function () {
                            $(this)
                                .find('[data-tab-count]')
                                .text(Number(own[this.getAttribute('data-tab')] ?? 0).toLocaleString('en'));
                        });
                });
        });
};

/* The label of each filter that is on, and the number on the "More filters" button. */

/** "10 to 50", "from 10" or "up to 50". */
export const rangeText = (from, to, words) => {
    const sentence = from === '' ? words.upTo : to === '' ? words.from : words.fromTo;
    return sentence.replace(/:(from|to)/g, (word, end) => (end === 'from' ? from : to));
};

export const isOn = (value) => (Array.isArray(value) ? value.length > 0 : value !== '');

/** A label can be written around its own box. */
const nameShown = (input) => $(input.labels?.[0]).clone().find('select, input, textarea, button').remove().end().text().trim() || input.getAttribute('aria-label') || nameOf(input);

/** What a filter's value is called in the page. A value that came from the address stays text: only .text() shows it. */
const textShown = (input, value) => {
    if (input.tagName !== 'SELECT') return value;
    const names = [...input.options].filter((option) => [value].flat().includes(option.value)).map((option) => option.text);
    return input.multiple ? choicesText(names, input.dataset) : names.join('');
};

/** The filters that are on, in the order of the page: { name, text, inputs, canGo }. */
const filtersOn = (bar, values) => {
    const ranges = rangesOf(bar).filter((range) => !range.alone);
    const found = [];
    inputsOf(bar).each(function () {
        // The open tab is always in view.
        if (this.closest('[data-table-tabs]')) return;
        const range = ranges.find(({ from, to }) => from === this || to === this);
        if (!range) {
            const value = values[nameOf(this)];
            const canGo = this.tagName !== 'SELECT' || this.multiple || [...this.options].some((option) => option.value === '');
            if (this.type !== 'hidden' && isOn(value)) found.push({ name: nameShown(this), text: textShown(this, value), inputs: [this], canGo });
            return;
        }
        if (this !== (range.from || range.to)) return;
        const [from, to] = [range.from, range.to].map((input) => (input ? values[nameOf(input)] : ''));
        if (from === '' && to === '') return;
        const periods = inRange(range, '[data-filter-period]').first();
        const period = periods.find('option').toArray().find((option) => option.value !== 'custom' && option.dataset.from === from && option.dataset.to === to);
        const name = range.part.getAttribute('data-filter-label') || (periods.length ? nameShown(periods[0]) : nameShown(this));
        found.push({ name, text: period ? period.text : rangeText(from, to, { from: text('from'), upTo: text('upTo'), fromTo: text('fromTo') }), inputs: [range.from, range.to].filter(Boolean), canGo: true });
    });
    return found;
};

/** Sets one filter to "All", and leaves the keyboard at the next label. */
const removeFilter = (bar, inputs, button) => {
    const buttons = () => $(bar).find('[data-filters-labels] button:not([hidden])');
    const place = buttons().index(button);
    for (const input of inputs) setValue(input, input.multiple ? [] : '');
    const range = rangesOf(bar).find(({ from, to }) => inputs.includes(from) || inputs.includes(to));
    if (range) {
        clearTimeout(typing.get(inputs[0]));
        showPeriod(range);
    }
    applyFilters(bar);
    const left = buttons();
    (left[Math.min(place, left.length - 1)] || $(bar).find('[data-filters-more], [data-filters-reset]')[0])?.focus();
};

/** The label of each filter that is on, by its first box. */
const labels = new WeakMap();

const newLabel = (bar, name, inputs) => {
    const button = $('<button type="button" class="btn-close ms-2 align-middle" style="font-size: .6em"></button>')
        .attr('aria-label', text('removeFilter').replace(':name', () => name))
        // Leaving a box where someone just typed would add its label now, and push this button away from under the mouse.
        .on('mousedown', (event) => event.preventDefault())
        .on('click', (event) => removeFilter(bar, inputs, event.currentTarget));
    return $('<span class="badge text-bg-light border fw-normal me-2 mb-1"></span>').append('<span class="align-middle"></span>', button)[0];
};

/** Only a bar with folded filters has a place for labels. `values` is what the list was asked for. A label that is there
 * stays the same element, so a reload does not take the keyboard away from it. */
const showLabels = (bar, values) => {
    const place = $(bar).find('[data-filters-labels]');
    if (!place.length) return;
    const on = filtersOn(bar, values);
    const folded = on.filter(({ inputs }) => inputs[0].closest('[data-filters-fold]')).length;
    $(bar).find('[data-filters-count]').text(folded ? `(${folded})` : '');

    const shown = on.map(({ name, text: chosen, inputs, canGo }) => {
        const label = labels.get(inputs[0]) || newLabel(bar, name, inputs);
        labels.set(inputs[0], label);
        $(label).children('span').text(`${name}: ${chosen}`);
        $(label).children('button').prop('hidden', !canGo);
        return label;
    });
    place.prop('hidden', on.length === 0).children().not(shown).detach();
    // Both are in the order of the page, so only new ones have to be put in.
    shown.forEach((label, at) => place[0].children[at] !== label && place[0].insertBefore(label, place[0].children[at] ?? null));
};

/** What each bar last asked its list for. */
const sentValues = new WeakMap();

/** Each range's wait after a typed date, by its first box. */
const typing = new WeakMap();

/** Every filter as the page opens, and no search. */
const setBack = (bar) => {
    inputsOf(bar).each(function () {
        setValue(this, openingValue(this));
    });
    for (const range of rangesOf(bar)) {
        clearTimeout(typing.get(range.from || range.to));
        showPeriod(range);
    }
    const table = $($(bar).attr('data-table'));
    if (table.length && $.fn.dataTable.isDataTable(table)) table.DataTable().search('');
};

const listenToFilters = () => {
    $(document)
        .on('preXhr.dt', function (event, settings, data) {
            barsOf(event.target).each(function () {
                const values = valuesOf(this);
                Object.assign(data, values);
                sentValues.set(this, values);
                showLabels(this, values);
                if (remembers(this)) writeAddress(this, values);
            });
        })
        .on('change', '.admin-table-filters [data-filter-period]', function () {
            const bar = this.closest('.admin-table-filters');
            const range = rangesOf(bar).find((one) => !one.alone && inRange(one, '[data-filter-period]').is(this));
            const { from, to } = this.selectedOptions[0].dataset;
            if (!range) return;
            boxesOf(range).toggleClass('d-none', range.part.hasAttribute('data-compact') && this.value !== 'custom');
            // "Chosen dates" only shows the boxes, with the dates that were there.
            if (this.value === 'custom') return;
            clearTimeout(typing.get(range.from || range.to));
            // A menu written by hand may leave them out for "Any date".
            if (range.from) range.from.value = from ?? '';
            if (range.to) range.to.value = to ?? '';
            applyFilters(bar);
        })
        .on('change', '.admin-table-filters [data-table-filter]', function () {
            const bar = this.closest('.admin-table-filters');
            const range = rangesOf(bar).find(({ from, to }) => from === this || to === this);
            if (range?.kind !== 'date') return void ((range && showRangeNote(range)) || applyFilters(bar));

            const key = range.from || range.to;
            showPeriod(range, true);
            clearTimeout(typing.get(key));
            if (datesAreTyped(pairOf(range))) typing.set(key, setTimeout(() => showRangeNote(range) || applyFilters(bar), 400));
        })
        .on('click', '.admin-table-filters [data-filters-reset]', function () {
            const bar = this.closest('.admin-table-filters');
            setBack(bar);
            applyFilters(bar);
        });

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', readAddress);
    else readAddress();
};

/* ── saved filters ───────────────────────────────────────────────────────── */

const mostSaved = 20;

/** What the browser holds, without what is not ours: anything can be in there. */
export const readSaved = (stored) => {
    let list;
    try {
        list = JSON.parse(stored);
    } catch {
        return [];
    }
    const isObject = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);
    return (Array.isArray(list) ? list : []).filter((one) => isObject(one) && typeof one.name === 'string' && one.name !== '' && isObject(one.values) && isObject(one.periods)).slice(0, mostSaved);
};

/** Puts one with a new name last, and one with a known name in the place of the old one. Null when there is no room. */
export const withSaved = (list, saved) => {
    if (list.some(({ name }) => name === saved.name)) return list.map((one) => (one.name === saved.name ? saved : one));
    return list.length < mostSaved ? [...list, saved] : null;
};

const savedKey = (bar) => `adminTables.saved.${$(bar).find('[data-filters-saved]').attr('data-filters-saved')}`;

// A browser can refuse its storage altogether: then reading it is an error too.
const savedIn = (bar) => {
    try {
        return readSaved(window.localStorage.getItem(savedKey(bar)));
    } catch {
        return [];
    }
};
const keepSaved = (bar, list) => {
    try {
        window.localStorage.setItem(savedKey(bar), JSON.stringify(list));
        return true;
    } catch {
        message('red', text('error'), text('notSaved'));
        return false;
    }
};

const periodsOf = (range) => inRange(range, '[data-filter-period]').first();
const namedPeriods = (range) => periodsOf(range).find('option[data-period]').toArray();

const showSaved = (bar) => {
    const list = savedIn(bar);
    const menu = $(bar).find('[data-saved-menu]').empty();
    if (!list.length) menu.append($('<div class="px-3 py-1 small text-body-secondary"></div>').text(text('nothingSaved')));
    for (const saved of list) {
        $('<div class="d-flex align-items-center pe-2"></div>')
            .append(
                $('<button type="button" class="dropdown-item text-truncate"></button>').text(saved.name).on('click', () => openSaved(bar, saved)),
                $('<button type="button" class="btn-close flex-shrink-0" style="font-size: .6em"></button>')
                    .attr('aria-label', text('removeSaved').replace(':name', () => saved.name))
                    .on('click', () => keepSaved(bar, savedIn(bar).filter(({ name }) => name !== saved.name))),
            )
            .appendTo(menu);
    }
    menu.append('<hr class="dropdown-divider">', $('<button type="button" class="dropdown-item"></button>').text(`${text('saveFilters')}...`).on('click', () => askToSave(bar)));
};

/** Sets every filter back, and then what was saved. What the page no longer has is left out. */
const openSaved = (bar, { values, periods }) => {
    setBack(bar);
    inputsOf(bar).each(function () {
        // A hidden box belongs to the page, such as the member it is about.
        if (this.type === 'hidden') return;
        const value = Object.hasOwn(values, nameOf(this)) ? values[nameOf(this)] : undefined;
        if (this.multiple) {
            const chosen = Array.isArray(value) ? value.filter((one) => hasOption(this, one)) : [];
            if (Array.isArray(value) && (chosen.length || !value.length)) setValue(this, chosen);
        } else if (typeof value === 'string' && isKnown(this, value)) setValue(this, value);
    });
    for (const range of rangesOf(bar)) {
        showPeriod(range);
        const period = namedPeriods(range).find((option) => option.dataset.period === periods[range.name]);
        if (!period) continue;
        if (range.from) range.from.value = period.dataset.from;
        if (range.to) range.to.value = period.dataset.to;
        periodsOf(range).val(period.value);
        if (range.part.hasAttribute('data-compact')) boxesOf(range).addClass('d-none');
    }
    applyFilters(bar);
};

/**
 * Asks for a name. Dates that are a period are kept as that period, so "This month" is next month's then. On the first of a month
 * that is also "Today", so the box shows which one it will be.
 */
const askToSave = (bar) => {
    const content = $('<div></div>').append($('<input type="text" class="form-control" maxlength="50" data-saved-name>').attr({ placeholder: text('filterName'), 'aria-label': text('filterName') }));
    const dated = rangesOf(bar).filter((range) => {
        const { date_from: from, date_to: to } = pairOf(range);
        const same = range.kind === 'date' && (from || to) ? namedPeriods(range).filter((option) => option.dataset.from === from && option.dataset.to === to) : [];
        if (!same.length) return false;
        const shown = periodsOf(range).val();
        const choices = [...same.map((option) => ({ value: option.dataset.period, name: option.text, chosen: option.value === shown })), { value: '', name: rangeText(from, to, { from: text('from'), upTo: text('upTo'), fromTo: text('fromTo') }), chosen: false }];
        if (!choices.some(({ chosen }) => chosen)) choices.at(shown === 'custom' ? -1 : 0).chosen = true;
        const name = range.part.getAttribute('data-filter-label') || range.name;
        $('<label class="d-block mt-2"></label>')
            .text(name)
            .append(
                $('<select class="form-select form-select-sm"></select>')
                    .attr('data-saved-period', range.name)
                    // An attribute: the box is made from the HTML text.
                    .append(choices.map(({ value, name: label, chosen }) => $('<option></option>').attr({ value, selected: chosen }).text(label))),
            )
            .appendTo(content);
        return true;
    });
    content.append('<div class="text-danger small mt-1" role="alert" data-saved-note></div>');

    // As they are now: the page behind the box could change.
    const values = Object.fromEntries(inputsOf(bar).not('[type=hidden]').toArray().map((input) => [nameOf(input), valueOf(input)]));

    $.confirm({
        title: escapeHtml(text('saveFilters')),
        content: content.html(),
        onContentReady() {
            // jquery-confirm itself does nothing on Enter in a text box.
            this.$content
                .find('[data-saved-name]')
                .on('keydown', (event) => {
                    // No arrow without braces here: its false would stop every other key.
                    if (event.key === 'Enter') this.$$save.trigger('click');
                })
                .trigger('focus');
        },
        buttons: {
            save: {
                text: escapeHtml(text('save')),
                btnClass: 'btn-primary',
                action() {
                    const name = this.$content.find('[data-saved-name]').val().trim();
                    const say = (words) => {
                        this.$content.find('[data-saved-note]').text(words);
                        return false;
                    };
                    if (name === '') return say(text('required'));
                    const saved = { name, values: { ...values }, periods: {} };
                    for (const range of dated) {
                        const period = this.$content.find('[data-saved-period]').filter((i, select) => select.getAttribute('data-saved-period') === range.name).val();
                        if (!period) continue;
                        saved.periods[range.name] = period;
                        for (const input of [range.from, range.to]) if (input) delete saved.values[nameOf(input)];
                    }
                    const list = withSaved(savedIn(bar), saved);
                    if (!list) return say(text('tooManySaved').replace(':count', mostSaved));
                    keepSaved(bar, list);
                },
            },
            cancel: { text: escapeHtml(text('cancel')) },
        },
    });
};

const listenToSaved = () =>
    document.addEventListener('show.bs.dropdown', ({ target }) => {
        const place = target.closest?.('[data-filters-saved]');
        if (place) showSaved(place.closest('.admin-table-filters'));
    });

/* ── totals ──────────────────────────────────────────────────────────────── */

const totalAttribute = 'data-table-total';

/** For a column's footer: { data: 'amount', footer: adminTables.total('amount') }. */
const total = (name) => $('<span></span>').attr(totalAttribute, name).prop('outerHTML');

/** From ->totals([...]), or a value the controller sent with ->withQuery(). */
export const totalIn = (answer, name) => answer.totals?.[name] ?? answer[name] ?? '-';

const listenToTotals = () => {
    // Not at `xhr`: that also comes for an answer that arrives too late, which DataTables then does not show.
    $(document).on('draw.dt', (event, settings) => {
        const dt = new $.fn.dataTable.Api(settings);
        const answer = dt.ajax.json();
        if (!answer) return;
        // The footer of a hidden column is not in the page, but comes back with the column.
        const footers = dt.columns().footer().toArray().filter(Boolean);
        const inFooter = $(footers).find(`[${totalAttribute}]`);
        const inPage = $(`[${totalAttribute}][data-table]`).filter((i, box) => $(dt.table().node()).is($(box).attr('data-table')));
        inFooter.add(inPage).each(function () {
            $(this).text(totalIn(answer, this.getAttribute(totalAttribute)));
        });
    });
};

/** A total of all pages does not belong in a file: takes ours out of the footer, and the footer too if nothing else is in it. */
export const withoutTotals = (data) => {
    const ours = (cell) => Boolean(cell?.querySelector?.(`[${totalAttribute}]`));
    const cells = (data.footerStructure || []).flat().filter(Boolean);
    if (!cells.some(({ cell }) => ours(cell))) return;
    for (const item of cells) if (ours(item.cell)) item.title = '';
    if (cells.every(({ title }) => !title)) {
        data.footer = null;
        data.footerStructure = [];
    }
};

/* ── load errors ─────────────────────────────────────────────────────────── */

const showLoadError = (table) => {
    const api = $(table).DataTable();
    const box = $(api.table().container());
    box.find('.admin-table-error').remove();
    // DataTables keeps this sign up after a failed request: its processing(false) waits for a draw that never comes.
    box.find('.dt-processing').hide();
    $('<div class="admin-table-error alert alert-danger d-flex align-items-center gap-3 py-2" role="alert"></div>')
        .append($('<span></span>').text(text('failed')))
        .append($('<button type="button" class="btn btn-sm btn-outline-danger"></button>').text(text('retry')).on('click', () => api.ajax.reload(null, false)))
        .prependTo(box);
};

/** The request each table waits for. An older one that fails late says nothing about the rows on screen. */
const latest = new WeakMap();

const listenToErrors = () => {
    // By default DataTables shows the technical text in a browser alert.
    $.fn.dataTable.ext.errMode = 'none';
    $(document)
        .on('preXhr.dt', (event, settings, data, options) => {
            const table = event.target;
            if ($.fn.dataTable.isDataTable(table)) $($(table).DataTable().table().container()).find('.admin-table-error').remove();
            if (!options) return;

            // DataTables 3 says nothing at all when there is no connection.
            const { beforeSend } = options;
            options.beforeSend = function (request, ...rest) {
                if (beforeSend && beforeSend.call(this, request, ...rest) === false) return false;
                latest.set(table, request);
                request.addEventListener?.('error', () => {
                    if (latest.get(table) === request) showLoadError(table);
                });
            };
        })
        .on('dt-error.dt', (event, settings, code, details) => {
            console.error(details);
            // No code is an error the server sent, 1 an answer that is not JSON, 7 no answer. The others are warnings about
            // the page itself, and its rows are there.
            if ((!code || code === 1 || code === 7) && $(event.target).DataTable().ajax.url()) showLoadError(event.target);
        });
};

/* ── exports ─────────────────────────────────────────────────────────────── */

/** The browser works too long on more rows than this. Only CSV goes on: the server makes it. The same as
 * AdminTable::ROWS_PER_FILE. */
const exportLimit = 5000;

/** The text of a cell. The parsed document is never shown, so nothing in it loads or runs. */
const cellText = (value) => {
    const html = (value !== null && typeof value === 'object' ? JSON.stringify(value) : String(value ?? '')).replace(/\s*<br\s*\/?>\s*/gi, ', ');
    if (!/[<&]/.test(html)) return html.replace(/\s+/g, ' ').trim();
    const page = new DOMParser().parseFromString(html, 'text/html');
    page.querySelectorAll('script, style').forEach((node) => node.remove());
    return page.documentElement.textContent.replace(/\s+/g, ' ').trim();
};

/** The same rules as AdminTable::csvCell(): plain numbers, and nothing that runs as a formula. */
const plainNumber = (value, currency = globalThis.adminTablesCurrency || '') => {
    const sign = value.startsWith('-') ? '-' : '';
    const amount = value.slice(sign.length);
    const number = currency && amount.startsWith(currency) ? sign + amount.slice(currency.length).trimStart() : value;
    return /^-?(\d{1,3}(,\d{3})+|\d+)(\.\d+)?$/.test(number) ? number.replace(/,/g, '') : value;
};
export const safeCell = (value, currency) => {
    const plain = plainNumber(value, currency);
    return plain === value && /^[=+\-@＝＋－＠]./.test(value) && !/^[+-][\d.,\s]+$/.test(value) ? "'" + value : plain;
};

/** Excel files store text as text, so no formula can run. A number is rounded after 15 digits: the invisible mark stops that. */
const excelCell = (value) => (/^\d{16,}$/.test(value) ? '\u200C' + value : plainNumber(value));

const request = (dt, extra, dataType) => {
    const { ajax } = dt.init();
    return $.ajax({
        url: dt.ajax.url(),
        method: (ajax && (ajax.type || ajax.method)) || 'GET',
        // What the table was last asked for, so the file has the same filters, search and order.
        data: { ...dt.ajax.params(), ...extra },
        dataType,
        headers: { 'X-CSRF-TOKEN': $('meta[name=csrf-token]').attr('content') },
    });
};

/** The column of tick boxes, marked in the page: <th data-table-select>. Or that of the handles, marked by reorder(). */
const isToolColumn = (dt, i) => ['data-table-select', 'data-table-reorder'].some((mark) => dt.column(i).header().hasAttribute(mark));

/** Left out: columns with class="no-export" on their <th>, hidden columns, the tick boxes and the action column.
 * class="export" keeps a hidden column, or an action column that holds data and not buttons, as in an audit log. */
export const exportColumns = (dt) =>
    dt
        .columns()
        .indexes()
        .toArray()
        .filter((i) => {
            const { classList } = dt.column(i).header();
            const shown = dt.column(i).visible() && dt.column(i).dataSrc() !== 'action';
            return !classList.contains('no-export') && !isToolColumn(dt, i) && (shown || classList.contains('export'));
        });

const heading = (dt, i) => cellText(dt.column(i).header().innerHTML);

/** A table outside the page with the same columns, so fetched rows get the text the page would show. */
const offPageTable = (dt, rows) => {
    const { columns, columnDefs } = dt.init();
    const headings = dt.columns().indexes().toArray().map((i) => $('<th></th>').addClass(dt.column(i).header().className));
    return $('<table></table>')
        .append($('<thead></thead>').append($('<tr></tr>').append(headings)))
        .DataTable({
            data: rows,
            columns,
            columnDefs,
            serverSide: false,
            processing: false,
            deferRender: true,
            responsive: false,
            ordering: false,
            searching: false,
            autoWidth: false,
            pageLength: 1,
            buttons: [],
            // Or it would write its own settings over the page's.
            stateSave: false,
            dom: 't',
        });
};

/** Every row the filters and the search leave, as the text the page shows. The table itself is not touched. */
const allRows = async (dt, columns) => {
    const read = (table, indexes) => indexes.map((r) => columns.map((c) => cellText(table.cell(r, c).render('display'))));
    if (!dt.page.info().serverSide) return read(dt, dt.rows({ search: 'applied', order: 'applied' }).indexes().toArray());

    const answer = await request(dt, { export: 'rows', start: 0, length: -1 }, 'json');
    // A server that caps the length must not give half a report that looks like a whole one.
    if (!answer || answer.error || !Array.isArray(answer.data) || answer.data.length < answer.recordsFiltered) throw new Error(answer?.error || 'The answer is not complete.');
    const copy = offPageTable(dt, answer.data);
    try {
        return read(copy, copy.rows().indexes().toArray());
    } finally {
        copy.destroy(true);
    }
};

const save = (parts, name) => {
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob(parts, { type: 'text/csv;charset=utf-8' }));
    link.download = name;
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 60000);
};

const csvLine = (cells) => cells.map((cell) => '"' + safeCell(cell).replace(/"/g, '""') + '"').join(',') + '\n';

/** A long list: the server makes the lines, without the page's `render` functions and columns that have no data. */
const longCsv = async (dt, columns) => {
    const end = '#complete\n';
    const answer = await request(dt, { export: 'csv', export_columns: columns.join(',') }, 'text');
    if (!answer.endsWith(end)) throw new Error('The CSV was cut off, or this table is not an Eloquent table.');
    return answer.slice(0, -end.length);
};

const downloadCsv = async (dt, columns, name) => {
    const { serverSide, recordsDisplay } = dt.page.info();
    const long = serverSide && recordsDisplay > exportLimit;
    const used = long ? columns.filter((i) => typeof dt.column(i).dataSrc() === 'string') : columns;
    const body = long ? await longCsv(dt, used) : (await allRows(dt, used)).map(csvLine).join('');
    // The mark makes Excel read Thai, Chinese and Gujarati names correctly.
    save(['\uFEFF', csvLine(used.map((i) => heading(dt, i))), body], name + '.csv');
};

/** Letters that Roboto, the only font the PDF maker has, lacks: all but Latin, Greek and Cyrillic. */
const notInPdf = /(?![\p{Script=Latin}\p{Script=Greek}\p{Script=Cyrillic}\p{Script=Common}])\p{L}/u;

const cellFor = { excel: excelCell, copy: safeCell, print: escapeHtml, pdf: (value) => value };

const exportTable = async (type, e, dt, button, config, name) => {
    const columns = exportColumns(dt);
    if (type === 'csv') return downloadCsv(dt, columns, name);

    const rows = dt.page.info().recordsDisplay;
    if (rows > exportLimit) {
        $.confirm({
            title: escapeHtml(text('export')),
            content: escapeHtml(text(config.offersCsv ? 'tooLong' : 'tooLongNoCsv').replace(':rows', rows.toLocaleString('en')).replace(':limit', exportLimit.toLocaleString('en'))),
            buttons: {
                ...(config.offersCsv && { csv: { text: text('downloadCsv'), btnClass: 'btn-primary', action: () => void run('csv', e, dt, button, config, name) } }),
                cancel: { text: text(config.offersCsv ? 'cancel' : 'close') },
            },
        });
        return;
    }

    const body = await allRows(dt, columns);
    const headings = columns.map((i) => heading(dt, i));
    if (type === 'pdf' && [[name], headings, ...body].some((row) => row.some((cell) => notInPdf.test(cell)))) {
        message('orange', 'PDF', text(config.offersPrint ? 'pdfLetters' : 'pdfLettersNoPrint'));
        return;
    }

    const builtIn = buttonTypes()[type === 'print' ? 'print' : type + 'Html5'];
    const options = {
        ...config,
        exportOptions: {
            columns,
            customizeData: (data) => {
                data.body = body.map((row) => row.map((cell) => cellFor[type](cell)));
                withoutTotals(data);
            },
        },
    };
    await new Promise((done) => {
        builtIn.action.call(dt.button(button), e, dt, button, options, done);
        // Buttons 2 takes no fifth argument: it is finished when it returns, and never says so.
        if (builtIn.action.length < 5) done();
    });
};

const busy = new WeakSet();

const run = async (type, e, dt, button, config, name) => {
    const table = dt.table().node();
    if (busy.has(table)) return;
    busy.add(table);
    try {
        await exportTable(type, e, dt, button, config, name);
    } catch (error) {
        // A refused request says why: exports are off until the server allows them.
        console.error(error.responseJSON?.message || error);
        message('red', text('error'), text('fileFailed'));
    } finally {
        busy.delete(table);
    }
};

/** One Export button. `title` becomes the file name and the heading of PDF and Print. `types` leaves some out:
 * exportMenu('Audit log', ['excel', 'pdf', 'print']) for a page with a CSV download of its own. */
const exportMenu = (title, types = ['excel', 'csv', 'pdf', 'print', 'copy']) => {
    const item = (type, label, extra) => ({
        extend: type,
        text: label,
        title: type === 'print' ? escapeHtml(title) : type === 'pdf' ? title : null,
        offersCsv: types.includes('csv'),
        offersPrint: types.includes('print'),
        filename: () => title.replace(/[\\/:*?"<>|]+/g, ' ').trim() + '_' + new Date().toLocaleDateString('en-CA'),
        action(e, dt, button, config, done) {
            const name = config.filename();
            run(type, e, dt, button, config, name).finally(done);
        },
        ...extra,
    });

    return [
        {
            extend: 'collection',
            text: escapeHtml(text('export')),
            className: 'btn-sm btn-secondary',
            autoClose: true,
            buttons: [
                item('excel', 'Excel'),
                item('csv', 'CSV'),
                item('pdf', 'PDF', {
                    orientation: 'landscape',
                    customize: (doc) => {
                        const { body } = doc.content.find((part) => part.table).table;
                        doc.pageSize = body[0].length > 12 ? 'A2' : 'A4';
                        doc.defaultStyle.fontSize = 8;
                        doc.styles.tableHeader.fontSize = 8;
                    },
                }),
                item('print', escapeHtml(text('print'))),
                item('copy', escapeHtml(text('copy'))),
            ].filter((button) => types.includes(button.extend)),
        },
    ];
};

/* ── columns, refresh and remembered settings ────────────────────────────── */

/** How each table was set up by its page: before the admin, or what the browser remembers, changed it. */
const pageSetup = new WeakMap();

/** [[2, 'desc']], also when a page writes [2, 'desc'], { idx: 2, dir: 'desc' } or { name, dir }, or DataTables adds more to it. */
export const plainOrder = (order) =>
    (Array.isArray(order) && (order.length === 0 || typeof order[0] === 'object') ? order : [order]).map((sort) => (Array.isArray(sort) ? sort.slice(0, 2) : [sort.idx ?? sort.name, sort.dir]));

/** Read once for each table, the first time it is asked. */
const setupOf = (dt) => {
    const table = dt.table().node();
    if (!pageSetup.has(table)) pageSetup.set(table, { visible: dt.columns().visible().toArray(), order: plainOrder(dt.order()), length: dt.page.len() });
    return pageSetup.get(table);
};

/** A name for each column that stays the same when an update adds a column: its data, with its place when that is not enough. */
export const columnKeys = (sources) =>
    sources.map((source, i) => (typeof source === 'string' && sources.indexOf(source) === sources.lastIndexOf(source) ? source : `${i}:${source}`));

/** What the browser keeps: only what the admin changed. So a new version of the page still reaches those who changed nothing. */
export const settingsToKeep = (keys, setup, now) => {
    const kept = { columns: {} };
    keys.forEach((key, i) => {
        if (now.visible[i] !== setup.visible[i]) kept.columns[key] = now.visible[i];
    });
    if (!sameValue(now.order, setup.order)) kept.order = now.order.filter(([i]) => Number.isInteger(i)).map(([i, direction]) => [keys[i], direction]);
    if (now.length !== setup.length) kept.length = now.length;
    return kept;
};

/** The same, as DataTables reads it. What the page no longer has is left out: a column, a sort, a number of rows. */
export const settingsToLoad = (keys, setup, kept, { sizes, sortable }) => {
    // The browser's storage can hold anything, and an error here would keep the list from opening, every time.
    const visible = (key, i) => (typeof kept.columns?.[key] === 'boolean' ? kept.columns[key] : setup.visible[i]);
    const state = { columns: keys.map((key, i) => ({ visible: visible(key, i) })) };
    if (Array.isArray(kept.order)) {
        const order = kept.order
            .filter((sort) => Array.isArray(sort) && ['asc', 'desc'].includes(sort[1]))
            .map(([key, direction]) => [keys.indexOf(key), direction])
            .filter(([i]) => i >= 0 && sortable[i]);
        // An empty list is a choice: not sorted. An order that lost its columns is not.
        if (order.length || !kept.order.length) state.order = order;
    }
    if (sizes.includes(kept.length)) state.length = kept.length;
    return state;
};

const keysOf = (dt) => columnKeys(dt.columns().dataSrc().toArray());

const pageSizes = (lengthMenu) => (Array.isArray(lengthMenu[0]) ? lengthMenu[0] : lengthMenu).map((size) => size.value ?? size);

/** DataTables' own `stateSave` also keeps the search and the page: an admin who comes back would think rows are missing. */
const remembering = {
    // No end date. DataTables forgets after two hours.
    stateDuration: 0,
    stateSaveParams(settings, state) {
        const dt = new $.fn.dataTable.Api(settings);
        const now = { visible: dt.columns().visible().toArray(), order: plainOrder(dt.order()), length: dt.page.len() };
        const kept = settingsToKeep(keysOf(dt), setupOf(dt), now);
        for (const name of Object.keys(state)) if (name !== 'time') delete state[name];
        state.adminTables = kept;
    },
    stateLoadParams(settings, state) {
        const dt = new $.fn.dataTable.Api(settings);
        const setup = setupOf(dt);
        const kept = state.adminTables || {};
        for (const name of Object.keys(state)) if (name !== 'time') delete state[name];
        const sizes = pageSizes(dt.init().lengthMenu || $.fn.dataTable.defaults.lengthMenu);
        Object.assign(state, settingsToLoad(keysOf(dt), setup, kept, { sizes, sortable: dt.columns().orderable().toArray() }));
    },
};

/** The columns an admin may hide: not the tick boxes, the action column, or a <th class="always">. */
export const choosableColumns = (dt) =>
    dt
        .columns()
        .indexes()
        .toArray()
        .filter((i) => !dt.column(i).header().classList.contains('always') && !isToolColumn(dt, i) && dt.column(i).dataSrc() !== 'action');

const columnsButton = () => ({
    extend: 'collection',
    text: escapeHtml(text('columns')),
    className: 'btn-sm btn-secondary',
    init: (dt) => void setupOf(dt),
    buttons: [
        // Buttons shows this text as HTML.
        (dt) => ({ extend: 'columnsToggle', columns: choosableColumns(dt), columnText: (dt, i) => escapeHtml(heading(dt, i)) }),
        {
            text: escapeHtml(text('standardColumns')),
            action: (e, dt) => setupOf(dt).visible.forEach((visible, i) => dt.column(i).visible(visible)),
        },
    ],
});

const refreshButton = () => ({
    text: escapeHtml(text('refresh')),
    className: 'btn-sm btn-secondary',
    action: (e, dt) => dt.ajax.reload(null, false),
});

/** Export, Columns and Refresh. Leave one out with `false`, or name the file types: { export: ['csv'], columns: false }. */
const buttons = (title, { export: files = true, columns = true, refresh = true } = {}) => [
    ...(files ? exportMenu(title, files === true ? undefined : files) : []),
    // Older versions of Buttons have the column menu in a file of its own.
    ...(columns && buttonTypes().columnsToggle ? [columnsButton()] : []),
    ...(refresh ? [refreshButton()] : []),
];

/* ── row actions ─────────────────────────────────────────────────────────── */

/** Did it work? The answer can refuse with `success: false` or a filled `error`. Empty, 0 and 200 in `error` mean success. */
export const succeeded = ({ success, error }) => success !== false && (error === undefined || [0, 200].includes(Number(error)));

/** What an answer without readable JSON means. After a 2xx or a lost connection (status 0) the action may be done, so "try
 * again" could do it twice: an empty 2xx is a success, and a page, such as after a redirect, does not say. */
export const outcomeOf = ({ status, responseText }) => {
    if (status === 0) return 'unsure';
    if (status < 200 || status > 299) return 'failed';
    return (responseText || '').trim() === '' ? 'success' : 'unsure';
};

const firstErrors = (errors) => Object.values(errors || {}).flat().join(' ');

/** Says how a request without a good answer ended, and returns it. */
const sayFailure = (xhr) => {
    const answer = xhr.responseJSON || {};
    const outcome = outcomeOf(xhr);
    // 422 is a refusal with a reason, such as "already paid". Other failures can hold technical text.
    if (outcome === 'unsure') message('orange', text('unsure'), text('actionUnsure'));
    else if (outcome === 'failed') message('red', text('error'), xhr.status === 422 ? firstErrors(answer.errors) || answer.message : text('actionFailed'));
    return outcome;
};

/** The actions that are being asked or sent, so a double click cannot send one twice. */
const acting = new Set();

/**
 * Asks first, posts with the CSRF token, says what the server answered, and reloads the table on the same page.
 * The box stays open, with its buttons off, until the server has answered.
 * `ask` adds a text box: { name: 'reason', label: 'Reason', maxlength: 200, required: true }.
 * `done` hears how it ended, before the table reloads: 'success', 'failed' or 'unsure'.
 */
const rowAction = (table, { url, data = {}, confirm, ask = null, type = 'POST', done = () => {} }) => {
    const key = JSON.stringify([type, url, data]);
    if (acting.has(key)) return;
    acting.add(key);
    let sending = false;

    const content = $('<div></div>').append($('<p class="mb-2"></p>').text(confirm));
    if (ask) {
        content.append(
            $('<input type="text" class="form-control" data-ask>').attr({ maxlength: ask.maxlength || 200, placeholder: ask.label, 'aria-label': ask.label }),
            $('<div class="text-danger small mt-1" role="alert" data-ask-note></div>'),
        );
    }

    const send = (box, payload) => {
        sending = true;
        box.showLoading(true);
        $.ajax({
            url,
            type,
            dataType: 'json',
            data: payload,
            headers: { 'X-CSRF-TOKEN': $('meta[name=csrf-token]').attr('content') },
        })
            .always(() => {
                acting.delete(key);
                box.close();
            })
            .done((body) => {
                const answer = body || {};
                const ok = succeeded(answer);
                const reason = answer.message || (typeof answer.error === 'string' && !ok ? answer.error : '');
                message(ok ? 'green' : 'red', text(ok ? 'success' : 'error'), [reason, firstErrors(answer.validation)].filter(Boolean).join(' '));
                done(ok ? 'success' : 'failed');
                table.ajax.reload(null, false);
            })
            .fail((xhr) => {
                const outcome = sayFailure(xhr);
                if (outcome === 'success') message('green', text('success'), '');
                done(outcome);
                table.ajax.reload(null, false);
            });
    };

    $.confirm({
        title: escapeHtml(text('confirm')),
        content: content.html(),
        onDestroy: () => sending || acting.delete(key),
        buttons: {
            confirm: {
                text: text('confirm'),
                btnClass: 'btn-primary',
                action() {
                    // false keeps the box open: send() closes it.
                    if (!ask) {
                        send(this, data);
                        return false;
                    }
                    const value = this.$content.find('[data-ask]').val().trim();
                    if (ask.required && value === '') {
                        this.$content.find('[data-ask-note]').text(text('required'));
                        return false;
                    }
                    send(this, { ...data, [ask.name]: value });
                    return false;
                },
            },
            cancel: { text: text('cancel') },
        },
    });
};

/* ── bulk actions ────────────────────────────────────────────────────────── */

/** Ticks count only for rows on screen that can still be ticked. */
export const stillTicked = (ticked, onScreen) => new Set(onScreen.filter((id) => ticked.has(id)));

/**
 * Buttons for the ticked rows, above the table while something is ticked. The rows get their boxes from ->selectable() in the
 * controller, in the column with <th data-table-select>. Each action posts `ids` and `action`, for runBulk() on the server:
 *
 *   adminTables.bulkActions(table, { url, actions: [
 *       { name: 'reject', label: 'Reject', className: 'btn-danger', confirm: 'Reject :count rows?', ask: { name: 'reason', label: 'Reason' } },
 *   ] });
 */
const bulkActions = (table, { url, actions }) => {
    const container = $(table.table().container());
    const cell = table.columns().header().toArray().find((header) => header.hasAttribute('data-table-select'));
    if (!cell) throw new Error('bulkActions() needs a column with <th data-table-select>.');

    let ticked = new Set();
    const boxes = () => $(table.table().body()).find('input[data-select-row]').toArray();
    const all = $('<input type="checkbox" class="form-check-input" />').attr('aria-label', text('selectPage'));
    const count = $('<span class="me-1" role="status"></span>');
    const bar = $('<div class="admin-table-bulk alert alert-secondary d-flex flex-wrap align-items-center gap-2 py-2 mb-2"></div>').append(count);

    const show = () => {
        const shown = boxes();
        for (const box of shown) box.checked = ticked.has(box.value);
        all.prop({ checked: shown.length > 0 && ticked.size === shown.length, indeterminate: ticked.size > 0 && ticked.size < shown.length, disabled: shown.length === 0 });
        count.text(text('selected').replace(':count', ticked.size));
        bar.toggleClass('d-none', ticked.size === 0);
    };
    const tick = (ids) => {
        ticked = new Set(ids);
        show();
    };

    for (const { name, label, className = 'btn-primary', confirm = `${label}?`, ask } of actions) {
        $('<button type="button" class="btn btn-sm"></button>')
            .addClass(className)
            .text(label)
            .on('click', () =>
                rowAction(table, {
                    url,
                    data: { ids: [...ticked], action: name },
                    confirm: confirm.replace(':count', ticked.size),
                    ask,
                    // After a refusal the ticks stay, so the refused rows can be unticked.
                    done: (outcome) => outcome === 'success' && tick([]),
                }),
            )
            .appendTo(bar);
    }
    $('<button type="button" class="btn btn-sm btn-link"></button>')
        .text(text('clear'))
        .on('click', () => tick([]))
        .appendTo(bar);

    // A click on the heading would sort the column.
    all.on('click', (event) => event.stopPropagation()).on('change', function () {
        tick(this.checked ? boxes().map((box) => box.value) : []);
    });
    $(cell).append(all);
    container.prepend(bar);
    $(table.table().body()).on('change', 'input[data-select-row]', function () {
        tick(this.checked ? [...ticked, this.value] : [...ticked].filter((id) => id !== this.value));
    });
    table.on('draw', () => tick(stillTicked(ticked, boxes().map((box) => box.value))));
    show();
};

/* ── order of the rows ───────────────────────────────────────────────────── */

/** Why rows cannot be moved now, or null. They only can when the list is sorted by their position, and by nothing else. */
export const orderAllows = (order, column) => {
    const sorts = plainOrder(order);
    return sorts.length === 1 && sorts[0][0] === column && ['asc', 'desc'].includes(sorts[0][1]);
};

/** The list with one row a place up (-1) or down (1). Null at the end. */
export const movedBy = (ids, id, step) => {
    const at = ids.indexOf(id);
    if (at < 0 || at + step < 0 || at + step >= ids.length) return null;
    const moved = [...ids];
    [moved[at], moved[at + step]] = [moved[at + step], moved[at]];
    return moved;
};

/**
 * Rows that are dragged by their handle, or moved with the arrow keys. The handles come from ->reorderable() in the controller, in the
 * column { data: 'reorder' }, and runReorder() on the server saves the order. `column` is the data of the column with the position.
 *
 *   adminTables.reorder(table, { url, column: 'position' });
 *
 * Dragging needs datatables.net-rowreorder-bs5 in the app. The arrow keys work without it.
 */
const reorder = (table, { url, column = 'position' }) => {
    const sources = table.columns().dataSrc().toArray();
    const [sorted, own] = [sources.indexOf(column), sources.indexOf('reorder')];
    if (sorted < 0 || own < 0) throw new Error(`reorder() needs the columns { data: 'reorder' } and { data: '${column}' }.`);
    table.column(own).header().setAttribute('data-table-reorder', '');

    const { RowReorder } = $.fn.dataTable;
    if (RowReorder) new RowReorder(table, { selector: '[data-reorder-row]', update: false, snapX: true });
    else console.error('adminTables.reorder() cannot drag rows without datatables.net-rowreorder-bs5. The arrow keys work.');

    const body = $(table.table().body());
    const idOf = (element) => element.getAttribute('data-reorder-row');
    // On a narrow screen, Responsive can show a copy of the handle in the row under it.
    const handles = () => body.find('> tr:not(.child) [data-reorder-row]').toArray();
    const allowed = () => orderAllows(table.order(), sorted);
    const said = $('<div class="visually-hidden" role="status"></div>').appendTo(table.table().container());
    let saving = false;
    let focused = null;

    const show = () => {
        const can = allowed();
        if (RowReorder) table.rowReorder.enable(can && !saving);
        const name = can ? text('moveRow') : text('sortToMove').replace(':name', () => heading(table, sorted));
        $(handles()).attr({ 'aria-disabled': String(!can), title: name }).css({ opacity: can ? '' : 0.35, cursor: can ? 'move' : 'not-allowed' });
    };

    const save = (before, after) => {
        saving = true;
        show();
        const load = () => table.ajax.reload(null, false);
        $.ajax({
            url,
            type: 'POST',
            dataType: 'json',
            // As text: PHP cuts a form off after 1,000 fields.
            data: { before: JSON.stringify(before), after: JSON.stringify(after), direction: plainOrder(table.order())[0][1] },
            headers: { 'X-CSRF-TOKEN': $('meta[name=csrf-token]').attr('content') },
        })
            .done((answer) => {
                if (succeeded(answer || {})) said.text(answer?.message || '');
                else {
                    message('red', text('error'), answer.message || text('actionFailed'));
                    focused = null;
                }
            })
            .fail((xhr) => {
                // The box needs the keyboard now.
                if (sayFailure(xhr) !== 'success') focused = null;
            })
            .always(() => {
                saving = 'loading';
                load();
            });
    };

    // An open row under a moving one would stay behind.
    table.on('pre-row-reorder', () => table.rows().every(function () {
        if (this.child.isShown()) this.child.hide();
    }));
    table.on('row-reorder', (event, changes) => {
        // It also comes when the row is dropped where it was.
        if (!changes.length) return;
        const before = table.rows({ page: 'current' }).nodes().toArray().map((row) => idOf(row.querySelector('[data-reorder-row]')));
        save(before, handles().map(idOf));
    });
    body.on('keydown', '[data-reorder-row]', function (event) {
        const step = { ArrowUp: -1, ArrowDown: 1 }[event.key];
        if (!step) return;
        event.preventDefault();
        if (!allowed()) return void message('orange', text('moveRow'), this.title);
        const before = handles().map(idOf);
        const after = movedBy(before, idOf(this), step);
        if (saving || !after) return;
        focused = idOf(this);
        save(before, after);
    }).on('click', '[data-reorder-row]', function () {
        if (!allowed()) message('orange', text('moveRow'), this.title);
    });
    table.on('draw', () => {
        // While the order is being sent, a draw still shows the old rows.
        if (saving === 'loading') saving = false;
        show();
        if (saving || focused === null) return;
        // Not when someone went on to another box in the meantime.
        const { activeElement } = document;
        if (!activeElement || activeElement === document.body) handles().find((handle) => idOf(handle) === focused)?.focus();
        focused = null;
    });
    show();
};

/* ── header that stays in view ───────────────────────────────────────────── */

/** The height of what stays above the header, or null when the header does not stay. */
export const stickyTop = (own, all) => {
    const value = own ?? all;
    if (value === undefined || value === null || value === false) return null;
    return value === true ? '0px' : typeof value === 'number' ? `${value}px` : value;
};

const listenToHeaders = (all) => {
    $(document).on('init.dt', (event, settings) => {
        const dt = new $.fn.dataTable.Api(settings);
        const options = dt.init();
        const top = stickyTop(options.stickyHeader, all);
        const table = dt.table().node();
        // With scrollX and scrollY, DataTables has a table of its own for the header. An export's table is not in the page.
        if (top === null || options.scrollX || options.scrollY || !table.isConnected) return;

        // On the whole head: with two rows of headings, their cells would lie over each other.
        Object.assign(dt.table().header().style, { position: 'sticky', top, zIndex: 5, backgroundColor: 'var(--bs-body-bg)' });

        for (let around = table.parentElement; around && around !== document.body; around = around.parentElement) {
            const { overflowX, overflowY } = getComputedStyle(around);
            if ([overflowX, overflowY].some((value) => ['auto', 'scroll', 'hidden'].includes(value))) {
                return console.warn('stickyHeader: the header of this list does not stay in view, because this element around it has `overflow`:', around);
            }
        }
    });
};

/* ── settings ────────────────────────────────────────────────────────────── */

/** How our admin tables look and behave. */
const standard = {
    serverSide: true,
    processing: true,
    responsive: true,
    autoWidth: true,
    pageLength: 25,
    // Yajra allows 100 rows a page. For more, raise `max_length` in config/datatables.php too.
    lengthMenu: [25, 50, 100],
    pagingType: 'full_numbers',
    order: [[0, 'desc']],
    // Off unless the page turns it on, so no column is searched by accident. Not in columnDefs: a page's own would replace it.
    column: { orderable: false, searchable: false },
    layout: { topStart: ['pageLength', 'buttons'], topEnd: 'search', bottomStart: 'info', bottomEnd: 'paging' },
    buttons: [],
};

const isObject = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);

/** Puts settings over others. Lists are replaced: $.extend(true, ...) would make [25, 50, 100, 100] of [10, 25, 50, 100]
 * and [25, 50, 100]. It changes `current` itself, because DataTables keeps using that object. */
export const changeSettings = (current, settings) => {
    for (const [name, value] of Object.entries(settings)) {
        if (isObject(value)) current[name] = changeSettings(isObject(current[name]) ? current[name] : {}, value);
        else current[name] = Array.isArray(value) ? [...value] : value;
    }
    return current;
};

/** The standard settings and words, with the app's own over them. */
export const settingsWith = (own, words = {}) => {
    const settings = [standard, { language: words }, own.stateSave ? remembering : {}, own === true ? {} : own].reduce(changeSettings, {});
    const menu = settings.lengthMenu.flat();
    // The app's own page sizes may not have ours.
    if (own.pageLength === undefined && !menu.some((size) => (size.value ?? size) === settings.pageLength)) settings.pageLength = menu[0].value ?? menu[0];
    return settings;
};

/* ── start ───────────────────────────────────────────────────────────────── */

/**
 * With `defaults`, every table on every page gets our standard settings: { defaults: true }, or { defaults: { pageLength: 50 } }
 * to change some. With { stateSave: true } in it, each browser remembers the columns, the sorting and the rows per page.
 * Without `defaults`, DataTables' own settings stay.
 *
 * With `stickyHeader`, the header of a list stays in view: '50px' for a bar of that height at the top of the page, true for none. A
 * page says { stickyHeader: false } in its own DataTable({...}).
 */
export default function installAdminTables(jQuery, { defaults = false, stickyHeader = false } = {}) {
    if (window.adminTables) return;
    $ = jQuery;
    // jquery-confirm still calls it, and jQuery 4 took it out: without it no box opens.
    $.trim ??= (value) => String(value ?? '').trim();
    listenToFilters();
    listenToErrors();
    listenToChoices();
    listenToSearches();
    listenToTabs();
    listenToSaved();
    listenToTotals();
    listenToHeaders(stickyHeader);
    if (defaults) changeSettings($.fn.dataTable.defaults, settingsWith(defaults, (window.adminTablesText || {}).table));
    window.adminTables = { buttons, exportMenu, total, rowAction, bulkActions, reorder };
}
