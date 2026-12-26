<?php

namespace Shree\AdminTables;

use Closure;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/** Runs the actions of adminTables.bulkActions(): the same work for each ticked row, for all of them or for none. */
trait RunsBulkActions
{
    /**
     * The request holds `ids` and `action`. $actions has a function for each action this admin may use, which gets one row and
     * does what the row's own button does:
     *
     *   return $this->runBulk($request, Payment::query(), [
     *       'approve' => fn (Payment $row) => $row->isPending() ? $row->approve() : $this->refuse(__('Already handled')),
     *   ], name: fn (Payment $row) => $row->reference);
     *
     * The rows are locked first, so two admins cannot change one at the same time. $query says which rows may change at
     * all. When one row is refused, by refuse() or because the function returns false, nothing changes and the answer names
     * it. Leave an action out of the list for an admin who may not use it: the route is the same for all of them.
     *
     * A rollback takes back only what is in this database. Send mail and jobs with DB::afterCommit() or ->afterCommit().
     *
     * @param  array<string, Closure>  $actions
     * @param  Closure|null  $name  what to call a row in a refusal; "ID 12" without it
     * @param  string|null  $message  the answer after a success, where :count is the number of rows
     */
    protected function runBulk(Request $request, Builder $query, array $actions, ?Closure $name = null, ?string $message = null): JsonResponse
    {
        $most = 500; // PHP cuts a form off after 1,000 fields (max_input_vars), without a word.
        $ids = $request->input('ids');
        $action = $request->input('action');

        if (! is_array($ids) || $ids === []) {
            return $this->bulkRefusal(__('Choose at least one row.'));
        }
        if (count($ids) > $most) {
            return $this->bulkRefusal(__('Choose at most :count rows.', ['count' => $most]));
        }
        foreach ($ids as $id) {
            if ((! is_string($id) && ! is_int($id)) || (string) $id === '') {
                return $this->bulkRefusal(__('Choose at least one row.'));
            }
        }
        if (! is_string($action) || ! array_key_exists($action, $actions)) {
            return $this->bulkRefusal(__('This action is not available.'));
        }

        // The same row twice would be changed twice.
        $ids = array_values(array_unique(array_map(strval(...), $ids)));

        try {
            $query->getConnection()->transaction(function () use ($query, $ids, $actions, $action, $name) {
                $rows = $this->lockRows($query, $ids);

                if ($rows === null) {
                    throw new RowRefused(__('Some of the rows are not there any more. Refresh the list and try again.'));
                }

                $refused = [];
                foreach ($rows as $i => $row) {
                    // Read again: the action of an earlier row may have changed this one, or taken it out of the query.
                    $now = $i === 0 ? $row : $this->lockRows($query, [(string) $row->getKey()])?->first();

                    try {
                        if ($now === null || $this->answerOf($actions[$action], $now) === false) {
                            $this->refuse(__('This row cannot be changed'));
                        }
                    } catch (RowRefused $reason) {
                        // The others run too, so the answer can name every refused row.
                        $refused[] = ($name ? $name($now ?? $row) : 'ID '.$row->getKey()).': '.rtrim($reason->getMessage(), '.').'.';
                    }
                }

                if ($refused !== []) {
                    $more = count($refused) - 10;
                    throw new RowRefused(implode(' ', [...array_slice($refused, 0, 10), ...($more > 0 ? [__('And :count more.', ['count' => $more])] : [])]));
                }
            });
        } catch (RowRefused $reason) {
            return $this->bulkRefusal(__('Nothing was changed.').' '.$reason->getMessage());
        }

        return new JsonResponse(['success' => true, 'message' => strtr($message ?? __('Rows changed: :count'), [':count' => count($ids)])]);
    }

    /** Stops this row of a bulk action. Then no row changes, and the admin sees the reason. */
    protected function refuse(string $reason): never
    {
        throw new RowRefused($reason);
    }

    /**
     * The rows with these ids, locked until the transaction ends, or null when one is not in the query.
     *
     * @param  array<int, string>  $ids
     * @return Collection<int, Model>|null
     */
    private function lockRows(Builder $query, array $ids): ?Collection
    {
        $model = $query->getModel();
        $allowed = $query->clone()->toBase();

        if ($allowed->joins || $allowed->groups || $allowed->havings || $allowed->unions || $allowed->distinct || $allowed->limit !== null || $allowed->offset !== null || $allowed->from !== $model->getTable()) {
            throw new LogicException('runBulk() needs a plain query of one model, with conditions only. Use whereHas() instead of a join.');
        }

        $rows = $model->newQueryWithoutScopes()->setEagerLoads($query->getEagerLoads())->whereKey($ids);
        // As one group: after "a or b", the ids would only belong to b, and rows nobody ticked would come along.
        $rows->getQuery()->addNestedWhereQuery($allowed);
        $rows = $rows->orderBy($model->getQualifiedKeyName())->lockForUpdate()->get();

        // As text: MySQL finds row 12 for "12abc".
        $found = $rows->map(fn (Model $row) => (string) $row->getKey())->all();

        return array_diff($ids, $found) === [] && count($found) === count($ids) ? $rows : null;
    }

    private function answerOf(Closure $action, Model $row): mixed
    {
        $answer = $action($row);

        // A single-row action often says no with a response. Here that would pass for a yes.
        if ($answer instanceof Response || $answer instanceof Responsable || is_array($answer)) {
            throw new LogicException('An action of runBulk() works on one row and returns no response. Say no with $this->refuse(\'reason\').');
        }

        return $answer;
    }

    private function bulkRefusal(string $message): JsonResponse
    {
        return new JsonResponse(['success' => false, 'message' => $message], 422);
    }
}
