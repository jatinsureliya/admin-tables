{{-- One number box for <x-admin-tables::filters>. It applies on Enter or when left. --}}
@aware(['table' => '#tblList'])
@props(['name', 'label'])

@php($id = 'filter_'.$name.($table === '#tblList' ? '' : '_'.ltrim($table, '#.')))

<div class="input-group input-group-sm w-auto">
    <label class="input-group-text" for="{{ $id }}">{{ $label }}</label>
    <input type="number" step="any" class="form-control form-control-sm" style="max-width: 7rem" id="{{ $id }}" data-table-filter="{{ $name }}" />
</div>
