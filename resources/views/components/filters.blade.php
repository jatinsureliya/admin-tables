{{--
    Filter bar for a server-side table. Put <x-admin-tables::select>, <x-admin-tables::number> and
    <x-admin-tables::dates> in the slot. Every value is sent with the table's requests, a change reloads the table,
    and Reset puts everything back to how the page opened. Filters are kept in the page address, unless :remember="false".
    With several tables on a page, give each bar its own `table`. The page's own buttons, such as Add, go in the
    "actions" slot.
--}}
@props(['table' => '#tblList', 'remember' => true])

<div
    {{ $attributes->class(['admin-table-filters d-flex flex-wrap align-items-center gap-2 mb-3']) }}
    data-table="{{ $table }}"
    data-remember="{{ $remember ? '1' : '0' }}"
>
    {{ $slot }}
    <button type="button" class="btn btn-sm btn-secondary" data-filters-reset>{{ __('Reset') }}</button>
    @isset($actions)
        <div class="ms-auto">{{ $actions }}</div>
    @endisset
</div>
