{{--
    Period, From and To for <x-admin-tables::filters>, sent as date_from and date_to. Either date may be empty. For more
    dates on one page, give the others a name: name="paid" sends paid_from and paid_to, for filterDates(..., 'paid_at', 'paid').
    With `compact`, From and To only show after "Chosen dates".
--}}
@aware(['table' => '#tblList'])
@props(['name' => 'date', 'label' => null, 'compact' => false])

@php
    // A second bar on the page needs ids of its own.
    $suffix = $table === '#tblList' ? '' : '_'.ltrim($table, '#.');
    $words = $name === 'date' ? 'Period' : Str::headline($name);
    $label ??= is_string(__($words)) ? __($words) : $words;
    [$periodId, $fromId, $toId] = $name === 'date'
        ? ['filter_period'.$suffix, 'date_from'.$suffix, 'date_to'.$suffix]
        : ["filter_{$name}_period$suffix", "filter_{$name}_from$suffix", "filter_{$name}_to$suffix"];
    $day = fn ($date) => $date->toDateString();
    $periods = [
        ['today', __('Today'), $day(now()), $day(now())],
        ['last_7_days', __('Last 7 days'), $day(now()->subDays(6)), $day(now())],
        ['this_month', __('This month'), $day(now()->startOfMonth()), $day(now())],
        ['last_month', __('Last month'), $day(now()->subMonthNoOverflow()->startOfMonth()), $day(now()->subMonthNoOverflow()->endOfMonth())],
    ];
@endphp

<div style="display: contents" data-filter-range="{{ $name }}" data-filter-label="{{ $label }}" @if ($compact) data-compact @endif>
    <div class="input-group input-group-sm w-auto">
        <label class="input-group-text" for="{{ $periodId }}">{{ $label }}</label>
        <select class="form-select form-select-sm" id="{{ $periodId }}" data-filter-period>
            <option value="" data-from="" data-to="">{{ __('Any date') }}</option>
            @foreach ($periods as $i => [$key, $period, $from, $to])
                <option value="{{ $i }}" data-period="{{ $key }}" data-from="{{ $from }}" data-to="{{ $to }}">{{ $period }}</option>
            @endforeach
            <option value="custom" @if (! $compact) hidden @endif>{{ __('Chosen dates') }}</option>
        </select>
    </div>
    @foreach ([['from', $fromId, __('From')], ['to', $toId, __('To')]] as [$end, $id, $word])
        <div @class(['input-group input-group-sm w-auto', 'd-none' => $compact]) data-range-box>
            <label class="input-group-text" for="{{ $id }}">{{ $word }}</label>
            <input type="date" class="form-control form-control-sm" id="{{ $id }}" data-table-filter="{{ $name }}_{{ $end }}" max="9999-12-31" @if ($name !== 'date') aria-label="{{ $label }}: {{ $word }}" @endif />
        </div>
    @endforeach
    <span class="text-danger small" role="alert" data-dates-note hidden>{{ __('The From date must be before the To date.') }}</span>
</div>
