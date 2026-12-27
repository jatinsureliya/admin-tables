{{--
    One drop-down for <x-admin-tables::filters>. `name` is the request parameter. The choices come from the model:
    name="status" :model="Order::class" reads Order::getStatusAll(), and `list` names another list. Or give `options`,
    as value => label. `selected` is the choice the page opens on. Labels are shown as given: translate them before
    passing them in. Without `label`, "pay_method" becomes __('Pay Method').

    With `multiple` it is a menu with tick boxes, and `selected` can be a list. The list reloads when the menu closes. With
    more than 10 choices the menu has a search box.

    With `search`, the address of a route that answers with searchOptions(), it asks the server for choices while someone types.
--}}
@aware(['table' => '#tblList'])
@props(['name', 'label' => null, 'options' => null, 'model' => null, 'list' => null, 'selected' => null, 'all' => true, 'multiple' => false, 'search' => null])

@php
    // __('Status') is a whole file where the app has lang/en/status.php.
    $label ??= is_string($words = __(Str::headline($name))) ? $words : Str::headline($name);
    if ($search !== null && $multiple) {
        throw new LogicException("The select \"$name\" cannot have both :search and multiple.");
    }
    $options ??= $search !== null ? [] : ($model === null
        ? throw new LogicException("Give the select \"$name\" a :model or :options.")
        : Shree\AdminTables\Lists::names($model, $list ?? $name));
    $opensOn = array_map('strval', Arr::wrap($selected instanceof Illuminate\Contracts\Support\Arrayable ? $selected->toArray() : $selected));
    if ($search !== null) {
        $opensOn = array_filter($opensOn, fn ($value) => $value !== '');
    }
@endphp
@php($id = 'filter_'.$name.($table === '#tblList' ? '' : '_'.ltrim($table, '#.')))

@if ($search !== null)
    <div class="input-group input-group-sm w-auto" data-table-search="{{ $search }}" @if ($all) data-all @endif>
        <label class="input-group-text" for="{{ $id }}">{{ $label }}</label>
        <input type="text" class="form-select form-select-sm" style="max-width: 12rem" id="{{ $id }}" maxlength="100" autocomplete="off" @if ($all) placeholder="{{ __('All') }}" @endif
            role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $id }}_list" />
        <div class="dropdown-menu py-1" style="top: 100%; min-width: 100%; max-width: 20rem; max-height: 20rem; overflow-y: auto" data-search-menu>
            <ul class="list-unstyled mb-0" id="{{ $id }}_list" role="listbox" aria-label="{{ $label }}"></ul>
            <div class="px-3 py-1 small text-body-secondary" role="status"></div>
        </div>
        <select hidden data-table-filter="{{ $name }}" aria-label="{{ $label }}" data-any-value>
            @if ($all || $opensOn === [])
                <option value="">{{ __('All') }}</option>
            @endif
            @foreach ($opensOn as $value)
                <option value="{{ $value }}" selected>#{{ $value }}</option>
            @endforeach
        </select>
    </div>
@elseif ($multiple)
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
