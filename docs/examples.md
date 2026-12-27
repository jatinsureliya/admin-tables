# Examples

Copy what you need. Every example uses the same list of withdrawals, so you can put them together. Do the
[install steps](../README.md#install) first.

| I want to | Go to |
|---|---|
| Build one whole page, from route to buttons | [A complete page](#a-complete-page) |
| Filter by status, amount or date | [Filters](#filters) |
| Show the statuses as tabs with numbers | [Tabs](#tabs) |
| Choose one of very many users | [Drop-down that searches](#drop-down-that-searches) |
| Show the sum of all filtered rows | [Totals](#totals) |
| Format, colour, search or number the columns | [Columns](#columns) |
| Download Excel, CSV or PDF, print or copy | [Exports](#exports) |
| Approve, reject or delete from a row | [Row actions](#row-actions) |
| Tick several rows and approve them together | [Actions for many rows](#actions-for-many-rows) |
| Drag rows into another order | [The order of the rows](#the-order-of-the-rows) |
| Put two lists on a page, or a list on a user's page | [Other kinds of lists](#other-kinds-of-lists) |
| Show the words in another language | [Languages](#languages) |
| Check that every list works | [Tests](#tests) |

The examples expect this table and model:

```php
Schema::create('withdrawals', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained();
    $table->decimal('amount', 12, 2);
    $table->decimal('fee', 12, 2)->default(0);
    $table->string('status')->default('pending'); // pending, approved, rejected
    $table->string('note')->nullable();
    $table->string('reason')->nullable();
    $table->timestamp('paid_at')->nullable();
    $table->timestamps();
});
```

```php
class Withdrawal extends Model
{
    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'];

    protected $casts = ['paid_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
```

## A complete page

A list with three filters, a total, exports, and Approve and Reject buttons.

**Routes**, in `routes/web.php`. Put your own admin check in the middleware.

```php
use App\Http\Controllers\Admin\WithdrawalController;

Route::middleware('auth')->prefix('admin/withdrawals')->name('admin.withdrawals.')->group(function () {
    Route::get('/', [WithdrawalController::class, 'index'])->name('index');
    Route::get('data', [WithdrawalController::class, 'data'])->name('data');
    Route::post('{withdrawal}/approve', [WithdrawalController::class, 'approve'])->name('approve');
    Route::post('{withdrawal}/reject', [WithdrawalController::class, 'reject'])->name('reject');
});
```

**Controller**, `app/Http/Controllers/Admin/WithdrawalController.php`:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Models\Withdrawal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Shree\AdminTables\FiltersTables;
use Yajra\DataTables\Facades\DataTables;

class WithdrawalController
{
    use FiltersTables;

    public function index()
    {
        return view('admin.withdrawals.index', ['statuses' => Withdrawal::STATUSES]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = Withdrawal::query()->with('user:id,name');
        $this->filterExact($query, $request, ['status']);
        $this->filterAmount($query, $request);
        $this->filterDates($query, $request);

        return DataTables::eloquent($query)
            ->allowExport()
            ->editColumn('amount', fn (Withdrawal $withdrawal) => number_format((float) $withdrawal->amount, 2))
            ->editColumn('created_at', fn (Withdrawal $withdrawal) => $withdrawal->created_at->format('d M Y H:i'))
            ->addColumn('action', fn (Withdrawal $withdrawal) => view('admin.withdrawals.actions', ['withdrawal' => $withdrawal])->render())
            ->withQuery('total', $this->totalOf('amount'))
            ->toJson();
    }

    public function approve(Withdrawal $withdrawal): JsonResponse
    {
        return $this->decide($withdrawal, ['status' => 'approved'], 'Withdrawal approved.');
    }

    public function reject(Request $request, Withdrawal $withdrawal): JsonResponse
    {
        $request->validate(['reason' => ['required', 'string', 'max:200']]);

        return $this->decide($withdrawal, ['status' => 'rejected', 'reason' => $request->input('reason')], 'Withdrawal rejected.');
    }

    /** Only a pending one can change, so two admins cannot both decide it. */
    private function decide(Withdrawal $withdrawal, array $values, string $message): JsonResponse
    {
        $changed = Withdrawal::query()->whereKey($withdrawal->id)->where('status', 'pending')->update($values);

        return $changed
            ? response()->json(['message' => $message])
            : response()->json(['message' => 'This withdrawal was already decided.'], 422);
    }
}
```

**Buttons of a row**, `resources/views/admin/withdrawals/actions.blade.php`:

```blade
@if ($withdrawal->status === 'pending')
    <button type="button" class="btn btn-sm btn-success btnApprove" data-url="{{ route('admin.withdrawals.approve', $withdrawal) }}">{{ __('Approve') }}</button>
    <button type="button" class="btn btn-sm btn-danger btnReject" data-url="{{ route('admin.withdrawals.reject', $withdrawal) }}">{{ __('Reject') }}</button>
@endif
```

**Page**, `resources/views/admin/withdrawals/index.blade.php`, inside your admin layout:

```blade
<x-admin-tables::filters>
    <x-admin-tables::select name="status" :label="__('Status')" :options="$statuses" selected="pending" />
    <x-admin-tables::number name="amount_from" :label="__('Amount from')" />
    <x-admin-tables::number name="amount_to" :label="__('Amount to')" />
    <x-admin-tables::dates />
</x-admin-tables::filters>

<p>{{ __('Total') }}: <strong id="total"></strong></p>

<table id="tblList" class="table">
    <thead><tr><th>ID</th><th>User</th><th>Amount</th><th>Status</th><th>Created</th><th>Action</th></tr></thead>
</table>

<script type="module">
    const table = $('#tblList').DataTable({
        serverSide: true,
        processing: true,
        ajax: "{{ route('admin.withdrawals.data') }}",
        order: [[0, 'desc']],
        columns: [
            { data: 'id' },
            { data: 'user.name' },
            { data: 'amount' },
            { data: 'status' },
            { data: 'created_at', searchable: false },
            { data: 'action', orderable: false, searchable: false },
        ],
        layout: { topStart: 'buttons' },
        buttons: adminTables.exportMenu(@js(__('Withdrawals'))),
    });

    table.on('draw', () => $('#total').text(table.ajax.json().total));

    table.on('click', '.btnApprove', function () {
        adminTables.rowAction(table, {
            url: this.dataset.url,
            confirm: @js(__('Approve this withdrawal?')),
        });
    });

    table.on('click', '.btnReject', function () {
        adminTables.rowAction(table, {
            url: this.dataset.url,
            confirm: @js(__('Reject this withdrawal?')),
            ask: { name: 'reason', label: @js(__('Reason')), required: true },
        });
    });
</script>
```

The examples below show only what changes from this page.

## Filters

The name of a filter in the page is the name the controller reads from the request. An empty filter is not applied.

### Drop-down

```blade
<x-admin-tables::select name="status" :label="__('Status')" :options="['pending' => 'Pending', 'approved' => 'Approved']" />
```

```php
$this->filterExact($query, $request, ['status']);
```

Open the page on one choice with `selected="pending"`. Leave out the "All" choice with `:all="false"`.

### Drop-down filled from the database

`user` is the name in the page, `user_id` the column:

```blade
<x-admin-tables::select name="user" :label="__('User')" :options="$users" />
```

```php
// index()
return view('admin.withdrawals.index', ['users' => User::orderBy('name')->pluck('name', 'id')]);

// data()
$this->filterExact($query, $request, ['status', 'user' => 'user_id']);
```

### Drop-down that searches

With thousands of users, let the server search while someone types:

```blade
<x-admin-tables::select name="user" :label="__('User')" :search="route('admin.users.options')" />
```

```php
Route::get('admin/users/options', [UserController::class, 'options'])->name('admin.users.options'); // behind the admin sign-in
```

```php
// UserController, with `use FiltersTables;`
public function options(Request $request): JsonResponse
{
    return $this->searchOptions($request, User::query(), ['name', 'email'], fn (User $user) => "$user->name ($user->email)");
}

// data() of the list
$this->filterExact($query, $request, ['user' => 'user_id']);
```

### Tabs

The model needs the list, here `getStatusAll()` ([Lists on the model](../README.md#lists-on-the-model)):

```blade
<x-admin-tables::filters>
    <x-admin-tables::tabs name="status" :model="App\Models\Withdrawal::class" />
    <x-admin-tables::dates />
</x-admin-tables::filters>
```

```php
$query = Withdrawal::query();
$this->filterDates($query, $request);

return DataTables::eloquent($query)->tabs('status')->toJson();
```

Open the page on one tab with `selected="pending"`.

### Amount from and to

```blade
<x-admin-tables::number name="amount_from" :label="__('Amount from')" />
<x-admin-tables::number name="amount_to" :label="__('Amount to')" />
```

```php
$this->filterAmount($query, $request);        // the `amount` column
$this->filterAmount($query, $request, 'fee'); // or another column
```

For more than one number on a page, or a number of a relation, both ends are one tag with a name of its own:

```blade
<x-admin-tables::range name="fee" :label="__('Fee')" />
<x-admin-tables::range name="credit" :label="__('Credit')" />
```

```php
// fee_from and fee_to, credit_from and credit_to. A user without a wallet row counts as 0.
$this->filterRange($query, $request, ['fee', 'credit' => 'user.wallet.balance'], emptyIs: 0);
```

### Dates

One tag gives a period (today, last 7 days, this month, last month), From and To:

```blade
<x-admin-tables::dates />
```

```php
$this->filterDates($query, $request);            // the `created_at` column
$this->filterDates($query, $request, 'paid_at'); // or another column
```

"Today" is the day in the app's `timezone`, in `config/app.php`.

A second pair of dates gets a name. `compact` shows only the period until "Chosen dates" is picked:

```blade
<x-admin-tables::dates name="paid" :label="__('Paid')" compact />
<x-admin-tables::dates name="joined" :label="__('User joined')" compact />
```

```php
$this->filterDates($query, $request, 'paid_at', 'paid');           // paid_from and paid_to
$this->filterDates($query, $request, 'user.created_at', 'joined'); // of a relation
```

### Filters that fold away

```blade
<x-admin-tables::filters>
    <x-admin-tables::select name="status" :label="__('Status')" :options="$statuses" />
    <x-admin-tables::dates />
    <x-slot:more>
        <x-admin-tables::range name="fee" :label="__('Fee')" />
        <x-admin-tables::text name="member" :label="__('Member')" />
    </x-slot:more>
</x-admin-tables::filters>
```

The controller does not change. The button "More filters" counts the ones that are on, and each filter that is on gets a label under the bar.

### Several choices

The admin ticks one or more. With more than 10 choices the menu has a search box:

```blade
<x-admin-tables::select name="status" :label="__('Status')" :options="$statuses" multiple :selected="['pending']" />
```

```php
$this->filterExact($query, $request, ['status']); // the same as for one choice
```

### Part of a text, and yes or no

```blade
<x-admin-tables::text name="member" :label="__('Member')" />
<x-admin-tables::yes-no name="paid" :label="__('Paid')" />
```

```php
$this->filterText($query, $request, ['member' => 'user.name']); // a column of a relation
$this->filterFilled($query, $request, ['paid' => 'paid_at']);   // yes: has a date. For a column with 1 and 0: filterYesNo
```

### A filter of your own

The filter bar sends any name you choose. Read it in the controller yourself, here for a column of the user:

```blade
<x-admin-tables::select name="country" :label="__('Country')" :options="['IN' => 'India', 'SG' => 'Singapore']" />
```

```php
$query->when($request->input('country'), fn ($query, $country) => $query->whereRelation('user', 'country', $country));
```

### A button in the filter bar

```blade
<x-admin-tables::filters>
    <x-admin-tables::dates />
    <x-slot:actions>
        <a class="btn btn-sm btn-primary" href="{{ route('admin.withdrawals.create') }}">{{ __('Add') }}</a>
    </x-slot:actions>
</x-admin-tables::filters>
```

### A link that opens a filtered list

Filters are kept in the page address, so a link can set them, for example from a dashboard:

```blade
<a href="{{ route('admin.withdrawals.index', ['status' => 'approved', 'date_from' => today()->toDateString()]) }}">
    {{ __('Approved since today') }}
</a>
```

For a list whose filters must stay out of the address, use `<x-admin-tables::filters :remember="false">`. Such links then
do not work for it.

## Totals

A total counts every row that the filters and the search leave, on all pages.

```php
return DataTables::eloquent($query)->totals(['amount', 'fee'])->toJson();
```

```blade
<x-admin-tables::total name="amount" :label="__('Total')" />   {{-- above the table --}}
```

```js
{ data: 'fee', footer: adminTables.total('fee') },             // under the column
```

### A total in a place of your own

```php
return DataTables::eloquent($query)
    ->withQuery('total', $this->totalOf('amount'))    // "3,007.50"
    ->withQuery('total_fee', $this->totalOf('fee', 0)) // no decimals: "120"
    ->toJson();
```

```blade
<p>{{ __('Total') }}: <strong id="total"></strong> {{ __('Fees') }}: <strong id="totalFee"></strong></p>
```

```js
table.on('draw', () => {
    const { total, total_fee } = table.ajax.json();
    $('#total').text(total);
    $('#totalFee').text(total_fee);
});
```

## Columns

### Search part of a text

Yajra's own search treats a `%` that an admin types as "anything". `Like::contains()` takes it out:

```php
use Shree\AdminTables\Like;

->filterColumn('note', fn ($query, $keyword) => $query->where('withdrawals.note', 'like', Like::contains($keyword)))
```

```js
{ data: 'note' },
```

### A column of a relation

Load the relation, and name the column with a dot. Searching and sorting work without more code:

```php
$query = Withdrawal::query()->with('user:id,name');
```

```js
{ data: 'user.name' },
```

### A coloured status

HTML is shown as text unless the column is named in `rawColumns`. Name `action` there too, or its buttons turn into text.

```php
->editColumn('status', function (Withdrawal $withdrawal) {
    $colour = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$withdrawal->status] ?? 'secondary';

    return '<span class="badge text-bg-'.$colour.'">'.e(Withdrawal::STATUSES[$withdrawal->status] ?? $withdrawal->status).'</span>';
})
->rawColumns(['status', 'action'])
```

An export gets the words without the HTML.

If the column holds a number and the model has a list for it, such as `getStatusAll()`, write only `->badge('status')`: see
[Lists on the model](../README.md#lists-on-the-model).

### Dates, amounts, images and buttons

See [Ready-made columns](../README.md#ready-made-columns).

### Row numbers

```php
->addIndexColumn()
```

```js
{ data: 'DT_RowIndex', orderable: false, searchable: false },
```

### A column that is not in the database

It cannot be sorted or searched, so say so in the page:

```php
->addColumn('net', fn (Withdrawal $withdrawal) => number_format($withdrawal->amount - $withdrawal->fee, 2))
```

```js
{ data: 'net', orderable: false, searchable: false },
```

## Exports

### Allow them

For one list:

```php
DataTables::eloquent($query)->allowExport()->toJson();
```

Or for every list in the app: run `php artisan vendor:publish --tag=admin-tables-config`, set `'export' => true` in
`config/admin-tables.php`, and keep one list out with `->allowExport(false)`.

### The Export button

```js
layout: { topStart: 'buttons' },
buttons: adminTables.exportMenu('Withdrawals'),                          // Excel, CSV, PDF, Print and Copy
```

```js
buttons: adminTables.exportMenu('Withdrawals', ['excel', 'csv']),        // only these two
```

### Choose the columns

```blade
<thead><tr>
    <th class="no-export"></th>       {{-- a checkbox: never in the file --}}
    <th>User</th>
    <th>Amount</th>
    <th class="export">Reason</th>    {{-- `visible: false` in the page, but in the file --}}
    <th>Action</th>                   {{-- left out by itself --}}
</tr></thead>
```

### Keep a value away from the browser

A file can hold only what the list's JSON holds. Name what may be sent:

```php
->only(['id', 'user.name', 'amount', 'status', 'created_at', 'action'])
```

### Amounts with a currency sign

`$1,234.50` is text to a spreadsheet. With the sign in `config/admin-tables.php`, Excel and CSV get the number 1234.50:

```php
'currency' => '$',
```

### More than 5,000 rows

Only CSV can hold them, and the server makes it without the page's `render` functions. So format such a column in the
controller:

```php
->editColumn('created_at', fn (Withdrawal $withdrawal) => $withdrawal->created_at->format('d M Y H:i'))
```

### Export, Columns and Refresh

```js
buttons: adminTables.buttons('Withdrawals'),
```

## Row actions

`rowAction` asks, sends, shows the answer, and reloads the list on the same page.

### Ask and send

```js
table.on('click', '.btnApprove', function () {
    adminTables.rowAction(table, { url: this.dataset.url, confirm: 'Approve this withdrawal?' });
});
```

### Ask for a text

The text arrives in the request under the `name` you give it:

```js
adminTables.rowAction(table, {
    url: this.dataset.url,
    confirm: 'Reject this withdrawal?',
    ask: { name: 'reason', label: 'Reason', maxlength: 100, required: true },
});
```

### Send more values

One route can then serve several buttons:

```blade
<button type="button" class="btn btn-sm btn-success btnStatus" data-url="{{ route('admin.withdrawals.status', $withdrawal) }}" data-status="approved">{{ __('Approve') }}</button>
```

```js
table.on('click', '.btnStatus', function () {
    adminTables.rowAction(table, {
        url: this.dataset.url,
        data: { status: this.dataset.status },
        confirm: 'Change the status?',
    });
});
```

### Delete

```php
Route::delete('{withdrawal}', [WithdrawalController::class, 'destroy'])->name('destroy');
```

```js
table.on('click', '.btnDelete', function () {
    adminTables.rowAction(table, { url: this.dataset.url, type: 'DELETE', confirm: 'Delete this withdrawal?' });
});
```

### What the controller answers

```php
return response()->json(['message' => 'Withdrawal approved.']);                  // green, with your message
return response()->json(['message' => 'This one was already decided.'], 422);    // red, with your reason
return response()->json(['success' => false, 'message' => 'The bank said no.']); // red, with your reason
$request->validate(['reason' => ['required', 'max:200']]);                       // red, with the rule that failed
```

Any other failure, such as 403 or 500, shows "Something went wrong. Please try again." without technical details.

## Actions for many rows

Tick boxes in the list, and a bar with Approve and Reject while something is ticked. This is the whole change to
[the complete page](#a-complete-page).

**Route**, beside the others:

```php
Route::post('bulk', [WithdrawalController::class, 'bulk'])->name('bulk');
```

**Controller.** Add `use Shree\AdminTables\RunsBulkActions;` above the class and `use RunsBulkActions;` in it:

```php
// data(): a tick box for the rows that may still change
->selectable(fn (Withdrawal $withdrawal) => $withdrawal->status === 'pending')
```

```php
public function bulk(Request $request): JsonResponse
{
    $request->validate(['reason' => ['required_if:action,reject', 'nullable', 'string', 'max:200']]);

    $decide = fn (array $values) => function (Withdrawal $withdrawal) use ($values) {
        if ($withdrawal->status !== 'pending') {
            $this->refuse('Already decided');
        }

        return $withdrawal->forceFill($values)->save(); // false, when nothing was saved, refuses the row
    };

    $actions = ['reject' => $decide(['status' => 'rejected', 'reason' => $request->input('reason')])];

    // Both actions use this one route, so ask here who may approve.
    if ($request->user()->can('approve-withdrawals')) {
        $actions['approve'] = $decide(['status' => 'approved']);
    }

    return $this->runBulk($request, Withdrawal::query(), $actions, name: fn (Withdrawal $withdrawal) => 'Withdrawal '.$withdrawal->id);
}
```

**Page.** The tick boxes are the second column, in the heading and in the list:

```blade
<thead><tr><th>ID</th><th data-table-select></th><th>User</th><th>Amount</th><th>Status</th><th>Created</th><th>Action</th></tr></thead>
```

```js
columns: [
    { data: 'id' },
    { data: 'select', orderable: false, searchable: false },
    { data: 'user.name' },
```

```js
adminTables.bulkActions(table, {
    url: @js(route('admin.withdrawals.bulk')),
    actions: [
        { name: 'approve', label: 'Approve', className: 'btn-success', confirm: 'Approve :count withdrawals?' },
        { name: 'reject', label: 'Reject', className: 'btn-danger', confirm: 'Reject :count withdrawals?',
          ask: { name: 'reason', label: 'Reason', required: true } },
    ],
});
```

If one of the rows was already decided, nothing changes and the admin reads: "Nothing was changed. Withdrawal 12: Already
decided." The ticks stay, to take that one out and try again.

A row's own button can use the same code, so that one row is locked too:

```js
adminTables.rowAction(table, { url: @js(route('admin.withdrawals.bulk')), data: { ids: [this.dataset.id], action: 'approve' }, confirm: 'Approve this withdrawal?' });
```

Read [what stays with your app](../README.md#actions-for-many-rows) before you use this for money.

## The order of the rows

Banners with a number column `position`. Do the [install steps](../README.md#the-order-of-the-rows) of the extension first.

```php
Route::get('admin/banners/data', [BannerController::class, 'data'])->name('admin.banners.data');
Route::post('admin/banners/reorder', [BannerController::class, 'reorder'])->name('admin.banners.reorder'); // both behind the admin sign-in
```

```php
class BannerController
{
    use ReordersRows;

    public function data(): JsonResponse
    {
        return DataTables::eloquent(Banner::query())->reorderable()->toJson();
    }

    public function reorder(Request $request): JsonResponse
    {
        return $this->runReorder($request, Banner::query(), 'position');
    }
}
```

```blade
<table id="tblList" class="table"><thead><tr><th>ID</th><th></th><th>Title</th><th>Position</th></tr></thead></table>

<script type="module">
    const table = $('#tblList').DataTable({
        serverSide: true,
        ajax: "{{ route('admin.banners.data') }}",
        columns: [
            { data: 'id' },
            { data: 'reorder', orderable: false, searchable: false },
            { data: 'title' },
            { data: 'position', orderable: true },
        ],
        order: [[3, 'asc']],
    });
    adminTables.reorder(table, { url: @js(route('admin.banners.reorder')), column: 'position' });
</script>
```

The images of one product have an order of their own, so give only those:

```php
return $this->runReorder($request, $product->images()->getQuery(), 'position');
```

A new banner goes last with `Banner::max('position') + 1`.

To write the change in a log, in the same transaction:

```php
return DB::transaction(function () use ($request) {
    $answer = $this->runReorder($request, Banner::query(), 'position');
    if ($answer->isOk()) {
        AuditLog::create(['text' => 'Changed the order of the banners']);
    }

    return $answer;
});
```

## Other kinds of lists

### Two lists on one page

Give each filter bar the id of its own table:

```blade
<x-admin-tables::filters table="#tblPending">
    <x-admin-tables::dates />
</x-admin-tables::filters>
<table id="tblPending" class="table"><thead><tr><th>ID</th><th>Amount</th></tr></thead></table>

<x-admin-tables::filters table="#tblApproved">
    <x-admin-tables::dates />
</x-admin-tables::filters>
<table id="tblApproved" class="table"><thead><tr><th>ID</th><th>Amount</th></tr></thead></table>

<script type="module">
    const columns = [{ data: 'id' }, { data: 'amount' }];
    $('#tblPending').DataTable({ serverSide: true, ajax: "{{ route('admin.withdrawals.data', ['status' => 'pending']) }}", columns });
    $('#tblApproved').DataTable({ serverSide: true, ajax: "{{ route('admin.withdrawals.data', ['status' => 'approved']) }}", columns });
</script>
```

### The list of one user

```php
Route::get('admin/users/{user}/withdrawals', [UserWithdrawalController::class, 'data'])->name('admin.users.withdrawals');
```

```php
public function data(Request $request, User $user): JsonResponse
{
    $query = Withdrawal::query()->whereBelongsTo($user); // not $user->withdrawals(): the filters take a query
    $this->filterDates($query, $request);

    return DataTables::eloquent($query)->toJson();
}
```

```js
ajax: "{{ route('admin.users.withdrawals', $user) }}",
```

### One row per user

`totalOf()` refuses a query with `groupBy`. Put the grouped query inside another one, under the table's own name:

```php
$perUser = Withdrawal::query()
    ->selectRaw('user_id, count(*) as times, sum(amount) as amount')
    ->groupBy('user_id');
$this->filterDates($perUser, $request);

$query = Withdrawal::query()->fromSub($perUser, 'withdrawals')->select('withdrawals.*')->with('user:id,name');

return DataTables::eloquent($query)
    ->withQuery('total', $this->totalOf('amount'))
    ->toJson();
```

```js
columns: [
    { data: 'user.name' },
    { data: 'times' },
    { data: 'amount' },
],
```

## Languages

Add the words to the language file of your app, here `lang/hi.json`:

```json
{
    "Reset": "रीसेट",
    "All": "सभी",
    "Period": "अवधि",
    "Today": "आज",
    "Export": "निर्यात",
    "Confirm": "पुष्टि करें",
    "Cancel": "रद्द करें"
}
```

The other words are in [dates.blade.php](../resources/views/components/dates.blade.php) and
[texts.blade.php](../resources/views/components/texts.blade.php).

## Tests

This test opens, searches and sorts every list in `resources/views/admin`, and checks one filter:

```php
<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Shree\AdminTables\Testing\AsksAdminTables;
use Tests\TestCase;

class AdminTablesTest extends TestCase
{
    use AsksAdminTables;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $this->actingAs($user);
        Withdrawal::forceCreate(['user_id' => $user->id, 'amount' => 50, 'status' => 'pending']);
        Withdrawal::forceCreate(['user_id' => $user->id, 'amount' => 70, 'status' => 'approved']);
    }

    public function test_every_list_answers(): void
    {
        $this->assertSame([], $this->assertAdminTablesAnswer());
    }

    public function test_the_status_filter(): void
    {
        $this->askTable('admin.withdrawals.data', ['status' => 'approved'], sortBy: 'amount')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('total', '70.00');
    }
}
```

The test reads the columns out of the page, and passes over a list that it cannot read. It reads a list when:

- the page calls `.DataTable({`, not `new DataTable(`
- `ajax` has `route('...')` with the name of a GET route
- `columns: [` has each column on a line of its own, and the closing `]` on a new line, as in [A complete page](#a-complete-page)

To be sure that a list is read, ask it by name with `askTable`, which fails if it is not found. A route that needs a value,
such as a user's id, is returned by `assertAdminTablesAnswer()` as not asked. Ask it yourself:

```php
$this->askTable('admin.users.withdrawals', ['user' => $user->id])->assertOk();
```
