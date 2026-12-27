{{--
    Filter bar for a server-side table. Put <x-admin-tables::select>, <x-admin-tables::number> and
    <x-admin-tables::dates> in the slot. Every value is sent with the table's requests, a change reloads the table,
    and Reset puts everything back to how the page opened. Filters are kept in the page address, unless :remember="false".
    With several tables on a page, give each bar its own `table`. The page's own buttons, such as Add, go in the
    "actions" slot.

    Filters in the "more" slot fold away behind a button that says how many of them are on. Such a bar also shows a label
    for each filter that is on.

    With `saved` an admin can save the filters under a name, in this browser: :saved="auth('admin')->id()". The value keeps two
    admins on one computer apart. When it is empty, there is no such button.
--}}
@props(['table' => '#tblList', 'remember' => true, 'saved' => null])

<div
    {{ $attributes->class(['admin-table-filters d-flex flex-wrap align-items-center gap-2 mb-3']) }}
    data-table="{{ $table }}"
    data-remember="{{ $remember ? '1' : '0' }}"
>
    {{ $slot }}
    @php($folds = isset($more) && $more->hasActualContent())
    @if ($folds)
        @php($fold = 'filters_more'.($table === '#tblList' ? '' : '_'.ltrim($table, '#.')))
        <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="collapse" data-bs-target="#{{ $fold }}" aria-expanded="false" aria-controls="{{ $fold }}" data-filters-more>
            {{ __('More filters') }} <span data-filters-count></span>
        </button>
    @endif
    <button type="button" class="btn btn-sm btn-secondary" data-filters-reset>{{ __('Reset') }}</button>
    @if (! blank($saved) && $saved !== false)
        @php($word = is_string($word = __('Saved')) ? $word : 'Saved')
        {{-- One list is one route and one table: a route with a member's id in it is one list, not one for each member. --}}
        <div class="dropdown" data-filters-saved="{{ $saved }}.{{ request()->route()?->getName() ?? request()->path() }}.{{ $table }}">
            <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">{{ $word }}</button>
            <div class="dropdown-menu" style="max-width: 20rem; max-height: 24rem; overflow-y: auto" data-saved-menu></div>
        </div>
    @endif
    @isset($actions)
        <div class="ms-auto">{{ $actions }}</div>
    @endisset
    @if ($folds)
        {{-- Two elements: d-flex on the folding one would keep it open. --}}
        <div class="collapse w-100" id="{{ $fold }}" data-filters-fold>
            <div class="d-flex flex-wrap align-items-center gap-2">{{ $more }}</div>
        </div>
        <div class="w-100" data-filters-labels hidden></div>
    @endif
</div>
