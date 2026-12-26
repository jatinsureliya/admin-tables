<?php

namespace Shree\AdminTables;

use BackedEnum;
use Illuminate\Support\Str;
use LogicException;

/**
 * The lists our models keep for their number columns: Order::getStatusAll() for `status`, getPayMethodAll() for
 * `pay_method`. Each row has an `id`, a `name` and the `class` that colours its badge.
 */
final class Lists
{
    /** What a badge shows for a value that is not in the list. */
    public const UNKNOWN = ['name' => '-', 'class' => 'danger'];

    /**
     * @param  class-string  $model
     * @return array<int|string, array<string, mixed>> the rows by their id
     */
    public static function rows(string $model, string $list): array
    {
        $method = 'get'.Str::studly($list).'All';

        if (! method_exists($model, $method)) {
            throw new LogicException("$model has no static method $method(). Add it, or name another list.");
        }

        $rows = [];
        foreach ($model::$method() as $row) {
            $rows[self::key($row['id'])] = $row;
        }

        return $rows;
    }

    /**
     * For a drop-down: id => name.
     *
     * @param  class-string  $model
     * @return array<int|string, string>
     */
    public static function names(string $model, string $list): array
    {
        return array_map(fn (array $row) => $row['name'], self::rows($model, $list));
    }

    /**
     * @param  class-string  $model
     * @return array<string, mixed>|null
     */
    public static function find(string $model, string $list, mixed $value): ?array
    {
        return self::rows($model, $list)[self::key($value)] ?? null;
    }

    /** A column can hold 1, '1' or true for the same row. An empty column is not 0. */
    public static function key(mixed $value): string
    {
        return match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            is_bool($value) => $value ? '1' : '0',
            default => (string) $value,
        };
    }
}
