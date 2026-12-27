# Laravel Admin Tables

Filters, totals, exports and row actions for server-side admin tables. It adds to
[Yajra Laravel DataTables](https://github.com/yajra/laravel-datatables); it does not replace it.

- A filter bar in Blade that reloads the table and is kept in the page address, with a part that folds away
- One-line request filters and totals in the controller
- Badges, dates, amounts, images and row buttons as ready-made columns, and drop-downs filled from the model
- `Tag` for safe buttons, links, badges and images
- Excel, CSV, PDF, Print and Copy of **every** filtered row, not just the page on screen
- Confirm, send, and reload for row buttons such as Approve and Reject
- Tick boxes and actions for many rows at once, with the rows locked: all of them change, or none
- Rows in an order of their own, changed by dragging or with the arrow keys, and safe with two admins at once
- Tabs with the number of rows in each, and a drop-down that searches on the server
- Filters that an admin saves under a name, and a header that stays in view
- `php artisan make:admin-table Banner` for a first version of a list
- Columns to show and hide, a Refresh button, and settings that the browser remembers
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

For a model whose table is there, `php artisan make:admin-table User` [writes these two files](#make-a-list) for you.

**More examples**, one for each kind of use, are in [docs/examples.md](docs/examples.md): a complete page with Approve and
Reject, every filter, totals, columns, exports, row actions, two lists on a page, languages and tests.

## What installing it changes at once

- Every `DataTables::eloquent()` table is answered by `AdminTable`. Same JSON, with one fix: a query without a `select`
  no longer loses its own `id`, name and dates when the list is sorted by a relation, such as `user.username`.
  An app that set its own class in `config/datatables.php` keeps it.
- Such a table sorts by its key last. Without it, rows with the same value in the sorted column can come on two pages, while
  others are on none. **A model whose table has no key column must say `protected $primaryKey = null;` and
  `public $incrementing = false;`**, or its list fails with an unknown column `id`. Without the second line, saving a row fails.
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

### Ready-made columns

```php
return DataTables::eloquent($query)
    ->badge('status')                            // name and colour from Withdrawal::getStatusAll()
    ->date(['created_at', 'paid_at'])            // 2026-12-26 10:30:00, or - when empty
    ->money('amount')                            // 1,234.50
    ->image('photo', fn (Withdrawal $row) => $row->photoUrl())
    ->actions(fn (Withdrawal $row) => [
        Tag::link(['url' => route('admin.withdrawals.show', $row), 'class' => 'primary', 'icon' => 'fas fa-eye', 'title' => __('View')]),
        $row->status === 0 ? Tag::button(['id' => $row->id, 'class' => 'btn-danger btnReject', 'title' => __('Reject')]) : null,
    ])
    ->toJson();
```

- Each takes the place of the column's own value: the page writes `{ data: 'status' }`, and sorting uses the database column.
  `as: 'status_tag'` adds a new column and leaves the old one.
- Their HTML needs no `rawColumns()`. Text from the database stays escaped.
- `badge()` can also get a function: `->badge('paid', fn ($row) => ['name' => $row->paid_at ? 'Paid' : 'Open', 'class' => 'info'])`.
  Use it for a relation too: `fn ($row) => $row->user->getStatus()`.
- A column made by a function cannot be searched or sorted by itself. To sort it by a database column, name that in the
  page: `{ data: 'paid', name: 'paid_at' }`.
- `actions()` sends its buttons as HTML. Make them with `Tag`; in HTML of your own, put `e()` around what people typed.
- `date()` takes `format:` and `empty:`, `money()` takes `decimals:` and `empty:`. For the whole app, set `date_format` and
  `decimals` in `config/admin-tables.php`.
- Put `class="no-export"` on the `<th>` of an image column.

### Lists on the model

A drop-down and a badge read the same list, so write it once. `status` reads `getStatusAll()`, `pay_method` reads
`getPayMethodAll()`:

```php
use Shree\AdminTables\HasLists;

class Withdrawal extends Model
{
    use HasLists; // optional, for listed()

    const STATUS_PENDING = 0;
    const STATUS_APPROVED = 1;

    public static function getStatusAll()
    {
        return collect([
            ['id' => static::STATUS_PENDING, 'name' => __('Pending'), 'class' => 'warning'],
            ['id' => static::STATUS_APPROVED, 'name' => __('Approved'), 'class' => 'success'],
        ]);
    }

    public function getStatus()
    {
        return $this->listed('status'); // the row of this status, or '-' in red
    }
}
```

```blade
<x-admin-tables::select name="status" :model="App\Models\Withdrawal::class" />
```

```php
$this->filterLists($query, $request, ['status', 'type' => 'type_id']); // only values that are in the list
```

When the column has another name than the list, `badge('type_id', list: 'type')` names it. A drop-down's `name` is what
`filterLists` looks for: `name="type"` above. For another name, `<x-admin-tables::select name="kind" list="type" ... />`
goes with `['kind' => ['type_id', 'type']]`.

### Tag

```php
use Shree\AdminTables\Tag;

Tag::button(['id' => $row->id, 'class' => 'btn-danger btnReject', 'icon' => 'fas fa-times', 'title' => __('Reject')]);
Tag::link(['url' => $url, 'class' => 'primary', 'title' => __('View'), 'target_blank' => true]);
Tag::badge($order->getStatus());
Tag::img(['url' => $url, 'alt' => $name, 'size' => 'small']);
```

- Everything is shown as text, so a name people typed cannot run as code. For HTML on purpose, pass `new HtmlString('...')`
  as the `name` or `title`.
- `icon` is the class of an icon, `'fas fa-times'`, or HTML, and `data_attribute` can be one string of attributes. Both go in as they are: never fill them with
  what people typed. `data_attribute` as a list, `['url' => $url]`, is escaped.
- A link to anything but http, https, mailto, tel or a path gets no `href`.
- In a Blade page, print it with `{!! Tag::badge(...) !!}`.
- To change how it looks, extend it, and name your class in `config/admin-tables.php` so the tables use it too:
  `'tag' => App\Services\Tag::class`.

### Make a list

```bash
php artisan make:admin-table Banner
```

It reads the table of `App\Models\Banner`, writes `app/Http/Controllers/Admin/BannerController.php` and
`resources/views/admin/banners/index.blade.php`, and prints the two routes to add. It is a start: change both files as you like.

| Column | In the list |
|---|---|
| with a list on the model, such as `getStatusAll()` | a badge and a drop-down |
| decimal | an amount |
| a date | a date and its period: `created_at` in the bar, the others under "More filters" |
| yes or no | as it is, with a filter under "More filters" |
| `$hidden`, encrypted or hashed, or `password`, `token`, `secret`, `api_key` in its name | left out |
| `updated_at`, `deleted_at`, long text, JSON, and `user_id` of a relation | left out |

- The query selects only the columns of the page, so what is left out is not sent either. **Check the rest yourself:** a private column
  can have any name.
- A file that is there stays, unless you add `--force`. The routes are yours: put them behind your admin's sign-in.
- The page has no layout. To put yours into every new page, run `php artisan vendor:publish --tag=admin-tables-stubs` and change
  `stubs/admin-table.view.stub`.

### Standard settings

`installAdminTables($, { defaults: true })` gives every table server-side loading, 25 rows, 25/50/100 rows to choose from,
full page buttons, the first column in descending order and the usual layout. **Columns then sort and search only when the page says so**, with
`orderable: true, searchable: true`, and `AsksAdminTables` needs `columnsAreOnByDefault()` returning `false`.

- Change some for the whole app: `{ defaults: { pageLength: 50, lengthMenu: [50, 100, 250] } }`. A page can still change its own,
  and move the parts around the table with `layout`: we use `topStart` (rows and buttons), `topEnd` (search), `bottomStart`
  and `bottomEnd`.
- For more than 100 rows, also raise `max_length` in `config/datatables.php`.
- For columns that fold away on a phone, install and import `datatables.net-responsive-bs5`.
- The words, such as Search and Next, come from `<x-admin-tables::texts />`.

**A header that stays in view:** `installAdminTables($, { defaults: true, stickyHeader: '50px' })`, with the height of the bar at the top
of your page, or `true` when there is none. A page turns it off with `stickyHeader: false` in its own `DataTable({...})`.

- It works only when no element around the list has `overflow`. The browser console names the one that stops it. For AdminLTE 4, add
  `.app-main { overflow: visible !important; }`. A list wider than the screen then makes the whole page wider, so use
  `datatables.net-responsive-bs5` with it.
- It does nothing on a list with `scrollX` or `scrollY`.

### Filters

- Filters are sent, reload the table and are kept in the page address without any script in the page.
  `:remember="false"` keeps them out of the address.
- Another table id, or a second table on the page: `<x-admin-tables::filters table="#tblOrders">`. The ids inside then
  end in the table's name (`filter_status_tblOrders`), and the address uses `tblOrders.status` when there are two bars.
- Buttons of the page, such as Add, go in the bar's slot: `<x-slot:actions>...</x-slot:actions>`.

| In the page | In the controller | Finds |
|---|---|---|
| `<x-admin-tables::text name="email" />` | `filterText($query, $request, ['email', 'member' => 'user.username'])` | Rows that contain the text |
| `<x-admin-tables::yes-no name="active" />` | `filterYesNo($query, $request, ['active' => 'is_active'])` | 1 or 0 |
| the same | `filterFilled($query, $request, ['verified' => 'email_verified_at'])` | Yes: has a value. No: is empty (NULL) |
| `<x-admin-tables::dates name="paid" compact />` | `filterDates($query, $request, 'paid_at', 'paid')` | Dates from and to, both days included |
| `<x-admin-tables::range name="credit" />` | `filterRange($query, $request, ['credit' => 'wallet.balance'])` | Numbers from and to, both included |
| `<x-admin-tables::select ... multiple />` | `filterLists` or `filterExact`, as for one value | Any of the chosen values |
| `<x-admin-tables::select name="user" :search="route(...)" />` | `filterExact($query, $request, ['user' => 'user_id'])` | The row chosen from a long list |
| `<x-admin-tables::tabs name="status" :model="..." />` | `->tabs('status')` on the table | The open tab |

- `multiple` is a menu with tick boxes. With more than 10 choices it has a search box, so it also suits a long list from which
  people choose one. The list reloads when the menu closes.
- `<x-admin-tables::dates />` without a name sends `date_from` and `date_to`. Give each further one on the page a name. `compact` shows
  From and To only after "Chosen dates".
- A From after its To holds back only that pair, with a message.
- **`filterRange(..., emptyIs: 0)`** is for a list that shows 0.00 where there is no value: "0 to 10" then also finds rows with an empty
  column or without a related row. Without it they are never found.
- In `wallet.balance`, `wallet` is a relation of the model. When the query itself joins a table or alias of that name before the
  filter, it is a column of that. Of a relation with many rows, one row must fit both ends; it is not about their sum.
- A filter on a relation, or on a column without an index, reads many rows. For a long list, add an index.
- `filterText` reads the whole table, and an `_` stands for any one character. For a very long list, use the text box with `filterExact`.

**More filters.** Filters in the slot `more` fold away:

```blade
<x-admin-tables::filters>
    <x-admin-tables::select name="status" :model="App\Models\Withdrawal::class" />
    <x-slot:more>
        <x-admin-tables::dates name="paid" compact />
        <x-admin-tables::range name="amount" />
    </x-slot:more>
</x-admin-tables::filters>
```

- The button says how many of them are on. Such a bar also shows a label for every filter that is on, as `Amount: 10 to 50`, with an x
  that sets it to "All".
- The name in a label is the filter's `<label>`, else its `aria-label`, else its request name.
- It needs Bootstrap's `collapse` script, which `import 'bootstrap'` has.

**A drop-down that searches on the server**, for a list too long to put in the page:

```blade
<x-admin-tables::select name="user" :label="__('User')" :search="route('admin.users.options')" />
```

```php
public function options(Request $request)
{
    return $this->searchOptions($request, User::query(), ['name', 'email'], fn (User $user) => $user->name);
}
```

- It answers with the first 20 rows that have the text in one of the columns, sorted by the first. A row that is exactly the text
  comes on top.
- **Give the route the same rights as the list.** Everyone who can open it can read the names of all your users.
- As in every filter, put an `or` in your own query into one group: `->where(fn ($query) => $query->where(...)->orWhere(...))`.
- In the page address stands the key, `?user=55`. The page then asks for its name, and shows `#55` when there is none.
- One choice only. Not together with `multiple`.

**Tabs.** They read the same list as a drop-down, and go in the filter bar:

```blade
<x-admin-tables::filters>
    <x-admin-tables::tabs name="status" :model="App\Models\Withdrawal::class" />
</x-admin-tables::filters>
```

```php
return DataTables::eloquent($query)->tabs('status')->toJson(); // and no 'status' in filterLists()
```

- The numbers count every other filter and the search. They take one more query for each load of the list: for a long list, add an index
  on the column. A file does not wait for them.
- When the column has another name: `->tabs('type', column: 'type_id')`. `list:` names another list, here and in the page.
- The line under the list then says "1 to 12 of 12 (from 352)". `totals()` adds up the open tab.
- It refuses a grouped, united or `distinct` query.

**Saved filters.** An admin gives the filters a name, and picks them again later:

```blade
<x-admin-tables::filters :saved="auth()->id()">
```

- They are kept **in this browser** only, 20 for each list. A period such as "This month" stays that period, also next month.
- A hidden box, such as the member the page is about, is not saved.
- The value of `saved` keeps two admins on one computer apart, but it is no lock: whoever uses that browser can read them. Leave it out
  where a computer is shared and the filters hold names or phone numbers.

### Totals

```php
->totals(['amount', 'fee'])     // over all filtered rows, in one query. For four decimals: ->totals('rate', 4)
```

```js
{ data: 'amount', footer: adminTables.total('amount') },   // under the column
```

```blade
<x-admin-tables::total name="amount" :label="__('Total amount')" />   {{-- above the table --}}
```

- The one above the table also shows a value sent with `->withQuery('pending', ...)`.
- A total under a column goes away with its column, also on a phone. Use the one above the table where it must always show.
- Exported files get no total. There is no currency sign, so do not total a column that mixes currencies.

### Columns, Refresh and remembered settings

```js
buttons: adminTables.buttons('Withdrawals'),                                         // Export, Columns, Refresh
buttons: adminTables.buttons('Withdrawals', { export: ['csv'], columns: false }),    // CSV and Refresh
```

- `class="always"` on a `<th>` keeps a column out of the Columns menu. A hidden column is left out of exports.
- `installAdminTables($, { defaults: { stateSave: true } })` lets the browser remember the columns, the rows per page and the
  sorting of each list. The search and the page number are not remembered: rows would seem to be missing, and a search can
  hold a person's name. Without it in `defaults`, a page that
  sets `stateSave` itself gets DataTables' own way, which does remember them.

### Row actions

`rowAction` sends a POST with the CSRF token, shows `message` from the JSON answer, and reloads the table on the same page.
An answer with `success: false` or a filled `error` is shown as an error. For a refusal with a reason, answer 422.
The box stays open until the server answers, so an action cannot be sent twice. Answer with JSON: an empty answer counts as
success, and after an HTML page, a redirect or a lost connection the admin is asked to check the list.

### Actions for many rows

```php
use Shree\AdminTables\RunsBulkActions;

// data()
->selectable(fn (Withdrawal $row) => $row->status === 'pending')   // no function: every row gets a tick box

// bulk(), the POST route
$actions = ['reject' => fn (Withdrawal $row) => $row->status === 'pending' ? $row->reject($request->reason) : $this->refuse(__('Already decided'))];

return $this->runBulk($request, Withdrawal::query(), $actions, name: fn (Withdrawal $row) => $row->reference);
```

```blade
<thead><tr><th>#</th><th data-table-select></th><th>User</th>...</tr></thead>
```

```js
{ data: 'select', orderable: false, searchable: false },   // the second column

adminTables.bulkActions(table, {
    url: @js(route('admin.withdrawals.bulk')),
    actions: [{ name: 'reject', label: @js(__('Reject')), className: 'btn-danger', confirm: @js(__('Reject :count withdrawals?')),
        ask: { name: 'reason', label: @js(__('Reason')), required: true } }],
});
```

The whole example is in [docs/examples.md](docs/examples.md#actions-for-many-rows). What `runBulk` does:

- It locks the ticked rows and runs your function for each, in one transaction. Two admins cannot both approve the same row here.
  Each next row is read again first, so it sees what the rows before it changed.
- **One refused row, and nothing is changed.** The admin reads which rows were refused, and why. A function refuses with
  `$this->refuse('reason')` or by returning `false`. It must not return a response.
- The query you give is the limit: a row outside it cannot be changed. It must be a plain query of one model, without joins. For a
  relation, give `$member->payments()->getQuery()`.
- Only rows on the page on screen can be ticked, and at most 500 are taken at once.

What stays with your app:

- **Permission for each action.** All actions share one route, so leave an action out of the list for an admin who may not use it.
- **The check that this row may change**, inside the function. The tick box is only on the screen.
- **Other routes that change the same rows.** A row's own button that reads, checks and saves without a lock can still get in between.
  Let it post its one id to this route too.
- **Database errors.** Do not catch them inside the function: after a deadlock MySQL has already undone the transaction.
- **What a rollback cannot take back.** The other rows still run after a refusal, to name every refused row. Send mail and jobs, and
  call other services, in `DB::afterCommit()` or with `->afterCommit()`. Files, the cache and other databases are not undone.
- **Other rows.** Only the ticked rows are locked. If two of them change the balance of one member, lock that member too
  (`lockForUpdate()`) or use `increment()`.

Put the tick boxes in the **second** column: on a phone the first holds the "+" that opens a row. A later column's number in `order`
then goes up by one.

### The order of the rows

For banners, categories and other rows with a `position`:

```bash
npm install datatables.net-rowreorder-bs5
```

```js
import 'datatables.net-rowreorder-bs5';                                          // in app.js, after DataTable.use($)
```

```css
@import 'datatables.net-rowreorder-bs5/css/rowReorder.bootstrap5.min.css';       /* in app.css */
```

```php
use Shree\AdminTables\ReordersRows;

// data()
return DataTables::eloquent(Banner::query())->reorderable()->toJson();

// reorder(), a POST route
return $this->runReorder($request, Banner::query(), 'position');
```

```js
const table = $('#tblList').DataTable({
    ...
    columns: [
        { data: 'id' },
        { data: 'reorder', orderable: false, searchable: false },   // second, as the tick boxes
        { data: 'title' },
        { data: 'position', orderable: true },
    ],
    order: [[3, 'asc']],
});
adminTables.reorder(table, { url: @js(route('admin.banners.reorder')), column: 'position' });
```

- RowReorder is only for dragging, and needs DataTables 3.1. Without it the arrow keys still move the row whose handle has the keyboard.
- **Rows can be moved only while the list is sorted by the position alone.** With a filter or a search on, a row moves among the rows in
  view, and the others keep their place. `reorderable()` refuses a query with an order of its own, such as `latest()`.
- The page sends which row comes where, and the server gives out the positions. It locks all rows of the query first, so when two admins
  move rows at once, the second reads that the list has changed. Nobody's move is undone without a word.
- **The query says which rows have one order together**, such as `$product->variants()->getQuery()`. It must be a plain query, as for
  `runBulk`, of at most 5,000 rows, and a page may show 500.
- When positions are empty or used twice, all rows of the query get a new one. So a new column can start with 0 everywhere, but it can
  have no unique index.
- Model events do not run and `updated_at` stays. `runReorder` also **returns** a refusal, with status 422: look at the status before you
  write that the order was changed.
- Rows cannot be dragged to another page: show more rows on a page.
- `runReorder` checks no rights: put the route behind your admin's sign-in, and check there who may change the order.
- The column must be able to hold the number of rows: an `unsignedTinyInteger` ends at 255.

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
Last month, Chosen dates, From, To, More filters, From must not be more than To., Yes, No, `:count chosen`, `Select this row`, and the words and sentences in `resources/views/components/dates.blade.php` and `texts.blade.php`.
`runBulk` answers with: `Choose at least one row.`, `Choose at most :count rows.`, `This action is not available.`,
`Some of the rows are not there any more. Refresh the list and try again.`, `This row cannot be changed`, `And :count more.`,
`Nothing was changed.` and `Rows changed: :count`. `runReorder` answers with: `The list has changed. It was loaded again.`,
`The order was saved.`, `Show at most :count rows on a page to change the order.` and
`This list has more than :count rows. That is too long to change its order here.` The filter bar also has `Saved`.

## Limits

- `totalOf()` and `totals()` refuse a grouped query. Total it over a subquery.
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
npm install
npm test
```

For MySQL, see the note in `tests/TestCase.php`; give it an empty database, because it drops its own tables first. The Node
tests run parts of the page script, and the filter bar and the order of rows in a pretend browser. Dragging, the header that stays and
the files need a real one, so try them in an app.

Moving an app that already has its own table code: [MIGRATION.md](MIGRATION.md). What changed: [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE)
