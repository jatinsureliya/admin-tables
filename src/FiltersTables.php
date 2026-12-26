<?php

namespace Shree\AdminTables;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Filters and totals for table controllers. An empty or unreadable value is not applied; "0" is a real value.
 * Columns get their table's name, because sorting by a relation joins a table with the same column names.
 */
trait FiltersTables
{
    /**
     * Exact matches: ['status', 'group' => 'group_id'] reads `status` and `group` from the request. Several values, as
     * status[]=0&status[]=1, find the rows with any of them.
     *
     * @param  array<int|string, string>  $columns
     */
    protected function filterExact(Builder $query, Request $request, array $columns): Builder
    {
        foreach ($columns as $name => $column) {
            $values = $this->chosen($request, is_int($name) ? $column : $name);

            if ($values !== []) {
                $query->whereIn($query->qualifyColumn($column), $values);
            }
        }

        return $query;
    }

    /**
     * Exact matches on columns that have a list on the model. ['status', 'type' => 'description_id'] reads `status`, which
     * must be in getStatusAll(), and `type`, which must be in getTypeAll(). When the request has another name than the list,
     * give both: ['how' => ['description_id', 'type']]. Several values find the rows with any of them. A value that is not
     * in the list finds nothing: MySQL would read "abc" as 0 and give the rows of that status.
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
            $values = $this->chosen($request, $name);

            if ($values !== []) {
                $known = array_intersect_key($rows, array_flip(array_map(Lists::key(...), $values)));
                $query->whereIn($query->qualifyColumn($column), array_column($known, 'id'));
            }
        }

        return $query;
    }

    /**
     * Rows that contain the text: ['email', 'member' => 'user.username'] reads `email` and `member`, and looks for the
     * second in a relation. It reads the whole table, so for a very long list use filterExact().
     *
     * @param  array<int|string, string>  $columns
     */
    protected function filterText(Builder $query, Request $request, array $columns): Builder
    {
        foreach ($columns as $name => $column) {
            $text = $request->input(is_int($name) ? $column : $name);
            $like = is_scalar($text) ? Like::contains((string) $text) : '%%';

            if ($like !== '%%') {
                $relation = Str::beforeLast($column, '.');
                // Without a dot, or with the table's own name before it, it is a column.
                $relation === $column || ($relation === $query->getModel()->getTable() && ! $query->getModel()->isRelation($relation))
                    ? $query->where($query->qualifyColumn($column), 'like', $like)
                    : $query->whereHas($relation, fn (Builder $query) => $query->where($query->qualifyColumn(Str::afterLast($column, '.')), 'like', $like));
            }
        }

        return $query;
    }

    /**
     * Yes and No for columns that hold 1 or 0: ['active' => 'is_active']. For a column that is empty or not, such as
     * `email_verified_at`, use filterFilled().
     *
     * @param  array<int|string, string>  $columns
     */
    protected function filterYesNo(Builder $query, Request $request, array $columns): Builder
    {
        foreach ($columns as $name => $column) {
            $yes = $this->yesOrNo($request, is_int($name) ? $column : $name);
            $query->when($yes !== null, fn (Builder $query) => $query->where($query->qualifyColumn($column), $yes));
        }

        return $query;
    }

    /**
     * Yes finds rows where the column has a value, No where it is NULL: ['verified' => 'email_verified_at'].
     *
     * @param  array<int|string, string>  $columns
     */
    protected function filterFilled(Builder $query, Request $request, array $columns): Builder
    {
        foreach ($columns as $name => $column) {
            $yes = $this->yesOrNo($request, is_int($name) ? $column : $name);
            $query->when($yes !== null, fn (Builder $query) => $query->whereNull($query->qualifyColumn($column), not: $yes));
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
     * DataTables::eloquent($query)->withQuery('total', $this->totalOf('amount')). For several, ->totals() is shorter.
     */
    protected function totalOf(string $column, int $decimals = 2): Closure
    {
        return function (Builder $query) use ($column, $decimals): string {
            return Totals::format(Totals::of($query, [$column])[$column], $decimals);
        };
    }

    /** @return array<int, scalar> what a drop-down sent: one value or several, without empty ones */
    private function chosen(Request $request, string $name): array
    {
        return array_values(array_filter(Arr::wrap($request->input($name)), fn (mixed $value) => is_scalar($value) && (string) $value !== ''));
    }

    private function yesOrNo(Request $request, string $name): ?bool
    {
        return match ($request->input($name)) {
            '1', 1, true => true,
            '0', 0, false => false,
            default => null,
        };
    }
}
