{{-- Period, From and To for <x-admin-tables::filters>, sent as date_from and date_to. Either date may be empty. --}}
@aware(['table' => '#tblList'])

@php
    // A second bar on the page needs ids of its own.
    $suffix = $table === '#tblList' ? '' : '_'.ltrim($table, '#.');
    $day = fn ($date) => $date->toDateString();
    $periods = [
        [__('Today'), $day(now()), $day(now())],
        [__('Last 7 days'), $day(now()->subDays(6)), $day(now())],
        [__('This month'), $day(now()->startOfMonth()), $day(now())],
        [__('Last month'), $day(now()->subMonthNoOverflow()->startOfMonth()), $day(now()->subMonthNoOverflow()->endOfMonth())],
    ];
@endphp

<div class="input-group input-group-sm w-auto">
    <label class="input-group-text" for="filter_period{{ $suffix }}">{{ __('Period') }}</label>
    <select class="form-select form-select-sm" id="filter_period{{ $suffix }}" data-filter-period>
        <option value="" data-from="" data-to="">{{ __('Any date') }}</option>
        @foreach ($periods as $i => [$label, $from, $to])
            <option value="{{ $i }}" data-from="{{ $from }}" data-to="{{ $to }}">{{ $label }}</option>
        @endforeach
        <option value="custom" hidden>{{ __('Chosen dates') }}</option>
    </select>
</div>
<div class="input-group input-group-sm w-auto">
    <label class="input-group-text" for="date_from{{ $suffix }}">{{ __('From') }}</label>
    <input type="date" class="form-control form-control-sm" id="date_from{{ $suffix }}" data-table-filter="date_from" max="9999-12-31" />
</div>
<div class="input-group input-group-sm w-auto">
    <label class="input-group-text" for="date_to{{ $suffix }}">{{ __('To') }}</label>
    <input type="date" class="form-control form-control-sm" id="date_to{{ $suffix }}" data-table-filter="date_to" max="9999-12-31" />
</div>
<span class="text-danger small" role="alert" data-dates-note hidden>{{ __('The From date must be before the To date.') }}</span>
