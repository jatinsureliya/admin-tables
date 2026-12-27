<?php

namespace Shree\AdminTables;

use Carbon\Exceptions\InvalidFormatException;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use LogicException;

/**
 * Columns every admin list has. Each takes the place of the column's own value, so the page writes { data: 'status' }, and
 * sorting and searching go on using the database column. `as` adds a new column instead, for a page that uses that name.
 * A column made by a function is always a new one: the database has nothing to sort or search it by.
 *
 * Their HTML is an HtmlString, which Yajra lets through. So rawColumns() is not needed, and text stays escaped.
 */
trait ReadyColumns
{
    /**
     * A badge with the name and colour of the row's value in the model's list: badge('status') reads getStatusAll().
     * With $row, a function that gets the row and returns ['name' => ..., 'class' => ...], no list is read.
     */
    public function badge(string $column, ?Closure $row = null, ?string $list = null, ?string $as = null): static
    {
        if ($row) {
            return $this->addColumn($as ?? $column, fn ($record) => new HtmlString($this->tag()::generateFilledBadge($row($record))));
        }
        if (str_contains($column, '.')) {
            throw new LogicException("badge('$column') is about another model. Give it a function that returns the name and class.");
        }

        $rows = null;

        return $this->column($column, $as, function ($record) use ($column, $list, &$rows) {
            $rows ??= Lists::rows($record::class, $list ?? $column);

            return new HtmlString($this->tag()::generateFilledBadge($rows[Lists::key(data_get($record, $column))] ?? Lists::UNKNOWN));
        });
    }

    /**
     * Dates in one format. A value that is not a date is shown as it is.
     *
     * @param  string|array<int, string>  $columns
     */
    public function date(string|array $columns, ?string $format = null, string $empty = '-', ?string $as = null): static
    {
        $format ??= (string) config('admin-tables.date_format', 'Y-m-d H:i:s');

        return $this->each($columns, $as, function (mixed $date) use ($format, $empty) {
            // MySQL's old way to say that there is no date.
            if ($date === null || $date === '' || (is_string($date) && str_starts_with($date, '0000-00-00'))) {
                return $empty;
            }

            try {
                return Carbon::parse($date)->format($format);
            } catch (InvalidFormatException) {
                return $date;
            }
        });
    }

    /**
     * Amounts as 1,234.50, without a currency sign: one page can hold several currencies. Text is shown as it is.
     *
     * @param  string|array<int, string>  $columns
     */
    public function money(string|array $columns, ?int $decimals = null, string $empty = '-', ?string $as = null): static
    {
        $decimals ??= (int) config('admin-tables.decimals', 2);

        return $this->each($columns, $as, fn (mixed $amount) => match (true) {
            is_numeric($amount) => number_format((float) $amount, $decimals),
            $amount === null, $amount === '' => $empty,
            default => $amount,
        });
    }

    /** A small picture. $url gets the row and returns the address; without it the column holds the address. */
    public function image(string $column, ?Closure $url = null, string $alt = '', ?string $as = null): static
    {
        $picture = fn (mixed $address) => blank($address)
            ? '-'
            : new HtmlString($this->tag()::generateImageTag(['url' => $address, 'alt' => $alt, 'size' => 'small', 'style' => 'max-height: 3rem']));

        return $url
            ? $this->addColumn($as ?? $column, fn ($record) => $picture($url($record)))
            : $this->each($column, $as, $picture);
    }

    /**
     * The row's buttons. $buttons gets the row and returns them in a list; empty ones are left out. They go into the page as
     * HTML, so make them with Tag, which escapes what people typed.
     */
    public function actions(Closure $buttons, string $column = 'action'): static
    {
        return $this->addColumn($column, function ($record) use ($buttons) {
            $html = '';
            $made = $buttons($record);

            foreach (is_iterable($made) ? $made : [$made] as $button) {
                // DataTables measures this text to choose the column's width: without the first space it can come out just too
                // narrow for two buttons side by side.
                $html .= (string) $button === '' ? '' : '&nbsp;'.$button;
            }

            return new HtmlString($html);
        });
    }

    /**
     * A tick box for each row, for adminTables.bulkActions(). The page needs { data: 'select' } with <th data-table-select>.
     * With $when, a function that gets the row, only rows it says yes to have one. The server checks again in runBulk().
     */
    public function selectable(?Closure $when = null, string $column = 'select'): static
    {
        return $this->addColumn($column, function ($record) use ($when) {
            if ($when && ! $when($record)) {
                return '';
            }

            $key = (string) $record->getKey();
            if ($key === '') {
                throw new LogicException('selectable() needs the key of each row: add it to the select of the query.');
            }

            return new HtmlString('<input type="checkbox" class="form-check-input" data-select-row value="'.e($key).'" aria-label="'.e(__('Select this row')).'">');
        });
    }

    /**
     * A handle for each row, for adminTables.reorder(). The page needs { data: 'reorder' } and opens sorted by the position.
     * The query must have no order of its own: the page cannot see it, and would save the wrong order.
     */
    public function reorderable(): static
    {
        if ($this->query->getQuery()->orders) {
            throw new LogicException('reorderable() needs a query without an order, such as latest(). The page sorts by the position.');
        }

        return $this->addColumn('reorder', function ($record) {
            $key = (string) $record->getKey();
            if ($key === '') {
                throw new LogicException('reorderable() needs the key of each row: add it to the select of the query.');
            }

            // Without touch-action a finger would scroll the page.
            return new HtmlString('<button type="button" class="btn btn-sm btn-link link-secondary text-decoration-none py-0 px-1" style="touch-action: none" data-reorder-row="'.e($key).'" aria-label="'.e(__('Move this row')).'"><span aria-hidden="true">&#8942;&#8942;</span></button>');
        });
    }

    /** @param  string|array<int, string>  $columns */
    private function each(string|array $columns, ?string $as, Closure $show): static
    {
        if ($as !== null && count((array) $columns) !== 1) {
            throw new LogicException("Only one column can be shown as '$as'.");
        }
        foreach ((array) $columns as $column) {
            $this->column($column, $as, fn ($record) => $show(data_get($record, $column)));
        }

        return $this;
    }

    private function column(string $column, ?string $as, Closure $content): static
    {
        return $as === null ? $this->editColumn($column, $content) : $this->addColumn($as, $content);
    }

    /** @return class-string<Tag> the app's own, when the config names one */
    private function tag(): string
    {
        return config('admin-tables.tag') ?? Tag::class;
    }

    /**
     * @param  iterable<mixed>  $results
     * @param  bool  $object
     */
    protected function processResults($results, $object = false): array
    {
        $rows = parent::processResults($results, $object);

        // Yajra leaves a raw column as it is, and JSON would make {} of an HtmlString in it.
        array_walk_recursive($rows, function (&$value) {
            if ($value instanceof Htmlable) {
                $value = $value->toHtml();
            }
        });

        return $rows;
    }
}
