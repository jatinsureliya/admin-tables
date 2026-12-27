<?php

namespace Shree\AdminTables;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;

/** Saves the order of adminTables.reorder(). The page only says which row comes where: the server gives out the positions. */
trait ReordersRows
{
    use LocksRows;

    /**
     * $query says which rows have one order together, such as the variants of one product:
     *
     *   return $this->runReorder($request, $product->variants()->getQuery(), 'position');
     *
     * All its rows are locked first, so of two admins the second waits, and then hears that the list has changed. Rows that
     * the page did not show keep their position. When positions are missing or used twice, all rows get a new one first.
     *
     * It answers with 422 when it changed nothing. Model events do not run, and `updated_at` stays as it is.
     */
    protected function runReorder(Request $request, Builder $query, string $column = 'position'): JsonResponse
    {
        $mostOnPage = 500;
        $mostRows = 5000;
        $before = $this->idsIn($request->input('before'));
        $after = $this->idsIn($request->input('after'));
        $direction = $request->input('direction');

        if (! is_string($query->getModel()->getKeyName())) {
            throw new LogicException('runReorder() needs a model with one key column.');
        }
        if (count($before) > $mostOnPage) {
            return $this->reorderAnswer(__('Show at most :count rows on a page to change the order.', ['count' => $mostOnPage]), 422);
        }

        try {
            if ($before === [] || ! in_array($direction, ['asc', 'desc'], true) || ! $this->sameRows($before, $after)) {
                throw new RowRefused;
            }
            // Three tries: with other changes at the same time, MySQL can end one of them.
            $query->getConnection()->transaction(fn () => $this->saveOrder($query, $column, $before, $after, $direction === 'desc', $mostRows), 3);
        } catch (RowRefused $reason) {
            return $this->reorderAnswer($reason->getMessage() ?: __('The list has changed. It was loaded again.'), 422);
        }

        return $this->reorderAnswer(__('The order was saved.'));
    }

    /**
     * @param  array<int, string>  $before
     * @param  array<int, string>  $after
     */
    private function saveOrder(Builder $query, string $column, array $before, array $after, bool $down, int $most): void
    {
        $model = $query->getModel();
        $key = $model->getQualifiedKeyName();
        $rows = $this->plainRows($query, 'runReorder()')->toBase();

        // Locked by key, so that two requests take the rows in one order and wait instead of stopping each other.
        if ($rows->clone()->orderBy($key)->limit($most + 1)->lockForUpdate()->pluck($key)->count() > $most) {
            throw new RowRefused(__('This list has more than :count rows. That is too long to change its order here.', ['count' => $most]));
        }

        // The database sorts, as it does for the list: PHP puts empty values elsewhere. Rows with one position come by key, and
        // a list from high to low is exactly the other way round, also in that. See AdminTable::ordering().
        $order = $rows->orderBy($model->qualifyColumn($column))->orderBy($key)->lockForUpdate()
            ->get([$key.' as row_key', $model->qualifyColumn($column).' as row_position'])->all();
        $places = array_flip(array_map(fn (object $row) => (string) $row->row_key, $order));

        $old = array_map(fn (string $id) => $places[$id] ?? throw new RowRefused, $before);
        $sorted = $old;
        $down ? rsort($sorted) : sort($sorted);
        if ($old !== $sorted) {
            throw new RowRefused;
        }

        $positions = array_column($order, 'row_position');
        $now = in_array(null, $positions, true) || count(array_unique($positions)) < count($positions) ? range(1, count($order)) : $positions;

        // The rows on the page change places among themselves only.
        $new = $now;
        foreach ($after as $i => $id) {
            $new[$places[$id]] = $now[$old[$i]];
        }

        $changed = array_filter(array_keys($order), fn (int $place) => $new[$place] !== $positions[$place]);
        $connection = $query->getConnection();
        $grammar = $connection->getQueryGrammar();

        foreach (array_chunk($changed, 500) as $part) {
            $cases = implode(' ', array_map(fn (int $place) => 'when '.$connection->escape($order[$place]->row_key).' then '.$connection->escape($new[$place]), $part));
            $model->newQueryWithoutScopes()->toBase()
                ->whereIn($model->getKeyName(), array_map(fn (int $place) => $order[$place]->row_key, $part))
                ->update([$column => $connection->raw('case '.$grammar->wrap($model->getKeyName())." $cases end")]);
        }
    }

    /** @return array<int, string> the ids in a JSON list, or none. As one text: PHP cuts a form off after 1,000 fields. */
    private function idsIn(mixed $json): array
    {
        $ids = is_string($json) ? json_decode($json, true) : null;

        return is_array($ids) && array_filter($ids, fn (mixed $id) => ! is_string($id) && ! is_int($id)) === [] ? array_map(strval(...), array_values($ids)) : [];
    }

    /**
     * @param  array<int, string>  $before
     * @param  array<int, string>  $after
     */
    private function sameRows(array $before, array $after): bool
    {
        return count(array_unique($before)) === count($before)
            && count($before) === count($after)
            && array_diff($before, $after) === [] && array_diff($after, $before) === [];
    }

    private function reorderAnswer(string $message, int $status = 200): JsonResponse
    {
        return new JsonResponse(['success' => $status === 200, 'message' => $message], $status);
    }
}
