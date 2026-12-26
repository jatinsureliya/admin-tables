{{--
    One drop-down for <x-admin-tables::filters>. `name` is the request parameter. The choices come from the model:
    name="status" :model="Order::class" reads Order::getStatusAll(), and `list` names another list. Or give `options`,
    as value => label. `selected` is the choice the page opens on. Labels are shown as given: translate them before
    passing them in. Without `label`, "pay_method" becomes __('Pay Method').

    With `multiple` it is a menu with tick boxes, and `selected` can be a list. The list reloads when the menu closes. With
    more than 10 choices the menu has a search box.
--}}
@aware(['table' => '#tblList'])
@props(['name', 'label' => null, 'options' => null, 'model' => null, 'list' => null, 'selected' => null, 'all' => true, 'multiple' => false])

@php
    // __('Status') is a whole file where the app has lang/en/status.php.
    $label ??= is_string($words = __(Str::headline($name))) ? $words : Str::headline($name);
    $options ??= $model === null
        ? throw new LogicException("Give the select \"$name\" a :model or :options.")
        : Shree\AdminTables\Lists::names($model, $list ?? $name);
    $opensOn = array_map('strval', Arr::wrap($selected instanceof Illuminate\Contracts\Support\Arrayable ? $selected->toArray() : $selected));
@endphp
@php($id = 'filter_'.$name.($table === '#tblList' ? '' : '_'.ltrim($table, '#.')))

@if ($multiple)
    <div class="input-group input-group-sm w-auto" data-table-choices>
        <label class="input-group-text" for="{{ $id }}">{{ $label }}</label>
        <button type="button" class="form-select form-select-sm text-start" style="width: auto; max-width: 16rem" id="{{ $id }}" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" data-choices-button></button>
        <div class="dropdown-menu p-2" style="max-height: 20rem; overflow-y: auto">
            @if (count($options) > 10)
                <input type="search" class="form-control form-control-sm mb-2" placeholder="{{ is_string($word = __('Search')) ? $word : 'Search' }}" aria-label="{{ is_string($word = __('Search')) ? $word : 'Search' }}" data-choices-search />
            @endif
            @foreach ($options as $value => $text)
                <label class="d-flex align-items-center gap-2 px-1 py-1 text-nowrap" data-choices-row>
                    <input type="checkbox" class="form-check-input m-0" value="{{ $value }}" data-choice />
                    <span>{{ $text }}</span>
                </label>
            @endforeach
        </div>
        <select multiple hidden data-table-filter="{{ $name }}" aria-label="{{ $label }}" data-all="{{ __('All') }}" data-chosen="{{ __(':count chosen') }}">
            @foreach ($options as $value => $text)
                <option value="{{ $value }}" @selected(in_array((string) $value, $opensOn, true))>{{ $text }}</option>
            @endforeach
        </select>
    </div>
@else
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
@endif
