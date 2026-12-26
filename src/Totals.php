<?php

namespace Shree\AdminTables;

use Illuminate\Contracts\Database\Eloquent\Builder;
use LogicException;

/** Adds up columns over every row a query leaves, on all pages. The database does the sum. */
final class Totals
{
    /**
     * One query for all columns together.
     *
     * @param  array<int, string>  $columns
     * @return array<string, mixed> each column's sum as the database gives it, or null without rows
     */
    public static function of(Builder $query, array $columns): array
    {
        $base = $query->getQuery();
        if ($base->groups || $base->unions || $base->havings) {
            throw new LogicException('A grouped query cannot be totalled. Total it over a subquery.');
        }

        // Yajra hands over the query with its page still on it: with an offset left in, totals are 0 from page 2.
        $rows = $query->toBase()
            ->cloneWithout(['columns', 'orders', 'limit', 'offset'])
            ->cloneWithoutBindings(['select', 'order']);
        $model = $query->getModel();
        $amounts = array_map(fn (string $column) => $query->qualifyColumn($column), $columns);
        $own = array_filter($amounts, fn (string $amount) => str_starts_with($amount, $model->getTable().'.'));

        // Sorting by a to-many relation joins it and repeats rows: each row's amount counts once.
        // But distinct columns without the key are rows of their own, so what is listed is what is added up.
        $key = ['*', $model->getTable().'.*', $model->getKeyName(), $model->getQualifiedKeyName()];
        if ($base->distinct && $base->columns && array_intersect($key, array_filter($base->columns, is_string(...))) === []) {
            $listed = $query->toBase()->cloneWithout(['orders', 'limit', 'offset'])->cloneWithoutBindings(['order']);
            $rows = $model->newQueryWithoutScopes()->toBase()->fromSub($listed, $model->getTable());
        } elseif ((! empty($rows->joins) || $rows->distinct) && count($own) === count($amounts)) {
            $rows = $model->newQueryWithoutScopes()->toBase()
                ->whereIn($model->getQualifiedKeyName(), $rows->select($model->getQualifiedKeyName()));
        }

        foreach ($amounts as $i => $amount) {
            $rows->selectRaw('sum('.$rows->getGrammar()->wrap($amount).') as total_'.$i);
        }

        return array_combine($columns, array_values((array) $rows->first()));
    }

    /** 1,234.50. A sum the database gives as text is rounded as text: a float keeps about 15 digits. */
    public static function format(mixed $sum, int $decimals): string
    {
        if (! is_string($sum) || ! preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $sum, $part)) {
            return number_format((float) $sum, $decimals);
        }

        $rest = $part[3] ?? '';
        $digits = $part[2].str_pad(substr($rest, 0, $decimals), $decimals, '0');
        if (($rest[$decimals] ?? '0') >= '5') {
            $digits = str_increment($digits);
        }

        $whole = ltrim($decimals > 0 ? substr($digits, 0, -$decimals) : $digits, '0');
        $whole = preg_replace('/\B(?=(\d{3})+$)/', ',', $whole === '' ? '0' : $whole);
        $sign = trim($digits, '0') === '' ? '' : $part[1];

        return $sign.$whole.($decimals > 0 ? '.'.substr($digits, -$decimals) : '');
    }
}
