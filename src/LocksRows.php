<?php

namespace Shree\AdminTables;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/** @internal For runBulk() and runReorder(): both change rows that they lock first. */
trait LocksRows
{
    /** The rows of $query as a query that conditions can be added to. $for is the function an app called. */
    private function plainRows(Builder $query, string $for): Builder
    {
        $model = $query->getModel();
        $allowed = $query->clone()->toBase();

        if ($allowed->joins || $allowed->groups || $allowed->havings || $allowed->unions || $allowed->distinct || $allowed->limit !== null || $allowed->offset !== null || $allowed->from !== $model->getTable()) {
            throw new LogicException("$for needs a plain query of one model, with conditions only. Use whereHas() instead of a join.");
        }

        $rows = $model->newQueryWithoutScopes()->setEagerLoads($query->getEagerLoads());
        // As one group: after "a or b", a further condition would only belong to b.
        $rows->getQuery()->addNestedWhereQuery($allowed);

        return $rows;
    }
}
