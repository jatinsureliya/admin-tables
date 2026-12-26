<?php

namespace Shree\AdminTables;

/** For models with lists such as getStatusAll(). */
trait HasLists
{
    /**
     * The list's row for this model's own value, so each getStatus() is one line:
     *
     * public function getStatus() { return $this->listed('status'); }
     *
     * A value that is not in the list gives '-' in red.
     *
     * @param  string|null  $list  when the list has another name than the column: listed('description_id', 'type')
     * @return array<string, mixed>
     */
    public function listed(string $column, ?string $list = null): array
    {
        return Lists::find(static::class, $list ?? $column, $this->getAttribute($column)) ?? Lists::UNKNOWN;
    }
}
