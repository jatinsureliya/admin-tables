{{--
    One drop-down for <x-admin-tables::filters>. `name` is the request parameter, `options` is value => label.
    `selected` is the choice the page opens on. Labels are shown as given: translate them before passing them in.
--}}
@aware(['table' => '#tblList'])
@props(['name', 'label', 'options', 'selected' => null, 'all' => true])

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
