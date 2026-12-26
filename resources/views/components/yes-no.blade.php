{{-- All, Yes or No for <x-admin-tables::filters>, sent as 1 or 0. filterYesNo() or filterFilled() reads it. --}}
@props(['name', 'label' => null, 'selected' => null])

<x-admin-tables::select :name="$name" :label="$label" :selected="is_bool($selected) ? (int) $selected : $selected" :options="[1 => __('Yes'), 0 => __('No')]" />
