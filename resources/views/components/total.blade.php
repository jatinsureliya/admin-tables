{{--
    A total of all filtered rows, from ->totals(['amount']) in the controller, or a value sent with ->withQuery(). With a
    `label` it is a small box for above the table, without one only the number. `table` names another table.
--}}
@props(['name', 'label' => null, 'table' => '#tblList'])

@if ($label === null)
    <span {{ $attributes }} data-table-total="{{ $name }}" data-table="{{ $table }}"></span>
@else
    <div {{ $attributes->class(['d-inline-flex align-items-baseline gap-2 border rounded px-3 py-2 me-2 mb-3']) }}>
        <span class="text-body-secondary small">{{ $label }}</span>
        <strong data-table-total="{{ $name }}" data-table="{{ $table }}">-</strong>
    </div>
@endif
