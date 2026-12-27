{{--
    The values of one list of the model as buttons in <x-admin-tables::filters>, each with its number of rows:
    <x-admin-tables::tabs name="status" :model="Order::class" /> reads Order::getStatusAll(), and `list` names another list.
    The controller needs ->tabs('status') on the table, in the place of filterLists(). `selected` is the tab the page opens
    on. Without "All", :all="false", that is the first one.
--}}
@aware(['table' => '#tblList'])
@props(['name', 'model', 'list' => null, 'label' => null, 'selected' => null, 'all' => true])

@php
    $label ??= is_string($words = __(Str::headline($name))) ? $words : Str::headline($name);
    $options = ($all ? ['' => __('All')] : []) + Shree\AdminTables\Lists::names($model, $list ?? $name);
    $opensOn = (string) ($selected ?? array_key_first($options));
@endphp

<div {{ $attributes->class(['d-flex gap-1 w-100 pb-1']) }} style="overflow-x: auto" role="group" aria-label="{{ $label }}" data-table-tabs>
    @foreach ($options as $value => $text)
        <button type="button" @class(['btn btn-sm btn-outline-secondary text-nowrap', 'active' => (string) $value === $opensOn]) aria-pressed="{{ (string) $value === $opensOn ? 'true' : 'false' }}" data-tab="{{ $value }}">{{ $text }} <span class="badge text-bg-light" data-tab-count></span></button>
    @endforeach
    <select hidden data-table-filter="{{ $name }}" aria-label="{{ $label }}">
        @foreach ($options as $value => $text)
            <option value="{{ $value }}" @selected((string) $value === $opensOn)>{{ $text }}</option>
        @endforeach
    </select>
</div>
