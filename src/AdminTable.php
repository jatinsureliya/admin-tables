<?php

namespace Shree\AdminTables;

use Generator;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use LogicException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use Yajra\DataTables\EloquentDataTable;

/**
 * Yajra's Eloquent table with seven additions:
 *
 * - Sorting by a relation joins its table. The joined id, name and dates would overwrite the row's own, so that join
 *   never changes what the query selects.
 * - Rows with equal values keep one order, so none is on two pages or on no page.
 * - ?export=rows sends up to 5,000 rows for a file the browser makes, without Yajra's cap on a page.
 * - ?export=csv sends every row the filters and the search leave, a part at a time, so a long list never has to fit
 *   in memory. resources/js/admin-tables.js asks for it and adds the headings.
 * - totals() sends the sums of every row the filters and the search leave, on all pages.
 * - tabs() filters by a list of the model, and sends how many rows each of its values has.
 * - badge(), date(), money(), image(), actions(), selectable() and reorderable(), in ReadyColumns.
 *
 * Both exports are refused until the table or config/admin-tables.php allows them.
 */
class AdminTable extends EloquentDataTable
{
    use ReadyColumns;

    private const ROWS_PER_PART = 1000;

    /** As many as the page exports by itself: exportLimit in admin-tables.js. */
    private const ROWS_PER_FILE = 5000;

    /** The last line. A file without it was cut off, and the page then says so instead of saving it. */
    private const COMPLETE = "#complete\n";

    private ?bool $allowsExport = null;

    /** @var array<string, int> the columns to add up, with their decimals */
    private array $totals = [];

    /** @var array<string, array{string, string}> the column and the list of each <x-admin-tables::tabs>, by its name */
    private array $tabs = [];

    /** The query with every filter and the search, but without the tabs. */
    private ?Builder $withoutTabs = null;

    /** Whether the browser may ask this table for every filtered row. Without it, config/admin-tables.php decides. */
    public function allowExport(bool $allow = true): static
    {
        $this->allowsExport = $allow;

        return $this;
    }

    /**
     * Adds up columns of the table's own model, over every filtered row on all pages. The page shows them with
     * { data: 'amount', footer: adminTables.total('amount') } or <x-admin-tables::total name="amount" />.
     *
     * @param  string|array<int, string>  $columns
     */
    public function totals(string|array $columns, ?int $decimals = null): static
    {
        foreach ((array) $columns as $column) {
            if (str_contains($column, '.')) {
                throw new LogicException("totals() cannot add up '$column': it is about another model. Use withQuery() for it.");
            }
            $this->totals[$column] = $decimals ?? (int) config('admin-tables.decimals', 2);
        }

        return $this;
    }

    /**
     * For <x-admin-tables::tabs name="status">, in the place of filterLists(): shows the rows of the open tab, and counts the
     * rows of every tab, with all other filters and the search. The list is getStatusAll() on the model; name the column or
     * the list when they differ: tabs('type', column: 'description_id').
     */
    public function tabs(string $name, ?string $column = null, ?string $list = null): static
    {
        $query = $this->query->getQuery();
        if ($query->groups || $query->havings || $query->unions || $query->distinct) {
            throw new LogicException('tabs() cannot count the rows of a grouped, united or distinct query.');
        }

        $this->tabs[$name] = [$column ?? $name, $list ?? $name];

        return $this;
    }

    /** Yajra's last step before it counts the rows: every other filter and the search are in the query now. */
    protected function searchPanesSearch(): void
    {
        parent::searchPanesSearch();

        if ($this->tabs !== []) {
            $this->withoutTabs = $this->query->clone();
            $this->openTabs($this->query);
        }
    }

    /** Only the rows of the open tabs. A value that is not in the list finds nothing. */
    private function openTabs(Builder $query, ?string $except = null): void
    {
        foreach ($this->tabs as $name => [$column, $list]) {
            $rows = Lists::rows($query->getModel()::class, $list);
            $asked = array_filter(Arr::wrap(request()->input($name)), fn (mixed $value) => is_scalar($value) && (string) $value !== '');

            if ($name !== $except && $asked !== []) {
                $open = array_intersect_key($rows, array_flip(array_map(Lists::key(...), $asked)));
                $query->whereIn($query->qualifyColumn($column), array_column($open, 'id'));
            }
        }
    }

    /** @return array<string, array<int|string, int>> the number of rows for each value in the list, and for '' all of them */
    private function tabCounts(): array
    {
        $counts = [];

        foreach ($this->tabs as $name => [$column, $list]) {
            $query = $this->withoutTabs->clone();
            $this->openTabs($query, except: $name);
            $column = $query->qualifyColumn($column);
            $found = $query->toBase()
                ->cloneWithout(['columns', 'orders', 'limit', 'offset'])->cloneWithoutBindings(['select', 'order'])
                ->select($column.' as tab_value')->selectRaw('count(*) as tab_rows')->groupBy($column)->get();

            $counts[$name] = array_fill_keys(array_keys(Lists::rows($query->getModel()::class, $list)), 0);
            foreach ($found as $row) {
                $value = Lists::key($row->tab_value);
                if ($row->tab_value !== null && isset($counts[$name][$value])) {
                    $counts[$name][$value] += (int) $row->tab_rows;
                }
            }
            $counts[$name][''] = (int) $found->sum('tab_rows');
        }

        return $counts;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function attachAppends(array $data): array
    {
        $data = parent::attachAppends($data);

        // A file gets no totals, so it does not wait for them.
        if ($this->totals !== [] && request()->input('export') !== 'rows') {
            $sums = Totals::of($this->getFilteredQuery(), array_keys($this->totals));
            $data['totals'] = array_map(Totals::format(...), $sums, $this->totals);
            $data['totals'] = array_combine(array_keys($this->totals), $data['totals']);
        }
        if ($this->tabs !== [] && request()->input('export') !== 'rows') {
            $data['tabs'] = $this->tabCounts();
        }

        return $data;
    }

    public function make(bool $mDataSupport = true): JsonResponse
    {
        if (in_array(request()->input('export'), ['csv', 'rows'], true)) {
            abort_unless($this->allowsExport ?? (bool) config('admin-tables.export'), 403, 'This table does not allow exports. Turn them on with allowExport() or in config/admin-tables.php.');
        }

        if (request()->input('export') === 'csv') {
            abort($this->csv());
        }

        // Excel, PDF, Print and Copy. Newer Yajra versions cap every request at 100 rows, which would cut the file off.
        if (request()->input('export') === 'rows') {
            request()->merge(['start' => 0, 'length' => self::ROWS_PER_FILE]);
            $this->ignoreMaxLength();
        }

        return parent::make($mDataSupport);
    }

    /** Last of all by the key. Without it the database may order equal values anew for every page. */
    public function ordering(): void
    {
        parent::ordering();

        if ($this->hasKeyToOrderBy()) {
            $this->query->orderBy($this->query->getModel()->getQualifiedKeyName(), $this->firstDirection());
        }
    }

    /** A grouped or distinct query may not sort by a column it does not list. A key of several columns is an array. */
    private function hasKeyToOrderBy(): bool
    {
        $query = $this->query->getQuery();

        $first = $query->columns[0] ?? null;
        $distinct = $query->distinct || ($first instanceof Expression && preg_match('/^\s*distinct\b/i', (string) $first->getValue($query->getGrammar())));

        return $this->readsOwnTable() && is_string($this->query->getModel()->getKeyName()) && ! $query->groups && ! $query->unions && ! $distinct;
    }

    /** With the direction of the first order, the database can read both from one index. */
    private function firstDirection(): string
    {
        $first = $this->query->getQuery()->orders[0] ?? [];

        // Yajra sorts with raw SQL: "payments"."amount" desc.
        return ($first['direction'] ?? '') === 'desc' || preg_match('/\sdesc\b/i', (string) ($first['sql'] ?? '')) ? 'desc' : 'asc';
    }

    /**
     * Yajra comes here when it is about to join a relation itself. Joins an app adds are left alone.
     *
     * @param  string  $relation
     * @param  string  $relationColumn
     */
    protected function joinEagerLoadedColumn($relation, $relationColumn): string
    {
        $query = $this->query->getQuery();

        if (empty($query->columns) && empty($query->joins) && $this->readsOwnTable()) {
            $this->query->select($this->query->getModel()->qualifyColumn('*'));
        }

        // For many-to-many relations Yajra also selects the joined column, under the same name as the row's own.
        $columns = $query->columns;
        $column = parent::joinEagerLoadedColumn($relation, $relationColumn);
        $query->columns = $columns;

        return $column;
    }

    private function readsOwnTable(): bool
    {
        return $this->query->getQuery()->from === $this->query->getModel()->getTable();
    }

    private function csv(): StreamedResponse
    {
        $columns = $this->exportColumns();
        $currency = trim((string) config('admin-tables.currency'));
        $this->prepareQuery();

        return response()->streamDownload(function () use ($columns, $currency) {
            // A very long list takes longer than the usual limit for a page.
            set_time_limit(0);
            $out = fopen('php://output', 'w');

            try {
                // One transaction, so rows added meanwhile do not shift the parts.
                $this->getConnection()->transaction(function () use ($out, $columns, $currency) {
                    foreach ($this->exportRows() as $row) {
                        fputcsv($out, array_map(fn (string $column) => self::csvCell(data_get($row, $column), $currency), $columns), escape: '');
                    }
                });
                fwrite($out, self::COMPLETE);
            } catch (Throwable $e) {
                // The download has begun, so there is no error page to show any more.
                report($e);
            }

            fclose($out);
        }, 'export.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, no-cache']);
    }

    /** @return array<int, string> where to find each asked column in a row, in the order they were asked for */
    private function exportColumns(): array
    {
        $asked = request()->input('export_columns');
        $columns = array_map(
            fn (string $index) => ctype_digit($index) ? request()->input("columns.$index.data") : null,
            explode(',', is_string($asked) ? $asked : ''),
        );

        foreach ($columns as $column) {
            abort_unless(is_string($column) && $column !== '', 422);
        }

        return $columns;
    }

    private function exportRows(): Generator
    {
        $query = $this->query->clone();
        $base = $query->getQuery();

        // Parts need an order without ties, or rows are sent twice or left out. ordering() gives one, where there is a key.
        if (! $this->hasKeyToOrderBy()) {
            $base->offset = $base->limit = $base->unionOffset = $base->unionLimit = null;
            yield from $this->sentRows($query->get(), 0);

            return;
        }

        for ($start = 0; ; $start += self::ROWS_PER_PART) {
            $results = $query->clone()->offset($start)->limit(self::ROWS_PER_PART)->get();
            yield from $this->sentRows($results, $start);

            if ($results->count() < self::ROWS_PER_PART) {
                return;
            }
        }
    }

    /** The rows exactly as the page gets them: through JSON, so hidden attributes and relations stay out of reach. */
    private function sentRows(Collection $results, int $start): Generator
    {
        foreach ($this->transform($results, $this->processResults($results, true)) as $i => $row) {
            $row = json_decode(json_encode($row, JSON_THROW_ON_ERROR), true);
            if (isset($row['DT_RowIndex'])) {
                $row['DT_RowIndex'] = $start + $i + 1;
            }

            yield $row;
        }
    }

    /** One cell as a spreadsheet should get it. The same rules as cellText() and safeCell() in admin-tables.js. */
    public static function csvCell(mixed $value, string $currency = ''): string
    {
        $text = match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => (string) $value,
        };
        $text = preg_replace(
            ['/<script\b.*?<\/script>/is', '/<style\b.*?<\/style>/is', '/<!--.*?-->/s', '/\s*<br\s*\/?>\s*/i', '/<[^>]*>/'],
            ['', '', '', ', ', ''],
            $text,
        );
        $text = mb_trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        // A spreadsheet reads "1,234.50" and "$5.00" as text. Only the app's own currency goes: a column can mix them.
        // The minus can stand on either side of it: "-$5.00", "$-5.00".
        $sign = str_starts_with($text, '-') ? '-' : '';
        $amount = substr($text, strlen($sign));
        $number = $currency !== '' && str_starts_with($amount, $currency) ? $sign.ltrim(substr($amount, strlen($currency))) : $text;
        if (preg_match('/^-?(\d{1,3}(,\d{3})+|\d+)(\.\d+)?$/', $number)) {
            return str_replace(',', '', $number);
        }

        // People choose their own names: a cell that starts like a formula must not run as one. Some spreadsheets read
        // the wide signs of Chinese and Japanese keyboards the same way.
        return preg_match('/^[=+\-@＝＋－＠]./u', $text) && ! preg_match('/^[+-][\d.,\s]+$/', $text) ? "'".$text : $text;
    }
}
