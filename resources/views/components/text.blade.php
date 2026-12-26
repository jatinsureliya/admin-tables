{{-- One text box for <x-admin-tables::filters>, read by filterText(). It applies on Enter or when left. --}}
@aware(['table' => '#tblList'])
@props(['name', 'label' => null])

@php($id = 'filter_'.$name.($table === '#tblList' ? '' : '_'.ltrim($table, '#.')))
@php($label ??= is_string($words = __(Str::headline($name))) ? $words : Str::headline($name))

<div class="input-group input-group-sm w-auto">
    <label class="input-group-text" for="{{ $id }}">{{ $label }}</label>
    <input type="text" maxlength="100" class="form-control form-control-sm" style="max-width: 12rem" id="{{ $id }}" data-table-filter="{{ $name }}" />
</div>
