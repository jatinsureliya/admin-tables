/* The page script in a page: real Blade components, jQuery, DataTables and jquery-confirm, in jsdom. What needs a layout, such as
 * dragging and the header that stays, needs a browser. Run: npm install && node --test tests/page.test.mjs */
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { after, test } from 'node:test';
import { JSDOM } from 'jsdom';

const require = createRequire(import.meta.url);
const file = (name) => readFileSync(require.resolve(name), 'utf8');
const libraries = [file('jquery'), file('jquery-confirm'), file('datatables.net'), file('datatables.net-bs5')];
const script = readFileSync(new URL('../resources/js/admin-tables.js', import.meta.url), 'utf8')
    .replace('export default function installAdminTables', 'window.installAdminTables = installAdminTables; function installAdminTables')
    .replace(/^export const/gm, 'const')
    .concat('window.parts = { exportColumns, choosableColumns };');

const model = String.raw`Shree\AdminTables\Tests\Fixtures\Banner::class`;
const blade = {
    all: `<x-admin-tables::texts />
<x-admin-tables::filters saved="7">
    <x-admin-tables::tabs name="status" :model="${model}" />
    <x-admin-tables::select name="user" label="Member" search="/options" />
    <x-admin-tables::select name="kind" label="Kind" :options="[1 => 'One', 2 => 'Two']" selected="1" />
    <x-slot:more>
        <x-admin-tables::dates />
        <x-admin-tables::select name="level" label="Level" :options="[1 => 'Low', 2 => 'High']" multiple />
    </x-slot:more>
</x-admin-tables::filters>
<table id="tblList" class="table"><thead><tr><th>ID</th><th></th><th>Title</th><th>Position</th></tr></thead></table>`,
};
const list = blade.all.slice(blade.all.indexOf('<table id="tblList"'));
blade.must = `<x-admin-tables::texts />
<x-admin-tables::filters><x-admin-tables::select name="user" label="Member" search="/options" :all="false" selected="55" />
<x-slot:more><x-admin-tables::select name="kind" label="Kind" :options="[1 => 'One']" /></x-slot:more></x-admin-tables::filters>${list}`;
blade.member = `<x-admin-tables::texts />
<x-admin-tables::filters saved="7"><input type="hidden" data-table-filter="member_id" value="8">
<x-admin-tables::select name="kind" label="Kind" :options="[1 => 'One', 2 => 'Two']" /></x-admin-tables::filters>${list}`;
const html = Object.fromEntries(Object.entries(blade).map(([name, text]) => [name, execFileSync('php', [new URL('./page.php', import.meta.url).pathname.replace(/^\/(?=[A-Za-z]:)/, '')], { input: text, encoding: 'utf8' })]));

/** By their text: a list made in the page is not an Array of this script. */
const same = (actual, expected) => assert.equal(JSON.stringify(actual, null, 1), JSON.stringify(expected, null, 1));
const wait = (ms = 20) => new Promise((done) => setTimeout(done, ms));
const open = [];
after(() => open.forEach((dom) => dom.window.close()));

/** A page whose requests are answered by `answer(request)`, at once or after `request.wait` ms. */
const page = async ({ address = '', storage = {}, answer = () => ({}), table = {}, blade: shown = 'all' } = {}) => {
    const dom = new JSDOM(`<!doctype html><html><head><meta name="csrf-token" content="token"></head><body>${html[shown]}</body></html>`, { url: `https://app.test/admin/banners${address}`, runScripts: 'dangerously', pretendToBeVisual: true });
    open.push(dom);
    const { window } = dom;
    for (const [key, value] of Object.entries(storage)) window.localStorage.setItem(key, value);
    for (const library of libraries) window.eval(library);
    window.eval(script);
    const { $ } = window;

    const requests = [];
    const lists = [];
    let rows = [1, 2, 3];
    $.ajax = new Proxy($.ajax, {
        apply(_, self, [options]) {
            const request = { ...options };
            requests.push(request);
            const result = $.Deferred();
            setTimeout(() => {
                const { status = 200, ...body } = answer(request) || {};
                if (status === 200) result.resolve(body);
                else result.reject({ status, responseJSON: body, responseText: '{}' });
            }, answer.wait?.(request) ?? 0);
            return result.promise();
        },
    });
    window.installAdminTables($, { defaults: true });

    const dt = $('#tblList').DataTable({
        serverSide: true,
        columns: [
            { data: 'id' },
            { data: 'reorder', orderable: false, searchable: false },
            { data: 'title' },
            { data: 'position', orderable: true },
        ],
        order: [[3, 'asc']],
        // Without the extension Buttons.
        layout: { topStart: 'pageLength' },
        ajax(data, done) {
            lists.push(data);
            setTimeout(() => done({ draw: data.draw, recordsTotal: 6, recordsFiltered: 3, tabs: { status: { '': 1234, 0: 2, 1: 3, 2: 0 } }, data: rows.map((id, i) => ({ id, reorder: `<button data-reorder-row="${id}">x</button>`, title: `B${id}`, position: i })) }), 0);
        },
        ...table,
    });
    await wait();
    return {
        window, $, dt, requests, lists,
        last: () => lists.at(-1),
        find: (selector) => window.document.querySelector(selector),
        show: (ids) => (rows = ids),
        address: () => Object.fromEntries(new URL(window.location.href).searchParams),
        press: (element, key) => element.dispatchEvent(new window.KeyboardEvent('keydown', { key, bubbles: true, cancelable: true })),
        openMenu: (element) => element.dispatchEvent(new window.Event('show.bs.dropdown', { bubbles: true })),
        boxText: () => $('.jconfirm-content').last().text(),
    };
};

/* ── tabs ── */

test('a tab filters, shows its numbers, and goes with the address and Reset', async () => {
    const { find, $, last, address } = await page();
    const tab = (value) => find(`[data-tab="${value}"]`);

    assert.equal(tab('').getAttribute('aria-pressed'), 'true');
    same($('[data-tab-count]').toArray().map((count) => count.textContent), ['1,234', '2', '3', '0']);

    tab(1).click();
    await wait();
    assert.equal(last().status, '1');
    assert.equal(address().status, '1');
    same([tab(1), tab('')].map((one) => one.getAttribute('aria-pressed')), ['true', 'false']);
    assert.equal($('[data-filters-labels]').text().includes('Shown'), false);

    find('[data-filters-reset]').click();
    await wait();
    assert.equal(last().status, '');
    assert.equal(tab('').getAttribute('aria-pressed'), 'true');
});

test('the tab in the address is open, one that is not there is not', async () => {
    const known = await page({ address: '?status=0' });
    assert.equal(known.last().status, '0');
    assert.equal(known.find('[data-tab="0"]').getAttribute('aria-pressed'), 'true');
    assert.equal((await page({ address: '?status=77' })).last().status, '');
});

/* ── the drop-down that searches ── */

const people = [{ id: '55', text: 'Asha <b>' }, { id: '56', text: 'Ravi' }];
const answerPeople = ({ data }) => ({ options: data.id !== undefined ? people.filter(({ id }) => id === data.id) : people.filter(({ text }) => text.toLowerCase().includes(data.search.toLowerCase())), more: false });

test('typing asks the server, and a choice filters', async () => {
    const { find, $, requests, last, address, press, window } = await page({ answer: answerPeople });
    const box = find('[role=combobox]');

    box.click();
    await wait();
    same($('[role=option]').toArray().map((option) => option.textContent), ['All', 'Asha <b>', 'Ravi']);
    assert.equal(box.getAttribute('aria-expanded'), 'true');

    box.value = 'rav';
    box.dispatchEvent(new window.Event('input', { bubbles: true }));
    await wait(350);
    same(requests.map(({ data }) => data), [{ search: '' }, { search: 'rav' }]);
    assert.equal(box.getAttribute('aria-activedescendant'), find('[role=option]').id);

    press(box, 'Enter');
    await wait();
    assert.equal(last().user, '56');
    assert.equal(address().user, '56');
    assert.equal(box.value, 'Ravi');
    assert.equal(box.getAttribute('aria-expanded'), 'false');
    assert.match($('[data-filters-labels]').text(), /Member: Ravi/);

    $('[data-filters-labels] button').filter((i, button) => /Member/.test(button.getAttribute('aria-label')))[0].click();
    await wait();
    assert.equal(last().user, '');
    assert.equal(box.value, '');
});

test('the arrow keys go through the choices, and Escape puts the choice back', async () => {
    const { find, last, press } = await page({ answer: answerPeople, address: '?user=56' });
    const box = find('[role=combobox]');
    const active = () => find('[role=option].active')?.textContent;

    press(box, 'ArrowDown');
    await wait();
    assert.equal(active(), undefined);
    press(box, 'ArrowDown');
    press(box, 'ArrowDown');
    assert.equal(active(), 'Asha <b>');
    press(box, 'ArrowUp');
    press(box, 'ArrowUp');
    assert.equal(active(), 'Ravi');

    box.value = 'something else';
    press(box, 'Escape');
    assert.equal(box.value, 'Ravi');
    assert.equal(box.getAttribute('aria-expanded'), 'false');
    assert.equal(last().user, '56');
});

test('a value from the address filters at once and gets its name later, also in its label', async () => {
    const answer = Object.assign(answerPeople, { wait: () => 200 });
    const { find, $, lists, requests } = await page({ answer, address: '?user=55' });
    delete answerPeople.wait;

    assert.equal(lists[0].user, '55');
    assert.equal(find('[role=combobox]').value, '#55');
    await wait(300);
    assert.equal(find('[role=combobox]').value, 'Asha <b>');
    assert.match($('[data-filters-labels]').text(), /Member: Asha <b>/);
    same(requests.map(({ data }) => data), [{ id: '55' }]);
});

test('a value whose row is gone still filters', async () => {
    const { find, last } = await page({ answer: answerPeople, address: '?user=99' });
    assert.equal(last().user, '99');
    assert.equal(find('[role=combobox]').value, '#99');
});

test('an answer that comes late is not shown', async () => {
    const slow = Object.assign(({ data }) => ({ options: [{ id: '1', text: `for ${data.search}` }] }), { wait: ({ data }) => (data.search === '' ? 500 : 0) });
    const { find, $, window } = await page({ answer: slow });
    const box = find('[role=combobox]');
    box.click();
    box.value = 'x';
    box.dispatchEvent(new window.Event('input', { bubbles: true }));
    await wait(700);
    same($('[role=option]').toArray().map((option) => option.textContent), ['for x']);

    // One that comes after the menu closed does not open it again.
    box.dispatchEvent(new window.Event('focusout', { bubbles: true }));
    assert.equal(find('[data-search-menu]').classList.contains('show'), false);
});

test('a box that is emptied and left is no choice, other text goes back', async () => {
    const { find, last, lists, window } = await page({ answer: answerPeople, address: '?user=56' });
    const box = find('[role=combobox]');
    const leave = () => box.dispatchEvent(new window.Event('focusout', { bubbles: true }));

    box.value = 'nobody';
    leave();
    assert.equal(box.value, 'Ravi');
    assert.equal(lists.length, 1);
    box.value = '';
    leave();
    await wait();
    assert.equal(last().user, '');
});

test('no match, more matches, and a request that fails are said', async () => {
    let answer = { options: [], more: false };
    const { find, press } = await page({ answer: () => answer });
    const box = find('[role=combobox]');
    const note = async () => {
        press(box, 'Escape');
        box.click();
        await wait();
        return find('[data-search-menu] [role=status]').textContent;
    };
    assert.equal(await note(), 'No matches');
    answer = { options: people, more: true };
    assert.equal(await note(), 'Type more to find others');
    answer = { status: 500 };
    assert.equal(await note(), 'The list could not be loaded.');
});

test('Enter does not take a choice of the text before', async () => {
    const { find, press, last, lists, window, requests } = await page({ answer: Object.assign((request) => answerPeople(request), { wait: () => 40 }) });
    const box = find('[role=combobox]');
    const type = (words) => {
        box.value = words;
        box.dispatchEvent(new window.Event('input', { bubbles: true }));
    };
    box.click();
    type('a');
    await wait(420);
    assert.equal(find('[role=option].active').textContent, 'Asha <b>');

    // In the wait before the question, and before its answer.
    type('ravi');
    press(box, 'Enter');
    await wait(320);
    assert.equal(requests.at(-1).data.search, 'ravi');
    press(box, 'Enter');
    assert.equal(lists.length, 1);
    await wait(100);
    press(box, 'Enter');
    await wait();
    assert.equal(last().user, '56');

    // Open again: the last search marked a row, but nobody chose it now.
    box.click();
    press(box, 'Enter');
    await wait();
    assert.equal(lists.length, 2);
});

test('a choice gets its name also when it had none before', async () => {
    let fails = true;
    const { find, $ } = await page({ answer: (request) => (fails ? { status: 500 } : answerPeople(request)), address: '?user=56' });
    const box = find('[role=combobox]');
    assert.equal(box.value, '#56');
    fails = false;
    box.click();
    await wait();
    $('[role=option]').last()[0].click();
    assert.equal(box.value, 'Ravi');
});

test('without "All" the box cannot be emptied', async () => {
    const { find, lists, window, press, $ } = await page({ blade: 'must', answer: answerPeople, address: '?user=' });
    const box = find('[role=combobox]');
    assert.equal(lists[0].user, '55');
    assert.equal(box.value, 'Asha <b>');
    box.value = '';
    press(box, 'Enter');
    box.value = '';
    box.dispatchEvent(new window.Event('focusout', { bubbles: true }));
    await wait();
    assert.equal(lists.length, 1);
    assert.equal(box.value, 'Asha <b>');
    assert.equal($('[data-filters-labels] button:not([hidden])').length, 0);
});

/* ── order of the rows ── */

const reordering = async (options = {}) => {
    const made = await page(options);
    made.window.console.error = () => {};
    made.window.adminTables.reorder(made.dt, { url: '/reorder', column: 'position' });
    made.handle = (id) => made.find(`[data-reorder-row="${id}"]`);
    return made;
};

test('an arrow key moves a row, and the same handle has the keyboard again', async () => {
    const { handle, press, requests, show, window, lists, find } = await reordering({ answer: () => ({ success: true, message: 'The order was saved.' }) });
    handle(2).focus();
    press(handle(2), 'ArrowDown');
    // Held down: the next ones wait for the answer.
    press(handle(2), 'ArrowDown');
    show([1, 3, 2]);
    await wait(50);

    assert.equal(requests.length, 1);
    same([requests[0].url, requests[0].type, requests[0].data], ['/reorder', 'POST', { before: '["1","2","3"]', after: '["1","3","2"]', direction: 'asc' }]);
    assert.equal(requests[0].headers['X-CSRF-TOKEN'], 'token');
    assert.equal(lists.length, 2);
    assert.equal(window.document.activeElement, handle(2));
    assert.equal(find('.dt-container > [role=status].visually-hidden').textContent, 'The order was saved.');
    assert.equal(find('.jconfirm'), null);

    press(handle(2), 'ArrowDown');
    await wait();
    assert.equal(requests.length, 1, 'the last row cannot go down');
});

test('someone who goes on to another box stays there', async () => {
    const { handle, press, window, find } = await reordering({ answer: Object.assign(() => ({ success: true }), { wait: () => 40 }) });
    handle(2).focus();
    press(handle(2), 'ArrowUp');
    const other = find('[data-table-filter="kind"]');
    other.focus();
    await wait(120);
    assert.equal(window.document.activeElement, other);
});

test('a copy of a handle in the row under it does not count', async () => {
    const { handle, press, requests, $ } = await reordering();
    $(handle(1)).closest('tr').after('<tr class="child"><td colspan="4"><button data-reorder-row="1">x</button></td></tr>');
    press(handle(3), 'ArrowUp');
    same([requests[0].data.before, requests[0].data.after], ['["1","2","3"]', '["1","3","2"]']);
});

test('a dropped row is saved, one that did not move is not', async () => {
    const { handle, dt, requests, $ } = await reordering();
    $(dt.table().node()).trigger('row-reorder', [[]]);
    assert.equal(requests.length, 0);

    handle(1).closest('tr').before(handle(3).closest('tr'));
    $(dt.table().node()).trigger('row-reorder', [[{ oldPosition: 2, newPosition: 0 }]]);
    same([requests[0].data.before, requests[0].data.after], ['["1","2","3"]', '["3","1","2"]']);
});

test('a refusal is shown and the list loads again', async () => {
    const { handle, press, lists, boxText } = await reordering({ answer: () => ({ status: 422, message: 'The list has changed.' }) });
    press(handle(2), 'ArrowUp');
    await wait(50);
    assert.match(boxText(), /The list has changed\./);
    assert.equal(lists.length, 2);
    // And the next move works.
    press(handle(2), 'ArrowUp');
    await wait(50);
    assert.equal(lists.length, 3);
});

test('rows move only while the list is sorted by the position alone', async () => {
    for (const order of [[[0, 'desc']], [[3, 'asc'], [0, 'asc']], []]) {
        const { handle, press, requests, boxText } = await reordering({ table: { order, columnDefs: [{ targets: 0, orderable: true }] } });
        assert.equal(handle(2).getAttribute('aria-disabled'), 'true');
        press(handle(2), 'ArrowUp');
        await wait();
        assert.equal(requests.length, 0);
        assert.match(boxText(), /Sort by this column to change the order: Position/);
    }
    const { handle, dt } = await reordering();
    assert.equal(handle(2).getAttribute('aria-disabled'), 'false');
    dt.order([]).draw();
    await wait();
    assert.equal(handle(2).getAttribute('aria-disabled'), 'true');
});

test('a list without the two columns says so', async () => {
    const { window, dt } = await page();
    assert.throws(() => window.adminTables.reorder(dt, { url: '/x', column: 'place' }), /reorder\(\) needs the columns/);
});

/* ── saved filters ── */

const key = 'adminTables.saved.7./.#tblList';
const names = ({ $ }) => $('[data-saved-menu] .dropdown-item.text-truncate').toArray().map((item) => item.textContent);

test('filters are saved under a name and come back, "All" too', async () => {
    const made = await page({ answer: answerPeople, address: '?status=1&kind=&user=56&level=1&level=2' });
    const { find, $, window, last, openMenu } = made;
    const button = find('[data-filters-saved] button');
    openMenu(button);
    assert.match(find('[data-saved-menu]').textContent, /Nothing is saved yet/);

    $('[data-saved-menu] .dropdown-item').last()[0].click();
    await wait(100);
    const save = () => $('.jconfirm-buttons button').first().trigger('click');
    save();
    assert.match($('[data-saved-note]').last().text(), /required/);
    const box = $('[data-saved-name]').last();
    // The box gives its field the keyboard when it has opened.
    for (let i = 0; i < 100 && window.document.activeElement !== box[0]; i++) await wait();
    assert.equal(window.document.activeElement, box[0]);
    assert.equal(made.press(box[0], 'a'), true, 'a letter can be typed');
    box.val(' My <i>list</i> ');
    made.press(box[0], 'Enter');
    await wait();
    same(JSON.parse(window.localStorage.getItem(key)), [{ name: 'My <i>list</i>', values: { status: '1', user: '56', kind: '', date_from: '', date_to: '', level: ['1', '2'] }, periods: {} }]);

    find('[data-filters-reset]').click();
    await wait();
    same([last().kind, last().status], ['1', '']);

    openMenu(button);
    same(names(made), ['My <i>list</i>']);
    $('[data-saved-menu] .dropdown-item')[0].click();
    await wait();
    same([last().kind, last().status, last().user, last().level], ['', '1', '56', ['1', '2']]);
    assert.equal(find('[data-tab="1"]').getAttribute('aria-pressed'), 'true');

    openMenu(button);
    $('[data-saved-menu] .btn-close')[0].click();
    openMenu(button);
    same(names(made), []);
});

test('a period is saved as the period, and on a day with two the box asks which', async () => {
    const made = await page();
    const { find, $, window, last, openMenu } = made;
    const period = find('[data-filter-period]');
    // As on the 1st: "Today" and "This month" are the same day.
    const [today, month] = ['today', 'this_month'].map((name) => find(`[data-period="${name}"]`));
    month.dataset.from = today.dataset.from;
    period.value = month.value;
    $(period).trigger('change');
    await wait();

    openMenu(find('[data-filters-saved] button'));
    $('[data-saved-menu] .dropdown-item').last()[0].click();
    await wait(100);
    const choice = $('[data-saved-period]').last();
    assert.equal(choice.val(), 'this_month');
    same(choice.find('option').toArray().map((option) => option.value), ['today', 'this_month', '']);
    $('[data-saved-name]').last().val('Month');
    $('.jconfirm-buttons button').first().trigger('click');
    await wait();
    const [saved] = JSON.parse(window.localStorage.getItem(key));
    same([saved.periods, 'date_from' in saved.values], [{ date: 'this_month' }, false]);

    // Next month.
    month.dataset.from = '2027-01-01';
    month.dataset.to = '2027-01-09';
    openMenu(find('[data-filters-saved] button'));
    $('[data-saved-menu] .dropdown-item')[0].click();
    await wait();
    same([last().date_from, last().date_to, period.value], ['2027-01-01', '2027-01-09', month.value]);
});

test('what the page no longer has, and what is not ours, is left out', async () => {
    const stored = JSON.stringify([{ name: 'Old', values: { gone: 'x', kind: '9', level: ['1', '9'], status: ['1'], user: 5 }, periods: { date: 'never' } }, { name: 5 }, null, 'x', { name: 'No values' }]);
    const made = await page({ storage: { [key]: stored } });
    made.openMenu(made.find('[data-filters-saved] button'));
    same(names(made), ['Old']);
    made.$('[data-saved-menu] .dropdown-item')[0].click();
    await wait();
    const { kind, level, status, user, gone, date_from: from } = made.last();
    same([kind, level, status, user, gone, from], ['1', ['1'], '', '', undefined, '']);

    for (const damaged of ['{', 'null', '{"a":1}', '']) {
        const page2 = await page({ storage: { [key]: damaged } });
        page2.openMenu(page2.find('[data-filters-saved] button'));
        assert.match(page2.find('[data-saved-menu]').textContent, /Nothing is saved yet/);
    }
});

test('a hidden filter of the page is not saved, and an old one is not opened', async () => {
    const made = await page({ blade: 'member', address: '' });
    const { find, $, window, last, openMenu } = made;
    assert.equal(last().member_id, '8');
    openMenu(find('[data-filters-saved] button'));
    $('[data-saved-menu] .dropdown-item').last()[0].click();
    await wait(100);
    $('[data-saved-name]').last().val('Mine');
    $('.jconfirm-buttons button').first().trigger('click');
    const stored = JSON.parse(window.localStorage.getItem(key));
    same(Object.keys(stored[0].values), ['kind']);

    window.localStorage.setItem(key, JSON.stringify([{ name: 'Old', values: { member_id: '5', kind: '2' }, periods: {} }]));
    openMenu(find('[data-filters-saved] button'));
    $('[data-saved-menu] .dropdown-item')[0].click();
    await wait();
    same([last().member_id, last().kind], ['8', '2']);
});

test('a browser that refuses to keep anything says so', async () => {
    const { window, find, openMenu, $, boxText } = await page();
    Object.defineProperty(window, 'localStorage', { get: () => { throw new Error('no'); } });
    openMenu(find('[data-filters-saved] button'));
    $('[data-saved-menu] .dropdown-item').last()[0].click();
    await wait(100);
    $('[data-saved-name]').last().val('x');
    $('.jconfirm-buttons button').first().trigger('click');
    await wait(50);
    assert.match(boxText(), /This browser could not save it/);
});

/* ── files and menus ── */

test('the handles are in no file and in no menu', async () => {
    const { dt, window } = await reordering();
    assert.equal(dt.column(1).header().hasAttribute('data-table-reorder'), true);
    same(window.parts.exportColumns(dt), [0, 2, 3]);
    same(window.parts.choosableColumns(dt), [0, 2, 3]);
});
