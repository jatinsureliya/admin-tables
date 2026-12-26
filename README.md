# Laravel Admin Tables

Filters, totals, exports and row actions for server-side admin tables. It adds to
[Yajra Laravel DataTables](https://github.com/yajra/laravel-datatables); it does not replace it.

- A filter bar in Blade that reloads the table and is kept in the page address
- One-line request filters and totals in the controller
- Excel, CSV, PDF, Print and Copy of **every** filtered row, not just the page on screen
- Confirm, send, and reload for row buttons such as Approve and Reject
- A message with Retry, instead of a browser alert, when a list cannot load
- A test helper that loads, searches and sorts every admin table

## Needs

PHP 8.3, Laravel 13 and Yajra DataTables 13.3.1, or newer minor versions of them. In the browser: DataTables 3 with
Buttons 4, Bootstrap 5, jQuery 3 or 4 and jquery-confirm, built with Vite. It does not fit Bootstrap 4 or DataTables 1.

## Install

**1. The PHP package**

```bash
composer require shreetechnology/laravel-admin-tables
```

**2. The browser libraries**

```bash
npm install jquery bootstrap @popperjs/core jquery-confirm datatables.net-bs5 datatables.net-buttons-bs5 jszip pdfmake
```

**3. The script.** In `resources/js/app.js`:

```js
import $ from 'jquery';
import 'bootstrap';
import jqueryConfirm from 'jquery-confirm';
import DataTable from 'datatables.net-bs5';
import 'datatables.net-buttons-bs5';
import JSZip from 'jszip';
import pdfMake from 'pdfmake/build/pdfmake.js';
import pdfFonts from 'pdfmake/build/vfs_fonts.js';
import installAdminTables from '../../vendor/shreetechnology/laravel-admin-tables/resources/js/admin-tables.js';

window.$ = window.jQuery = $;
jqueryConfirm(window, $);
DataTable.use($);
DataTable.Buttons.jszip(JSZip);
pdfMake.vfs = pdfFonts;
DataTable.Buttons.pdfMake(pdfMake);

installAdminTables($);
```

**4. The styles.** In `resources/css/app.css`:

```css
@import 'bootstrap/dist/css/bootstrap.min.css';
@import 'datatables.net-bs5/css/dataTables.bootstrap5.min.css';
@import 'datatables.net-buttons-bs5/css/buttons.bootstrap5.min.css';
@import 'jquery-confirm/dist/jquery-confirm.min.css';
```

**5. The layout.** In the `<head>` of the admin layout:

```blade
<meta name="csrf-token" content="{{ csrf_token() }}">
<x-admin-tables::texts />
@vite(['resources/css/app.css', 'resources/js/app.js'])
```

Then run `npm run build`. On a server, run `composer install` first, because the script comes from `vendor`.

## Quick start

A list of users that loads, searches, sorts, filters by date and exports. In `routes/web.php`:

```php
use App\Http\Controllers\Admin\UserController;

Route::middleware('auth')->group(function () {
    Route::view('admin/users', 'admin.users')->name('admin.users');
    Route::get('admin/users/data', [UserController::class, 'data'])->name('admin.users.data');
});
```

In `app/Http/Controllers/Admin/UserController.php`:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Shree\AdminTables\FiltersTables;
use Yajra\DataTables\Facades\DataTables;

class UserController
{
    use FiltersTables;

    public function data(Request $request)
    {
        $query = User::query()->select('id', 'name', 'email');
        $this->filterDates($query, $request);

        return DataTables::eloquent($query)->allowExport()->toJson();
    }
}
```

In `resources/views/admin/users.blade.php`, inside your admin layout:

```blade
<x-admin-tables::filters>
    <x-admin-tables::dates />
</x-admin-tables::filters>

<table id="tblList" class="table">
    <thead><tr><th>ID</th><th>Name</th><th>Email</th></tr></thead>
</table>

<script type="module">
    $('#tblList').DataTable({
        serverSide: true,
        ajax: "{{ route('admin.users.data') }}",
        columns: [
            { data: 'id' },
            { data: 'name' },
            { data: 'email' },
        ],
        layout: { topStart: 'buttons' },
        buttons: adminTables.exportMenu('Users'),
    });
</script>
```

**More examples**, one for each kind of use, are in [docs/examples.md](docs/examples.md): a complete page with Approve and
Reject, every filter, totals, columns, exports, row actions, two lists on a page, languages and tests.

## What installing it changes at once

- Every `DataTables::eloquent()` table is answered by `AdminTable`. Same JSON, with one fix: a query without a `select`
  no longer loses its own `id`, name and dates when the list is sorted by a relation, such as `user.username`.
  An app that set its own class in `config/datatables.php` keeps it.
- Once the script is loaded, a list that fails to load shows a message with Retry instead of a browser alert, on every
  page. Warnings about a page's own columns go to the browser console.

Exports are off until you allow them.

## Controller

```php
use Illuminate\Http\Request;
use Shree\AdminTables\FiltersTables;
use Shree\AdminTables\Like;
use Yajra\DataTables\Facades\DataTables;

class WithdrawalController
{
    use FiltersTables;

    public function data(Request $request)
    {
        $query = Withdrawal::query()->with('user');
        $this->filterExact($query, $request, ['status', 'group' => 'group_id']); // request name => column
        $this->filterDates($query, $request);                                    // date_from, date_to: either alone works
        $this->filterAmount($query, $request);                                   // amount_from, amount_to

        return DataTables::eloquent($query)
            ->allowExport()
            ->filterColumn('note', fn ($query, $keyword) => $query->where('withdrawals.note', 'like', Like::contains($keyword)))
            ->addColumn('action', fn (Withdrawal $withdrawal) => '<button type="button" class="btn btn-sm btn-danger btnReject" data-url="'.route('admin.withdrawals.reject', $withdrawal).'">Reject</button>')
            ->withQuery('total', $this->totalOf('amount')) // all filtered rows, not one page
            ->toJson();
    }
}
```

## Page

```blade
<x-admin-tables::filters>
    <x-admin-tables::select name="status" :label="__('Status')" :options="$statuses" selected="pending" />
    <x-admin-tables::number name="amount_from" :label="__('Amount from')" />
    <x-admin-tables::dates />
</x-admin-tables::filters>

<table id="tblList" class="table">
    <thead><tr><th>ID</th><th>User</th><th>Amount</th><th>Action</th></tr></thead>
</table>

<script type="module">
    const table = $('#tblList').DataTable({
        serverSide: true,
        processing: true,
        ajax: "{{ route('admin.withdrawals.data') }}",
        columns: [
            { data: 'id' },
            { data: 'user.name' },
            { data: 'amount' },
            { data: 'action', orderable: false, searchable: false },
        ],
        layout: { topStart: 'buttons' },
        buttons: adminTables.exportMenu(@js(__('Withdrawals'))),
    });

    table.on('click', '.btnReject', function () {
        adminTables.rowAction(table, {
            url: this.dataset.url,
            confirm: @js(__('Reject this withdrawal?')),
            ask: { name: 'reason', label: @js(__('Reason')), required: true }, // optional text box
        });
    });
</script>
```

Keep `type="module"`: Vite's script runs late, and a plain `<script>` would run before `$` exists.

### Filters

- Filters are sent, reload the table and are kept in the page address without any script in the page.
  `:remember="false"` keeps them out of the address.
- Another table id, or a second table on the page: `<x-admin-tables::filters table="#tblOrders">`. The ids inside then
  end in the table's name (`filter_status_tblOrders`), and the address uses `tblOrders.status` when there are two bars.
- Buttons of the page, such as Add, go in the bar's slot: `<x-slot:actions>...</x-slot:actions>`.

### Row actions

`rowAction` sends a POST with the CSRF token, shows `message` from the JSON answer, and reloads the table on the same page.
An answer with `success: false` or a filled `error` is shown as an error. For a refusal with a reason, answer 422.
The box stays open until the server answers, so an action cannot be sent twice. Answer with JSON: an empty answer counts as
success, and after an HTML page, a redirect or a lost connection the admin is asked to check the list.

## Exports

An export hands the browser every filtered row at once, past Yajra's `max_length`. So the server refuses it until you
allow it, for one table:

```php
DataTables::eloquent($query)->allowExport()->toJson();
```

or for every Eloquent table in the app, also those outside the admin area:

```bash
php artisan vendor:publish --tag=admin-tables-config
```

and set `'export' => true` in `config/admin-tables.php`. `->allowExport(false)` keeps one table out. A file holds only values
that the table's JSON already holds, so leave out what an admin may not see with `->only([...])` or `$hidden`.

- Files have the text the page shows. Hidden columns, the `action` column and any `<th class="no-export">` are left out: put
  that class on columns with only buttons or checkboxes. `<th class="export">` keeps a hidden column, or an `action` column
  that holds data, as in an audit log.
- Fewer file types: `adminTables.exportMenu('Audit log', ['excel', 'pdf', 'print'])`.
- Excel, PDF, Print and Copy stop at 5,000 rows and offer CSV, unless the page leaves CSV out. The server makes a CSV that
  long, so it **does not** run the page's `render` functions and leaves out columns with `data: null`. Format such columns in
  the controller if they matter.
- In Excel and CSV, `1,234.50` becomes a number. For `$1,234.50` too, set `'currency' => '$'` in `config/admin-tables.php`.
- In CSV and Copy, a cell that starts like a formula gets a `'` in front, so it cannot run in a spreadsheet.
- PDF has only Latin, Greek and Cyrillic letters. A list with Gujarati, Thai or Chinese names offers Print instead.

## Languages

The words come from Laravel's `__()`. Add them to `lang/*.json`: Reset, All, Period, Any date, Today, Last 7 days, This month,
Last month, Chosen dates, From, To, and the sentences in `resources/views/components/dates.blade.php` and `texts.blade.php`.

## Limits

- `totalOf()` refuses a grouped query. Total it over a subquery.
- A long CSV of a query with groups, a union, `distinct` or another `from` is read in one go, so it must fit in memory.
- A long CSV has no time limit and no row limit. Allow exports only for people you trust.
- The CSV leaves the controller as an exception (`abort()`), so do not wrap `->toJson()` in a `try` that catches everything.

## Testing your tables

In an app's feature test, signed in as an admin:

```php
use Shree\AdminTables\Testing\AsksAdminTables;

$this->askTable('admin.withdrawals.data', ['date_from' => '2026-12-01'], sortBy: 'amount')->assertOk();
$skipped = $this->assertAdminTablesAnswer(); // loads, searches and sorts every table in resources/views/admin
```

- It reads the columns out of the views, so the `columns` list must be in the page and its `ajax` must use `route()`. Tables
  that load by POST work too.
- It fails when a table's route does not exist. `$skipped` lists the tables it did not ask: routes that need parameters, and
  tables it could not read, with the reason. To be sure none is left out, compare it: `$this->assertSame([], $skipped)`.
- It reads each column's own `orderable` and `searchable`, not `columnDefs`. Write `orderable: false, searchable: false` in
  the column itself when its data is not a database column.
- Views in another folder: add `adminViewsPath()` to the test and return that folder.
- If your DataTables defaults turn sorting and searching off, add `columnsAreOnByDefault()` and return `false`.
- Run it on the same kind of database as your server: SQLite accepts column names that MySQL refuses.

## Working on the package

```bash
composer install
composer test
node --test tests/admin-tables.test.mjs
```

For MySQL, see the note in `tests/TestCase.php`; give it an empty database, because it drops its own tables first. The Node
tests cover the cells, columns and dates of the page script. The rest of that script needs a browser, so try it in an app.

Moving an app that already has its own table code: [MIGRATION.md](MIGRATION.md). What changed: [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE)
