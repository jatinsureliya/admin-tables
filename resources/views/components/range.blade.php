{{--
    A number from and to for <x-admin-tables::filters>, read by filterRange(). name="credit" sends credit_from and credit_to.
    Either may be empty. It applies on Enter or when left.
--}}
@aware(['table' => '#tblList'])
@props(['name', 'label' => null])

@php
    $suffix = $table === '#tblList' ? '' : '_'.ltrim($table, '#.');
    $label ??= is_string($words = __(Str::headline($name))) ? $words : Str::headline($name);
@endphp

<div style="display: contents" data-filter-range="{{ $name }}" data-filter-label="{{ $label }}">
    <div class="input-group input-group-sm w-auto">
        <span class="input-group-text">{{ $label }}</span>
        @foreach (['from' => __('From'), 'to' => __('To')] as $end => $word)
            <input type="number" step="any" class="form-control form-control-sm" style="max-width: 7rem" id="filter_{{ $name }}_{{ $end }}{{ $suffix }}" data-table-filter="{{ $name }}_{{ $end }}" placeholder="{{ $word }}" aria-label="{{ $label }}: {{ $word }}" />
        @endforeach
    </div>
    <span class="text-danger small" role="alert" data-dates-note hidden>{{ __('From must not be more than To.') }}</span>
</div>
