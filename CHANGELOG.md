# Changelog

Until 1.0.0, a new minor version (0.2 to 0.3) may change how something works. This file says what to do then.

## 0.6.0 - not released yet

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
