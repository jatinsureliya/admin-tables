# Changelog

Until 1.0.0, a new minor version (0.2 to 0.3) may change how something works. This file says what to do then.

## 0.8.0 - 2026-12-27

Pages written for 0.7 work without a change. One thing to check: if a controller that uses `FiltersTables` has its own
`searchOptions()`, or your app added its own `reorderable` or `tabs` to the table, rename it. The same goes for methods
named `plainRows`, `idsIn`, `sameRows`, `saveOrder` or `reorderAnswer` in a controller that uses `ReordersRows` or `RunsBulkActions`.

New:

- Rows in an order of their own: `->reorderable()`, `adminTables.reorder()` and the trait `ReordersRows`. By dragging, for which an app
  installs `datatables.net-rowreorder-bs5`, or with the arrow keys. Two admins at once cannot undo each other's move without a word.
- `<x-admin-tables::select :search="route(...)">` with `searchOptions()`: a drop-down that searches on the server.
- `<x-admin-tables::tabs>` with `->tabs()`: a list of the model as tabs, each with its number of rows.
- `<x-admin-tables::filters :saved="auth()->id()">`: filters that an admin saves under a name, in the browser.
- `installAdminTables($, { stickyHeader: '50px' })`: a header that stays in view.
- `php artisan make:admin-table Banner`: the controller and the page of a list, from the columns of a table. Its stubs can be published
  with the tag `admin-tables-stubs`.
- New words for `lang/*.json`: No matches, Type more to find others, Move this row, Sort by this column to change the order: :name, Saved,
  Save, Save these filters, Name, Nothing is saved yet., Remove :name, At most :count can be saved. Remove one first., This browser could
  not save it., and the answers of `runReorder` (see Languages in the README).

## 0.7.0 - 2026-12-26

Pages written for 0.6 work without a change, except these:

- **A list on a table without a key column** now needs `protected $primaryKey = null;` and `public $incrementing = false;` in its
  model. Laravel believes in an `id` otherwise, and the list fails. `assertAdminTablesAnswer()` finds such a list.
- A controller that uses `FiltersTables`, or its parent, with its own `filterRange()` must rename it. An own `filterDates()` in a
  child of such a controller needs the new last parameter `string $name = 'date'`.
- The query a `->withQuery()` callback gets is now sorted by the key, also when nobody sorted the list. A callback that groups, or
  takes the first row, should start with `$query->reorder()`. `totalOf()` and `totals()` need nothing.
- `<x-admin-tables::dates name="...">` did nothing with `name`. Now it sends `..._from` and `..._to`.
- `filterDates()` and `filterAmount()` read `wallet.balance` as a relation when the model has the relation `wallet` and the query does not
  join it. That was an error before, unless the page joined it after the filter.

Fixed:

- Rows with the same value in the sorted column could come on two pages, while others were on none. The list now sorts by its
  key last, so such rows can come in another order than before, but always the same one.
- The CSV file of a list with its own `latest()` sorted equal dates the other way round than the page.

New:

- `<x-admin-tables::dates name="paid" compact />` and `filterDates(..., 'paid_at', 'paid')`: several date ranges on one list.
- `<x-admin-tables::range name="credit" />` and `filterRange()`: numbers from and to, also of a relation, and `emptyIs: 0` for a
  list that shows 0.00 where there is no value.
- The slot `more` of the filter bar folds filters away, and shows a label for each filter that is on.
- A date range the wrong way round holds back only itself, not the other dates of the bar.
- New words for `lang/*.json`: More filters, From must not be more than To., from :from, up to :to, :from to :to, Remove the filter :name.

## 0.6.0 - 2026-12-26

Pages written for 0.5 work without a change. Two things differ:

- `filterExact()` and `filterLists()` now read several values, as in `status[]=0&status[]=1`. They skipped such a filter before.
- `totalOf()` on a `distinct()` query now adds up the rows that are listed. It counted equal amounts once.

One thing to check: if your app added its own `totals` or `selectable` to the table, or a controller that uses `FiltersTables` has
its own `filterText`, `filterYesNo` or `filterFilled`, rename it. New:

- Actions for many rows: `->selectable()`, `adminTables.bulkActions()` and the trait `RunsBulkActions`. The rows are locked, and
  all of them change or none. Read what stays with your app in the README before you use it for money.
- `->totals()`, `adminTables.total()` and `<x-admin-tables::total>`: totals of all filtered rows, without script in the page.
- `<x-admin-tables::text>`, `<x-admin-tables::yes-no>` and `multiple` on `<x-admin-tables::select>`, with `filterText()`,
  `filterYesNo()` and `filterFilled()` in the controller.
- `adminTables.buttons()`: Export, Columns and Refresh.
- `installAdminTables($, { defaults: { stateSave: true } })` remembers columns, rows per page and sorting in the browser.
- New words for `lang/*.json`: see Languages in the README.

## 0.5.0 - 2026-12-26

Pages written for 0.4 work without a change. One thing to check: if your app added its own `badge`, `date`, `money`, `image`
or `actions` to the table, as a macro or in a class that extends `AdminTable`, rename it. On a server, run
`php artisan config:cache` again if you use it. New:

- `Tag`: buttons, links, badges, icons and images that show what people typed as text.
- Ready-made columns: `->badge()`, `->date()`, `->money()`, `->image()` and `->actions()`. They need no `rawColumns()`.
- Lists on the model, such as `getStatusAll()`, fill a drop-down (`<x-admin-tables::select name="status" :model="..." />`),
  colour a badge and check a filter (`filterLists()`). The trait `HasLists` gives a model `listed('status')`.
- `installAdminTables($, { defaults: true })` gives every table our standard settings, and DataTables' words in the
  admin's language.
- New in `config/admin-tables.php`: `date_format`, `decimals` and `tag`.
- An `HtmlString` in a column that is listed in `rawColumns()` now arrives as its HTML. It was sent as `{}`.

## 0.4.0 - 2026-12-26

- `assertAdminTablesAnswer()` finds more tables, so it may now fail on, or list, tables it left out before.

Fixed:

- It said nothing about tables with `columns: [...]` on one line, tables made with `new DataTable()`, and tables whose
  route does not exist. The last now fail. A table it cannot read is in the list it returns, with the reason.
- When two pages had a table on the same route, it asked only one of them.
- `askTable()` and `assertAdminTablesAnswer()` got a 405 error from tables that load by POST.

## 0.3.0 - 2026-12-26

- **Exports leave out hidden columns** (`visible: false`). To keep one, put `class="export"` on its `<th>`.
- Two new texts for `lang/*.json`: `Please check` and
  `The server did not say if it worked. Check the list before you try again.`

Fixed:

- With jQuery 4, which `npm install jquery` now installs, no confirm box or message opened.
- A row action could be sent twice. Its box now stays open, with its buttons off, until the server answers.
- A row action that worked, but was answered with nothing, was shown as an error. After an HTML page, a redirect or a lost
  connection, the admin is now asked to check the list.

## 0.2.0 - 2026-12-25

First public version. If you used 0.1:

- The package is now `shreetechnology/laravel-admin-tables`, so the script's path in `vendor` changes too. The PHP
  namespace is still `Shree\AdminTables`.
- **Exports are off** until `config/admin-tables.php` or `->allowExport()` turns them on.
- Files no longer drop `S$` from amounts by themselves. Set `'currency' => 'S$'` in `config/admin-tables.php`.
- `AsksAdminTables` now treats a column without `orderable` or `searchable` as on, as DataTables does. If your app's
  defaults turn both off, add `columnsAreOnByDefault()` to the test and return `false`.
- A row action also counts `success: false` as a refusal, and an empty `error` (`null`, `false`, `0`, `[]`) as success.

Fixed:

- With From after To, sorting or changing page sent the refused dates and emptied the list. It now keeps the last good
  dates.
- While From is after To, another filter such as Status did not reload the list.
- With two filter bars on a page, a date typed in one could cancel the reload of the other.
