/**
 * Filters, exports, load errors and row actions for server-side admin tables (DataTables 3, Buttons 4, Bootstrap 5).
 *
 * In the admin bundle, once jQuery has jquery-confirm and DataTables, and before the pages' own scripts run:
 *
 *   import installAdminTables from '.../admin-tables.js';
 *   installAdminTables($);
 *
 * Then in a page:
 *
 *   $('#tblList').DataTable({ ajax: url, columns, buttons: adminTables.exportMenu('Members') });
 *   adminTables.rowAction(table, { url, confirm: 'Approve this?' });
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
    }[key];

/** jquery-confirm reads titles and content as HTML, and messages can hold names people typed. */
const escapeHtml = (value) => $('<div>').text(value ?? '').html();

const message = (type, title, content) =>
    $.confirm({ title: escapeHtml(title), content: escapeHtml(content), type, buttons: { close: { text: text('close') } } });

/* ── filters ─────────────────────────────────────────────────────────────── */

const barsOf = (table) => $('.admin-table-filters').filter((i, bar) => $(table).is($(bar).attr('data-table')));
const inputsOf = (bar) => $(bar).find('[data-table-filter]');
const nameOf = (input) => input.getAttribute('data-table-filter');

/** What a box held when the page opened, before the address or the browser filled it. */
const openingValue = (input) => {
    if (input.tagName !== 'SELECT') return input.defaultValue;
    const chosen = [...input.options].find((option) => option.defaultSelected) || input.options[0];
    return chosen ? chosen.value : '';
};

const datesWrongWay = ({ date_from: from, date_to: to }) => Boolean(from && to && from > to);

/** While a year is typed the box already holds dates such as 0002-05-01. */
const datesAreTyped = (dates) => Object.values(dates).every((date) => !date || date >= '1900');

/** Dates a list can be asked for. */
export const datesAreReady = (dates) => datesAreTyped(dates) && !datesWrongWay(dates);

const datesOf = (bar) => Object.fromEntries(inputsOf(bar).filter('[type=date]').toArray().map((input) => [nameOf(input), input.value]));

/** Until the dates in the boxes are ready, sorting and paging go on with the last ones sent, or with none. */
export const datesToSend = (dates, last) => (datesAreReady(dates) ? dates : last || Object.fromEntries(Object.keys(dates).map((name) => [name, ''])));

/** The dates each bar last sent. */
const sentDates = new WeakMap();

/** What to ask the server for. */
const valuesOf = (bar) => {
    const dates = datesToSend(datesOf(bar), sentDates.get(bar));
    sentDates.set(bar, dates);
    return { ...Object.fromEntries(inputsOf(bar).toArray().map((input) => [nameOf(input), input.value])), ...dates };
};

/** Says so when From is after To. */
const showDatesNote = (bar) => {
    const wrong = datesWrongWay(datesOf(bar));
    $(bar).find('[data-dates-note]').prop('hidden', !wrong);
    return wrong;
};

/** Shows the period that belongs to the two dates. */
const showPeriod = (bar) => {
    const from = $(bar).find('[data-table-filter="date_from"]').val();
    const to = $(bar).find('[data-table-filter="date_to"]').val();
    $(bar).find('[data-filter-period]').each(function () {
        const match = [...this.options].find((option) => option.value !== 'custom' && option.dataset.from === from && option.dataset.to === to);
        this.value = match ? match.value : 'custom';
    });
};

const applyFilters = (bar) => {
    showDatesNote(bar);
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
            const asked = remembers(bar) ? address.get(addressName(bar, this)) : null;
            const known = asked !== null && (this.tagName !== 'SELECT' || [...this.options].some((option) => option.value === asked));
            this.value = known ? asked : openingValue(this);
        });
        showPeriod(bar);
        showDatesNote(bar);
    });
};

const writeAddress = (bar, values) => {
    const address = new URL(window.location.href);
    inputsOf(bar).each(function () {
        const value = values[nameOf(this)];
        if (value === openingValue(this)) address.searchParams.delete(addressName(bar, this));
        // An empty value is written too: "All" on a page that opens on "Pending" is a choice.
        else address.searchParams.set(addressName(bar, this), value);
    });
    if (address.href !== window.location.href) window.history.replaceState(window.history.state, '', address);
};

/** Each bar's wait after a typed date. */
const typing = new WeakMap();

const listenToFilters = () => {
    $(document)
        .on('preXhr.dt', function (event, settings, data) {
            barsOf(event.target).each(function () {
                const values = valuesOf(this);
                Object.assign(data, values);
                if (remembers(this)) writeAddress(this, values);
            });
        })
        .on('change', '.admin-table-filters [data-filter-period]', function () {
            const bar = this.closest('.admin-table-filters');
            const { from, to } = this.selectedOptions[0].dataset;
            clearTimeout(typing.get(bar));
            $(bar).find('[data-table-filter="date_from"]').val(from);
            $(bar).find('[data-table-filter="date_to"]').val(to);
            applyFilters(bar);
        })
        .on('change', '.admin-table-filters [data-table-filter]', function () {
            const bar = this.closest('.admin-table-filters');
            if (this.type !== 'date') return applyFilters(bar);

            showPeriod(bar);
            clearTimeout(typing.get(bar));
            if (datesAreTyped(datesOf(bar))) typing.set(bar, setTimeout(() => showDatesNote(bar) || applyFilters(bar), 400));
        })
        .on('click', '.admin-table-filters [data-filters-reset]', function () {
            const bar = this.closest('.admin-table-filters');
            clearTimeout(typing.get(bar));
            inputsOf(bar).each(function () {
                this.value = openingValue(this);
            });
            showPeriod(bar);
            const table = $($(bar).attr('data-table'));
            if (table.length && $.fn.dataTable.isDataTable(table)) table.DataTable().search('');
            applyFilters(bar);
        });

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', readAddress);
    else readAddress();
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

/** Left out: columns with class="no-export" on their <th>, hidden columns, and the action column. class="export" keeps a
 * hidden column, or an action column that holds data and not buttons, as in an audit log. */
export const exportColumns = (dt) =>
    dt
        .columns()
        .indexes()
        .toArray()
        .filter((i) => {
            const { classList } = dt.column(i).header();
            const shown = dt.column(i).visible() && dt.column(i).dataSrc() !== 'action';
            return !classList.contains('no-export') && (shown || classList.contains('export'));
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

/** The actions that are being asked or sent, so a double click cannot send one twice. */
const acting = new Set();

/**
 * Asks first, posts with the CSRF token, says what the server answered, and reloads the table on the same page.
 * The box stays open, with its buttons off, until the server has answered.
 * `ask` adds a text box: { name: 'reason', label: 'Reason', maxlength: 200, required: true }.
 */
const rowAction = (table, { url, data = {}, confirm, ask = null, type = 'POST' }) => {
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
                table.ajax.reload(null, false);
            })
            .fail((xhr) => {
                const answer = xhr.responseJSON || {};
                const outcome = outcomeOf(xhr);
                // 422 is a refusal with a reason, such as "already paid". Other failures can hold technical text.
                if (outcome === 'success') message('green', text('success'), '');
                else if (outcome === 'unsure') message('orange', text('unsure'), text('actionUnsure'));
                else message('red', text('error'), xhr.status === 422 ? firstErrors(answer.errors) || answer.message : text('actionFailed'));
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
    const settings = [standard, { language: words }, own === true ? {} : own].reduce(changeSettings, {});
    const menu = settings.lengthMenu.flat();
    // The app's own page sizes may not have ours.
    if (own.pageLength === undefined && !menu.some((size) => (size.value ?? size) === settings.pageLength)) settings.pageLength = menu[0].value ?? menu[0];
    return settings;
};

/* ── start ───────────────────────────────────────────────────────────────── */

/**
 * With `defaults`, every table on every page gets our standard settings: { defaults: true }, or { defaults: { pageLength: 50 } }
 * to change some. Without it, DataTables' own settings stay.
 */
export default function installAdminTables(jQuery, { defaults = false } = {}) {
    if (window.adminTables) return;
    $ = jQuery;
    // jquery-confirm still calls it, and jQuery 4 took it out: without it no box opens.
    $.trim ??= (value) => String(value ?? '').trim();
    listenToFilters();
    listenToErrors();
    if (defaults) changeSettings($.fn.dataTable.defaults, settingsWith(defaults, (window.adminTablesText || {}).table));
    window.adminTables = { exportMenu, rowAction };
}
