// Run: node --test tests/admin-tables.test.mjs   (Node 22.7 or newer)
import assert from 'node:assert/strict';
import test from 'node:test';
import { datesAreReady, datesToSend, exportColumns, outcomeOf, safeCell, succeeded } from '../resources/js/admin-tables.js';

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

/** What exportColumns() reads of a table: each column's data, the classes of its <th>, and whether it is shown. */
const table = (...columns) => ({
    columns: () => ({ indexes: () => ({ toArray: () => columns.map((column, i) => i) }) }),
    column: (i) => ({ dataSrc: () => columns[i][0], visible: () => columns[i][2] !== false, header: () => ({ classList: { contains: (name) => (columns[i][1] || '').split(' ').includes(name) } }) }),
});

test('files leave out the buttons, and hold an action column that is marked as data', () => {
    assert.deepEqual(exportColumns(table(['id'], ['secret', 'no-export'], ['action'])), [0]);
    assert.deepEqual(exportColumns(table(['time'], ['action', 'w-25 export'], ['ip'])), [0, 1, 2]);
    assert.deepEqual(exportColumns(table(['action', 'export no-export'])), []);
});

test('files leave out hidden columns, unless they are marked to keep', () => {
    assert.deepEqual(exportColumns(table(['id'], ['cost', '', false], ['phone', 'export', false], ['x', 'export no-export', false])), [0, 2]);
});
