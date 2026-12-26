<?php

namespace Shree\AdminTables;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Filters and totals for table controllers. An empty or unreadable value is not applied; "0" is a real value.
 * Columns get their table's name, because sorting by a relation joins a table with the same column names.
 */
trait FiltersTables
{
    /**
     * Exact matches: ['status', 'group' => 'group_id'] reads `status` and `group` from the request.
     *
     * @param  array<int|string, string>  $columns
     */
    protected function filterExact(Builder $query, Request $request, array $columns): Builder
    {
        foreach ($columns as $name => $column) {
            $value = $request->input(is_int($name) ? $column : $name);

            if (is_scalar($value) && (string) $value !== '') {
                $query->where($query->qualifyColumn($column), $value);
            }
        }

        return $query;
    }

    /**
     * Exact matches on columns that have a list on the model. ['status', 'type' => 'description_id'] reads `status`, which
     * must be in getStatusAll(), and `type`, which must be in getTypeAll(). When the request has another name than the list,
     * give both: ['how' => ['description_id', 'type']]. A value that is not in the list gives no rows: MySQL would read "abc"
     * as 0 and give the rows of that status.
     *
     * @param  array<int|string, string|array{string, string}>  $columns
     */
    protected function filterLists(Builder $query, Request $request, array $columns): Builder
    {
        foreach ($columns as $name => $column) {
            $name = is_int($name) ? $column : $name;
            [$column, $list] = is_array($column) ? $column : [$column, $name];
            // Read even when nobody filters, so a list that does not exist shows at once.
            $rows = Lists::rows($query->getModel()::class, $list);
            $value = $request->input($name);

            if (is_scalar($value) && (string) $value !== '') {
                $row = $rows[Lists::key($value)] ?? null;
                $query->whereIn($query->qualifyColumn($column), $row === null ? [] : [$row['id']]);
            }
        }

        return $query;
    }

    /** `date_from` and `date_to`, both included. Either may be empty. */
    protected function filterDates(Builder $query, Request $request, string $column = 'created_at'): Builder
    {
        $column = $query->qualifyColumn($column);
        $day = function (mixed $date): ?Carbon {
            $day = is_string($date) && Carbon::hasFormat($date, 'Y-m-d') ? Carbon::createFromFormat('!Y-m-d', $date) : null;

            // 31 February would silently become 3 March.
            return $day?->format('Y-m-d') === $date ? $day : null;
        };

        $from = $day($request->input('date_from'));
        $to = $day($request->input('date_to'));

        // Plain comparisons, because the database cannot use an index through DATE(column).
        // The year 9999 means no end: the day after its last does not fit in a date column.
        return $query
            ->when($from, fn (Builder $query) => $query->where($column, '>=', $from))
            ->when($to && $to->year < 9999, fn (Builder $query) => $query->where($column, '<', $to->addDay()));
    }

    /** `amount_from` and `amount_to`, both included. Either may be empty. */
    protected function filterAmount(Builder $query, Request $request, string $column = 'amount'): Builder
    {
        $column = $query->qualifyColumn($column);
        $from = $request->input('amount_from');
        $to = $request->input('amount_to');

        return $query
            ->when(is_numeric($from), fn (Builder $query) => $query->where($column, '>=', $from))
            ->when(is_numeric($to), fn (Builder $query) => $query->where($column, '<=', $to));
    }

    /**
     * The total of a column over every row the filters and the search leave, on all pages:
     * DataTables::eloquent($query)->withQuery('total', $this->totalOf('amount'))
     */
    protected function totalOf(string $column, int $decimals = 2): Closure
    {
        return function (Builder $query) use ($column, $decimals): string {
            if (! empty($query->getQuery()->groups)) {
                throw new LogicException('totalOf() cannot add up a grouped query. Total it over a subquery.');
            }

            // Yajra hands over the query with its page still on it: with an offset left in, totals are 0 from page 2.
            $rows = $query->toBase()
                ->cloneWithout(['columns', 'orders', 'limit', 'offset'])
                ->cloneWithoutBindings(['select', 'order']);
            $model = $query->getModel();
            $amount = $query->qualifyColumn($column);

            // Sorting by a to-many relation joins it and repeats rows: each row's amount counts once.
            if (! empty($rows->joins) && str_starts_with($amount, $model->getTable().'.')) {
                $rows = $model->newQueryWithoutScopes()->toBase()
                    ->whereIn($model->getQualifiedKeyName(), $rows->select($model->getQualifiedKeyName()));
            }

            return number_format((float) $rows->sum($amount), $decimals);
        };
    }
}
