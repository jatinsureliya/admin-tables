{{--
    One drop-down for <x-admin-tables::filters>. `name` is the request parameter. The choices come from the model:
    name="status" :model="Order::class" reads Order::getStatusAll(), and `list` names another list. Or give `options`,
    as value => label. `selected` is the choice the page opens on. Labels are shown as given: translate them before
    passing them in. Without `label`, "pay_method" becomes __('Pay Method').
--}}
@aware(['table' => '#tblList'])
@props(['name', 'label' => null, 'options' => null, 'model' => null, 'list' => null, 'selected' => null, 'all' => true])

@php
    // __('Status') is a whole file where the app has lang/en/status.php.
    $label ??= is_string($words = __(Str::headline($name))) ? $words : Str::headline($name);
    $options ??= $model === null
        ? throw new LogicException("Give the select \"$name\" a :model or :options.")
        : Shree\AdminTables\Lists::names($model, $list ?? $name);
@endphp
@php($id = 'filter_'.$name.($table === '#tblList' ? '' : '_'.ltrim($table, '#.')))

<div class="input-group input-group-sm w-auto">
    <label class="input-group-text" for="{{ $id }}">{{ $label }}</label>
    <select class="form-select form-select-sm" id="{{ $id }}" data-table-filter="{{ $name }}">
        @if ($all)
            <option value="">{{ __('All') }}</option>
        @endif
        @foreach ($options as $value => $text)
            <option value="{{ $value }}" @selected($selected !== null && (string) $selected === (string) $value)>{{ $text }}</option>
        @endforeach
    </select>
</div>
