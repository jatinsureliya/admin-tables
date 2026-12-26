// Run: node --test tests/admin-tables.test.mjs   (Node 22.7 or newer)
import assert from 'node:assert/strict';
import test from 'node:test';
import installAdminTables, {
    changeSettings,
    choicesText,
    choosableColumns,
    columnKeys,
    datesAreReady,
    datesToSend,
    exportColumns,
    isOn,
    numbersAreReady,
    openingValue,
    outcomeOf,
    plainOrder,
    putInAddress,
    rangeText,
    safeCell,
    settingsToKeep,
    settingsToLoad,
    settingsWith,
    stillTicked,
    succeeded,
    totalIn,
    valueInAddress,
    valueOf,
    withoutTotals,
} from '../resources/js/admin-tables.js';

test('a cell in a file cannot run as a formula, and numbers stay numbers', () => {
    for (const formula of ['=HYPERLINK("http://evil.test")', '@SUM(A1)', '+cmd|x', '-2+3', '＝1+1', '＋1+cmd', '－1+cmd', '＠SUM(A1)']) {
        assert.equal(safeCell(formula), "'" + formula);
    }
    for (const plain of ['-12.50', '+91 98765 43210', 'Amy', '-', '1,23', 'Kuala Lumpur, 50000']) assert.equal(safeCell(plain), plain);
    assert.equal(safeCell('1,234,567.5000'), '1234567.5000');
});

test('files leave out the currency the app chose, and no other', () => {
    assert.equal(safeCell('S$-1,250.50', 'S$'), '-1250.50');
    assert.equal(safeCell('S$5 off', 'S$'), 'S$5 off');
    assert.equal(safeCell('RM 12.00', 'S$'), 'RM 12.00');
    assert.equal(safeCell('-$1,234.50', '$'), '-1234.50');
    assert.equal(safeCell('RM 12.00', 'RM'), '12.00');
    assert.equal(safeCell('-$cmd', '$'), "'-$cmd");
    assert.equal(safeCell('$=1+1', '$'), '$=1+1');
    assert.equal(safeCell('S$1,250.50'), 'S$1,250.50');
});

test('dates that are half typed or the wrong way round are not sent', () => {
    for (const [from, to] of [['', ''], ['2026-12-01', ''], ['', '2026-12-01'], ['2026-12-01', '2026-12-01']]) {
        assert.equal(datesAreReady({ date_from: from, date_to: to }), true, `${from} to ${to}`);
    }
    for (const [from, to] of [['2026-12-20', '2026-12-01'], ['0002-05-01', ''], ['2026-12-01', '0202-12-05']]) {
        assert.equal(datesAreReady({ date_from: from, date_to: to }), false, `${from} to ${to}`);
    }
    assert.equal(datesAreReady({}), true);
});

test('sorting and paging keep the last good dates until the new ones are ready', () => {
    const good = { date_from: '2026-12-05', date_to: '2026-12-10' };
    const wrong = { date_from: '2026-12-20', date_to: '2026-12-10' };
    assert.deepEqual(datesToSend(good, undefined), good);
    assert.deepEqual(datesToSend(wrong, good), good);
    assert.deepEqual(datesToSend({ date_from: '0002-12-05', date_to: '' }, good), good);
    assert.deepEqual(datesToSend(wrong, undefined), { date_from: '', date_to: '' });
    assert.deepEqual(datesToSend({ date_from: '', date_to: '' }, good), { date_from: '', date_to: '' });
});

test('numbers the wrong way round are not sent', () => {
    for (const [from, to] of [['', ''], ['5', ''], ['', '-5'], ['9', '10'], ['-10', '-9'], ['0', '0'], ['1.5', '1.50']]) assert.equal(numbersAreReady(from, to), true, `${from} to ${to}`);
    for (const [from, to] of [['10', '9'], ['-9', '-10'], ['0', '-0.01']]) assert.equal(numbersAreReady(from, to), false, `${from} to ${to}`);
});

test('the label of a filter says what is chosen', () => {
    const words = { from: 'from :from', upTo: 'up to :to', fromTo: ':from to :to' };
    assert.equal(rangeText('10', '', words), 'from 10');
    assert.equal(rangeText('', '50', words), 'up to 50');
    assert.equal(rangeText('10', '50', words), '10 to 50');
    assert.equal(rangeText('$&', ':from', words), '$& to :from');
    assert.equal(rangeText('10', '50', { fromTo: ':to <- :from' }), '50 <- 10');

    // 0 is a choice, as in "Blocked: No".
    for (const [value, on] of [['', false], [[], false], ['0', true], [['0'], true], ['all', true]]) assert.equal(isOn(value), on, JSON.stringify(value));
});

test('a row action reads the usual ways an answer says no', () => {
    for (const answer of [{}, { message: 'Done' }, { success: true }, { error: null }, { error: false }, { success: true, error: [] }, { error: 0 }, { error: '0' }, { error: '' }, { error: 200 }, { error: '200' }]) assert.equal(succeeded(answer), true, JSON.stringify(answer));
    for (const answer of [{ success: false }, { error: 'Already paid' }, { error: true }, { error: 400 }, { error: ['Already paid'] }]) assert.equal(succeeded(answer), false, JSON.stringify(answer));
});

test('an answer without JSON is not called a failure when the server accepted it', () => {
    for (const responseText of ['', ' \n', undefined]) assert.equal(outcomeOf({ status: 200, responseText }), 'success');
    assert.equal(outcomeOf({ status: 200, responseText: '<html></html>' }), 'unsure');
    assert.equal(outcomeOf({ status: 0 }), 'unsure');
    for (const status of [302, 403, 419, 422, 500]) assert.equal(outcomeOf({ status, responseText: '' }), 'failed', String(status));
});

/** What exportColumns() reads of a table: each column's data, the classes of its <th> ("select" marks the tick boxes), and
 * whether it is shown. */
const table = (...columns) => ({
    columns: () => ({ indexes: () => ({ toArray: () => columns.map((column, i) => i) }) }),
    column: (i) => ({ dataSrc: () => columns[i][0], visible: () => columns[i][2] !== false, header: () => ({ classList: { contains: (name) => (columns[i][1] || '').split(' ').includes(name) }, hasAttribute: () => columns[i][1] === 'select' }) }),
});

test('files leave out the buttons, and hold an action column that is marked as data', () => {
    assert.deepEqual(exportColumns(table(['id'], ['secret', 'no-export'], ['action'])), [0]);
    assert.deepEqual(exportColumns(table(['time'], ['action', 'w-25 export'], ['ip'])), [0, 1, 2]);
    assert.deepEqual(exportColumns(table(['action', 'export no-export'])), []);
});

test('files leave out hidden columns, unless they are marked to keep', () => {
    assert.deepEqual(exportColumns(table(['id'], ['cost', '', false], ['phone', 'export', false], ['x', 'export no-export', false])), [0, 2]);
});

test('the standard settings, and what an app changes in them', () => {
    const words = { search: 'Search:', paginate: { first: 'First', next: 'Next' } };
    assert.equal(settingsWith(true, words).language.search, 'Search:');

    const own = settingsWith({ lengthMenu: [10, 25], layout: { topEnd: null }, language: { search: 'Find:', paginate: { next: '>' } } }, words);
    assert.deepEqual(own.lengthMenu, [10, 25]);
    assert.equal(own.pageLength, 25);
    assert.deepEqual(own.layout, { topStart: ['pageLength', 'buttons'], topEnd: null, bottomStart: 'info', bottomEnd: 'paging' });
    assert.deepEqual(own.language, { search: 'Find:', paginate: { first: 'First', next: '>' } });

    // One app's changes stay out of the next.
    assert.deepEqual(settingsWith(true).lengthMenu, [25, 50, 100]);
    assert.equal(settingsWith(true).layout.topEnd, 'search');
    assert.equal(words.search, 'Search:');
});

test('the rows of a page are one of the sizes an app gives', () => {
    assert.equal(settingsWith({ lengthMenu: [10, 20] }).pageLength, 10);
    assert.equal(settingsWith({ lengthMenu: [{ label: 'All', value: -1 }] }).pageLength, -1);
    assert.equal(settingsWith({ lengthMenu: [[10, 25], ['Ten', 'More']] }).pageLength, 25);
    assert.equal(settingsWith({ lengthMenu: [10, 20], pageLength: 20 }).pageLength, 20);
});

/** What installAdminTables() needs of a page, and no more. */
const install = (options) => {
    const column = { orderable: true, searchable: true, className: '' };
    const defaults = { column, lengthMenu: [10, 25, 50, 100], serverSide: false, stateSave: false, language: { search: 'x', zeroRecords: 'none', paginate: { next: 'x', last: 'Last' } } };
    const jQuery = Object.assign(() => ({ on() { return this; } }), { fn: { dataTable: { defaults, ext: {} } } });
    globalThis.document = { readyState: 'loading', addEventListener() {} };
    globalThis.window = { adminTablesText: { table: { search: 'Search:', paginate: { next: 'Next' } } } };
    installAdminTables(jQuery, options);
    assert.ok(window.adminTables);
    delete globalThis.document;
    delete globalThis.window;
    return { defaults, column };
};

test('without `defaults` the settings of DataTables stay', () => {
    const untouched = { column: { orderable: true, searchable: true, className: '' }, lengthMenu: [10, 25, 50, 100], serverSide: false, stateSave: false, language: { search: 'x', zeroRecords: 'none', paginate: { next: 'x', last: 'Last' } } };
    assert.deepEqual(install().defaults, untouched);
    assert.deepEqual(install({}).defaults, untouched);
});

test('with `defaults` every table gets the standard ones', () => {
    const { defaults, column } = install({ defaults: true });

    assert.equal(defaults.serverSide, true);
    assert.equal(defaults.stateSave, false);
    // Lists are replaced, words are added to.
    assert.deepEqual(defaults.lengthMenu, [25, 50, 100]);
    assert.deepEqual(defaults.language, { search: 'Search:', zeroRecords: 'none', paginate: { next: 'Next', last: 'Last' } });
    // DataTables holds on to this object, so it must be the one that changes.
    assert.deepEqual(column, { orderable: false, searchable: false, className: '' });
    assert.equal(defaults.column, column);
    // A page's own columnDefs and layout would do nothing, or too much, with these.
    assert.equal(defaults.columnDefs, undefined);
    assert.equal(defaults.dom, undefined);
});

test('settings go over others without touching what they came from', () => {
    const from = { list: [1], deep: { list: [2] } };
    const to = changeSettings({}, from);
    to.list.push(9);
    to.deep.list.push(9);
    assert.deepEqual(from, { list: [1], deep: { list: [2] } });
});

test('tick boxes are in no file and no menu, but a data column named select is', () => {
    assert.deepEqual(exportColumns(table(['id'], ['select', 'select'], ['select'])), [0, 2]);
    assert.deepEqual(choosableColumns(table(['id', 'always'], ['select', 'select'], ['select'], ['cost', '', false], ['action'])), [2, 3]);
});

/** A <select>: its options as [value, chosen, chosen when the page opened]. */
const select = (multiple, ...options) => ({
    tagName: 'SELECT',
    multiple,
    options: options.map(([value, selected = false, defaultSelected = false]) => ({ value, selected, defaultSelected })),
    value: options.find(([, selected]) => selected)?.[0] ?? '',
});

test('a menu with tick boxes holds a list, other filters a text', () => {
    assert.deepEqual(valueOf(select(true, ['0', true], ['1'], ['2', true])), ['0', '2']);
    assert.deepEqual(openingValue(select(true, ['0', true], ['1', false, true])), ['1']);
    assert.deepEqual(valueOf(select(true, ['0'])), []);
    assert.equal(valueOf(select(false, ['0', true])), '0');
    assert.equal(openingValue({ tagName: 'INPUT', defaultValue: 'x' }), 'x');
});

test('the address keeps several values, and "nothing chosen" where the page opens on a choice', () => {
    const written = (value, opening, from = 'page=2&status=9&status=8') => {
        const address = new URLSearchParams(from);
        putInAddress(address, 'status', value, opening);
        return address.toString();
    };
    assert.equal(written(['0', '1'], []), 'page=2&status=0&status=1');
    assert.equal(written([], []), 'page=2');
    assert.equal(written([], ['0']), 'page=2&status=');
    assert.equal(written(['0'], ['0']), 'page=2');
    assert.equal(written('', 'pending'), 'page=2&status=');
    assert.equal(written('a&b', ''), 'page=2&status=a%26b');

    const menu = select(true, ['0'], ['1'], ['2']);
    const read = (address, input = menu) => valueInAddress(new URLSearchParams(address), 'status', input);
    assert.equal(read('other=1'), null);
    assert.deepEqual(read('status=0&status=2'), ['0', '2']);
    assert.deepEqual(read('status='), []);
    assert.deepEqual(read('status=0&status=gone'), ['0']);
    assert.equal(read('status=gone'), null);
    assert.equal(read('status=gone', select(false, [''], ['0'])), null);
    assert.equal(read('status=', select(false, [''], ['0'])), '');
    assert.equal(read('status=any text', { tagName: 'INPUT' }), 'any text');
});

test('the button of a menu says what is chosen', () => {
    const words = { all: 'All', chosen: ':count chosen' };
    assert.equal(choicesText([], words), 'All');
    assert.equal(choicesText(['Open', 'Paid'], words), 'Open, Paid');
    assert.equal(choicesText(['Open', 'Paid', 'Late'], words), '3 chosen');
});

test('a total comes from totals(), or from a value the controller sent', () => {
    const answer = { data: [], totals: { amount: '1.00' }, amount: 'no', pending: 0 };
    assert.equal(totalIn(answer, 'amount'), '1.00');
    assert.equal(totalIn(answer, 'pending'), 0);
    assert.equal(totalIn({ data: [] }, 'amount'), '-');
});

test('files leave out our totals, and keep the footer of the page', () => {
    const cell = (title, ours) => ({ title, cell: { querySelector: () => (ours ? {} : null) } });
    const only = { footer: ['', '9'], footerStructure: [[cell('', false), cell('9', true)]] };
    withoutTotals(only);
    assert.deepEqual([only.footer, only.footerStructure], [null, []]);

    const mixed = { footer: ['Sum', '9'], footerStructure: [[cell('Sum', false), cell('9', true), null]] };
    withoutTotals(mixed);
    assert.deepEqual(mixed.footerStructure[0].map((item) => item?.title), ['Sum', '', undefined]);

    const own = { footer: [''], footerStructure: [[cell('', false)]] };
    withoutTotals(own);
    assert.deepEqual(own.footer, ['']);
    withoutTotals({ footer: null });
});

test('ticks stay on rows that are still on screen', () => {
    assert.deepEqual([...stillTicked(new Set(['1', '2']), ['2', '3'])], ['2']);
    assert.deepEqual([...stillTicked(new Set(['1']), [])], []);
});

const setup = { visible: [true, true, false], order: [[0, 'desc']], length: 25 };

test('a browser remembers only what the admin changed', () => {
    const keys = ['id', 'name', 'cost'];
    assert.deepEqual(settingsToKeep(keys, setup, setup), { columns: {} });
    assert.deepEqual(settingsToKeep(keys, setup, { visible: [true, false, true], order: [[1, 'asc']], length: 50 }), { columns: { name: false, cost: true }, order: [['name', 'asc']], length: 50 });
    assert.deepEqual(settingsToKeep(keys, setup, { ...setup, order: [] }).order, []);
});

test('what is remembered finds its columns again after an update', () => {
    const kept = { columns: { name: false, gone: false }, order: [['name', 'asc']], length: 50 };
    const page = { sizes: [25, 50], sortable: [true, true, true, true] };
    const wider = { ...setup, visible: [true, true, true, false] };
    const load = (keys, more = {}) => settingsToLoad(keys, wider, { ...kept, ...more }, page);

    // A new column came before `name`.
    assert.deepEqual(load(['id', 'new', 'name', 'cost']), { columns: [{ visible: true }, { visible: true }, { visible: false }, { visible: false }], order: [[2, 'asc']], length: 50 });
    // The page's own sorting and size stay when the remembered ones are gone.
    assert.deepEqual(Object.keys(load(['id', 'a', 'b', 'c'], { length: 10 })), ['columns']);
    assert.deepEqual(Object.keys(settingsToLoad(['id', 'name', 'cost'], setup, kept, { sizes: [], sortable: [true, false, true] })), ['columns']);
    assert.deepEqual(load(['id'], { order: [] }).order, []);
    assert.deepEqual(settingsToLoad(['id', 'name', 'cost'], setup, {}, page), { columns: [{ visible: true }, { visible: true }, { visible: false }] });
});

test('damaged settings in the browser do not keep a list from opening', () => {
    const setup = { visible: [true, false], order: [[0, 'desc']], length: 25 };
    const load = (kept) => settingsToLoad(['id', 'name'], setup, kept, { sizes: [25, 50], sortable: [true, true] });
    const untouched = { columns: [{ visible: true }, { visible: false }] };
    for (const kept of ['x', 7, { order: { id: 'asc' } }, { order: 'id' }, { order: [null] }, { order: [['id', 'sideways']] }, { columns: { id: 'no', name: 1 } }, { columns: null, length: '50' }]) {
        assert.deepEqual(load(kept), untouched, JSON.stringify(kept));
    }
    assert.deepEqual(load({ order: [null, ['name', 'asc']] }).order, [[1, 'asc']]);
});

test('every way a page may write its sorting is understood', () => {
    assert.deepEqual(plainOrder([1, 'asc']), [[1, 'asc']]);
    assert.deepEqual(plainOrder([[1, 'asc', 0]]), [[1, 'asc']]);
    assert.deepEqual(plainOrder({ idx: 1, dir: 'asc' }), [[1, 'asc']]);
    assert.deepEqual(plainOrder([{ name: 'paid', dir: 'asc' }]), [['paid', 'asc']]);
    assert.deepEqual(plainOrder([]), []);
});

test('columns that share their data, or have none, are told apart by their place', () => {
    assert.deepEqual(columnKeys(['id', 'x', null, 'x']), ['id', '1:x', '2:null', '3:x']);
});

test('only an app that asks for it gets our way of remembering', () => {
    assert.equal(settingsWith(true).stateSaveParams, undefined);
    const own = settingsWith({ stateSave: true });
    assert.equal(own.stateSave, true);
    assert.equal(own.stateDuration, 0);
    assert.equal(typeof own.stateSaveParams, 'function');
    assert.equal(settingsWith({ stateSave: true, stateDuration: 60 }).stateDuration, 60);
});
