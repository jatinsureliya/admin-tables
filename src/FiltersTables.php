<?php

namespace Shree\AdminTables;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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

    /**
     * `date_from` and `date_to`, both included. Either may be empty. Another $name reads other dates: with 'paid' they are
     * `paid_from` and `paid_to`. The column can be in a relation: 'user.created_at'.
     */
    protected function filterDates(Builder $query, Request $request, string $column = 'created_at', string $name = 'date'): Builder
    {
        $day = function (mixed $date): ?Carbon {
            $day = is_string($date) && Carbon::hasFormat($date, 'Y-m-d') ? Carbon::createFromFormat('!Y-m-d', $date) : null;

            // 31 February would silently become 3 March.
            return $day?->format('Y-m-d') === $date ? $day : null;
        };

        $from = $day($request->input($name.'_from'));
        $to = $day($request->input($name.'_to'));
        // The year 9999 means no end: the day after its last does not fit in a date column.
        $before = $to && $to->year < 9999 ? $to->addDay() : null;

        // Plain comparisons, because the database cannot use an index through DATE(column).
        return $from || $before ? $this->whereFits($query, $column, fn (Builder $query, string $column) => $query
            ->when($from, fn (Builder $query) => $query->where($column, '>=', $from))
            ->when($before, fn (Builder $query) => $query->where($column, '<', $before))) : $query;
    }

    /** `amount_from` and `amount_to`, both included. Either may be empty. For several numbers on a page, use filterRange(). */
    protected function filterAmount(Builder $query, Request $request, string $column = 'amount'): Builder
    {
        return $this->filterRange($query, $request, ['amount' => $column]);
    }

    /**
     * Numbers from and to, both included: ['fee', 'credit' => 'wallet.balance'] reads `fee_from` and `fee_to`, and
     * `credit_from` and `credit_to` for a column in a relation. Of a relation with many rows, one row must fit both.
     *
     * With $emptyIs, a list that shows 0.00 where there is no value finds those rows too, when 0 is in the asked range.
     *
     * @param  array<int|string, string>  $columns
     */
    protected function filterRange(Builder $query, Request $request, array $columns, int|float|null $emptyIs = null): Builder
    {
        foreach ($columns as $name => $column) {
            $name = is_int($name) ? $column : $name;
            [$from, $to] = array_map(fn (mixed $number) => is_numeric($number) ? $number : null, [$request->input($name.'_from'), $request->input($name.'_to')]);

            if ($from !== null || $to !== null) {
                $this->whereFits($query, $column, fn (Builder $query, string $column) => $query
                    ->when($from !== null, fn (Builder $query) => $query->where($column, '>=', $from))
                    ->when($to !== null, fn (Builder $query) => $query->where($column, '<=', $to)),
                    orEmpty: $emptyIs !== null && ($from === null || $emptyIs >= $from) && ($to === null || $emptyIs <= $to));
            }
        }

        return $query;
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

    /**
     * The choices of <x-admin-tables::select :search="route(...)">: the first 20 rows with the asked text in one of $columns, by
     * the first of them. A row that is exactly the asked text comes on top. $text makes what the admin reads:
     *
     *   return $this->searchOptions($request, User::query(), ['username', 'fullname'], fn (User $user) => $user->username);
     *
     * Everyone who may open this route can read all these texts: give it the same rights as the list.
     *
     * @param  array<int, string>  $columns  columns of the model itself
     * @param  Closure(mixed): mixed  $text
     */
    protected function searchOptions(Request $request, Builder $query, array $columns, Closure $text): JsonResponse
    {
        $most = 20;
        $id = $request->input('id');

        if ($id !== null) {
            // The name of one choice, for a page that was opened from an address. MySQL finds row 55 for "55abc".
            $rows = is_scalar($id) ? $query->whereKey($id)->get()->filter(fn (Model $row) => (string) $row->getKey() === (string) $id) : new Collection;
        } else {
            $asked = $request->input('search');
            $asked = is_scalar($asked) ? trim((string) $asked) : '';
            if (! $query->getQuery()->orders) {
                $query->orderBy($query->qualifyColumn($columns[0]))->orderBy($query->getModel()->getQualifiedKeyName());
            }
            $with = fn (string $how, string $value) => $query->clone()
                ->when($value !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($columns, $how, $value) {
                    foreach ($columns as $column) {
                        $query->orWhere($query->qualifyColumn($column), $how, $value);
                    }
                }))->limit($most + 1)->get();

            // Two queries: sorting by "is it exactly this" would read the whole table every time.
            $rows = $with('like', $asked === '' ? '' : Like::contains($asked));
            if ($asked !== '') {
                // MySQL finds the number 9001 for "9001abc".
                $plain = fn (mixed $value) => Str::lower(Str::ascii((string) $value));
                $exact = $with('=', $asked)->filter(fn (Model $row) => array_filter($columns, fn (string $column) => $plain($row->getRawOriginal($column)) === $plain($asked)) !== []);
                $rows = $exact->concat($rows)->unique(fn (Model $row) => $row->getKey())->values();
            }
        }

        return new JsonResponse([
            // A choice without a name would look like no choice.
            'options' => $rows->take($most)->map(function (Model $row) use ($text) {
                $name = trim((string) $text($row));

                return ['id' => (string) $row->getKey(), 'text' => $name === '' ? '#'.$row->getKey() : $name];
            })->values(),
            'more' => $rows->count() > $most,
        ]);
    }

    /**
     * Puts conditions on a column of the table, or of a relation. With $orEmpty also rows without a value or without a
     * related row; not with coalesce(), because SQLite then compares numbers as text.
     *
     * @param  Closure(Builder, string): Builder  $fits
     */
    private function whereFits(Builder $query, string $column, Closure $fits, bool $orEmpty = false): Builder
    {
        if ($relation = $this->relationIn($query, $column)) {
            $has = fn (Builder $query) => $query->whereHas($relation, fn (Builder $related) => $this->whereFits($related, Str::afterLast($column, '.'), $fits, $orEmpty));

            return $orEmpty ? $query->where(fn (Builder $query) => $has($query)->orWhereDoesntHave($relation)) : $has($query);
        }

        $column = $query->qualifyColumn($column);

        return $orEmpty
            ? $query->where(fn (Builder $query) => $query->where(fn (Builder $query) => $fits($query, $column))->orWhereNull($column))
            : $fits($query, $column);
    }

    /** The relation in 'wallet.balance'. When the query joins or reads a table or alias of that name, it is a column of that. */
    private function relationIn(Builder $query, string $column): ?string
    {
        $relation = Str::contains($column, '.') ? Str::beforeLast($column, '.') : '';
        if ($relation === '' || ! $query->getModel()->isRelation(Str::before($relation, '.'))) {
            return null;
        }

        $base = $query->getQuery();
        foreach ([$base->from, ...array_column($base->joins ?? [], 'table')] as $table) {
            // The last word is the alias, or the table itself. joinSub() already put the table prefix before it.
            $name = trim(Str::afterLast(' '.trim((string) $base->getGrammar()->getValue($table)), ' '), '`"[]');
            if (in_array($name, [$relation, $base->getConnection()->getTablePrefix().$relation], true)) {
                return null;
            }
        }

        return $relation;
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
